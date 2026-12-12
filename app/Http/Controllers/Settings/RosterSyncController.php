<?php

namespace App\Http\Controllers\Settings;

use App\Authorization\PageAccess;
use App\Authorization\ScopeResolver;
use App\Http\Controllers\Controller;
use App\Jobs\SyncQualificationsJob;
use App\Jobs\SyncRosterJob;
use App\Loa\LoaProvenance;
use App\Loa\LoaSyncProblems;
use App\Milpac\PlacementHistory;
use App\Milpac\RosterProvenance;
use App\Models\Loa;
use App\Models\SyncRun;
use App\Models\SyncRunStatus;
use App\Models\Unit;
use App\Repositories\AuditLogRepository;
use App\Repositories\LoaRepository;
use App\Repositories\SyncRunRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use Carbon\CarbonImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Roster sync (Story 10.8): the runs the portal already records in `sync_runs`, on two tabs. The
 * roster tab (the whole-roster sync and the unit leaders' syncs of their own unit) follows the picked Epic 2 sync
 * screen: a figures strip, one table of runs filtered by period and status, a run opening in a flyout, and the last
 * org import. The LOA threads tab follows the Epic 4 review screen: runs on the left, the picked one on the right,
 * and the leave posts kept for review. Admin only (AD-6), read-only apart
 * from the manual trigger (Story 2.4), which the roster's "Sync now" posts too.
 */
class RosterSyncController extends Controller
{
    /** Runs per page of the list. */
    private const PER_PAGE = 20;

    /** Most leave posts kept for review listed; the count says how many there are. */
    private const REVIEW_LIMIT = 50;

    /** The periods the roster tab's runs can be narrowed to, in days; `all` lists every run. */
    private const PERIODS = ['7' => 7, '30' => 30];

    /** The runs each tab lists. */
    private const SOURCES = [
        'roster' => [SyncRun::SOURCE_ROSTER, SyncRun::SOURCE_ROSTER_UNIT],
        'loa' => [SyncRun::SOURCE_LOA],
    ];

    public function index(
        Request $request,
        PageAccess $pages,
        SyncRunRepository $syncRuns,
        UserRepository $users,
        UnitRepository $units,
        PlacementHistory $placements,
        LoaRepository $loas,
        LoaSyncProblems $loaProblems,
        RosterProvenance $roster,
        LoaProvenance $loaProvenance,
        AuditLogRepository $audit,
        TrooperRepository $troopers,
    ): Response {
        $pages->adminSetting($request->user(), 'Only an Admin may review the roster sync.')->orAbort();

        $validated = $request->validate([
            'tab' => ['nullable', 'in:roster,loa'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'run' => ['nullable', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'period' => ['nullable', 'in:7,30,all'],
            'status' => ['nullable', 'in:'.implode(',', array_map(fn (SyncRunStatus $status) => $status->value, SyncRunStatus::cases()))],
            'quiet' => ['nullable', 'in:shown'],
        ]);
        $tab = $validated['tab'] ?? 'roster';
        $sources = self::SOURCES[$tab];
        // The roster tab's filters: the last 7 days by default, as the picked screen opens.
        $period = $tab === 'roster' ? ($validated['period'] ?? '7') : 'all';
        $status = $tab === 'roster' ? ($validated['status'] ?? null) : null;
        $since = isset(self::PERIODS[$period]) ? CarbonImmutable::now()->subDays(self::PERIODS[$period]) : null;

        // Most hourly runs succeed and change nothing: the roster tab hides those unless asked, and says how many.
        $hideQuiet = $tab === 'roster' && ($validated['quiet'] ?? null) !== 'shown';
        $quietCount = $tab === 'roster' ? $syncRuns->quietCountOf($sources, $since, $status) : 0;

        $page = $syncRuns->pageOf($sources, self::PER_PAGE, (int) ($validated['page'] ?? 1), $since, $status, $hideQuiet);
        $runs = collect($page->items());
        // The run asked for, wherever its page is. The LOA tab shows the newest when none is asked for; the roster
        // tab opens a run in a flyout only when one is picked.
        $selected = isset($validated['run']) ? $syncRuns->findOf($sources, (int) $validated['run']) : ($tab === 'loa' ? $runs->first() : null);

        $starters = $users->usernamesByIds(
            $runs->push(...array_filter([$selected]))
                ->pluck('triggered_by')
                ->filter(fn ($by) => ctype_digit((string) $by))
                ->map(fn ($by) => (int) $by)
                ->unique()->values()->all(),
        );
        // Every unit in one query, for the runs' unit names and the LOA review rows' sections.
        $unitsById = $units->treeWithInactive()->keyBy('id');
        $unitNames = $runs->pluck('unit_id')->push($selected?->unit_id)->filter()->unique()
            ->mapWithKeys(fn (int $id) => [$id => ($unit = $unitsById->get($id)) === null ? null : ($unit->callsign ?? $unit->name)]);
        $row = fn (SyncRun $run) => $this->runRow($run, $starters->all(), $unitNames->all());

        $lastImport = $audit->filtered(action: 'org_structure.imported', perPage: 1)->first();

        return Inertia::render('Settings/RosterSync', [
            'tab' => $tab,
            'filters' => ['period' => $period, 'status' => $status, 'quiet' => $hideQuiet ? null : 'shown'],
            'quietCount' => $quietCount,
            // The roster tab's figures strip. The sync runs hourly on the hour (routes/console.php).
            // The skill badge read's last run, beside its "Read skill badges now" button.
            'qualificationRun' => $tab === 'roster' ? $this->qualificationRun() : null,
            'figures' => $tab === 'roster' ? [
                'nextSyncAt' => CarbonImmutable::now()->addHour()->startOfHour()->toIso8601ZuluString(),
                'troopers' => $troopers->servingCount(),
                'unplaced' => $troopers->unplacedCount(),
            ] : null,
            'runs' => [
                'data' => collect($page->items())->map($row)->values()->all(),
                'page' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
            ],
            'selected' => $selected === null ? null : [
                ...$row($selected),
                // What the run moved: the placements the sync wrote while it ran. Rank, billet and departure changes are
                // not recorded per run, so they are not listed.
                'changes' => $tab === 'roster' ? $this->changesIn($selected, $placements) : null,
                'loa' => $tab === 'loa' ? $loaProblems->of($selected) : null,
            ],
            'sync' => [
                'roster' => $roster->current()->toArray(),
                'loa' => $loaProvenance->current()->toArray(),
            ],
            // The posts kept for review are the leave cache's current state, not one run's.
            'review' => $tab === 'loa' ? [
                'rows' => $loas->inReview(self::REVIEW_LIMIT)->map(fn (Loa $loa) => $this->reviewRow($loa, $unitsById))->values()->all(),
                'total' => $loas->inReviewCount(),
            ] : null,
            'lastImport' => $lastImport === null ? null : [
                'at' => CarbonImmutable::instance($lastImport->created_at)->toIso8601ZuluString(),
                'by' => $lastImport->actor?->username,
            ],
            // The import Org structure ran a moment ago, if it was run from here: the full report.
            'importResult' => $request->session()->get('org_import'),
        ]);
    }

    /**
     * Dispatch `SyncRosterJob` through the identical queued path the scheduler uses (AC #1,
     * #3). Admin only, read from the real Admin rule (`ScopeResolver::isAdmin()`) as the org-structure writes do (AD-6).
     */
    public function store(Request $request, ScopeResolver $scope): RedirectResponse
    {
        if (! $scope->isAdmin($request->user())) {
            abort(403, 'Only an Admin may start a roster sync by hand.');
        }

        $job = new SyncRosterJob($request->user()->id);

        // Dispatching while a whole-roster sync is queued or running is silently dropped (the job is unique), so say
        // so rather than let the page report a sync that never queued.
        if ($job->isAlreadyQueued()) {
            abort(409, 'A roster sync is already queued or running. Reload in a minute to see the refreshed roster.');
        }

        dispatch($job);

        return back();
    }

    /**
     * "Read skill badges now": the daily qualification sync (`{{qualification}}` on the roll call), queued at once by an
     * Admin, for a first read after a deploy without waiting for 03:50. The run is recorded in the sync runs under the
     * Admin's id. 409 while one is already queued or running.
     */
    public function qualifications(Request $request, ScopeResolver $scope): RedirectResponse
    {
        if (! $scope->isAdmin($request->user())) {
            abort(403, 'Only an Admin may read the skill badges by hand.');
        }

        $job = new SyncQualificationsJob($request->user()->id);

        if (Cache::lock(UniqueLock::getKey($job))->isLocked()) {
            abort(409, 'A skill badge read is already queued or running.');
        }

        dispatch($job);

        return back();
    }

    /**
     * @param  array<int, string>  $starters  username by user id
     * @param  array<int, ?string>  $unitNames  callsign by unit id
     * @return array<string, mixed>
     */
    private function runRow(SyncRun $run, array $starters, array $unitNames): array
    {
        $by = ctype_digit((string) $run->triggered_by) ? (int) $run->triggered_by : null;

        return [
            'id' => $run->id,
            'source' => $run->source,
            'startedAt' => CarbonImmutable::instance($run->started_at)->toIso8601ZuluString(),
            'finishedAt' => $run->finished_at ? CarbonImmutable::instance($run->finished_at)->toIso8601ZuluString() : null,
            'seconds' => $run->finished_at ? (int) max(0, $run->started_at->diffInSeconds($run->finished_at, true)) : null,
            'status' => $run->status->value,
            // `schedule` for the scheduler, `leader` for a unit leader's sync of their unit, else `admin`.
            'trigger' => $by === null ? 'schedule' : ($run->source === SyncRun::SOURCE_ROSTER_UNIT ? 'leader' : 'admin'),
            'by' => $by === null ? null : ($starters[$by] ?? null),
            'unit' => $run->unit_id === null ? null : ($unitNames[$run->unit_id] ?? null),
            'inserted' => (int) $run->inserted,
            'updated' => (int) $run->updated,
            'inactivated' => (int) $run->inactivated,
            'errored' => (int) $run->errored,
            'needsReview' => (int) ($run->needs_review ?? 0),
            // A failed run's reason; a partial one's per-row detail. Cut, as the column is. A roster run that died on an
            // exception stored its class and message, which can carry SQL: the page says only that, and the details
            // stay in the log the exception was reported to (Story 10.8 review findings).
            'error' => $run->error === null ? null : (self::isExceptionText($run) ? self::INTERNAL_ERROR : mb_substr($run->error, 0, 500)),
            'internal' => (bool) $run->internal_error || self::isExceptionText($run),
        ];
    }

    private const INTERNAL_ERROR = 'The sync stopped on an error inside the portal. The details are in the server log.';

    /** Whether a run's stored error is an exception's `Class: message`, as `SyncRosterHandler::recordFailure()` writes it. */
    private static function isExceptionText(SyncRun $run): bool
    {
        return $run->status === SyncRunStatus::Failure
            && $run->source !== SyncRun::SOURCE_LOA
            && $run->error !== null
            && preg_match('/^\\\\?(?:[A-Za-z_][A-Za-z0-9_]*\\\\)*[A-Za-z_][A-Za-z0-9_]*(?:Exception|Error): /', $run->error) === 1;
    }

    /**
     * The placement moves the roster sync wrote while this run ran, newest first.
     *
     * @return list<array{kind: string, trooperId: int, trooper: string, from: ?string, to: ?string}>
     */
    private function changesIn(SyncRun $run, PlacementHistory $placements): array
    {
        // A failed run is read too: the sync writes placements before steps that can still throw, so a run that failed
        // late may already have moved troopers (Story 10.8 review findings).
        $from = CarbonImmutable::instance($run->started_at)->utc();
        $until = CarbonImmutable::instance($run->finished_at ?? CarbonImmutable::now())->utc();

        return collect($placements->changesSince($from, $until))
            ->filter(fn (array $change) => $change['source'] === 'sync')
            ->map(fn (array $change) => [
                'kind' => $change['from'] === null ? 'joined' : ($change['to'] === null ? 'left' : 'moved'),
                'trooperId' => $change['trooperId'],
                'trooper' => $change['trooper'],
                'from' => $change['from'],
                'to' => $change['to'],
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Unit>  $units  every unit, by id
     * @return array<string, mixed>
     */
    private function reviewRow(Loa $loa, Collection $units): array
    {
        $trooper = $loa->trooper;
        $section = $trooper?->primary_section_id === null ? null : $units->get($trooper->primary_section_id);

        return [
            'id' => $loa->id,
            'trooper' => $trooper === null ? ($loa->raw_username ?? 'No trooper matched') : trim(($trooper->rank_short ?? '').' '.$trooper->username),
            'matched' => $trooper !== null,
            'unit' => $section === null ? ($loa->forum ?? null) : ($section->callsign ?? $section->name),
            'type' => strtoupper($loa->type->value),
            'raw' => trim(implode(' to ', array_filter([$loa->raw_start_date, $loa->raw_end_date]))) ?: ($loa->raw_excerpt === null ? null : mb_substr($loa->raw_excerpt, 0, 200)),
            'why' => $loa->review_reason,
            'threadId' => $loa->forum_thread_id,
            'postedAt' => $loa->posted_at?->toIso8601ZuluString(),
        ];
    }

    /** @return ?array{startedAt: string, finishedAt: ?string, status: string} */
    private function qualificationRun(): ?array
    {
        $run = SyncRun::query()->where('source', SyncRun::SOURCE_QUALIFICATIONS)->latest('started_at')->latest('id')->first();

        return $run === null ? null : [
            'startedAt' => CarbonImmutable::instance($run->started_at)->toIso8601ZuluString(),
            'finishedAt' => $run->finished_at ? CarbonImmutable::instance($run->finished_at)->toIso8601ZuluString() : null,
            'status' => $run->status->value,
        ];
    }
}
