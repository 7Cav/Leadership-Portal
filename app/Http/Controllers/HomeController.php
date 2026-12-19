<?php

namespace App\Http\Controllers;

use App\Authorization\ScopeResolver;
use App\Authorization\StaffReportAccess;
use App\Commands\Capture\AutomaticAttendance;
use App\Commands\Discord\PingOnDiscord;
use App\Commands\Discord\PingOnDiscordHandler;
use App\Commands\Practices\ConfirmClockChange;
use App\Commands\Practices\PracticeSchedule;
use App\Commands\Practices\RollcallSetupGaps;
use App\Commands\Practices\SectionsWithoutSlot;
use App\Kpi\AutoExcused;
use App\Kpi\ChainNode;
use App\Kpi\ChildReport;
use App\Kpi\ChildReportStatus;
use App\Kpi\FirstWeek;
use App\Kpi\Headcount;
use App\Kpi\KpiService;
use App\Kpi\ReportChain;
use App\Kpi\TrooperAttendance;
use App\Kpi\UnitKpis;
use App\Loa\LoaCover;
use App\Loa\LoaCoverage;
use App\Loa\LoaProvenance;
use App\Loa\LoaReviewQueue;
use App\Milpac\RosterProvenance;
use App\Models\DiscordMessage;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportStatus;
use App\Repositories\AttendanceRepository;
use App\Repositories\DemoHistoryRepository;
use App\Repositories\DiscordRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\StaffReportRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitGuidonRepository;
use App\Repositories\UnitLeadRepository;
use App\Repositories\UnitRepository;
use App\Repositories\WeeklyReportRepository;
use App\Rollcall\MissingCallsigns;
use App\Rollcall\MissingGameIdentities;
use App\Rollcall\WeekEvents;
use App\Support\Time\WeekOf;
use App\Tutorial\TutorialSandbox;
use Carbon\CarbonImmutable;
use ErrorException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use TypeError;

/**
 * The authenticated landing (Story 1.4), the weekly-cycle home (Story 1.15) and the leader's
 * dashboard (Stories 5.9–5.11, mockups/v2/shell-f.html): the calendar of the running report cycle,
 * and for the viewer's scope the six KPI tiles with their trend, what needs attention, and the
 * direct subordinate units.
 *
 * Read-only. Scope comes from the ScopeResolver on every request, never from `is_admin` (AD-8;
 * view-as narrows it, AD-9). The numbers come from the shared KPI pieces (AD-21) and sent
 * snapshots; nothing is derived here, and a scope with nothing to show gets `null`/empty props so
 * the page draws an empty state rather than a number the portal does not have.
 */
class HomeController extends Controller
{
    /** Whole past weeks a sparkline spans: the trailing 4 Cav weeks of a "30d" KPI (AD-21). */
    private const SPARKLINE_WEEKS = 4;

    /** Most items one worklist group lists; the rest are counted, not drawn. */
    private const WORKLIST_LIMIT = 10;

    /** Rows on Home's numbered Needs you list (NeedsYou.vue `TOP`). */
    private const NEEDS_YOU_ROWS = 4;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly WeeklyReportRepository $reports,
        private readonly RosterProvenance $rosterSync,
        private readonly LoaProvenance $loaProvenance,
        private readonly TrooperRepository $troopers,
        private readonly SectionPracticeRepository $practices,
        private readonly AttendanceRepository $attendance,
        private readonly KpiService $kpis,
        private readonly ReportChain $chain,
        private readonly LoaCoverage $loaCoverage,
        private readonly LoaReviewQueue $loaReviewQueue,
        private readonly Headcount $headcount,
        private readonly StaffReportAccess $staffReports,
        private readonly StaffReportRepository $sentStaffReports,
        private readonly AutoExcused $autoExcused,
        private readonly UnitGuidonRepository $guidons,
        private readonly MissingGameIdentities $missingIdentities,
        private readonly WeekEvents $weekEvents,
        private readonly AutomaticAttendance $automatic,
        private readonly PracticeSchedule $schedule,
        private readonly SectionsWithoutSlot $sectionsWithoutSlot,
        private readonly ConfirmClockChange $clockChange,
        private readonly RollcallSetupGaps $setupGaps,
        private readonly FirstWeek $firstWeek,
        private readonly TutorialSandbox $sandbox,
    ) {}

    public function show(Request $request): Response
    {
        // The week whose report cycle is running: the closing week stays current until its report
        // deadline passes, so the deadline counted down is never one that already went by. A week before the portal was
        // in use is never due, so on its first days Home opens on the running week instead.
        $weekStart = $this->firstWeek->clamp(WeekOf::reporting(CarbonImmutable::now()));
        $scope = $this->scope->resolve($request->user());
        $tree = $this->units->tree();
        // The week's reports across the scope, read once: which units sent decides which take part in the week.
        $reports = $this->reports->forUnits($scope->values()->all(), $weekStart);
        $sent = $reports->filter(fn (WeeklyReport $report) => $report->status === WeeklyReportStatus::Sent)->keys()->all();
        // A line unit with nobody in it or under it, now or in the week, is left out of the whole page (#442): the
        // tiles, the unit table, the step matrix and what needs attention.
        $roots = $this->headcount->withTroopersOrReporting($this->topmost($scope, $tree), $weekStart, $sent);
        $chains = $roots->map(fn (Unit $root) => $this->chain->build($root, $weekStart));
        // Each root's per-trooper rows, read once: the tiles, the at-risk list and the live rows
        // of the unit table are all sums or filters of them.
        $attendance = $roots->map(fn (Unit $root) => $this->kpis->trooperAttendance($root, $weekStart));
        $paths = $tree->mapWithKeys(fn (Unit $unit) => [$unit->id => $unit->path]);

        $slots = $this->schedule->slotsOf($this->units->sectionsAmong($scope)->modelKeys());
        // The leader warnings (missing identities, missing slots) are for leaders at battalion level or below: a staff
        // grant reads but cannot fix them, and a regimental leader or an Admin not previewing someone below is too far up.
        $warns = $this->scope->leads($request->user()) && ! $this->scope->leadsAboveBattalion($request->user());
        // Each unit row's guidon (Story 10.15): its own, or its nearest ancestor's, read once for every row.
        $rowNodes = $chains->flatMap(fn (ChainNode $chain) => $this->subordinates($chain));
        $rowGuidons = $this->guidons->designsFor($rowNodes->map(fn (ChainNode $node) => $node->unit), inherit: true);

        return Inertia::render('Home', [
            // The guidon of the unit in scope, for the header: its own or its nearest ancestor's. None for a scope of
            // several units, or a unit with no guidon above it.
            'guidon' => $roots->count() === 1 ? $this->guidons->designsFor($roots, inherit: true)[$roots->first()->id] : null,
            'guidonUnit' => $roots->count() === 1 ? ($roots->first()->callsign ?? $roots->first()->name) : null,
            // The unit in scope in words, for the sentence on where the week stands ("Alpha Company's report is holding",
            // Story 10.15). None for a scope of several units.
            'unitName' => $roots->count() === 1 ? $roots->first()->name : null,
            // A section leader's Home: the viewer's whole scope is one section. A platoon leader of a one-section platoon
            // also gets one unit row, so the page cannot tell from the rows alone (Story 10.15 review findings).
            'ownSection' => $roots->count() === 1 && $roots->first()->type === UnitType::Section,
            'week' => [
                // Saturday 00:00 UTC (AD-11). The page draws Sat → Fri plus the due Saturday.
                'start' => $weekStart->toIso8601String(),
                'reportDue' => WeekOf::reportDue($weekStart)->toIso8601String(),
            ],
            // Demo history is held (#115): the page says its figures include demo weeks (11DEC26).
            'demoHistory' => fn () => app(DemoHistoryRepository::class)->any(),
            'kpis' => $roots->isEmpty() ? null : $this->kpiProps($attendance, $roots, $scope, $weekStart),
            'attention' => $roots->isEmpty() ? null : $this->attentionProps($attendance, $chains, $scope, $weekStart, $tree, $warns),
            'steps' => $this->stepProps($scope, $weekStart, $reports, $sent),
            // Pings to post (Epic 9, 9.1), by section id: for each section in the step matrix whose roll call is not posted
            // and whose platoon the viewer may write, its leader, the last ping to them and whether they can be reached on
            // Discord. Null unless cavbot2 is configured and the matrix shows the running week.
            'discordPostPings' => fn () => $this->discordPostPings($request->user(), $scope, $weekStart),
            'staffReport' => $this->staffReportProps($request),
            // Troopers in scope with no identity linked for the game their unit plays, by game (read-only). Leaders only
            // (a synced billet, an acting lead or Admin; a preview shows what its target would see): a staff grant reads
            // the scope but cannot link anyone.
            // Each game says whether its server is read automatically (`automatic`), so the banner leaves out what the
            // capture misses for a game marked by hand. Not above battalion level ({@see ScopeResolver::leadsAboveBattalion()}).
            'missingIdentities' => $warns ? $this->identityGroups($scope) : [],
            // Troopers in scope with wings in their AO but no aviator callsign there (18DEC26), by AO. Only for the AO's HQ,
            // who alone give callsigns (by real authority, so not in a view-as preview). Unlike the warnings above it shows at
            // every level, Admins and regimental leaders included, as on the roster: the AO check already keeps it to
            // those who can give one.
            'missingCallsigns' => $this->scope->leads($request->user()) && $this->scope->activeViewAs($request->user()) === null
                ? app(MissingCallsigns::class)->summaryFor($scope, fn (Unit $ao) => $this->scope->commandsUnit($request->user(), $ao))
                : [],
            // Sections in scope that play a game and have troopers but no practice slot (#392), so nothing is captured
            // there. Leaders only (a synced billet, an acting lead or Admin): a staff grant reads but cannot set one.
            'sectionsWithoutSlot' => $warns ? $this->sectionsWithoutSlot->among($scope) : [],
            // This week's events on the 7Cav calendar, one list per game the units in scope play (moved here from the roll
            // call, 06DEC26). Empty when no unit in scope plays a game.
            'events' => $this->weekEvents->forUnits($scope, $weekStart),
            'units' => $chains->flatMap(function (ChainNode $chain, int $i) use ($attendance, $paths, $weekStart, $slots, $rowGuidons) {
                $rows = $attendance[$i];

                return collect($this->subordinates($chain))
                    ->map(fn (ChainNode $node) => [
                        ...$this->unitRow($node, $weekStart, $rows, $paths),
                        // A section's weekly practice slot (#392), shown under its name; null for other units or none set.
                        'practiceSlot' => $slots[$node->unit->id] ?? null,
                        // The unit's guidon or its nearest ancestor's, beside its name (Story 10.15); null for none.
                        'guidon' => $rowGuidons[$node->unit->id] ?? null,
                    ]);
            })
                ->values()
                ->all(),
        ]);
    }

    /**
     * The viewer's own staff report for the week that just ended, from the Saturday it ends until its deadline, while
     * they owe one and have not sent it: a platoon, company or battalion HQ staff member signed in as themselves. Null otherwise
     * (and through the running week, which is sent once it ends), so Home shows nothing for it.
     *
     * @return array{week: string, due: string, href: string}|null
     */
    private function staffReportProps(Request $request): ?array
    {
        $now = CarbonImmutable::now();
        $weekStart = WeekOf::lastEnded($now);

        if ($now->greaterThan(WeekOf::reportDue($weekStart)) || $this->firstWeek->isBefore($weekStart)) {
            return null;
        }

        $trooper = $this->staffReports->ownTrooper($request->user());

        if ($trooper === null || $this->staffReports->owes($trooper, $weekStart) === null || $this->sentStaffReports->find($trooper->id, $weekStart) !== null) {
            return null;
        }

        return [
            'week' => $weekStart->toDateString(),
            'due' => WeekOf::reportDue($weekStart)->toIso8601String(),
            'href' => route('staff-report.show', ['trooper' => $trooper->id, 'week' => $weekStart->toDateString()]),
        ];
    }

    /**
     * The highest units of the scope: those whose parent is outside it. Scope is subtree-closed,
     * so every other unit in it sits under one of these.
     *
     * @param  Collection<int, int>  $scope
     * @param  Collection<int, Unit>  $tree
     * @return Collection<int, Unit>
     */
    /**
     * {@see MissingGameIdentities::summaryFor()} with whether each game's server is read automatically.
     *
     * @param  Collection<int, int>  $scope
     * @return list<array<string, mixed>>
     */
    private function identityGroups(Collection $scope): array
    {
        return array_map(
            fn (array $group) => [...$group, 'automatic' => $this->automatic->readsId($group['gameId'])],
            $this->missingIdentities->summaryFor($scope),
        );
    }

    private function topmost(Collection $scope, Collection $tree): Collection
    {
        $ids = $scope->flip();

        // Line units only: a group has no report chain or KPIs of its own (2026-10-24).
        return $tree
            ->filter(fn (Unit $unit) => $unit->isLine() && $ids->has($unit->id) && ($unit->parent_id === null || ! $ids->has($unit->parent_id)))
            ->sortBy('id')
            ->values()
            ->toBase();
    }

    /**
     * The six KPIs now, live for the whole scope (AD-21), and the same six for each of the
     * trailing {@see SPARKLINE_WEEKS} whole weeks, summed from the scope's sections' **sent**
     * snapshots. A past week is a point only when every section in scope sent that week: a partial
     * sum would read as a headcount dip that never happened, so it stays a gap (AD-12). On LOA and
     * at-risk move with leave, so the leave data's source and last sync go with them (4.3, AD-20).
     *
     * The live figures also carry the `headcount` (#424): everyone serving under the scope's roots, HQ staff and groups
     * included. It is a count beside the strength the rates are over, which stays the sections', and the history never
     * has one (a past week's headcount lives only in the report it was frozen into).
     *
     * @param  Collection<int, Collection<int, TrooperAttendance>>  $attendance  each root's per-trooper rows
     * @param  Collection<int, Unit>  $roots
     * @param  Collection<int, int>  $scope
     * @return array<string, mixed>
     */
    private function kpiProps(Collection $attendance, Collection $roots, Collection $scope, CarbonImmutable $weekStart): array
    {
        $current = $attendance->reduce(
            fn (UnitKpis $sum, Collection $rows) => $sum->plus($this->kpis->sum($rows)),
            UnitKpis::none(),
        );

        return [
            // Roots are disjoint subtrees, so their headcounts add.
            'current' => [...self::kpiShape($current), 'headcount' => $roots->sum(fn (Unit $root) => $this->headcount->forUnit($root))],
            'history' => $this->history($this->units->sectionsAmong($scope), $weekStart),
            'roster' => $this->rosterProps(),
            'loaSync' => $this->loaProvenance->current()->toArray(),
        ];
    }

    /**
     * Each past week's point waits on the sections that took part in that week ({@see Headcount::reportingLineUnits()}):
     * someone was placed in them during it, or they sent its report. Not on the sections that have troopers now, so a
     * section stood up since does not blank the weeks before it, and one emptied since still adds its numbers to the
     * weeks it sent. The sections, their sent reports and their placements are read once for the four weeks.
     *
     * @param  Collection<int, Unit>  $sections  every section in scope
     * @return list<array{week: string, kpis: array<string, mixed>|null}>
     */
    private function history(Collection $sections, CarbonImmutable $weekStart): array
    {
        $first = $weekStart->subWeeks(self::SPARKLINE_WEEKS);
        $last = $weekStart->subWeek();
        $sent = $this->reports
            ->sentWithin($sections->modelKeys(), $first, $last)
            ->groupBy(fn (WeeklyReport $report) => $report->week_start->toDateString());
        $takingPart = $this->headcount->reportingLineUnitsByWeek(
            $sections,
            $first,
            $last,
            $sent->map(fn (Collection $rows) => $rows->pluck('unit_id')->map(fn ($id) => (int) $id)->all())->all(),
        );

        return collect(range(self::SPARKLINE_WEEKS, 1))->map(function (int $back) use ($sent, $takingPart, $weekStart) {
            $week = $weekStart->subWeeks($back)->toDateString();
            $rows = $sent->get($week, collect());
            $expected = $takingPart[$week] ?? collect();

            return [
                'week' => $week,
                'kpis' => $expected->isNotEmpty() && $rows->count() === $expected->count() ? $this->sum($rows) : null,
            ];
        })->all();
    }

    /**
     * The sum of sent snapshots, or null when any is unreadable: a history point that cannot be
     * trusted is a gap, and one bad row must not take the whole dashboard down.
     *
     * @param  Collection<int, WeeklyReport>  $rows
     * @return array<string, mixed>|null
     */
    private function sum(Collection $rows): ?array
    {
        try {
            return self::kpiShape($rows->reduce(
                fn (UnitKpis $sum, WeeklyReport $report) => $sum->plus(UnitKpis::fromArray($report->kpis)),
                UnitKpis::none(),
            ));
        } catch (InvalidArgumentException|TypeError|ErrorException $e) {
            report($e);

            return null;
        }
    }

    /**
     * Where strength comes from and how fresh it is (AD-20): the roster sync, judged by the one
     * `RosterProvenance` rule every roster page shares. A failed, partial or overdue sync is a
     * visible state, never a silently old number.
     *
     * @return array{source: string, syncedAt: string|null, state: string}
     */
    private function rosterProps(): array
    {
        $sync = $this->rosterSync->current();

        return [
            'source' => $sync->source,
            'syncedAt' => $sync->lastSyncedAt?->toIso8601String(),
            'state' => $sync->state(),
        ];
    }

    /**
     * What a leader can act on today (Story 5.10): reports holding up the chain and at-risk
     * troopers, each with the screen to act on it. Both come from the shared pieces: the at-risk
     * definition is `TrooperAttendance::atRisk()` (AD-21) and a holding report is the roll-up's own
     * `isHolding()` (AD-13), so the list never disagrees with the tiles or the navigator.
     *
     * A leave post the LOA sync could not read (`needs_review`) is listed as its own `loa_review` kind for the
     * troopers in the same rows, so a leader sees it before the trooper is marked or the report goes up. It never
     * produces an at-risk item (AD-4): the one LOA definition already keeps such a trooper out of at-risk. It links
     * to the trooper's card on the section's rollcall for the week, where the leader marks them, and carries the
     * forum thread, where the post is fixed.
     *
     * A trooper who asked for a make-up on the roll call in a window week and has none recorded yet
     * (`TrooperAttendance::$makeupOwedWeeks`, 2026-10-30) is a `makeup_owed` item, linked to their card on the roll call
     * of the latest week they owe, until a make-up is recorded from a capture, a guest entry or by hand.
     *
     * A setup gap ({@see RollcallSetupGaps}, milestone 0.9.0) is a `setup_gap` item per code, naming every section in
     * scope it hits and linked to the first one's roll call, which says it in full. Only with `$warns`: a leader at
     * battalion level or below, as for the missing identity and practice slot warnings.
     *
     * @param  Collection<int, Collection<int, TrooperAttendance>>  $attendance  each root's per-trooper rows
     * @param  Collection<int, ChainNode>  $chains
     * @param  Collection<int, int>  $scope
     * @param  Collection<int, Unit>  $tree
     * @return array{groups: list<array<string, mixed>>, items: list<array<string, mixed>>, totals: array{holding: int, atRisk: int, loaReview: int, makeupOwed: int, clockChange: int, setupGap: int}}
     */
    private function attentionProps(Collection $attendance, Collection $chains, Collection $scope, CarbonImmutable $weekStart, Collection $tree, bool $warns = false): array
    {
        // Each unit with the name of the unit above it, so a line names it in words ("2nd Section, 1st Platoon", Story
        // 10.15): two sections share a name across platoons. Read off the tree, never a lazy load.
        $byId = $tree->keyBy('id');
        $named = fn (Unit $unit) => [...self::unitProps($unit), 'parent' => $byId->get($unit->parent_id)?->name];

        $holding = $chains
            ->flatMap(fn (ChainNode $chain) => $this->holdingBlockers($chain))
            ->sortBy(fn (array $blocker) => [$blocker['child']->status === ChildReportStatus::Draft ? 0 : 1, $blocker['child']->unit->id])
            ->values();

        $atRisk = $attendance
            ->flatMap(fn (Collection $rows) => $rows
                ->filter(fn (TrooperAttendance $row) => $row->atRisk())
                ->map(fn (TrooperAttendance $row) => ['trooperId' => $row->trooperId, 'missed' => $row->missed, 'missedWeeks' => $row->missedWeeks]))
            ->values();

        // Asked for a make-up on the roll call and none recorded yet (2026-10-30), from the same per-trooper rows.
        $owed = $attendance
            ->flatMap(fn (Collection $rows) => $rows
                ->filter(fn (TrooperAttendance $row) => $row->makeupOwedWeeks !== [])
                ->map(fn (TrooperAttendance $row) => ['trooperId' => $row->trooperId, 'weeks' => $row->makeupOwedWeeks, 'sectionId' => $row->sectionId]))
            ->values();

        $sections = $this->units->sectionsAmong($scope)->keyBy('id');
        // The one list of leave posts that need review ({@see LoaReviewQueue}), which the roster's leave sync note counts too.
        $review = $this->loaReviewQueue->forSections($sections->keys()->all(), $weekStart);
        $troopers = $this->troopers->byIds([...$atRisk->pluck('trooperId')->all(), ...array_keys($review), ...$owed->pluck('trooperId')->all()]);
        $atRisk = $atRisk
            ->filter(fn (array $row) => $troopers->has($row['trooperId']))
            ->sortBy(fn (array $row) => [-$row['missed'], mb_strtolower($troopers->get($row['trooperId'])->display_name)])
            ->values();

        $review = collect($review)
            ->filter(fn (array $found, int $trooperId) => $troopers->has($trooperId))
            ->sortBy(fn (array $found, int $trooperId) => mb_strtolower($troopers->get($trooperId)->display_name));

        $owed = $owed
            ->filter(fn (array $row) => $troopers->has($row['trooperId']))
            ->sortBy(fn (array $row) => [$row['weeks'][0], mb_strtolower($troopers->get($row['trooperId'])->display_name)])
            ->values();

        $date = $weekStart->toDateString();
        // Sections whose platoon leader has a clock change to answer (16NOV26), in the week being reported on and in the
        // running week, once each: the report waits for the answer, and the running week is when to move the slot.
        $current = WeekOf::start(CarbonImmutable::now());
        $clockChanges = collect([
            ...array_map(fn (array $row) => [...$row, 'week' => $weekStart], $this->clockChange->pendingAmong($sections->values(), $weekStart)),
            ...($current->equalTo($weekStart) ? [] : array_map(fn (array $row) => [...$row, 'week' => $current], $this->clockChange->pendingAmong($sections->values(), $current))),
        ])->unique(fn (array $row) => $row['section']->id.'|'.$row['notice']['at'])->values();

        // Setup a section's roll call needs and does not have ({@see RollcallSetupGaps}), one row per code with the
        // sections it hits, for the leaders the other setup warnings are for (`$warns`), never in the hands-on tutorial,
        // whose practice game is made up. The practice slot is left out: Home already warns about it above the page, with
        // the sections named.
        $setupGaps = collect($warns && ! $this->sandbox->entered() ? $this->setupGaps->among($sections->keys()) : [])
            ->flatMap(fn (array $gaps, int $sectionId) => array_map(fn (array $gap) => [...$gap, 'sectionId' => $sectionId], $gaps))
            ->reject(fn (array $gap) => $gap['code'] === RollcallSetupGaps::NO_PRACTICE_SLOT)
            ->groupBy('code')
            ->sortKeys();

        return [
            'groups' => $this->holdingGroups($holding, $chains, $byId, $named),
            'items' => [
                ...$clockChanges->take(self::WORKLIST_LIMIT)->map(fn (array $row) => [
                    'kind' => 'clock_change',
                    'id' => "clock-change-{$row['section']->id}",
                    'unit' => $named($row['section']),
                    'at' => $row['notice']['at'],
                    'phase' => $row['notice']['phase'],
                    'href' => route('rollcall.show', ['unit' => $row['section']->id, 'week' => $row['week']->toDateString()]),
                ])->all(),
                ...$holding->take(self::WORKLIST_LIMIT)->map(fn (array $blocker) => [
                    'kind' => 'holding',
                    'id' => "holding-{$blocker['child']->unit->id}",
                    'unit' => $named($blocker['child']->unit),
                    'status' => $blocker['child']->status->value,
                    'holds' => $named($blocker['holds']),
                    'href' => route('reports.show', ['unit' => $blocker['child']->unit->id, 'week' => $date]),
                ])->all(),
                ...$atRisk->take(self::WORKLIST_LIMIT)->map(function (array $row) use ($troopers, $sections, $named) {
                    $trooper = $troopers->get($row['trooperId']);
                    $section = $sections->get($trooper->primary_section_id);

                    return [
                        'kind' => 'at_risk',
                        'id' => "at-risk-{$trooper->id}",
                        'trooper' => [
                            'id' => $trooper->id,
                            'displayName' => $trooper->display_name,
                            'rankShort' => $trooper->rank_short,
                            'username' => $trooper->username,
                        ],
                        'section' => $section ? $named($section) : null,
                        'missed' => $row['missed'],
                        // The weeks behind `missed`, oldest first, for the makeup PM's title.
                        'missedWeeks' => $row['missedWeeks'],
                        'windowWeeks' => KpiService::WINDOW_WEEKS,
                        'href' => route('roster.index', array_filter(['unit' => $trooper->primary_section_id, 'trooper' => $trooper->id])),
                    ];
                })->all(),
                ...$review->take(self::WORKLIST_LIMIT)->map(function (array $found, int $trooperId) use ($troopers, $sections, $named) {
                    $trooper = $troopers->get($trooperId);
                    // The section whose rollcall lists them in the week they were found on, which is in the scope.
                    $section = $sections->get($found['section']);
                    $cover = $found['cover'];

                    return [
                        'kind' => 'loa_review',
                        'id' => "loa-review-{$trooper->id}",
                        'trooper' => [
                            'id' => $trooper->id,
                            'displayName' => $trooper->display_name,
                            'rankShort' => $trooper->rank_short,
                            'username' => $trooper->username,
                        ],
                        'section' => $section ? $named($section) : null,
                        'typeLabel' => $cover->type?->label(),
                        'reviewReason' => $cover->reviewReason,
                        // The forum the post is in and the one it belongs in, when they differ (11DEC26), else null.
                        'wrongForum' => $cover->toArray()['wrongForum'],
                        'sourceThread' => $cover->sourceThread,
                        'href' => $section
                            ? route('rollcall.show', ['unit' => $section->id, 'week' => $found['week'], 'focus' => $trooper->id])
                            : route('roster.index', ['trooper' => $trooper->id]),
                    ];
                })->values()->all(),
                ...$owed->take(self::WORKLIST_LIMIT)->map(function (array $row) use ($troopers, $sections, $named) {
                    $trooper = $troopers->get($row['trooperId']);
                    $section = $row['sectionId'] === null ? null : $sections->get($row['sectionId']);

                    return [
                        'kind' => 'makeup_owed',
                        'id' => "makeup-owed-{$trooper->id}",
                        'trooper' => [
                            'id' => $trooper->id,
                            'displayName' => $trooper->display_name,
                            'rankShort' => $trooper->rank_short,
                            'username' => $trooper->username,
                        ],
                        'section' => $section ? $named($section) : null,
                        // The weeks still owed, oldest first; the row opens the roll call of the latest one.
                        'weeks' => $row['weeks'],
                        'href' => $section
                            ? route('rollcall.show', ['unit' => $section->id, 'week' => end($row['weeks']), 'focus' => $trooper->id])
                            : route('roster.index', ['trooper' => $trooper->id]),
                    ];
                })->all(),
                ...$setupGaps->take(self::WORKLIST_LIMIT)->map(fn (Collection $rows, string $code) => [
                    'kind' => 'setup_gap',
                    'id' => "setup-gap-{$code}",
                    'code' => $code,
                    'short' => $rows->first()['short'],
                    'sections' => $rows->map(fn (array $row) => $named($sections->get($row['sectionId'])))->values()->all(),
                    // The roll call of the first section it hits, which says it in full.
                    'href' => route('rollcall.show', ['unit' => $rows->first()['sectionId']]),
                ])->values()->all(),
            ],
            'totals' => ['holding' => $holding->count(), 'atRisk' => $atRisk->count(), 'loaReview' => $review->count(), 'makeupOwed' => $owed->count(), 'clockChange' => $clockChanges->count(), 'setupGap' => $setupGaps->count()],
        ];
    }

    /**
     * The holding reports summed per unit one level down, for a regiment or battalion Home (11DEC26): at that height a
     * list of single section reports ("2nd Section report is a draft") is long and says little, so Needs you names each
     * battalion (or company) with how many of its reports are still out. Empty for a lower scope, a scope of several
     * units, or when the single rows fit on the list anyway.
     *
     * @param  Collection<int, array{child: ChildReport, holds: Unit}>  $holding
     * @param  Collection<int, ChainNode>  $chains
     * @param  Collection<int, Unit>  $byId
     * @return list<array{unit: array<string, mixed>, holding: int, drafts: int, href: string}>
     */
    private function holdingGroups(Collection $holding, Collection $chains, Collection $byId, callable $named): array
    {
        $root = $chains->count() === 1 ? $chains->first()->unit : null;

        if ($root === null || ! in_array($root->type, [UnitType::Regiment, UnitType::Battalion], true) || $holding->count() <= self::NEEDS_YOU_ROWS) {
            return [];
        }

        $under = function (Unit $unit) use ($byId, $root): ?Unit {
            for ($at = $unit; $at !== null; $at = $byId->get($at->parent_id)) {
                if ($at->parent_id === $root->id) {
                    return $at;
                }
            }

            return null;
        };

        return $holding
            ->groupBy(fn (array $blocker) => $under($blocker['child']->unit)?->id ?? $root->id)
            ->map(function (Collection $blockers, int $id) use ($byId, $named, $root) {
                $unit = $byId->get($id) ?? $root;

                return [
                    'unit' => $named($unit),
                    'holding' => $blockers->count(),
                    'drafts' => $blockers->filter(fn (array $blocker) => $blocker['child']->status === ChildReportStatus::Draft)->count(),
                    'href' => route('reports.index', ['unit' => $unit->id]),
                ];
            })
            ->sortBy(fn (array $group) => [-$group['holding'], $group['unit']['designation']])
            ->values()
            ->all();
    }

    /**
     * The reports actually holding the chain up: each unsent child of a holding unit, except one
     * that is itself held up by its own children, since the blame sits deeper (AD-13).
     *
     * @return list<array{child: ChildReport, holds: Unit}>
     */
    private function holdingBlockers(ChainNode $node): array
    {
        $blockers = [];

        if ($node->isHolding()) {
            $nodes = collect($node->children)->keyBy(fn (ChainNode $child) => $child->unit->id);

            foreach ($node->rollup->missingChildren() as $child) {
                if (! $nodes->get($child->unit->id)?->isHolding()) {
                    $blockers[] = ['child' => $child, 'holds' => $node->unit];
                }
            }
        }

        foreach ($node->children as $child) {
            array_push($blockers, ...$this->holdingBlockers($child));
        }

        return $blockers;
    }

    /**
     * The week's five steps for every section in scope (the step matrix): rollcall posted, signed,
     * practice held, attendance marked and report sent, each with the screen and step that does it. Counts
     * are over the troopers on the section's rollcall for the week (assigned to it now, or for a week that has
     * ended, the ones it ended with, {@see TrooperRepository::onRollcalls()}), and a trooper on leave for the week
     * counts as marked, since there is nothing to mark for them; a step nobody has started is simply not done, never an
     * invented deadline miss.
     *
     * `signed` is the troopers who signed, of `due`: everyone on the rollcall less those on leave (`onLoa`) and those
     * excused automatically (`excused`), who have nothing to sign. That is how RC leaves them out on the reports, so a
     * section with two on leave and nobody signed reads "0 of 3 signed, 2 on LOA", never "2 of 5".
     *
     * The sections are those that take part in the week ({@see Headcount::reportingLineUnits()}): placed in during it
     * (for the running week, placed in now too) or sent its report, the same ones Needs attention and the unit table
     * hold up or count.
     *
     * @param  Collection<int, int>  $scope
     * @param  Collection<int, WeeklyReport>  $reports  the week's reports in scope, keyed by unit id
     * @param  list<int>  $sent  the units in scope that sent the week's report
     * @return list<array<string, mixed>>
     */
    private function stepProps(Collection $scope, CarbonImmutable $weekStart, Collection $reports, array $sent): array
    {
        $sections = $this->headcount->reportingLineUnits($this->units->sectionsAmong($scope), $weekStart, $sent);
        $ids = $sections->modelKeys();
        $practices = $this->practices->forSections($ids, $weekStart);
        // Each rollcall's own troopers: for a week that has ended, the ones it ended with (the 2026-10-29 audit).
        $rollcalls = $this->troopers->onRollcalls($ids, $weekStart);
        // A trooper whose leave covers the week has no mark to make (3.4): the one LOA definition says who (AD-21).
        // An automatic Excused (a first week after a transfer or joining) has nothing to chase either.
        $onLeave = array_keys(array_filter(
            $this->loaCoverage->forTroopers(array_keys($rollcalls->sections), $weekStart),
            fn (LoaCover $cover) => $cover->isCovered(),
        ));
        $autoExcused = array_diff(array_keys($this->autoExcused->forTroopers(array_keys($rollcalls->sections), $weekStart)), $onLeave);
        $progress = $this->attendance->weekProgress($ids, $weekStart, [...$onLeave, ...$autoExcused], $rollcalls->asPlaced ? $rollcalls->sections : null);
        // Per section, those excused automatically and not on leave: the rest of the week's `onLoa` is leave (3.4).
        $excusedIn = collect($autoExcused)->countBy(fn (int $trooperId) => $rollcalls->sections[$trooperId] ?? null);
        $date = $weekStart->toDateString();

        return $sections->map(function (Unit $section) use ($practices, $progress, $reports, $date, $excusedIn) {
            $week = $progress->get($section->id);
            $report = $reports->get($section->id);
            // `onLoa` counts everyone with nothing to sign or mark; `unsigned` those left who have not signed.
            $away = $week?->onLoa ?? 0;
            $excused = min($away, (int) $excusedIn->get($section->id, 0));
            $due = max(0, ($week?->strength ?? 0) - $away);

            return [
                ...self::unitProps($section),
                'platoon' => $section->parent ? ($section->parent->callsign ?? $section->parent->name) : null,
                'strength' => $week?->strength ?? 0,
                'postedAt' => $practices->get($section->id)?->rollcall_posted_at?->toIso8601String(),
                'signed' => max(0, $due - ($week?->unsigned ?? 0)),
                'due' => $due,
                'onLoa' => $away - $excused,
                'excused' => $excused,
                'held' => $week?->held ?? false,
                'marked' => $week?->marked ?? 0,
                'report' => match ($report?->status) {
                    WeeklyReportStatus::Sent => 'sent',
                    WeeklyReportStatus::Draft => 'draft',
                    null => 'not_started',
                },
                'sentAt' => $report?->sent_at?->toIso8601String(),
                // Each step opens the screen and the rollcall step where it gets done.
                'links' => [
                    'posted' => self::rollcallStep($section, $date, 3),
                    'signed' => self::rollcallStep($section, $date, 1),
                    'held' => self::rollcallStep($section, $date, 2),
                    'marked' => self::rollcallStep($section, $date, 2),
                    'report' => route('reports.show', ['unit' => $section->id, 'week' => $date]),
                ],
            ];
        })->values()->all();
    }

    /**
     * The units the table compares: each direct subordinate of a root of the scope, or the root
     * itself when it has none (a section leader's own section), so a leaf-only viewer sees their
     * section rather than a broken table.
     *
     * @return list<ChainNode>
     */
    private function subordinates(ChainNode $root): array
    {
        return $root->children === [] ? [$root] : $root->children;
    }

    /**
     * One table row. A sent report is its frozen snapshot, a leaf is live attendance, and an unsent
     * non-leaf is live for its whole subtree, never the partial sum of the children that happen to
     * have sent: the roll-up semantics (status, holding) stay the chain's own, so the table and the
     * navigator never disagree (AD-13). A sent report whose snapshot cannot be read has `kpis`
     * null: the row says so, and the rest of the table still renders. The live subtree is summed
     * from the root's per-trooper rows, as the roster totals a unit, rather than read again: each row in the section
     * it counts in, which for a week that has ended is the one the trooper ended it in (the 2026-10-29 audit), so the
     * row agrees with the sections' own rollcalls and KPIs after a move or a departure.
     *
     * @param  Collection<int, TrooperAttendance>  $rows  the root's per-trooper rows
     * @param  Collection<int, string>  $paths  unit id to materialized path
     * @return array<string, mixed>
     */
    private function unitRow(ChainNode $node, CarbonImmutable $weekStart, Collection $rows, Collection $paths): array
    {
        $unit = $node->unit;
        $kpis = $node->live && $node->children !== []
            ? $this->kpis->sum($rows->filter(
                fn (TrooperAttendance $row) => $row->sectionId !== null && str_starts_with($paths->get($row->sectionId, ''), $unit->path),
            ))
            : $node->kpis;
        $date = $weekStart->toDateString();

        return [
            ...self::unitProps($unit),
            'type' => $unit->type->value,
            'status' => $node->status->value,
            'holding' => $node->isHolding(),
            'live' => $node->live,
            'kpis' => $kpis === null ? null : self::kpiShape($kpis),
            'coverage' => $node->rollup === null ? null : [
                'sent' => count($node->rollup->children) - count($node->rollup->missingChildren()),
                'of' => count($node->rollup->children),
            ],
            'href' => route('reports.show', ['unit' => $unit->id, 'week' => $date]),
        ];
    }

    /** A section's rollcall for the week, opened on a step: 1 signatures, 2 section practice, 3 review and post. */
    private static function rollcallStep(Unit $section, string $date, int $step): string
    {
        return route('rollcall.show', ['unit' => $section->id, 'week' => $date, 'step' => $step]);
    }

    /** @return array{id: int, designation: string, name: string} */
    private static function unitProps(Unit $unit): array
    {
        return ['id' => $unit->id, 'designation' => $unit->callsign ?? $unit->name, 'name' => $unit->name];
    }

    /** @return array<string, mixed> */
    private static function kpiShape(UnitKpis $kpis): array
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

    /**
     * Home's pings to post (Epic 9, 9.1), by section id: `{leader, last, unlinked}` for each section in scope whose roll
     * call for the running week is not posted, has a leader, and sits under a unit the viewer may write. Null when the page
     * offers none.
     *
     * @param  Collection<int, int>  $scope
     * @return array<int, array{leader: string, last: array<string, mixed>|null, unlinked: bool}>|null
     */
    private function discordPostPings(User $user, Collection $scope, CarbonImmutable $weekStart): ?array
    {
        if (! app(PingOnDiscordHandler::class)->available() || ! $weekStart->equalTo(WeekOf::start(CarbonImmutable::now()))) {
            return null;
        }

        $write = $this->scope->writeScope($user);
        $sections = $this->units->sectionsAmong($scope)
            ->filter(fn (Unit $section) => $section->parent_id !== null && $write->contains($section->parent_id))
            ->keyBy('id');
        $posted = $this->practices->forSections($sections->keys()->all(), $weekStart)
            ->filter(fn ($practice) => $practice->rollcall_posted_at !== null)
            ->keys()
            ->all();
        $sections = $sections->except($posted);
        $leads = app(UnitLeadRepository::class)->leadsOf($sections->keys()->all());
        $discord = app(DiscordRepository::class);
        $latest = $discord->latestFor(PingOnDiscord::POST, $sections->map(fn (Unit $section) => PingOnDiscord::subject($section->id, $weekStart))->values()->all());
        $unlinked = $discord->unlinked($leads->map(fn ($lead) => $lead->trooper->forum_user_id)->filter()->map(fn ($id) => (int) $id)->values()->all());

        $pings = [];

        foreach ($sections as $section) {
            $leader = $leads->get($section->id)?->trooper;

            if ($leader === null) {
                continue;
            }

            $last = $latest->get(PingOnDiscord::subject($section->id, $weekStart));
            $pings[$section->id] = [
                'leader' => $leader->display_name,
                'last' => $last instanceof DiscordMessage ? DiscordPingController::last($last) : null,
                'unlinked' => $leader->forum_user_id !== null && isset($unlinked[(int) $leader->forum_user_id]),
            ];
        }

        return $pings;
    }
}
