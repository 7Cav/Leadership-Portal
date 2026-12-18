<?php

namespace App\Http\Controllers;

use App\Authorization\PageAccess;
use App\Authorization\ScopeResolver;
use App\Authorization\StaffReportAccess;
use App\Bookmarks\BookmarkablePages;
use App\Commands\Capture\AutomaticAttendance;
use App\Commands\Practices\PracticeSchedule;
use App\Commands\Practices\PresenceMinimum;
use App\Commands\Practices\SectionsWithoutSlot;
use App\Commands\Units\AccountabilityRules;
use App\Commands\Units\SaveUnitGuidonHandler;
use App\Kpi\AutoExcused;
use App\Kpi\FirstWeek;
use App\Kpi\Headcount;
use App\Kpi\KpiService;
use App\Kpi\PracticeGuest;
use App\Kpi\PracticeGuests;
use App\Kpi\Ratio;
use App\Kpi\StrengthTrends;
use App\Kpi\TrooperAttendance;
use App\Kpi\UnitKpis;
use App\Loa\LoaCover;
use App\Loa\LoaCoverage;
use App\Loa\LoaCoverageState;
use App\Loa\LoaProvenance;
use App\Milpac\BilletTags;
use App\Milpac\HqFromAbove;
use App\Milpac\HqSlot;
use App\Milpac\RosterProvenance;
use App\Milpac\StaffReportWeeks;
use App\Models\CommandRole;
use App\Models\PlacementSource;
use App\Models\SyncRun;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitGuidon;
use App\Models\UnitKind;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Repositories\CountingMark;
use App\Repositories\LeadStandin;
use App\Repositories\SyncRunRepository;
use App\Repositories\TrooperPlacementRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitActingLeadRepository;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitGuidonRepository;
use App\Repositories\UnitLead;
use App\Repositories\UnitLeadRepository;
use App\Repositories\UnitPatchRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\MissingCallsigns;
use App\Rollcall\MissingGameIdentities;
use App\Rollcall\SectionAirframes;
use App\Support\Time\WeekLabel;
use App\Support\Time\WeekOf;
use App\Tutorial\TutorialSandbox;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The roster (Stories 2.8, 4.6, 4.7, 4.9): one page showing the selected unit's whole subtree as
 * an order of battle or a 20-week attendance matrix, plus the trooper detail its Sheet loads.
 *
 * Every read is gated by the single ScopeResolver (AD-8) — a unit or trooper outside the
 * effective scope is a 403, never a quietly empty page. KPIs and the at-risk flag come from the
 * shared `KpiService` (AD-21); this controller only groups its per-trooper rows by unit, never
 * re-derives one. Reads are batched over the whole subtree, so a battalion costs the same
 * handful of queries as a section.
 */
class RosterController extends Controller
{
    /** Cav weeks the attendance matrix spans, ending with the current one (4.7). */
    public const HISTORY_WEEKS = 20;

    /** @var array<string, list<string>> {@see weeks()}, by the week asked for. */
    private array $weeksOf = [];

    /** @var array<int, string> {@see dayOf()}, by timestamp. */
    private array $days = [];

    public function __construct(
        private readonly PracticeSchedule $schedule,
        private readonly SectionsWithoutSlot $sectionsWithoutSlot,
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly AttendanceRepository $attendance,
        private readonly UnitCommandMappingRepository $commands,
        private readonly SyncRunRepository $syncRuns,
        private readonly RosterProvenance $rosterSync,
        private readonly KpiService $kpis,
        private readonly LoaProvenance $loaProvenance,
        private readonly PracticeGuests $practiceGuests,
        private readonly PresenceMinimum $presenceMinimum,
        private readonly AccountabilityRules $accountability,
        private readonly UnitLeadRepository $leads,
        private readonly UnitActingLeadRepository $actingLeads,
        private readonly Headcount $headcount,
        private readonly BilletTags $billetTags,
        private readonly UnitGuidonRepository $guidons,
        private readonly UnitPatchRepository $patches,
        private readonly TutorialSandbox $sandbox,
        private readonly StrengthTrends $strengthTrends,
        private readonly AutoExcused $autoExcused,
        private readonly MissingGameIdentities $missingIdentities,
        private readonly AutomaticAttendance $automatic,
        private readonly TrooperPlacementRepository $placements,
        private readonly LoaCoverage $loaCoverage,
        private readonly StaffReportWeeks $staffReportWeeks,
        private readonly StaffReportAccess $staffReports,
        private readonly PageAccess $pages,
        private readonly HqFromAbove $hqFromAbove,
        private readonly FirstWeek $firstWeek,
    ) {}

    /**
     * Every saved guidon by unit id, read once per request. Each action resets it first: the route keeps this
     * controller between requests, so a stale copy would otherwise outlive the request that read it.
     *
     * @var Collection<int, UnitGuidon>|null
     */
    private ?Collection $guidonsByUnit = null;

    /** Most unplaced troopers sent per visit, as on Org structure: a fresh install can put the whole roster there. */
    private const UNPLACED_LIMIT = 100;

    public function index(Request $request, ?int $unit = null): Response
    {
        $this->guidonsByUnit = null;
        $user = $request->user();
        $scope = $this->scope->resolve($user);
        $tree = $this->units->tree();
        // The order of battle, the unit picker and the default unit leave out a line unit with nobody in it or under it
        // (#442). One opened by id still renders, as the unit asked for.
        $shown = $this->headcount->withoutEmptyLineUnits($tree);

        // One answer for "no such unit" and "outside your scope" (AD-8), so unit ids cannot be probed.
        if ($unit !== null) {
            $this->pages->roster($user, $unit, $scope)->orAbort();
        }
        $selected = $unit === null ? $this->defaultUnit($user, $shown, $scope) : $tree->firstWhere('id', $unit);
        // `/roster` names no unit: the bookmark button keeps the one shown.
        $request->attributes->set(BookmarkablePages::PAGE_UNIT, $selected?->id);

        $week = WeekOf::start(CarbonImmutable::now());
        // The unit sync is a write, and a view-as preview changes nothing (1.13), so a preview never offers it.
        $syncsUnit = $selected !== null && $this->scope->activeViewAs($user) === null && $this->scope->commandsUnit($user, $selected);
        // The guidon generator (#446) is a write too: a company or above that the viewer commands, never in a preview.
        $editsGuidon = $syncsUnit && in_array($selected->type, SaveUnitGuidonHandler::TYPES, true);

        // The Admin tab (`?view=admin`): the unit's accountability options and its guidon. Sent only to a viewer who may
        // change one of them; everyone else gets neither the tab nor its data, whatever the URL asks for.
        $accountability = $selected ? $this->accountability->props($user, $selected) : null;
        $editsAccountability = $accountability !== null && $accountability['canEdit'];

        $roster = $selected ? $this->roster($user, $selected, $week, $shown) : ['units' => [], 'troopers' => []];
        $missingSlots = $selected !== null && $this->scope->leads($user)
            ? $this->sectionsWithoutSlot->among(array_column($roster['units'], 'id'))
            : [];

        return Inertia::render('Roster', [
            'unit' => $selected ? $this->unitSummary($selected) : null,
            'trail' => $selected ? $this->trail($selected, $tree, $scope) : [],
            'scopeOptions' => $this->scopeOptions($shown, $scope),
            'weeks' => $this->weeks($week),
            'currentWeek' => $week->toDateString(),
            ...$this->withSlotWarnings($roster, $missingSlots),
            // The viewed unit's sections that play a game and have troopers but no practice slot (#392), for the banner;
            // each such section row also carries `practiceSlotMissing`. Leaders only, like Home.
            'sectionsWithoutSlot' => $missingSlots,
            // The viewed unit's troopers with wings in their AO but no aviator callsign there (18DEC26), by AO, for the
            // notice. Only for the AO's HQ, who alone give callsigns, and never in a view-as preview.
            'missingCallsigns' => $selected !== null && $this->scope->activeViewAs($user) === null && $this->scope->leads($user)
                ? app(MissingCallsigns::class)->summaryFor(array_column($roster['units'], 'id'), fn (Unit $ao) => $this->scope->commandsUnit($user, $ao))
                : [],
            'guests' => $selected ? $this->guestProps($selected, $week, $tree) : null,
            // A battalion's practice presence minimum (#558), editable by its HQ staff and Admins.
            'presenceMinimum' => $selected ? $this->presenceMinimum->props($user, $selected) : null,
            // What counts for the unit's HQ staff report, or for a section's makeups: the Admin tab, for those who may change it.
            'accountability' => $editsAccountability ? $accountability : null,
            // The unit's patch (#757) for the Admin tab, to whoever may change it: what it shows now and where from.
            'patch' => $syncsUnit ? $this->patchProps($selected) : null,
            // A platoon's, or a higher unit's, approved airframes or vehicles (17DEC26) for the Admin tab, to whoever
            // commands it. Null for a section, which uses the list above it, and for anyone else.
            'airframes' => $selected !== null && ! $this->sandbox->entered() ? app(SectionAirframes::class)->rosterProps($selected, $syncsUnit) : null,
            // On a company's or platoon's Admin tab, the platoons and sections under it the viewer may change, the same way,
            // less the empty ones the order of battle leaves out (#442).
            'accountabilityUnits' => $editsAccountability ? $this->shownOnly($this->accountability->children($user, $selected), $shown) : ['platoons' => [], 'sections' => []],
            // The Strength tab: headcount and in roll call per Cav week. Read only when the tab is open (`?view=strength`);
            // the page asks for it with a partial reload when the tab is picked, so the other views never pay for it.
            'strengthTrends' => fn () => $this->strengthProps($request, $selected),
            // Source and freshness of the cached roster (AD-20): the one rule every roster page shares, plus the unit
            // leader's own last sync of this echelon, kept apart from the roster-wide stamp.
            'sync' => [
                ...$this->rosterSync->current()->toArray(),
                'unit' => $syncsUnit ? $this->unitSyncStatus($selected) : null,
            ],
            // The matrix's LOA weeks and the Sheet's "On LOA" and at-risk move with leave: where it comes from and
            // when it last synced (4.3, AD-20).
            'loaSync' => $this->loaProvenance->current()->toArray(),
            // The Unplaced view (Story 10.7): troopers the sync could not place, and every unit one can go in. Admin only,
            // like the list on Org structure (2.6): a leader gets null and no view, never merely a hidden one (AD-8).
            'unplaced' => $this->scope->actsAsAdmin($user) ? fn () => $this->unplacedProps($tree) : null,
            'can' => [
                // Follows view-as: a preview of a non-Admin never offers an Admin action (1.13).
                'sync' => $this->scope->actsAsAdmin($user),
                // A leader refreshing their own echelon (the whole roster stays Admin-only).
                'syncUnit' => $syncsUnit,
                // Make and save this unit's guidon (#446).
                'editGuidon' => $editsGuidon,
                // Upload or remove this unit's patch (#757): whoever commands it, any unit, never in a preview or the tutorial.
                'editPatch' => $syncsUnit && ! $this->sandbox->entered(),
                // The Admin tab: shown when the viewer may change something on it.
                'admin' => $editsAccountability || $editsGuidon || $syncsUnit,
            ],
            'links' => [
                // The link out to 7cav.us is not here: each trooper the Sheet loads carries its own `milpacUrl`.
                // The in-app milpac page (Story 6.3); the Sheet appends the trooper's id.
                'trooper' => '/troopers/',
                // The rollcall screen (3.7); the Sheet appends the trooper's section id.
                'rollcall' => '/rollcall/',
            ],
        ]);
    }

    /**
     * The Strength tab's numbers for the selected unit and range, or null while another tab is open.
     *
     * @return array<string, mixed>|null
     */
    /**
     * A unit's name as the placement options shorten it: "1st Battalion" is "1st Bn", "Alpha Company" is "A Co",
     * "1st Squadron" is "1st Sqn", "Bravo Troop" is "B Trp", "Headquarters Company" is "HQ Company". Any other name stays as it is.
     */
    private static function shortUnitName(string $name): string
    {
        $short = preg_replace(
            ['/^Headquarters (Company|Troop)$/i', '/^(\S+) Battalion$/i', '/^(\S+) Squadron$/i', '/^(\pL)\pL* Company$/iu', '/^(\pL)\pL* Troop$/iu'],
            ['HQ $1', '$1 Bn', '$1 Sqn', '$1 Co', '$1 Trp'],
            $name,
        );

        return is_string($short) ? $short : $name;
    }

    /**
     * The Unplaced view: the first {@see self::UNPLACED_LIMIT} unplaced troopers, their true count, and every active unit
     * as a placement option in chain-of-command order. Since 2026-10-24 any unit takes a trooper, not only a section.
     * Each option names the units above it (the regiment left out), since "1st Squad" repeats across platoons, in short
     * form ("1st Bn, A Co, 1st Platoon") so the option fits the placement flyout.
     *
     * @param  Collection<int, Unit>  $tree
     * @return array{rows: list<array<string, mixed>>, total: int, units: list<array{id: int, label: string}>}
     */
    private function unplacedProps(Collection $tree): array
    {
        $names = $tree->mapWithKeys(fn (Unit $u) => [$u->id => $u->name]);

        return [
            'rows' => $this->troopers->unplaced(self::UNPLACED_LIMIT)->values()->all(),
            'total' => $this->troopers->unplacedCount(),
            'units' => $tree->sortBy('path', SORT_NATURAL)->map(function (Unit $u) use ($names) {
                $above = collect(explode('/', $u->path))->filter()->slice(1, -1)
                    ->map(fn (string $id) => $names->get((int) $id))->filter()->map(self::shortUnitName(...))->values();
                $own = $u->callsign ? "{$u->callsign} · {$u->name}" : $u->name;

                return ['id' => $u->id, 'label' => $above->isEmpty() ? $own : "{$own} ({$above->join(', ')})"];
            })->values()->all(),
        ];
    }

    private function strengthProps(Request $request, ?Unit $selected): ?array
    {
        if ($selected === null || $request->query('view') !== 'strength') {
            return null;
        }

        $weeks = StrengthTrends::weeksFor($request->query('range'));

        return [
            'range' => $weeks === null ? 'all' : (string) $weeks,
            ...$this->strengthTrends->forUnit($selected, $weeks),
        ];
    }

    /**
     * The unit to open when none is named: the one the user's roster billet commands, when it is
     * still in scope (a view-as preview may have narrowed it away), else the unit they are acting
     * lead of (the first in tree order when they act for several, the order the org page lists
     * them in), else the top of their scope. In a person preview the billet and acting leads are
     * the previewed person's, so the preview opens where they would (#426); a unit preview opens
     * at its unit.
     * A regiment-wide scope opens at the regiment, as the scope switcher names it: a subtree that big opens with its
     * sections folded, so the battalions read first.
     *
     * @param  Collection<int, Unit>  $tree
     * @param  Collection<int, int>  $scope
     */
    private function defaultUnit(User $user, Collection $tree, Collection $scope): ?Unit
    {
        $account = $this->scope->landingAccount($user);
        $commanded = $account === null ? null : $this->commands->commandedUnitFor($account);

        if ($commanded !== null && $scope->contains($commanded->id)) {
            return $commanded;
        }

        $actingFor = ($account === null ? collect() : $this->actingLeads->unitsLedBy($account))->pluck('id')->flip();
        $acting = $tree->first(fn (Unit $u) => $actingFor->has($u->id) && $scope->contains($u->id));

        if ($acting !== null) {
            return $acting;
        }

        return $tree->filter(fn (Unit $u) => $scope->contains($u->id))
            ->sortBy(fn (Unit $u) => [substr_count($u->path, '/'), $u->id])
            ->first();
    }

    /**
     * Marks each unit row in `$roster` with `practiceSlotMissing` (#392): true for a section in `$missing`.
     *
     * @param  array{units: list<array<string, mixed>>, troopers: list<array<string, mixed>>}  $roster
     * @param  list<array{id: int, designation: string}>  $missing
     * @return array{units: list<array<string, mixed>>, troopers: list<array<string, mixed>>}
     */
    private function withSlotWarnings(array $roster, array $missing): array
    {
        $ids = array_flip(array_column($missing, 'id'));
        $roster['units'] = array_map(fn (array $row) => [...$row, 'practiceSlotMissing' => isset($ids[$row['id']])], $roster['units']);

        return $roster;
    }

    /**
     * @param  Collection<int, Unit>  $shown  the tree without its empty line units (#442)
     * @return array{units: list<array<string, mixed>>, troopers: list<array<string, mixed>>}
     */
    private function roster(User $user, Unit $unit, CarbonImmutable $week, Collection $shown): array
    {
        $shownIds = $shown->pluck('id')->flip();
        $subtree = $this->depthFirst(
            $this->units->subtree($unit)->filter(fn (Unit $u) => $u->id === $unit->id || $shownIds->has($u->id)),
            $unit,
        );
        // Serving troopers, and those who left inside the history window (#1026): an older departure has nothing to show.
        $placed = $this->troopers->placedWithin($unit, $week->subWeeks(self::HISTORY_WEEKS - 1));
        $attendance = $this->kpis->trooperAttendance($unit, $week);
        $marks = $this->historyMarks($unit, $week);
        $excused = $this->excusedWeeks($placed->modelKeys(), $week);
        $inSection = $this->inSectionWeeks($placed->modelKeys(), $week);
        $loaCovers = $this->loaCovers($placed->modelKeys(), $week);
        $loaWeeks = $this->coveredWeeks($loaCovers);
        $staff = $this->staffWeeks($user, $placed->keyBy('id'), $inSection, $marks, $week);
        // The unit headers name the unit's lead, acting leads and portfolio officers included (2026-10-25); each
        // trooper's tag is the command billet they hold in their unit, or their acting lead (#443).
        $tags = $this->billetTags->of($placed);
        $unitLeads = $this->leads->leadsOf($subtree->pluck('id')->all());
        // An empty HQ is run by the HQ above (17DEC26): its team fills the slots in chain-of-command order.
        $fromAbove = $this->hqFromAbove->of($subtree);
        // A unit with its lead billet empty and someone else of its command team serving is led by the next of them
        // (18DEC26): the XO is its Acting CO, for the places that name one leader.
        $leaderless = $subtree->reject(fn (Unit $u) => $unitLeads->has($u->id) || $fromAbove->has($u->id));
        $leaderlessTeams = $this->commands->teamsOf($leaderless->pluck('id')->values()->all());
        $standins = $leaderless->mapWithKeys(fn (Unit $u) => [$u->id => LeadStandin::pick($u->type, $leaderlessTeams->get($u->id, collect()))])->filter();

        $paths = $subtree->mapWithKeys(fn (Unit $u) => [$u->id => $u->path]);
        $sectionOf = $placed->mapWithKeys(fn (Trooper $t) => [$t->id => $t->primary_section_id]);
        // Strength on the roster is the headcount (2026-10-24), the one definition in {@see Headcount}. RC and SP stay the
        // measured sections' (AD-21).
        $headcounts = $this->headcount->perUnit(
            $subtree,
            $placed->filter(fn (Trooper $t) => $t->status->isServing())->countBy('primary_section_id'),
        );

        // The small flag on each company and platoon header: its own guidon or the nearest one above, read in one go.
        $headerGuidons = $this->guidons->designsFor($subtree, inherit: true);

        // Each section's weekly practice slot (#392), under its name on the section row.
        $slots = $this->schedule->slotsOf($subtree->filter(fn (Unit $u) => $u->type === UnitType::Section)->pluck('id')->all());

        // Each section's attendance rows once, so each unit gathers its sections' rows rather than filtering every
        // trooper's row again (13DEC26: a regiment is hundreds of units times a thousand troopers).
        $rowsBySection = [];
        foreach ($attendance as $row) {
            $section = $sectionOf->get($row->trooperId);
            if ($section !== null) {
                $rowsBySection[$section][] = $row;
            }
        }

        $units = $subtree->map(function (Unit $u) use ($rowsBySection, $paths, $unitLeads, $fromAbove, $standins, $headcounts, $headerGuidons, $slots) {
            // The unit's troopers are those whose section sits anywhere under it.
            $within = [];
            foreach ($rowsBySection as $section => $rows) {
                if (str_starts_with($paths->get($section, ''), $u->path)) {
                    array_push($within, ...$rows);
                }
            }
            $within = collect($within);

            return [
                ...$this->unitSummary($u),
                'parentId' => $u->parent_id,
                // A unit filled from above names only its acting lead here, the top slot (17DEC26).
                'leader' => ($lead = $unitLeads->get($u->id))
                    ? [...$this->person($lead->trooper), 'source' => $lead->source]
                    : (($top = $fromAbove->get($u->id)[0] ?? null) !== null
                        ? [...$this->person($top->trooper), 'source' => 'above', 'role' => $top->tag(), 'via' => $top->via()]
                        : (($standin = $standins->get($u->id)) === null ? null : [...$this->person($standin->trooper), 'source' => 'standin', 'role' => 'Acting '.CommandRole::leadOf($u->type)?->value])),
                'kpis' => [...$this->kpiProps($this->kpis->sum($within)), 'strength' => $headcounts->get($u->id, 0)],
                'headerGuidon' => $headerGuidons[$u->id] ?? null,
                'practiceSlot' => $slots[$u->id] ?? null,
            ];
        })->values()->all();

        $troopers = $placed->map(fn (Trooper $t) => $this->trooperRow(
            $t,
            $attendance->get($t->id),
            $marks->get($t->id, collect()),
            $week,
            $tags->get($t->id),
            $excused[$t->id] ?? [],
            $inSection[$t->id] ?? null,
            $loaWeeks[$t->id] ?? [],
            $staff[$t->id] ?? null,
            $loaCovers[$t->id][$week->toDateString()] ?? null,
        ))->values()->all();
        // The game each serving trooper has no identity linked for, so the capture cannot see them; read-only.
        $missingGame = $this->missingIdentities->forTroopers($placed);
        // `missingGameAutomatic`: whether that game's server is read automatically, so the warning can leave out what
        // the capture misses for a game marked by hand.
        $troopers = array_map(fn (array $row) => [
            ...$row,
            'missingGame' => ($missingGame[$row['id']] ?? null)?->name,
            'missingGameAutomatic' => isset($missingGame[$row['id']]) && $this->automatic->reads($missingGame[$row['id']]),
        ], $troopers);

        $units = $this->withLeaderRows($units, $subtree, $unitLeads, $troopers, $week, $fromAbove);

        return ['units' => $units, 'troopers' => $troopers];
    }

    /**
     * The roster as a CSV (`/roster/{unit}/export`): one row per trooper the page lists for the unit, under the same gate,
     * with the unit they are placed in, billet, rank, status, the 30-day RC and SP and each history week's mark. Weeks
     * and dates are in the portal's format.
     */
    public function export(Request $request, int $unit): StreamedResponse
    {
        $this->guidonsByUnit = null;
        $user = $request->user();
        $this->pages->roster($user, $unit, $this->scope->resolve($user))->orAbort();
        $tree = $this->units->tree();
        $selected = $tree->firstWhere('id', $unit);
        $week = WeekOf::start(CarbonImmutable::now());
        $roster = $this->roster($user, $selected, $week, $this->headcount->withoutEmptyLineUnits($tree));
        $weeks = $this->weeks($week);
        $label = fn (?Unit $u) => $u === null ? null : ($u->callsign ?? $u->name);
        $units = $tree->keyBy('id');
        $percent = fn (array $ratio) => $ratio[1] > 0 ? (int) round(100 * $ratio[0] / $ratio[1]) : null;

        $rows = array_map(fn (array $t) => [
            $label($units->get($t['sectionId'])) ?? 'Not placed',
            $t['rank'],
            $t['name'] ?? $t['displayName'],
            $t['billet'],
            $t['role'],
            $t['departed'] ? 'Departed' : Str::headline($t['status']),
            $t['joined'] === null ? null : WeekLabel::date(CarbonImmutable::parse($t['joined'], 'UTC')),
            $t['kpis'] === null ? null : $percent($t['kpis']['rc']),
            $t['kpis'] === null ? null : $percent($t['kpis']['sp']),
            $t['kpis']['missed'] ?? null,
            ...array_map(fn (string $date, ?array $mark) => in_array($date, $t['loaWeeks'], true) ? 'On LOA' : self::markText($mark), $weeks, $t['weeks']),
        ], $roster['troopers']);

        return CsvDownload::make(
            CsvDownload::filename('roster', (string) $label($selected), WeekLabel::date(CarbonImmutable::now())),
            ['Unit', 'Rank', 'Name', 'Billet', 'Role', 'Status', 'Joined', 'RC 30d %', 'SP 30d %', 'Missed', ...array_map(fn (string $date) => 'Week '.WeekLabel::date(CarbonImmutable::parse($date, 'UTC')), $weeks)],
            $rows,
        );
    }

    /** A history week's mark in words: `Will attend, Present`; empty with no practice that week. */
    private static function markText(?array $mark): string
    {
        if ($mark === null) {
            return '';
        }

        return collect([$mark['rollcall'] ?? null, $mark['status'] ?? null])
            ->filter()
            ->map(fn (string $value) => Str::ucfirst(str_replace('_', ' ', $value)))
            ->implode(', ');
    }

    /**
     * Gives each unit whose lead is not placed on it a `leaderRow`: the lead as a trooper row, so the order of battle
     * pins them first in the unit's own group (a section, or the unit's HQ) even when the roster sync placed them
     * somewhere else or nowhere (11DEC26). The row is display only: the unit's counts, strength and KPIs stay those of
     * the troopers placed in it. `placedIn` names where the lead is placed, null when that is nowhere.
     *
     * An empty HQ filled from above ({@see HqFromAbove}, 17DEC26) gets its acting lead as the `leaderRow` and the rest of
     * the filled slots as `teamRows`, in chain-of-command order, each with `via` naming the HQ they come from.
     *
     * @param  list<array<string, mixed>>  $units
     * @param  Collection<int, Unit>  $subtree
     * @param  Collection<int, UnitLead>  $unitLeads
     * @param  list<array<string, mixed>>  $troopers
     * @param  Collection<int, list<HqSlot>>  $fromAbove
     * @return list<array<string, mixed>>
     */
    private function withLeaderRows(array $units, Collection $subtree, Collection $unitLeads, array $troopers, CarbonImmutable $week, Collection $fromAbove): array
    {
        $rows = collect($troopers)->keyBy('id');
        $byId = $subtree->keyBy('id');
        $elsewhere = $unitLeads
            ->map(fn (UnitLead $lead) => $lead->trooper->primary_section_id)
            ->filter(fn ($id) => $id !== null && ! $byId->has($id))
            ->unique()->values()->all();
        $outside = $elsewhere === [] ? collect() : Unit::query()->whereIn('id', $elsewhere)->get()->keyBy('id');

        $base = fn (Trooper $trooper) => $rows->get($trooper->id) ?? [
            ...$this->trooperRow($trooper, null, collect(), $week, null),
            'missingGame' => null,
            'missingGameAutomatic' => false,
        ];
        $filledRow = fn (HqSlot $slot, Unit $unit) => [
            ...$base($slot->trooper),
            'sectionId' => $unit->id,
            'role' => $slot->tag(),
            'leads' => true,
            'placedIn' => null,
            'via' => $slot->via(),
        ];

        return array_map(function (array $row) use ($unitLeads, $byId, $outside, $base, $fromAbove, $filledRow) {
            $lead = $unitLeads->get($row['id']);
            $unit = $byId->get($row['id']);
            $filled = $fromAbove->get($row['id']);
            if ($unit !== null && $filled !== null) {
                return [
                    ...$row,
                    'leaderRow' => $filledRow($filled[0], $unit),
                    'teamRows' => array_map(fn (HqSlot $slot) => $filledRow($slot, $unit), array_slice($filled, 1)),
                ];
            }

            $placedOn = $lead?->trooper->primary_section_id;
            if ($lead === null || $unit === null || (int) $placedOn === $unit->id) {
                return [...$row, 'leaderRow' => null, 'teamRows' => []];
            }

            $trooper = $lead->trooper;
            $placed = $placedOn === null ? null : ($byId->get($placedOn) ?? $outside->get($placedOn));
            $role = CommandRole::leadOf($unit->type);
            $tag = $lead->source === UnitLead::ACTING
                ? ($role !== null ? "Acting {$role->value}" : null)
                : (CommandRole::fromBillet($trooper->billet, $unit->type) ?? $role)?->value;

            return [...$row, 'teamRows' => [], 'leaderRow' => [
                ...$base($trooper),
                'sectionId' => $unit->id,
                'role' => $tag,
                'leads' => true,
                'placedIn' => $placed instanceof Unit ? ($placed->callsign ?? $placed->name) : null,
            ]];
        }, $units);
    }

    /**
     * "Guests at our practices" (JSAM evidence, decided 2026-10-23) for a section, platoon or company: the troopers from
     * outside the unit recorded at its sections' practices over the JSAM window, read from {@see PracticeGuests} (own SP
     * from the one KPI definition, AD-21, never here), with the thresholds so the panel can say what a candidate is.
     * Null for a battalion or the regiment, whose commanders are not the "benefitted combat line unit commander" the
     * award names, and whose lists would be too long to read. Read-only, like the rest of the roster: a staff grant and a
     * view-as preview see the same panel and nothing on it writes.
     *
     * @param  Collection<int, Unit>  $tree
     * @return array{criteria: array{minVisits: int, minOwnSpPercent: int, windowWeeks: int}, rows: list<array<string, mixed>>}|null
     */
    private function guestProps(Unit $unit, CarbonImmutable $week, Collection $tree): ?array
    {
        if (! in_array($unit->type, [UnitType::Section, UnitType::Platoon, UnitType::Company], true)) {
            return null;
        }

        $units = $tree->keyBy('id');

        return [
            'criteria' => $this->practiceGuests->criteria()->toArray(),
            'rows' => array_map(fn (PracticeGuest $guest) => [
                'trooperId' => $guest->trooper->id,
                'name' => $guest->trooper->username,
                'displayName' => $guest->trooper->display_name,
                'rank' => $guest->trooper->rank_short ?? $guest->trooper->rank,
                'rankFull' => $guest->trooper->rank,
                'section' => ($section = $units->get($guest->trooper->primary_section_id)) instanceof Unit
                    ? ['id' => $section->id, 'designation' => $section->callsign ?? $section->name]
                    : null,
                'visits' => $guest->visits,
                'lastSeen' => $guest->lastWeek->toDateString(),
                'ownSp' => $this->ratio($guest->ownSp),
                'candidate' => $guest->candidate,
            ], $this->practiceGuests->forUnit($unit, $week)),
        ];
    }

    /**
     * @param  Collection<int, CountingMark>  $marks  this trooper's marks over the history window
     * @param  array<string, array{reason: string, on: string, counted: bool, countedBy: ?string}>  $excused  their automatically excused history weeks, counted ones included ({@see AutoExcused::detailsOverWeeks()})
     * @param  list<string>  $loaWeeks  the history weeks their leave covers ({@see loaWeeks()})
     * @param  array{weeks: list<?array<string, mixed>>, reports: ?array<string, int>}|null  $staff  their staff report weeks ({@see staffWeeks()})
     * @return array<string, mixed>
     */
    private function trooperRow(Trooper $t, ?TrooperAttendance $kpis, Collection $marks, CarbonImmutable $week, ?string $role, array $excused = [], ?array $inSection = null, array $loaWeeks = [], ?array $staff = null, ?LoaCover $loaNow = null): array
    {
        $byWeek = [];
        foreach ($marks as $m) {
            $byWeek[$this->dayOf($m->weekStart)] = $m;
        }

        return [
            'id' => $t->id,
            'cavId' => $t->cav_id,
            'name' => $t->username,
            // `SGT Vasquez.R`, or `SGT #1234` with no forum account linked (2.10).
            'displayName' => $t->display_name,
            'rank' => $t->rank_short ?? $t->rank,
            'rankFull' => $t->rank,
            'billet' => $t->billet,
            'mos' => $t->mos,
            'status' => $t->status->value,
            'departed' => ! $t->status->isServing(),
            // When the sync saw them leave (#623), `Y-m-d`: their weeks from then on read "Left the Cav". Null while
            // serving, or for someone who left before the date was recorded.
            'departedAt' => $t->status->isServing() ? null : $t->departed_at?->toDateString(),
            'sectionId' => $t->primary_section_id,
            // True when an Admin placed them by hand (2.7) because the sync could not; the status cell says so.
            'placedByHand' => $t->placement_source === PlacementSource::Manual,
            // ELOA's "was" (2026-10-24): the line unit they left, when the sync saw them move.
            'was' => $t->relationLoaded('lastLineUnit') && $t->lastLineUnit !== null ? ($t->lastLineUnit->callsign ?? $t->lastLineUnit->name) : null,
            // The short name of the command billet they hold in their unit (`CO`, `PSG`, `SL`...), `Acting PL` and the
            // like for an acting lead, else null ({@see BilletTags}, #443).
            'role' => $role,
            'joined' => $t->tis?->toDateString(),
            // Time in grade: the date of the trooper's last promotion, for the order of battle's TIG column and sort.
            'tig' => $t->tig?->toDateString(),
            // Null for a departed trooper: they are no longer measured (AD-21 strength).
            'kpis' => $kpis ? [
                'rc' => $this->ratio($kpis->rollcall),
                'sp' => $this->ratio($kpis->practice),
                'missed' => $kpis->missed,
                'atRisk' => $kpis->atRisk(),
                'onLoa' => $kpis->onLoa,
            ] : null,
            // One entry per history week, oldest first; null where the section had no practice
            // row that week (no rollcall posted, no SP held).
            'weeks' => array_map(function (string $date) use ($byWeek) {
                $mark = $byWeek[$date] ?? null;

                return $mark === null ? null : [
                    'rollcall' => $mark->rollcall->value,
                    'status' => $mark->status?->value,
                    'source' => $mark->source?->value,
                    'held' => $mark->held,
                    // The section whose practice this was: after a transfer, an earlier week is their old section's.
                    'sectionId' => $mark->sectionId,
                    // A mark recorded before the practice ends counts only then (#634): the cell shows it dimmed.
                    ...($mark->pendingUntil === null ? [] : ['pending' => $mark->recorded?->value, 'pendingUntil' => $mark->pendingUntil->utc()->toIso8601ZuluString()]),
                ];
            }, $this->weeks($week)),
            // The history weeks excused automatically (2026-10-30), `Y-m-d` => `recruit` or `transfer`: the cell shows
            // Excused on whichever half nobody recorded. A week a leader counted (13DEC26) is not among them.
            'excusedWeeks' => (object) array_map(fn (array $detail) => $detail['reason'], array_filter($excused, fn (array $detail) => ! $detail['counted'])),
            // The same weeks with why, since when and whether a leader counted them, `Y-m-d` => {reason, on, counted,
            // countedBy}, for the cell's hover.
            'autoExcused' => (object) $excused,
            // Per history week, oldest first, whether they were placed in a section (#623): false on HQ staff or in a
            // group, so a week with no mark reads "No section that week" rather than unsigned. Null when unknown.
            'inSection' => $inSection,
            // The history weeks their leave covers, `Y-m-d` week starts: the cell reads On LOA whatever the marks say, as
            // on the milpac page, and the KPIs already leave those weeks out of RC and SP.
            'loaWeeks' => $loaWeeks,
            // This week's leave, for the attendance grid's status (10.9): a cleanly read leave with its type and end,
            // or one that needs review, from the one LOA definition ({@see LoaCover::toArray()}). Null with no leave.
            'loa' => $loaNow !== null && $loaNow->state !== LoaCoverageState::None ? $loaNow->toArray() : null,
            // Per history week, oldest first, a line HQ staff member's staff report for a week they were on a platoon,
            // company or battalion HQ and on no section's roll call ({@see StaffReportWeeks}), else null. Null when
            // they had no such week.
            'staffWeeks' => $staff['weeks'] ?? null,
            // Their staff reports over the KPI window's finished weeks, `{met, due, weeks}`, beside RC and SP 30d.
            'staffReports' => $staff['reports'] ?? null,
        ];
    }

    /**
     * The Admin tab's child units without the empty line units the order of battle and the unit picker leave out
     * ({@see Headcount::withoutEmptyLineUnits()}, #442), so both list the same units.
     *
     * @param  array{platoons: list<array<string, mixed>>, sections: list<array<string, mixed>>}  $children
     * @param  Collection<int, Unit>  $shown
     * @return array{platoons: list<array<string, mixed>>, sections: list<array<string, mixed>>}
     */
    private function shownOnly(array $children, Collection $shown): array
    {
        $ids = $shown->pluck('id')->flip();

        return array_map(
            fn (array $units) => array_values(array_filter($units, fn (array $unit) => $ids->has($unit['unitId']))),
            $children,
        );
    }

    /**
     * Each trooper's history weeks that leave covers, from the one LOA definition ({@see LoaCoverage}, AD-21), the
     * rule the milpac's attendance history uses: covered, not a post that needs review. One query.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, list<string>>
     */
    private function loaWeeks(array $trooperIds, CarbonImmutable $week): array
    {
        return $this->coveredWeeks($this->loaCovers($trooperIds, $week));
    }

    /**
     * Each trooper's leave cover for every history week, `[trooperId => [weekStart 'Y-m-d' => LoaCover]]`. One query.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, array<string, LoaCover>>
     */
    private function loaCovers(array $trooperIds, CarbonImmutable $week): array
    {
        return $this->loaCoverage->forTroopersOverWeeks($trooperIds, $week->subWeeks(self::HISTORY_WEEKS - 1), self::HISTORY_WEEKS);
    }

    /**
     * @param  array<int, array<string, LoaCover>>  $covers
     * @return array<int, list<string>>
     */
    private function coveredWeeks(array $covers): array
    {
        return array_map(fn (array $weeks) => array_keys(array_filter($weeks, fn (LoaCover $cover) => $cover->isCovered())), $covers);
    }

    /**
     * One trooper's staff report weeks over the history window and their summary over the KPI window, for the trooper
     * page (Story 10.10 review findings: what the roster Sheet showed), read as the roster reads them ({@see staffWeeks()}).
     * Their roll call marks are those of the section they are in now, as on the Sheet. Null for a trooper who spent no
     * history week on an HQ that files a staff report.
     *
     * @return array{weeks: list<?array<string, mixed>>, reports: ?array<string, int>}|null
     */
    public function staffRecordOf(User $user, Trooper $trooper): ?array
    {
        $week = WeekOf::start(CarbonImmutable::now());
        $section = $trooper->primary_section_id === null ? null : $this->units->find($trooper->primary_section_id);
        $marks = $section === null ? collect() : $this->historyMarks($section, $week)->get($trooper->id, collect());

        return $this->staffWeeks(
            $user,
            collect([$trooper->id => $trooper]),
            $this->inSectionWeeks([$trooper->id], $week),
            collect([$trooper->id => $marks]),
            $week,
        )[$trooper->id] ?? null;
    }

    /**
     * The staff report weeks ({@see StaffReportWeeks}) of the troopers who spent a history week out of every section
     * (`$inSection` false) on a platoon, company or battalion HQ, the HQs that file one ({@see StaffReportAccess::filesFrom()}),
     * leaving out a week with a roll call mark: that week they were on a section's roll call. Regiment HQ, staff
     * departments and groups (ELOA, Reservists) file none, so their weeks stay "No section that week". What each
     * report answered is sent only where the viewer reads it ({@see StaffReportAccess::mayRead()}: their own, the
     * chain above the HQ, Admins); the week's state shows to anyone who sees the row. A week before they joined, and
     * their week of leaving and after, are left out as the cell reads them. A fixed number of queries.
     *
     * @param  Collection<int, Trooper>  $troopers  by id
     * @param  array<int, list<bool>>  $inSection
     * @param  Collection<int, Collection<int, CountingMark>>  $marks
     * @return array<int, array{weeks: list<?array<string, mixed>>, reports: ?array<string, int>}>
     */
    private function staffWeeks(User $user, Collection $troopers, array $inSection, Collection $marks, CarbonImmutable $week): array
    {
        $weeks = $this->weeks($week);
        $ids = array_keys(array_filter($inSection, fn (array $byWeek) => in_array(false, $byWeek, true)));

        if ($ids === []) {
            return [];
        }

        $tree = $this->units->tree()->keyBy('id');
        $hqWeeks = [];

        foreach ($this->placements->unitsOfTroopersByWeek($ids, $week->subWeeks(self::HISTORY_WEEKS - 1), $week) as $trooperId => $byWeek) {
            $marked = $marks->get($trooperId, collect())->keyBy(fn (CountingMark $m) => $m->weekStart->toDateString());
            $trooper = $troopers->get($trooperId);
            $joined = $trooper?->tis?->toDateString();
            $left = $trooper === null || $trooper->status->isServing() ? null : WeekOf::start($trooper->departed_at ?? $week)->toDateString();

            foreach ($byWeek as $date => $unitId) {
                $unit = $tree->get($unitId);
                $i = array_search($date, $weeks, true);
                $served = ($joined === null || CarbonImmutable::parse($date, 'UTC')->addDays(6)->toDateString() >= $joined) && ($left === null || $date < $left);

                if ($unit !== null && StaffReportAccess::filesFrom($unit) && $i !== false && $served && ($inSection[$trooperId][$i] ?? true) === false && ! $marked->has($date)) {
                    $hqWeeks[$trooperId][$date] = $unitId;
                }
            }
        }

        if ($hqWeeks === []) {
            return [];
        }

        $onLeave = array_map(
            fn (array $covers) => array_map(fn ($cover) => $cover->isCovered(), $covers),
            $this->loaCoverage->forTroopersOverWeeks(array_keys($hqWeeks), $week->subWeeks(self::HISTORY_WEEKS - 1), self::HISTORY_WEEKS),
        );
        $labels = $tree->toBase()->only(array_unique(array_merge(...array_map('array_values', array_values($hqWeeks)))))
            ->map(fn (Unit $unit) => $unit->callsign ?? $unit->name)->all();
        $readable = $this->staffReports->readableHqs($user)->pluck('id')->flip();
        $own = $this->staffReports->ownTrooper($user)?->id;

        return $this->staffReportWeeks->forWeeks(
            $hqWeeks,
            $onLeave,
            $weeks,
            $labels,
            fn (int $trooperId, int $hqId) => $trooperId === $own || $readable->has($hqId),
            KpiService::WINDOW_WEEKS,
            // The later of the first week staff reports could be filed and the first week the portal was in use.
            $this->firstWeek->clamp(WeekOf::start(CarbonImmutable::parse((string) config('portal.staff_reports_start'), 'UTC')))->toDateString(),
        );
    }

    /**
     * Each trooper's history weeks, oldest first, as whether the placement history puts them in a section that week:
     * a unit of type section, not an HQ node or a group they were read into without history. A trooper placed nowhere
     * now is left out (unknown).
     *
     * @param  list<int>  $trooperIds
     * @return array<int, list<bool>>
     */
    private function inSectionWeeks(array $trooperIds, CarbonImmutable $week): array
    {
        if ($trooperIds === []) {
            return [];
        }

        $placed = $this->placements->sectionsByWeek($trooperIds, $week->subWeeks(self::HISTORY_WEEKS - 1), $week);
        // One query for every unit met, so the cost does not grow with the roster.
        $isSection = Unit::query()->whereIn('id', $placed->sectionIds())->pluck('type', 'id')
            ->map(fn (UnitType $type) => $type === UnitType::Section)->all();

        $weeks = $this->weeks($week);
        $out = [];

        foreach (array_keys($placed->current) as $trooperId) {
            $out[$trooperId] = array_map(function (string $date) use ($placed, $trooperId, $isSection) {
                $section = $placed->sectionIn($trooperId, $date);

                return $section !== null && ($isSection[$section] ?? false);
            }, $weeks);
        }

        return $out;
    }

    /**
     * The automatically excused weeks ({@see AutoExcused}) of these troopers over the history window, with the weeks a
     * leader counted, each with its detail.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, array<string, array{reason: string, on: string, counted: bool, countedBy: ?string}>>
     */
    private function excusedWeeks(array $trooperIds, CarbonImmutable $week): array
    {
        return $this->autoExcused->detailsOverWeeks($trooperIds, $week->subWeeks(self::HISTORY_WEEKS - 1), self::HISTORY_WEEKS);
    }

    /**
     * Each trooper's counting marks over the history window, in one query for the subtree —
     * troopers who left inside it included, so their history shows rather than reading as empty
     * weeks, up to the week they left in.
     *
     * @return Collection<int, Collection<int, CountingMark>>
     */
    private function historyMarks(Unit $unit, CarbonImmutable $week): Collection
    {
        return $this->attendance
            ->countingMarks($unit, $week->subWeeks(self::HISTORY_WEEKS - 1), $week, includeDeparted: true)
            ->groupBy(fn (CountingMark $m) => $m->trooperId);
    }

    /**
     * @return list<string> the history window's week starts, oldest first
     */
    /** A week start's `Y-m-d`, worked out once per instant: the counting marks of one week share it. */
    private function dayOf(CarbonImmutable $weekStart): string
    {
        return $this->days[$weekStart->getTimestamp()] ??= $weekStart->toDateString();
    }

    private function weeks(CarbonImmutable $week): array
    {
        // Asked once per trooper row: worked out once per week (13DEC26, a regiment is a thousand rows).
        return $this->weeksOf[$week->toDateString()] ??= array_map(
            fn (int $back) => $week->subWeeks($back)->toDateString(),
            range(self::HISTORY_WEEKS - 1, 0),
        );
    }

    /**
     * @return array{status: string, at: ?string}|null
     */
    private function unitSyncStatus(Unit $unit): ?array
    {
        $run = $this->syncRuns->latestForUnit(SyncRun::SOURCE_ROSTER_UNIT, $unit->id);

        return $run === null ? null : ['status' => $run->status->value, 'at' => $run->finished_at?->toIso8601String()];
    }

    /**
     * The unit's ancestors and itself, for the breadcrumb. Ancestors outside scope are shown but
     * not linkable.
     *
     * @param  Collection<int, Unit>  $tree
     * @param  Collection<int, int>  $scope
     * @return list<array<string, mixed>>
     */
    private function trail(Unit $unit, Collection $tree, Collection $scope): array
    {
        $ids = array_map('intval', array_filter(explode('/', $unit->path)));
        $byId = $tree->keyBy('id');

        return collect($ids)
            ->map(fn (int $id) => $byId->get($id))
            ->filter()
            ->map(fn (Unit $u) => [...$this->unitSummary($u), 'inScope' => $scope->contains($u->id)])
            ->values()
            ->all();
    }

    /**
     * Every unit in scope, depth-first, for the scope switcher.
     *
     * @param  Collection<int, Unit>  $tree
     * @param  Collection<int, int>  $scope
     * @return list<array<string, mixed>>
     */
    private function scopeOptions(Collection $tree, Collection $scope): array
    {
        $roots = $tree->filter(fn (Unit $u) => $scope->contains($u->id) && ! $scope->contains($u->parent_id));

        return $roots->sortBy('id')
            ->flatMap(fn (Unit $root) => $this->depthFirst($tree, $root))
            ->map(fn (Unit $u) => [...$this->unitSummary($u), 'depth' => substr_count($u->path, '/') - 1])
            ->values()
            ->all();
    }

    /**
     * `$root` and its descendants, depth-first with siblings in id (creation) order — `path`
     * order would sort "10/" before "9/".
     *
     * @param  Collection<int, Unit>  $tree
     * @return Collection<int, Unit>
     */
    private function depthFirst(Collection $tree, Unit $root): Collection
    {
        $children = $tree->groupBy('parent_id');
        $walk = function (Unit $u) use (&$walk, $children): array {
            return [$u, ...$children->get($u->id, collect())->sortBy('id')->flatMap(fn (Unit $c) => $walk($c))->all()];
        };

        return collect($walk($tree->firstWhere('id', $root->id) ?? $root));
    }

    /**
     * @return array<string, mixed>
     */
    private function unitSummary(Unit $u): array
    {
        return [
            'id' => $u->id,
            'type' => $u->type->value,
            'kind' => ($u->kind ?? UnitKind::Line)->value,
            'name' => $u->name,
            'callsign' => $u->callsign,
            'label' => $u->label,
            // The unit's saved guidon design (#446), drawn next to its name; null when it has none.
            'guidon' => $this->guidonOf($u),
        ];
    }

    /**
     * @return array{primary: string, secondary: string, topLeft: string, bottomRight: string}|null
     */
    /**
     * The patch the unit shows (#757), its own or the nearest one above it, for its roster's Admin tab.
     *
     * @return array{address: string, current: array{url: string, own: bool, from: string, source: string, updatedAt: ?string, updatedBy: ?string}|null}
     */
    private function patchProps(Unit $unit): array
    {
        $patch = $this->patches->nearest($this->units->chainOf($unit));

        return [
            // The address the forum and the wiki use, the same whether the patch is the unit's own or inherited.
            'address' => route('unit.patch', ['unit' => $unit->id]),
            'current' => $patch === null ? null : [
                // The hash makes the Admin tab show a new patch at once, past the hour a cache may keep the old one.
                'url' => route('unit.patch', ['unit' => $unit->id]).'?v='.substr($patch->sha256, 0, 12),
                'own' => $patch->unit_id === $unit->id,
                'from' => $patch->unit?->callsign ?? $patch->unit?->name ?? '',
                'source' => $patch->source,
                'updatedAt' => $patch->updated_at?->toIso8601String(),
                'updatedBy' => $patch->updatedBy?->username,
            ],
        ];
    }

    private function guidonOf(Unit $u): ?array
    {
        $this->guidonsByUnit ??= $this->guidons->all();

        return $this->guidonsByUnit->get($u->id)?->design();
    }

    /**
     * @return array<string, mixed>
     */
    private function person(Trooper $t): array
    {
        return ['id' => $t->id, 'cavId' => $t->cav_id, 'rank' => $t->rank_short ?? $t->rank, 'name' => $t->username, 'displayName' => $t->display_name];
    }

    /**
     * @return array<string, mixed>
     */
    private function kpiProps(UnitKpis $k): array
    {
        return [
            'strength' => $k->strength,
            'rc' => $this->ratio($k->rc30d),
            'sp' => $this->ratio($k->sp30d),
            'atRisk' => $k->atRisk,
            'onLoa' => $k->onLoa,
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function ratio(Ratio $r): array
    {
        return [$r->numerator, $r->denominator];
    }
}
