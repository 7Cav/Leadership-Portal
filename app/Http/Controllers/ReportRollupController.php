<?php

namespace App\Http\Controllers;

use App\Authorization\PageAccess;
use App\Authorization\ScopeResolver;
use App\Kpi\ChainNode;
use App\Kpi\ChildReport;
use App\Kpi\FirstWeek;
use App\Kpi\Headcount;
use App\Kpi\KpiDelta;
use App\Kpi\ReportChain;
use App\Kpi\UnitKpis;
use App\Milpac\SelfReportedGame;
use App\Models\Unit;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportStatus;
use App\Repositories\DemoHistoryRepository;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitGuidonRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use App\Repositories\WeeklyReportRepository;
use App\Support\Time\WeekLabel;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The report roll-up workspace (Story 5.8, mockups/v2/report-p2.html): the accordion tree of the
 * viewer's scope for one Cav week, each unit with its send status and KPIs, for the leaders who
 * review the chain. Read-only — composing, saving and sending a report is `reports.show`'s screen,
 * which every node links to by URL.
 *
 * Scope comes from the ScopeResolver on every request (AD-8; view-as narrows it, AD-9). The
 * numbers come from `ReportChain`, which batches a whole chain into a constant number of queries
 * and composes the shared KPI pieces (AD-21) rather than deriving any here.
 */
class ReportRollupController extends Controller
{
    /** How many past weeks the week selector offers besides the current one. */
    private const PAST_WEEKS = 12;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly UserRepository $users,
        private readonly ReportChain $chain,
        private readonly Headcount $headcount,
        private readonly WeeklyReportRepository $reports,
        private readonly UnitGuidonRepository $guidons,
        private readonly PageAccess $pages,
        private readonly UnitCommandMappingRepository $commands,
        private readonly FirstWeek $firstWeek,
    ) {}

    public function index(Request $request, SelfReportedGame $selfReported, ?int $unit = null): Response|RedirectResponse
    {
        // The week whose report cycle runs; never one before the portal was in use, which nobody owes.
        $current = $this->firstWeek->clamp(WeekOf::reporting(CarbonImmutable::now()));
        $week = $this->requestedWeek($request, $current);
        $scope = $this->scope->resolve($request->user());

        if ($unit !== null) {
            $root = $this->pages->reports($request->user(), $unit, $scope)->orAbort();
            $roots = collect([$root]);
        } else {
            $roots = $this->topmost($scope, $week);
        }

        $chains = $roots->map(fn (Unit $root) => $this->chain->build($root, $week));

        // A leaf has no chain to review, nor has a unit whose units are all empty (#442): its leader lands straight on
        // their own report.
        if ($chains->count() === 1 && $chains->first()->children === []) {
            return redirect('/reports/'.$roots->first()->id.'/'.$week->toDateString());
        }

        $senders = $this->users->usernamesByIds($chains->flatMap(fn (ChainNode $node) => self::senderIds($node))->unique()->values()->all());
        // Each unit's leader, for the outline's "SGT Miller.J · not sent yet" line (Story 10.16). Two queries in all.
        $leaders = $this->commands->commandersOf($chains->flatMap(fn (ChainNode $node) => self::unitIds($node))->unique()->values()->all())
            ->map(fn ($trooper) => $trooper->display_name);

        return Inertia::render('Reports/Rollup', [
            // Demo history is held (#115): the page says its figures include demo weeks (11DEC26).
            'demoHistory' => fn () => app(DemoHistoryRepository::class)->any(),
            'week' => [
                'start' => $week->toIso8601String(),
                'reportDue' => WeekOf::reportDue($week)->toIso8601String(),
                'isCurrent' => $week->equalTo($current),
                'options' => collect(range(0, self::PAST_WEEKS))
                    ->map(fn (int $back) => $current->subWeeks($back)->toDateString())
                    ->all(),
            ],
            'scopeUnitId' => $unit,
            // The guidon of the one unit the chain starts from, or the nearest one above it, for the header. None for a
            // chain with several tops.
            'guidon' => $roots->count() === 1 ? $this->guidons->designsFor($roots, inherit: true)[$roots->first()->id] : null,
            'guidonUnit' => $roots->count() === 1 ? ($roots->first()->callsign ?? $roots->first()->name) : null,
            'roots' => $chains->map(fn (ChainNode $node) => $this->present($node, $week, $senders, $selfReported, $leaders))->values()->all(),
        ]);
    }

    /**
     * One unit's roll-up for a week as a CSV (`/reports/{unit}/export?week=`), under the page's gate and week rule: the
     * unit and every unit under it in chain order, each with its status, who sent it and when, and its KPIs.
     */
    public function export(Request $request, SelfReportedGame $selfReported, int $unit): StreamedResponse
    {
        $week = $this->requestedWeek($request, WeekOf::reporting(CarbonImmutable::now()));
        $root = $this->pages->reports($request->user(), $unit, $this->scope->resolve($request->user()))->orAbort();
        $chain = $this->chain->build($root, $week);
        $senders = $this->users->usernamesByIds(array_values(array_unique(self::senderIds($chain))));
        $leaders = $this->commands->commandersOf(array_values(array_unique(self::unitIds($chain))))->map(fn ($trooper) => $trooper->display_name);
        $percent = fn (?array $ratio) => $ratio === null || $ratio['denominator'] === 0 ? null : (int) round(100 * $ratio['numerator'] / $ratio['denominator']);

        $rows = [];
        $walk = function (array $node, int $depth) use (&$walk, &$rows, $percent) {
            $rows[] = [
                str_repeat('  ', $depth).($node['callsign'] ?? $node['name']),
                ucfirst($node['type']),
                $node['leader'],
                ucfirst(str_replace('_', ' ', $node['status'])),
                $node['coverage'] === null ? null : "{$node['coverage']['sent']} of {$node['coverage']['of']}",
                $node['sentAt'] === null ? null : WeekLabel::date(CarbonImmutable::parse($node['sentAt'])).' '.CarbonImmutable::parse($node['sentAt'])->utc()->format('Hi').'Z',
                $node['sentBy'],
                $node['kpis']['strength'] ?? null,
                $percent($node['kpis']['rc'] ?? null),
                $percent($node['kpis']['sp'] ?? null),
                $node['kpis']['atRisk'] ?? null,
                $node['kpis']['onLoa'] ?? null,
                $node['kpis']['makeups'] ?? null,
            ];
            foreach ($node['children'] as $child) {
                $walk($child, $depth + 1);
            }
        };
        $walk($this->present($chain, $week, $senders, $selfReported, $leaders), 0);

        return CsvDownload::make(
            CsvDownload::filename('rollup', $root->callsign ?? $root->name, WeekLabel::date($week)),
            ['Unit', 'Type', 'Leader', 'Status', 'Reports in', 'Sent', 'Sent by', 'Strength', 'RC 30d %', 'SP 30d %', 'At risk', 'On LOA', 'Make-ups'],
            $rows,
        );
    }

    /**
     * `?week=YYYY-MM-DD`: a week boundary among the ones the selector offers — the current week and
     * the {@see PAST_WEEKS} before it; absent means current. Anything else, an overflowing date
     * such as `2026-02-35` included, is a page that does not exist rather than a silently snapped
     * week.
     */
    private function requestedWeek(Request $request, CarbonImmutable $current): CarbonImmutable
    {
        $param = $request->query('week');

        if ($param === null) {
            return $current;
        }

        abort_unless(is_string($param) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $param) === 1, 404);

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $param, 'UTC');
        } catch (InvalidFormatException) {
            abort(404);
        }

        abort_unless($date->toDateString() === $param, 404);

        try {
            $week = WeekOf::requireStart($date);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        abort_if($week->greaterThan($current) || $week->lessThan($current->subWeeks(self::PAST_WEEKS)), 404);

        return $week;
    }

    /**
     * The highest units of the scope: those whose parent is outside it. Scope is subtree-closed,
     * so every other unit in it sits under one of these. One with no troopers in it or under it is
     * left out (#442), unless it took part in the week asked about ({@see Headcount::withTroopersOrReporting()}):
     * a section emptied since still opens on the week it sent.
     *
     * @param  Collection<int, int>  $scope
     * @return Collection<int, Unit>
     */
    private function topmost(Collection $scope, CarbonImmutable $week): Collection
    {
        $ids = $scope->flip();
        $sent = $this->reports->forUnits($scope->values()->all(), $week)
            ->filter(fn (WeeklyReport $report) => $report->status === WeeklyReportStatus::Sent)
            ->keys()
            ->all();

        return $this->headcount->withTroopersOrReporting($this->units->tree()
            ->filter(fn (Unit $unit) => $unit->isLine() && $ids->has($unit->id) && ($unit->parent_id === null || ! $ids->has($unit->parent_id)))
            ->sortBy('id')
            ->values()
            ->toBase(), $week, $sent);
    }

    /** @return list<int> */
    private static function unitIds(ChainNode $node): array
    {
        $ids = [$node->unit->id];

        foreach ($node->children as $child) {
            array_push($ids, ...self::unitIds($child));
        }

        return $ids;
    }

    /** @return list<int> */
    private static function senderIds(ChainNode $node): array
    {
        $ids = array_values(array_filter([$node->report?->sent_by, $node->report?->sent_by_admin]));

        foreach ($node->children as $child) {
            array_push($ids, ...self::senderIds($child));
        }

        return $ids;
    }

    /**
     * @param  Collection<int, string>  $senders
     * @param  Collection<int, string>  $leaders
     * @return array<string, mixed>
     */
    private function present(ChainNode $node, CarbonImmutable $week, Collection $senders, SelfReportedGame $selfReported, Collection $leaders): array
    {
        return [
            'id' => $node->unit->id,
            'name' => $node->unit->name,
            'callsign' => $node->unit->callsign,
            // Who leads the unit (its commanding billet's holder), or null when the billet is vacant.
            'leader' => $leaders->get($node->unit->id),
            'type' => $node->unit->type->value,
            'status' => $node->status->value,
            'holding' => $node->isHolding(),
            'open' => $node->open,
            'live' => $node->live,
            // Null when a sent snapshot it depends on cannot be read: the row shows it as unavailable.
            'kpis' => $node->kpis === null ? null : self::kpis($node->kpis),
            'delta' => self::delta($node->delta),
            'coverage' => $node->rollup === null ? null : [
                'sent' => count($node->rollup->children) - count($node->rollup->missingChildren()),
                'of' => count($node->rollup->children),
                'missing' => array_map(fn (ChildReport $child) => $child->unit->id, $node->rollup->missingChildren()),
            ],
            'notes' => $node->report?->notes,
            'savedAt' => $node->report?->updated_at?->toIso8601String(),
            'sentAt' => $node->report?->sent_at?->toIso8601String(),
            'sentBy' => $node->report?->sent_by === null ? null : (
                // "Hale.S for Mercer.J" when an Admin acting as the sender sent it (#379).
                $node->report->sent_by_admin === null ? '' : $senders->get($node->report->sent_by_admin).' for '
            ).$senders->get($node->report->sent_by).(
                // "Hale.S acting as Section Leader 2/1/A/1-7" when an Admin holding the billet sent it.
                $node->report->sent_as_unit === null ? '' : ' acting as '.$this->units->find($node->report->sent_as_unit)?->billet()
            ),
            'reportUrl' => '/reports/'.$node->unit->id.'/'.$week->toDateString(),
            // The unit's game when its attendance can never be read: the report panel says all of it is self-reported.
            'selfReported' => $selfReported->for($node->unit->id),
            'children' => array_map(fn (ChainNode $child) => $this->present($child, $week, $senders, $selfReported, $leaders), $node->children),
        ];
    }

    /** @return array<string, mixed> */
    private static function kpis(UnitKpis $kpis): array
    {
        return [
            'strength' => $kpis->strength,
            'rc' => ['numerator' => $kpis->rc30d->numerator, 'denominator' => $kpis->rc30d->denominator],
            'sp' => ['numerator' => $kpis->sp30d->numerator, 'denominator' => $kpis->sp30d->denominator],
            'atRisk' => $kpis->atRisk,
            'onLoa' => $kpis->onLoa,
            'makeups' => $kpis->makeups,
        ];
    }

    /** @return array<string, int|null>|null */
    private static function delta(?KpiDelta $delta): ?array
    {
        return $delta === null ? null : [
            'strength' => $delta->strength,
            'rcBp' => $delta->rc30dBp,
            'spBp' => $delta->sp30dBp,
            'atRisk' => $delta->atRisk,
            'onLoa' => $delta->onLoa,
            'makeups' => $delta->makeups,
        ];
    }
}
