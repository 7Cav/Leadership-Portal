<?php

namespace App\Http\Controllers;

use App\Authorization\PageAccess;
use App\Authorization\ScopeResolver;
use App\Commands\Attendance\AttendanceMark;
use App\Commands\Attendance\ConfirmPracticeRefusedException;
use App\Commands\Attendance\ConfirmSectionPractice;
use App\Commands\Attendance\ConfirmSectionPracticeForbiddenException;
use App\Commands\Attendance\ConfirmSectionPracticeHandler;
use App\Commands\Attendance\CountExcusedWeek;
use App\Commands\Attendance\CountExcusedWeekForbiddenException;
use App\Commands\Attendance\CountExcusedWeekHandler;
use App\Commands\Attendance\InvalidAttendanceMarkException;
use App\Commands\Attendance\MakeupBasis;
use App\Commands\Attendance\MakeupSources;
use App\Commands\Attendance\MarkAttendance;
use App\Commands\Attendance\MarkAttendanceForbiddenException;
use App\Commands\Attendance\MarkAttendanceHandler;
use App\Commands\Attendance\MarkRollcallPosted;
use App\Commands\Attendance\MarkRollcallPostedForbiddenException;
use App\Commands\Attendance\MarkRollcallPostedHandler;
use App\Commands\Attendance\MessageOnDiscordHandler;
use App\Commands\Attendance\RollcallReplyReads;
use App\Commands\Attendance\RollcallWeekLockedException;
use App\Commands\Attendance\UndoRollcallPosted;
use App\Commands\Attendance\UndoRollcallPostedHandler;
use App\Commands\Capture\AutomaticAttendance;
use App\Commands\Capture\CaptureRetryForbiddenException;
use App\Commands\Capture\CaptureRetryRefusedException;
use App\Commands\Capture\CaptureRetryThrottledException;
use App\Commands\Capture\CaptureTelemetry;
use App\Commands\Capture\PracticeTelemetry;
use App\Commands\Capture\RequestPracticeCapture;
use App\Commands\Capture\RequestPracticeCaptureHandler;
use App\Commands\Discord\PingOnDiscord;
use App\Commands\Discord\PingOnDiscordHandler;
use App\Commands\GameIdentities\DismissUnmatchedPlayer;
use App\Commands\GameIdentities\DismissUnmatchedPlayerHandler;
use App\Commands\GameIdentities\GameIdentityForbiddenException;
use App\Commands\GameIdentities\GameRetiredException;
use App\Commands\GameIdentities\InvalidGameIdentityException;
use App\Commands\GameIdentities\LinkUnmatchedPlayer;
use App\Commands\GameIdentities\LinkUnmatchedPlayerHandler;
use App\Commands\GameIdentities\RestoreDismissedPlayer;
use App\Commands\GameIdentities\RestoreDismissedPlayerHandler;
use App\Commands\GameIdentities\UndoUnmatchedLink;
use App\Commands\GameIdentities\UndoUnmatchedLinkHandler;
use App\Commands\GameIdentities\UnmatchedPlayerResolutionException;
use App\Commands\Practices\ConfirmClockChange;
use App\Commands\Practices\MakeupPractices;
use App\Commands\Practices\PracticeSchedule;
use App\Commands\Practices\RollcallSetupGaps;
use App\Commands\Practices\SectionsWithoutSlot;
use App\Commands\Practices\SetPracticeSlot;
use App\Jobs\CaptureSectionPracticeJob;
use App\Kpi\AutoExcused;
use App\Kpi\FirstWeek;
use App\Kpi\KpiService;
use App\Kpi\TrooperAttendance;
use App\Loa\LoaCover;
use App\Loa\LoaCoverage;
use App\Loa\LoaProvenance;
use App\Loa\UpcomingLeave;
use App\Milpac\RosterProvenance;
use App\Models\Attendance;
use App\Models\AttendanceStatus;
use App\Models\CrossSectionSighting;
use App\Models\DiscordMessage;
use App\Models\Game;
use App\Models\GameIdentityText;
use App\Models\MakeupKind;
use App\Models\PracticeCapturePlayer;
use App\Models\RollcallPostCheck;
use App\Models\RollcallSignature;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\User;
use App\Models\WeeklyReportStatus;
use App\Repositories\AttendanceRepository;
use App\Repositories\CountingMark;
use App\Repositories\CrossSectionSightingRepository;
use App\Repositories\DemoHistoryRepository;
use App\Repositories\DiscordRepository;
use App\Repositories\GameIdentityLinkException;
use App\Repositories\GameRepository;
use App\Repositories\GameServerRepository;
use App\Repositories\PracticeCapturePlayerRepository;
use App\Repositories\PracticeTiming;
use App\Repositories\ReportEditWindow;
use App\Repositories\RollcallFlow;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\TrooperGameIdentityRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitGuidonRepository;
use App\Repositories\UnitRepository;
use App\Repositories\WeeklyReportRepository;
use App\Rollcall\ChainOfCommand;
use App\Rollcall\MissingGameIdentities;
use App\Rollcall\ResultImageUrls;
use App\Rollcall\RollcallGuests;
use App\Rollcall\RollcallRoster;
use App\Rollcall\SectionAirframes;
use App\Rollcall\SectionFireteams;
use App\Rollcall\SectionPatch;
use App\Rollcall\TemplateResolver;
use App\Rollcall\WeekEvents;
use App\Support\Time\PracticeWindow;
use App\Support\Time\WeekOf;
use App\Tutorial\TutorialSandbox;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The weekly rollcall of one section (Stories 3.7–3.10, binding design: mockups/v2/rollcall-r3.html
 * "Guided week"): who signed the rollcall thread, who attended Section Practice, and the forum post.
 *
 * Every read is gated by the ScopeResolver (AD-8) — a section outside the viewer's scope is a 403,
 * whatever the UI offers. A week is any moment in it (`?week=YYYY-MM-DD`), bucketed by `WeekOf`
 * (AD-11). Of the weeks ahead only the next one is served ({@see WeekOf::upcoming()}): its roll call can be created and
 * posted early, but nothing in it can be marked, confirmed or captured until it starts. A week before
 * `WeekOf::floor()` is still shown, read-only (`week.beforeFloor`): its writes are refused.
 *
 * A week whose section report has been sent is locked (AD-12): `show` says so (`locked`) and the
 * screen turns read-only, and `store`, `confirm`, `posted` and `retryCapture` refuse it with a
 * 409 and `locked` (the rule itself lives in their handlers; a capture run and a link's pre-mark
 * skip the week the same way).
 */
class RollcallController extends Controller
{
    /**
     * How many past weeks the week navigation flags when they still need work: the KPI window, the
     * weeks whose marks still feed the at-risk flags (AD-21).
     */
    private const STATUS_WEEKS = KpiService::WINDOW_WEEKS;

    /** Completed Cav weeks each trooper card's attendance strip shows: the ones before the week being viewed. */
    public const HISTORY_WEEKS = 4;

    public function __construct(
        private readonly PracticeSchedule $schedule,
        private readonly SectionsWithoutSlot $sectionsWithoutSlot,
        private readonly SetPracticeSlot $setPracticeSlot,
        private readonly ConfirmClockChange $clockChange,
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly UnitCommandMappingRepository $commands,
        private readonly TrooperRepository $troopers,
        private readonly SectionPracticeRepository $practices,
        private readonly AttendanceRepository $attendance,
        private readonly RosterProvenance $rosterSync,
        private readonly WeeklyReportRepository $reports,
        private readonly KpiService $kpis,
        private readonly PracticeCapturePlayerRepository $capturePlayers,
        private readonly TrooperGameIdentityRepository $identities,
        private readonly PracticeTelemetry $telemetry,
        private readonly TemplateResolver $templates,
        private readonly LoaCoverage $loaCoverage,
        private readonly LoaProvenance $loaProvenance,
        private readonly RollcallRoster $roster,
        private readonly SectionFireteams $fireteams,
        private readonly RollcallGuests $guests,
        private readonly GameRepository $games,
        private readonly GameServerRepository $servers,
        private readonly CrossSectionSightingRepository $sightings,
        private readonly MarkAttendanceHandler $makeups,
        private readonly UpcomingLeave $upcomingLeave,
        private readonly AutoExcused $autoExcused,
        private readonly UnitGuidonRepository $guidons,
        private readonly MissingGameIdentities $missingIdentities,
        private readonly AutomaticAttendance $automatic,
        private readonly RollcallCycleProps $cycle,
        private readonly PageAccess $pages,
        private readonly ChainOfCommand $chainOfCommand,
        private readonly WeekEvents $weekEvents,
        private readonly RollcallSetupGaps $setupGaps,
        private readonly MakeupPractices $makeupPractices,
        private readonly FirstWeek $firstWeek,
        private readonly TutorialSandbox $sandbox,
    ) {}

    /**
     * The rollcall of `$unit` for the requested week. Without a unit, everyone gets the week list of
     * the sections in their scope (Story 10.12: the list is the landing, a section leader included);
     * `?pick=1` is still accepted and reads the same.
     *
     * Without `?week`, a section opens on the week whose report is still due ({@see WeekOf::reporting()}) while
     * that section has not sent it: on the Saturday after a week ends, the leader lands on the week they still
     * have to finish, not on the new empty one. Once the report is sent, or the deadline passes, the bare URL
     * opens the running week. An explicit `?week` always wins, so "This week" still reaches the new week.
     * `portal.rollcall_opens_reporting_week` turns this off for the browser tests, whose clock cannot be set.
     */
    public function show(Request $request, ?int $unit = null): Response|RedirectResponse
    {
        $request->validate(['week' => ['nullable', 'date_format:Y-m-d']]);

        $user = $request->user();
        $currentWeek = WeekOf::start(CarbonImmutable::now());
        $weekStart = $this->requestedWeek($request->query('week'), $currentWeek);

        if ($weekStart->greaterThan(WeekOf::upcoming(CarbonImmutable::now()))) {
            return redirect()->route('rollcall.show', array_filter(['unit' => $unit]));
        }

        $scope = $this->scope->resolve($user);
        $sections = $this->units->sectionsAmong($scope);

        if ($unit === null) {
            $options = $this->pickerOptions($sections, $weekStart);

            return Inertia::render('Rollcall', [
                'section' => null,
                'sections' => $options,
                'week' => $this->weekProps($weekStart, $currentWeek),
                'weekRail' => $this->weekRail($sections, $currentWeek, $weekStart, $options),
                // Demo history is held (#115): the page says its figures include demo weeks (11DEC26).
                'demoHistory' => fn () => app(DemoHistoryRepository::class)->any(),
            ]);
        }

        // Scope first, so a unit outside it is a 403 whether or not it exists (AD-8).
        $section = $this->pages->rollcall($user, $unit, $scope)->orAbort();

        $reportingWeek = $this->firstWeek->clamp(WeekOf::reporting(CarbonImmutable::now()));

        if ($request->query('week') === null && config('portal.rollcall_opens_reporting_week') && $reportingWeek->lessThan($currentWeek) && ! $this->reports->isSentFor($section->id, $reportingWeek)) {
            return redirect()->route('rollcall.show', [...$request->query(), 'unit' => $section->id, 'week' => $reportingWeek->toDateString()]);
        }

        return Inertia::render('Rollcall', [
            'section' => $this->roster->section($section, $sections),
            // A section carries no guidon of its own, so the header shows its company's (or the nearest one above).
            'guidon' => $this->guidons->designsFor([$section], inherit: true)[$section->id],
            'sections' => $this->pickerOptions($sections, $weekStart),
            'week' => $this->weekProps($weekStart, $currentWeek),
            // Whether this viewer may mark, confirm or post here: command authority, not a staff grant, which only
            // reads (the handlers refuse the write either way). The page goes read-only when false.
            'canWrite' => $this->scope->writeScope($user)->contains($section->id),
            // Resolved on every request, never cached, so a company's edit or rollback reaches every section using that
            // template on its next load (3.11, AD-17). Marks are data; the template is only how they are written up.
            'template' => $this->templates->forUnit($section)->toArray(),
            // The templates this section may render from and its leader's pick (#375); picking is a write, so the page
            // offers it only with `canWrite`.
            'templatePicker' => $this->templates->pickerFor($section),
            // The live result images the post can embed (#641): the Signed RC and the Attended SP of this week, drawn
            // from the marks as they are when a fetch reaches the portal (a cache may reuse one for a minute). The unit's secret in the URL is what lets the forum load them.
            // With the section's patch (#757), which the post prints as `{{patch}}`: empty when no unit up the chain has one.
            'resultImages' => [...ResultImageUrls::for($section, $weekStart), 'patch' => app(SectionPatch::class)->url($section) ?? ''],
            // The section's chain of command up to its battalion, which the post prints as `{{coc}}`.
            'chainOfCommand' => $this->chainOfCommand->lines($section),
            // The week's events on the 7Cav calendar for the section's game (#751), read from the cache, which the post
            // prints as `{{events}}`: as the report froze them once it is sent.
            'events' => $this->eventsProps($section, $weekStart),
            // The make-up finder (0.9.0): the other sections' practices this Cav week that play the section's game, for a
            // trooper who owes a make-up. Once per page, the same for every trooper on it, and not read on a partial reload that leaves it out.
            'makeupPractices' => fn () => $this->makeupPractices->forSection($section),
            // What a make-up marked by hand may stand for this week (#661): the kinds the section's accountability options
            // count (and why not the others), the sections whose practice counts, and the week's calendar events.
            'makeupChoices' => fn () => app(MakeupSources::class)->choices($section, $weekStart),
            'report' => $this->reportProps($section, $weekStart),
            // Which roll call flow the week follows and whether its roll call was created (#703).
            'flow' => $this->cycle->flow($section, $weekStart),
            // The section's report notes and unaccounted reasons, which the new flow's close step writes (#703).
            'reportDraft' => $this->cycle->draft($section, $weekStart),
            // The week's training topic (#703): the weekly report's training subject, which the post prints.
            'training' => $this->cycle->training($section, $weekStart, $this->scope->writeScope($user)->contains($section->id)),
            // The topic of the section's last week that had one, which the Create step offers to reuse (0.9.0). Null once
            // this week's roll call is created.
            'lastTopic' => $this->cycle->lastTopic($section, $weekStart),
            ...$this->rosterProps($section, $weekStart, $currentWeek),
            'fireteams' => $this->fireteamProps($user, $section),
            // The section's approved airframes or vehicles (17DEC26): the list its platoon or a unit above keeps, and whether
            // this viewer may pick one for each trooper. Null when no unit up the chain has a list.
            'airframes' => app(SectionAirframes::class)->rollcallProps($section, $this->scope->activeViewAs($user) === null && $this->scope->commandsUnit($user, $section)),
            // A clock change where the platoon leader lives, this week or next (16NOV26): the slot to keep or move, and
            // whether this viewer may answer. Null when there is none.
            // Whether cavbot2 is configured (0.9.0): only then does the signatures step offer "Message on Discord" beside the
            // forum PM links. A leader without write scope never sees it either; the route refuses them the same.
            'discord' => app(MessageOnDiscordHandler::class)->available(),
            // Pings to sign (Epic 9, 9.1): the last ping to each trooper on this week's roll call, by trooper id, and the
            // troopers with no Discord account linked to their forum account. Null unless cavbot2 is configured, this is
            // the running week and the viewer may write here.
            'discordPings' => fn () => $this->discordPings($user, $section, $weekStart, $currentWeek),
            'clockChange' => ($notice = $this->clockChange->notice($section, $weekStart)) === null ? null : [...$notice, 'canConfirm' => $this->clockChange->mayConfirm($user, $section)],
            // The setup this section's roll call needs and does not have ({@see RollcallSetupGaps}), each with the code the
            // leader gives S6. Where it is fixed (`fix`) is for Admins only; everyone else gets null there.
            'setupGaps' => $this->setupGapProps($user, $section),
        ]);
    }

    /**
     * Autosave from the rollcall screen (3.8): a batch of per-trooper changes — a practice mark, a
     * rollcall signature, or both — written through the audited `MarkAttendance` Command, the one
     * writer of record (AD-16, AD-22). "Mark all present" is the same batch. Answers JSON, since
     * the page saves in the background and must keep the leader's input on a failure: 422 for a
     * batch nobody may record, 403 outside scope (AD-8), 409 with `locked` once the section's
     * report for the week has been sent (AD-12) — any batch, even an empty one. On success it
     * returns the at-risk flags recomputed by the KPI service (AD-21), so the review step reflects
     * the saved marks.
     */
    public function store(Request $request, int $unit, MarkAttendanceHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            'marks' => ['present', 'array', 'max:500'],
            'marks.*.trooper_id' => ['required', 'integer', 'distinct'],
            'marks.*.status' => ['nullable', Rule::in(array_map(fn (AttendanceStatus $s) => $s->value, [
                AttendanceStatus::Present, AttendanceStatus::Missed, AttendanceStatus::Excused, AttendanceStatus::Makeup,
            ]))],
            'marks.*.rollcall' => ['nullable', Rule::enum(RollcallSignature::class)],
            // What a make-up stands for (#661): required by the Command with `makeup`, checked there against the
            // section's accountability options and the week's practices and events.
            'marks.*.makeup' => ['nullable', 'array'],
            'marks.*.makeup.kind' => ['required_with:marks.*.makeup', Rule::enum(MakeupKind::class)],
            'marks.*.makeup.section_id' => ['nullable', 'integer'],
            'marks.*.makeup.event_id' => ['nullable', 'integer'],
            'marks.*.makeup.note' => ['nullable', 'string', 'max:500'],
            'marks.*.makeup.confirmed' => ['nullable', Rule::in([MakeupBasis::CONFIRMED_S7, MakeupBasis::CONFIRMED_GRADUATION_POST])],
            'marks.*.makeup.link' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $weekStart = $this->requestedWeek($request->input('week'), WeekOf::start(CarbonImmutable::now()));

        if ($weekStart->greaterThan(WeekOf::start(CarbonImmutable::now()))) {
            return response()->json(['message' => 'A future week cannot be marked yet.'], 422);
        }

        try {
            $marks = array_map(fn (array $mark) => new AttendanceMark(
                trooperId: (int) $mark['trooper_id'],
                status: isset($mark['status']) ? AttendanceStatus::from($mark['status']) : null,
                rollcall: isset($mark['rollcall']) ? RollcallSignature::from($mark['rollcall']) : null,
                makeup: ($mark['status'] ?? null) === AttendanceStatus::Makeup->value ? MakeupBasis::fromInput($mark['makeup'] ?? null) : null,
            ), $request->input('marks', []));

            // Scope is checked first, by the handler: a unit outside it — existing or not — is a
            // 403, so ids beyond the leader's scope are not probeable (AD-8).
            $handler->handle($request->user(), new MarkAttendance($unit, $weekStart, ...$marks));
        } catch (MarkAttendanceForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidAttendanceMarkException $e) {
            // `rejected` names the troopers the batch was refused for, and `reason` why: moved out of
            // the section since the page loaded (`not_placed`), or on leave that covers the week
            // (`loa_covered`, a leave synced after the page loaded). The screen keeps saving everyone
            // else's marks, and a covered trooper's signature.
            return response()->json(['message' => $e->getMessage(), 'rejected' => $e->trooperIds, 'reason' => $e->reason], 422);
        } catch (RollcallWeekLockedException $e) {
            // The week's report was sent (AD-12), perhaps while this screen was open. A 409 with
            // `locked`, not a 422: no trooper can be dropped to make the batch acceptable, so the
            // screen stops saving and shows the week read-only instead of retrying.
            return response()->json(['message' => $e->getMessage(), 'locked' => true], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error saving this change. Try again in a moment.'], 500);
        }

        // The marks are committed. The at-risk and owed make-up refresh is a convenience on top: if it fails, the
        // save still answers as saved — never as failed, which would make the screen resend it.
        try {
            $followUps = $this->followUps($this->units->find($unit), $weekStart);
        } catch (Throwable $e) {
            report($e);
            $followUps = ['atRisk' => null, 'makeupOwed' => null];
        }

        // A practice-mark save clears the confirmation (7.8); the screen takes the state from here
        // rather than guessing, so a refused save cannot leave the badge wrong.
        try {
            $confirmation = ['confirmation' => $this->confirmationProps($this->practices->find($unit, $weekStart))];
        } catch (Throwable $e) {
            report($e);
            $confirmation = [];
        }

        return response()->json([
            'savedAt' => CarbonImmutable::now()->toIso8601String(),
            ...$followUps,
            ...$confirmation,
        ]);
    }

    /**
     * The leader has posted the week's BBCode to the forum thread and says so (3.10). The portal
     * itself never posts (AD-20); this only records when, and who, through the audited
     * `MarkRollcallPosted` Command. Marking again after edits is allowed — the latest wins. A week
     * whose report was sent is refused with a 409 and `locked`, like the other rollcall writes (AD-12).
     */
    public function posted(Request $request, int $unit, MarkRollcallPostedHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            // The forum thread it was posted in (#703): optional, and only a link on the forum itself.
            'thread_url' => ['nullable', 'string', 'max:500', 'url:https', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || parse_url($value, PHP_URL_HOST) !== parse_url((string) config('services.sevencav.base_url'), PHP_URL_HOST)) {
                    $fail('Paste the link to the roll call thread on the forum.');
                }
            }],
            // Take the recorded link away: a link to the wrong place, or to a thread since deleted.
            'clear_thread' => ['sometimes', 'boolean'],
        ], ['thread_url.url' => 'Paste the link to the roll call thread on the forum.']);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $currentWeek = WeekOf::start(CarbonImmutable::now());
        $weekStart = $this->requestedWeek($request->input('week'), $currentWeek);

        // Next week's roll call may go up early; further ahead may not.
        if ($weekStart->greaterThan(WeekOf::upcoming(CarbonImmutable::now()))) {
            return response()->json(['message' => 'Only next week\'s roll call can be posted early.'], 422);
        }

        try {
            $practice = $handler->handle($request->user(), new MarkRollcallPosted(
                $unit,
                $weekStart,
                $request->filled('thread_url') ? trim((string) $request->input('thread_url')) : null,
                $request->boolean('clear_thread'),
            ));
        } catch (MarkRollcallPostedForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidAttendanceMarkException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (RollcallWeekLockedException $e) {
            return response()->json(['message' => $e->getMessage(), 'locked' => true], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error marking the roll call posted. Try again in a moment.'], 500);
        }

        return response()->json(['posted' => $this->postedProps($practice)]);
    }

    /**
     * Unticking "I edited the forum post" (#766): puts back the posted stamp the tick replaced, one audited Command.
     * Answers the stamp now on record (null when the tick was the first), or a 409 with `locked` once the report is sent.
     */
    public function unposted(Request $request, int $unit, UndoRollcallPostedHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), ['week' => ['required', 'date_format:Y-m-d']]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $weekStart = $this->requestedWeek($request->input('week'), WeekOf::start(CarbonImmutable::now()));

        try {
            $practice = $handler->handle($request->user(), new UndoRollcallPosted($unit, $weekStart));
        } catch (MarkRollcallPostedForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidAttendanceMarkException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (RollcallWeekLockedException $e) {
            return response()->json(['message' => $e->getMessage(), 'locked' => true], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error undoing the posted mark. Reload to see whether it was undone.'], 500);
        }

        return response()->json(['posted' => $this->postedProps($practice)]);
    }

    /**
     * "Count this week" and "Excuse again" on a trooper's automatically excused week (13DEC26), through the audited
     * `CountExcusedWeek` Command: `count` true counts the week like any other, false excuses it again. Answers the
     * trooper's `excused` and `autoExcused` as the page reads them, a 403 outside the section's write scope or while
     * viewing as someone, a 422 for a trooper not on the roll call or a week not excused automatically, and a 409 with
     * `locked` once the week's report is sent (AD-12).
     */
    public function excused(Request $request, int $unit, CountExcusedWeekHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            'trooper_id' => ['required', 'integer'],
            'count' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $weekStart = $this->requestedWeek($request->input('week'), WeekOf::start(CarbonImmutable::now()));
        $trooperId = (int) $request->input('trooper_id');

        try {
            $handler->handle($request->user(), new CountExcusedWeek($unit, $trooperId, $weekStart, $request->boolean('count')));
        } catch (CountExcusedWeekForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidAttendanceMarkException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (RollcallWeekLockedException $e) {
            return response()->json(['message' => $e->getMessage(), 'locked' => true], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error changing the excused week. Reload to see whether it changed.'], 500);
        }

        $detail = $this->autoExcused->detailsFor([$trooperId], $weekStart)[$trooperId] ?? null;

        return response()->json([
            'excused' => $detail !== null && ! $detail['counted'] ? $detail['reason'] : null,
            'autoExcused' => $detail,
        ]);
    }

    /**
     * The leader confirms the practice's marks as reviewed (Story 7.8): one audited Command,
     * scope-gated (AD-8). Marking it again re-stamps. Answers the confirmation for the badge, or a
     * 409 with `locked` once the section's report for the week has been sent (AD-12).
     * `confirmedAt` is the confirmation the screen showed (null for none): one the leader never
     * saw is answered back as it is rather than stamped over. Without it, every request re-stamps.
     */
    public function confirm(Request $request, int $unit, ConfirmSectionPracticeHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            'confirmedAt' => ['nullable', 'date'],
            'held' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $currentWeek = WeekOf::start(CarbonImmutable::now());
        $weekStart = $this->requestedWeek($request->input('week'), $currentWeek);

        if ($weekStart->greaterThan($currentWeek)) {
            return response()->json(['message' => 'A future week cannot be confirmed yet.'], 422);
        }

        try {
            $seen = match (true) {
                ! $request->exists('confirmedAt') => false,
                $request->input('confirmedAt') === null => null,
                default => CarbonImmutable::parse($request->input('confirmedAt'))->toDateTimeImmutable(),
            };
            $practice = $handler->handle($request->user(), new ConfirmSectionPractice($unit, $weekStart, $seen, $request->boolean('held', true)));
        } catch (ConfirmSectionPracticeForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (ConfirmPracticeRefusedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (InvalidAttendanceMarkException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (RollcallWeekLockedException $e) {
            return response()->json(['message' => $e->getMessage(), 'locked' => true], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error confirming the practice. Try again in a moment.'], 500);
        }

        return response()->json(['confirmation' => $this->confirmationProps($practice)]);
    }

    /**
     * "Try again" on the telemetry-unavailable banner (Story 7.9): queue a fresh capture of the
     * practice, as the leader, through {@see RequestPracticeCaptureHandler}. Answers 202 once it is
     * queued — the run is asynchronous (AD-23), so the screen polls the practice's state. A refusal
     * is spoken, never swallowed: 403 outside scope, 422 when nothing could be attempted or the
     * practice has no failed capture to retry (with the reason), 409 with `locked` for a week whose
     * report was sent, 429 with `retryAfter` when it was asked a moment ago. The route is also
     * throttled per user (`throttle:practice-capture`), since every queued run reads an external API.
     */
    public function retryCapture(Request $request, int $unit, RequestPracticeCaptureHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), ['week' => ['required', 'date_format:Y-m-d']]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $currentWeek = WeekOf::start(CarbonImmutable::now());
        $weekStart = $this->requestedWeek($request->input('week'), $currentWeek);

        if ($weekStart->greaterThan($currentWeek)) {
            return response()->json(['message' => 'A future week cannot be captured yet.'], 422);
        }

        if (WeekOf::isBeforeFloor($weekStart)) {
            return response()->json(['message' => 'That week is too far back to capture.'], 422);
        }

        try {
            $capture = $handler->handle($request->user(), new RequestPracticeCapture($unit, $weekStart));
        } catch (CaptureRetryForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (CaptureRetryThrottledException $e) {
            return response()->json(['message' => $e->getMessage(), 'retryAfter' => $e->retryAfter], 429);
        } catch (CaptureRetryRefusedException|InvalidAttendanceMarkException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (RollcallWeekLockedException $e) {
            return response()->json(['message' => $e->getMessage(), 'locked' => true], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error requesting the capture. Try again in a moment.'], 500);
        }

        try {
            CaptureSectionPracticeJob::dispatch($capture);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The capture could not be queued. Try again in a moment, or mark attendance by hand.'], 500);
        }

        return response()->json(['queued' => true], 202);
    }

    /**
     * A leader links an unmatched player to the trooper they chose (Story 7.7, AD-19): the identity
     * is written and the trooper pre-marked present through audited Commands, scope-gated inside
     * the handler (AD-8). Answers JSON for the drawer: the trooper's resulting mark (a manual one is
     * kept, so `marked` can be false) and the refreshed at-risk flags. 422 carries the readable
     * reason inline — including "Already linked to <trooper> on <game>". A trooper who already holds
     * another identity on that game is a 422 with `reason: has_other_identity` and that identity in
     * `current`, which the drawer turns into "replace or cancel"; the leader's "Replace" sends the
     * same request again with `replace: true` and `replacing`, the platform id it was shown (#176).
     * If the trooper's identity changed since, the answer is the same 422 with the new `current`,
     * and the drawer asks again; `replace` without `replacing` is refused by validation.
     *
     * A trooper from outside the section (0.9.0) is listed as a guest at the practice: the answer then carries `outside`,
     * their name, the guest row in the Guests list's shape with what became of their make-up, `guestAdded` (whether
     * this link made the entry, so its Undo removes only that) or `notGuest`, the sentence that says why they were
     * linked but not listed.
     */
    public function linkUnmatched(Request $request, int $unit, LinkUnmatchedPlayerHandler $handler, RollcallGuests $guestRows): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            'platform' => ['required', 'string', 'exists:games,slug'],
            'platform_id' => ['required', 'string', 'max:255'],
            'trooper_id' => ['required', 'integer'],
            'replace' => ['sometimes', 'boolean'],
            // A replace must say which identity it replaces (the one the leader was shown), so a
            // change since the question is caught instead of overwritten. Without it the request is
            // refused outright: a client that cannot say what it replaces must not replace anything.
            'replacing' => ['required_if_accepted:replace', 'string', 'max:255'],
        ], [
            'replacing.required_if_accepted' => 'This replace does not say which ID it replaces, so nothing was changed. Reload the page and link the player again.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $weekStart = $this->requestedWeek($request->input('week'), WeekOf::start(CarbonImmutable::now()));
        // Checked by `exists` above; a game deleted since is a 404, answered before the try below would call it a 500.
        $game = $this->games->findBySlug($request->input('platform')) ?? abort(404);
        $trooperId = (int) $request->input('trooper_id');

        // The trooper's mark before the link, so the screen can offer an Undo that puts back an automatic `missed`.
        try {
            $before = $this->practices->find($unit, $weekStart);
            $before = $before ? $this->attendance->forPractice($before)->firstWhere('trooper_id', $trooperId) : null;
        } catch (Throwable $e) {
            report($e);
            $before = null;
        }

        try {
            $result = $handler->handle($request->user(), new LinkUnmatchedPlayer(
                $unit, $weekStart, $game, $request->input('platform_id'), $trooperId, $request->boolean('replace'),
                $request->boolean('replace') ? $request->input('replacing') : null,
            ));
        } catch (GameIdentityForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (UnmatchedPlayerResolutionException $e) {
            return response()->json(array_filter(
                ['message' => $e->getMessage(), 'reason' => $e->reason, 'current' => $e->current],
                fn ($value) => $value !== null,
            ), 422);
        } catch (GameRetiredException|InvalidGameIdentityException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (GameIdentityLinkException) {
            return response()->json(['message' => $this->collisionMessage($game, $request->input('platform_id'))], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error linking this player. Reload to see whether the link was saved, and check their mark.'], 500);
        }

        // The link and the mark are committed; what follows only refreshes the screen, so a failure
        // here is reported and answered as saved, never as a failed link the leader would repeat.
        try {
            $practice = $this->practices->find($unit, $weekStart);
            $mark = $practice ? $this->attendance->forPractice($practice)->firstWhere('trooper_id', $trooperId) : null;
        } catch (Throwable $e) {
            report($e);
            $mark = null;
        }

        try {
            $atRisk = $this->atRisk($this->units->find($unit), $weekStart);
        } catch (Throwable $e) {
            report($e);
            $atRisk = null;
        }

        $outside = [];

        if ($result->outside) {
            try {
                $guestTrooper = $this->troopers->find($trooperId);
                $outside = [
                    'outside' => true,
                    'trooperName' => $guestTrooper?->display_name,
                    'guest' => $result->guest === null || $guestTrooper === null ? null : $guestRows->one($result->guest->sighting, $guestTrooper),
                    'makeup' => $result->guest?->makeup,
                    'guestAdded' => $result->guestAdded,
                    'notGuest' => $result->notGuest,
                ];
            } catch (Throwable $e) {
                report($e);
                $outside = ['outside' => true, 'guestAdded' => $result->guestAdded, 'notGuest' => $result->notGuest];
            }
        }

        return response()->json([
            'marked' => $result->marked > 0,
            'trooper' => ['id' => $trooperId, 'status' => $mark?->status?->value, 'source' => $mark?->source?->value],
            // What the mark was before the link: an Undo puts an automatic `missed` back, and leaves anything else unmarked.
            'before' => ['status' => $before?->status?->value, 'source' => $before?->source?->value],
            'atRisk' => $atRisk,
            ...$outside,
        ]);
    }

    /**
     * A leader undoes a link they made from the unmatched list: the player is unmatched again, the trooper keeps the ID
     * they had before (`replaced`) or none, and the attended mark the link gave goes back to what it was, unless anyone
     * changed it since. Audited through the same writers as the link.
     */
    public function unlinkUnmatched(Request $request, int $unit, UndoUnmatchedLinkHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            'platform' => ['required', 'string', 'exists:games,slug'],
            'platform_id' => ['required', 'string', 'max:255'],
            'trooper_id' => ['required', 'integer'],
            'replaced' => ['nullable', 'string', 'max:255'],
            'clear_mark' => ['sometimes', 'boolean'],
            'restore_missed' => ['sometimes', 'boolean'],
            'remove_guest' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $weekStart = $this->requestedWeek($request->input('week'), WeekOf::start(CarbonImmutable::now()));
        $game = $this->games->findBySlug($request->input('platform')) ?? abort(404);
        $trooperId = (int) $request->input('trooper_id');

        try {
            $cleared = $handler->handle($request->user(), new UndoUnmatchedLink(
                $unit, $weekStart, $game, $request->input('platform_id'), $trooperId, $request->input('replaced'),
                $request->boolean('clear_mark'), $request->boolean('restore_missed'), $request->boolean('remove_guest'),
            ));
        } catch (GameIdentityForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (UnmatchedPlayerResolutionException|GameRetiredException|InvalidGameIdentityException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (GameIdentityLinkException) {
            return response()->json(['message' => $this->collisionMessage($game, (string) $request->input('replaced'))], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error undoing this link. Reload to see whether it was undone, and check their mark.'], 500);
        }

        try {
            $practice = $this->practices->find($unit, $weekStart);
            $mark = $practice ? $this->attendance->forPractice($practice)->firstWhere('trooper_id', $trooperId) : null;
            $atRisk = $this->atRisk($this->units->find($unit), $weekStart);
        } catch (Throwable $e) {
            report($e);
            $mark = null;
            $atRisk = null;
        }

        return response()->json([
            'cleared' => $cleared,
            'trooper' => ['id' => $trooperId, 'status' => $mark?->status?->value, 'source' => $mark?->source?->value],
            'atRisk' => $atRisk,
        ]);
    }

    /**
     * A leader dismisses an unmatched player as not-a-member (Story 7.7): one audited Command,
     * scope-gated (AD-8). The player stays off this and later unmatched lists until linked.
     */
    public function dismissUnmatched(Request $request, int $unit, DismissUnmatchedPlayerHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            'platform' => ['required', 'string', 'exists:games,slug'],
            'platform_id' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $weekStart = $this->requestedWeek($request->input('week'), WeekOf::start(CarbonImmutable::now()));
        $game = $this->games->findBySlug($request->input('platform')) ?? abort(404);

        try {
            $handler->handle($request->user(), new DismissUnmatchedPlayer($unit, $weekStart, $game, $request->input('platform_id')));
        } catch (GameIdentityForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (UnmatchedPlayerResolutionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error dismissing this player. Try again in a moment.'], 500);
        }

        return response()->json(['dismissed' => true]);
    }

    /**
     * A leader undoes a dismissal (#176): the toast's Undo and the drawer's "Dismissed" list both
     * land here. One audited Command, scope-gated like the dismissal (AD-8); the player is listed
     * again on this practice and later ones. A player who is not dismissed is a 422 with the reason.
     */
    public function restoreUnmatched(Request $request, int $unit, RestoreDismissedPlayerHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            'platform' => ['required', 'string', 'exists:games,slug'],
            'platform_id' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $weekStart = $this->requestedWeek($request->input('week'), WeekOf::start(CarbonImmutable::now()));
        $game = $this->games->findBySlug($request->input('platform')) ?? abort(404);

        try {
            $handler->handle($request->user(), new RestoreDismissedPlayer($unit, $weekStart, $game, $request->input('platform_id')));
        } catch (GameIdentityForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (UnmatchedPlayerResolutionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error undoing this dismissal. Try again in a moment.'], 500);
        }

        return response()->json(['restored' => true]);
    }

    /**
     * "Already linked to SGT Ortega.M on Hell Let Loose." — the owner is named so the leader knows
     * whose row to fix (as on the link-identity screen, 7.2).
     */
    private function collisionMessage(Game $game, string $platformId): string
    {
        $owner = $this->identities->findByPlatformId($game, trim($platformId));
        $name = $owner === null ? null : $this->troopers->find($owner->trooper_id)?->display_name;

        return 'Already linked to '.($name ?? 'another trooper')." on {$game->name}.";
    }

    /**
     * `threadUrl` is the forum thread it was posted in, when the leader gave it (#703). `check` is what the reply reader
     * last found about the post in that thread ({@see RollcallPostCheck}): `status` null before the first read, `found`,
     * or a flag with its `detail`, and `at` when it was read. Null with no thread link, as nothing is read then.
     *
     * @return array{at: string, by: ?string, threadUrl: ?string, canUndo: bool, check: ?array{status: ?string, detail: ?string, at: ?string}}|null
     */
    private function postedProps(?SectionPractice $practice): ?array
    {
        if ($practice?->rollcall_posted_at === null) {
            return null;
        }

        return [
            'at' => $practice->rollcall_posted_at->toIso8601String(),
            'by' => $practice->rollcallPostedBy?->username,
            'threadUrl' => $practice->rollcall_thread_url,
            // Whether unticking "I edited the forum post" can put back the stamp this one replaced (#766).
            'canUndo' => is_array($practice->rollcall_post_undo) && ($practice->rollcall_post_undo['at'] ?? null) !== null,
            'check' => blank($practice->rollcall_thread_url) ? null : [
                'status' => $practice->rollcall_post_check?->value,
                'detail' => $practice->rollcall_post_check_detail,
                'at' => $practice->rollcall_post_checked_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array{at: string, by: ?string, held: bool}|null
     */
    private function confirmationProps(?SectionPractice $practice): ?array
    {
        if ($practice?->confirmed_at === null) {
            return null;
        }

        return ['at' => $practice->confirmed_at->toIso8601String(), 'by' => $practice->confirmedBy?->username, 'held' => ! $practice->not_held];
    }

    private function requestedWeek(?string $week, CarbonImmutable $currentWeek): CarbonImmutable
    {
        return $week === null ? $currentWeek : WeekOf::start(CarbonImmutable::createFromFormat('!Y-m-d', $week, 'UTC'));
    }

    /**
     * The section's report for the week shown, for the deadline banner: when it falls due (AD-11,
     * `WeekOf::reportDue`), whether it is sent, where to write it, and when an unsent one stops
     * being called overdue: once the week leaves the KPI window ({@see KpiService::WINDOW_WEEKS}
     * Cav weeks, the current one included).
     *
     * @return array{due: string, overdueUntil: string, sent: bool, notDue: bool, href: string}
     */
    private function reportProps(Unit $section, CarbonImmutable $weekStart): array
    {
        $report = $this->reports->find($section->id, $weekStart);

        return [
            'due' => WeekOf::reportDue($weekStart)->toIso8601String(),
            'overdueUntil' => WeekOf::next($weekStart, KpiService::WINDOW_WEEKS)->toIso8601String(),
            'sent' => $report?->status === WeeklyReportStatus::Sent,
            // Sent and reopened with Edit report (#1021): the roll call is open again, but the report's notes and reasons
            // are changed on the report page and go with its re-send, so the close step shows them read-only.
            'editing' => ReportEditWindow::isEditing($report),
            // Before the portal was in use ({@see FirstWeek}): never due, so no deadline notice.
            'notDue' => $this->firstWeek->isBefore($weekStart),
            'href' => route('reports.show', ['unit' => $section->id, 'week' => $weekStart->toDateString()]),
        ];
    }

    /**
     * The week's calendar events ({@see WeekEvents::forSection()}), with `frozen` set once the week's report is sent and
     * keeps the ones it had, so a change on the calendar after the send does not change the post. A report sent before
     * it kept them, and a reopened one, lists them as they are now.
     *
     * @return array<string, mixed>
     */
    private function eventsProps(Unit $section, CarbonImmutable $weekStart): array
    {
        $report = $this->reports->find($section->id, $weekStart);

        if (ReportEditWindow::isFrozen($report) && is_array($report->calendar_events)) {
            return [...$report->calendar_events, 'frozen' => true];
        }

        return [...$this->weekEvents->forSection($section, $weekStart), 'frozen' => false];
    }

    /**
     * The picker's sections ({@see RollcallRoster::options()}), each with where its rollcall stands for the week: the
     * progress counts, and for the week list (Story 10.12) who leads the section (`leader`, null with nobody in the
     * billet), when practice starts (`practiceAt`, null with no slot or a cancelled week), the signed and marked tallies and the stage the week's cycle is at ({@see self::stage()}).
     *
     * @param  Collection<int, Unit>  $sections
     * @return list<array<string, mixed>>
     */
    private function pickerOptions(Collection $sections, CarbonImmutable $weekStart): array
    {
        // Where each section's rollcall stands for the week, so the picker can say which still
        // need work: the counts the home step matrix reads, one query for every section listed. A
        // trooper whose leave covers the week has nothing to sign or mark (3.4): the one LOA
        // definition says who (AD-21), as on the rollcall screen. Counted over each rollcall's own
        // troopers: for a week that has ended, the ones it ended with (the 2026-10-29 audit).
        $ids = $sections->modelKeys();
        $rollcalls = $this->troopers->onRollcalls($ids, $weekStart);
        // An automatic Excused (a first week after a transfer or joining) has nothing to chase either.
        $covered = [...array_keys(array_filter(
            $this->loaCoverage->forTroopers(array_keys($rollcalls->sections), $weekStart),
            fn (LoaCover $cover) => $cover->isCovered(),
        )), ...array_keys($this->autoExcused->forTroopers(array_keys($rollcalls->sections), $weekStart))];
        $progress = $this->attendance->weekProgress($ids, $weekStart, $covered, $rollcalls->asPlaced ? $rollcalls->sections : null);
        $practices = $this->practices->forSections($ids, $weekStart);
        $slots = $this->schedule->slotsOf($ids);
        $closed = $this->closedSections($ids, $weekStart);
        // Late only once the report is overdue (2359Z the Saturday after the week), not all through reporting Saturday
        // (Story 10.12 review findings).
        $ended = WeekOf::reportDue($weekStart)->lessThan(CarbonImmutable::now());
        // Who leads each section, named under it on the week list (Story 10.12 review): the trooper its billet maps to.
        $leaders = $this->commands->commandersOf($ids);
        // A section with no practice row yet takes the week's own flow: read once, not once per section.
        $weekFlow = RollcallFlow::forWeek($weekStart);

        return array_map(function (array $option) use ($progress, $practices, $slots, $closed, $ended, $weekStart, $leaders, $weekFlow) {
            $week = $progress->get($option['id']);
            $practice = $practices->get($option['id']);
            $strength = $week?->strength ?? 0;
            $onLoa = $week?->onLoa ?? 0;
            $unsigned = $week?->unsigned ?? 0;
            $unmarked = $week === null ? 0 : $week->strength - $week->marked;
            // The three-step flow has no create or post step, so its week is open from the start.
            $v1 = ($practice === null ? $weekFlow : (int) $practice->flow_version) === RollcallFlow::V1;
            $created = $v1 || $practice?->rollcall_created_at !== null;

            return [
                ...$option,
                'progress' => [
                    'strength' => $strength,
                    'onLoa' => $onLoa,
                    'unsigned' => $unsigned,
                    'unmarked' => $unmarked,
                    'started' => $week !== null && ($week->signed > 0 || $week->marked > $week->onLoa),
                    'posted' => $week?->postedAt !== null,
                    // The reply reader found something wrong with the post in the linked thread ({@see RollcallPostCheck}).
                    'postFlagged' => $practice?->rollcall_posted_at !== null && $practice->rollcall_post_check?->flagged() === true,
                ],
                'leader' => $leaders->get($option['id'])?->display_name,
                'practiceAt' => $this->practiceStart($practice, $slots[$option['id']] ?? null, $weekStart)?->toIso8601String(),
                // Out of those with something to sign or mark: a trooper on leave counts as neither.
                'signed' => $strength > $onLoa ? [$strength - $onLoa - $unsigned, $strength - $onLoa] : null,
                'marked' => $strength > $onLoa ? [max(0, $strength - $onLoa - $unmarked), $strength - $onLoa] : null,
                'stage' => self::stage(in_array($option['id'], $closed, true), $created, $v1 || $week?->postedAt !== null, $ended, $unsigned + $unmarked === 0),
                // Nobody on its roll call and nothing started or sent for the week: the week list folds it away and the
                // rail does not count it as needing action (11DEC26), as the report roll-up leaves out an empty section.
                'empty' => $strength === 0 && $practice === null && ! in_array($option['id'], $closed, true),
            ];
        }, $this->roster->options($sections));
    }

    /**
     * Where a section's week stands on the week list (Story 10.12): `closed` once its report is sent, `not_created`
     * before a flow 2 roll call is created, `created` until it is marked posted, `late` once the week ended without
     * closing, `ready` when everyone has signed and is marked, else `open`.
     */
    private static function stage(bool $closed, bool $created, bool $posted, bool $ended, bool $settled): string
    {
        return match (true) {
            $closed => 'closed',
            ! $created => 'not_created',
            ! $posted && ! $ended => 'created',
            $ended => 'late',
            $settled => 'ready',
            default => 'open',
        };
    }

    /**
     * When the week's practice starts, from the one-off move or the slot as it stands now; null with no slot or a
     * cancelled week. The list only names it: the roll call itself reads the slot the week had ({@see PracticeSchedule}).
     *
     * @param  array{weekday: int, startMinute: int}|null  $slot
     */
    private function practiceStart(?SectionPractice $practice, ?array $slot, CarbonImmutable $weekStart): ?CarbonImmutable
    {
        if ($practice?->replaced_by_ftx_id !== null && $practice->slot_moved_to !== null) {
            return CarbonImmutable::instance($practice->slot_moved_to)->utc();
        }
        if ($practice?->slot_cancelled === true) {
            return null;
        }
        if ($practice?->slot_moved_to !== null) {
            return CarbonImmutable::instance($practice->slot_moved_to)->utc();
        }

        return $slot === null ? null : PracticeWindow::inWeek($weekStart, $slot['weekday'], $slot['startMinute'])->start;
    }

    /**
     * The sections of `$ids` whose report for the week is sent and not reopened for an edit: the week is closed. A demo
     * report closes it only when `$withDemo` (the week rail, which asks only whether anything is left to do).
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function closedSections(array $ids, CarbonImmutable $weekStart, bool $withDemo = false): array
    {
        return $this->reports->forUnits($ids, $weekStart)
            ->filter(fn ($report) => ReportEditWindow::isFrozen($report) && ($withDemo || ! $report->is_demo))
            ->keys()
            ->all();
    }

    /**
     * The rail of weeks beside the week list (Story 10.12): this week and the four before it, newest first, each with
     * how many sections still need something. This week counts the sections not yet ready to close; an earlier week
     * the ones whose report is not sent. It replaces the unfinished-week flags the week arrows carried.
     *
     * @param  Collection<int, Unit>  $sections
     * @param  list<array<string, mixed>>  $selected  the options of `$selectedWeek`, reused when it is this week
     * @return list<array{date: string, needs: int, current: bool, overdue: bool}>
     */
    private function weekRail(Collection $sections, CarbonImmutable $currentWeek, CarbonImmutable $selectedWeek, array $selected): array
    {
        $rail = [];

        for ($back = 0; $back < 5; $back++) {
            $week = $currentWeek->subWeeks($back);

            if (WeekOf::isBeforeFloor($week)) {
                break;
            }

            if ($back > 0 && $this->firstWeek->isBefore($week)) {
                // Before the portal was in use: nothing was due, so nothing is owed or late.
                $rail[] = ['date' => $week->toDateString(), 'needs' => 0, 'current' => false, 'overdue' => false];

                continue;
            }

            if ($back === 0) {
                $options = $week->equalTo($selectedWeek) ? $selected : $this->pickerOptions($sections, $week);
                $needs = count(array_filter($options, fn (array $option) => ! $option['empty'] && ! in_array($option['stage'], ['ready', 'closed'], true)));
            } else {
                // Only the sections that existed by the week's end owe it, and a week a demo report closed is done
                // (review findings). A section nobody was on the roll call of owes nothing (11DEC26).
                $existing = $sections->filter(fn (Unit $section) => $section->created_at === null || $section->created_at->lessThan($week->addWeek()))->modelKeys();
                $manned = array_values(array_unique($this->troopers->onRollcalls($existing, $week)->sections));
                $closed = $this->closedSections($existing, $week, withDemo: true);
                $owing = array_values(array_unique([...array_intersect($existing, $manned), ...$closed]));
                $needs = count($owing) - count($closed);
            }

            // A past week is overdue only once its report is: last week is still due through reporting Saturday.
            $rail[] = ['date' => $week->toDateString(), 'needs' => $needs, 'current' => $back === 0, 'overdue' => $back > 0 && WeekOf::reportDue($week)->lessThan(CarbonImmutable::now())];
        }

        return $rail;
    }

    /**
     * {@see RollcallRoster::week()}, plus whether the week is older than the week floor.
     *
     * @return array<string, mixed>
     */
    private function weekProps(CarbonImmutable $weekStart, CarbonImmutable $currentWeek): array
    {
        return [
            ...$this->roster->week($weekStart, $currentWeek),
            // The week whose report is still due: the page names a week explicitly in its links while this is not
            // the running week, since the bare URL may open this one instead.
            'reporting' => $this->firstWeek->clamp(WeekOf::reporting(CarbonImmutable::now()))->toDateString(),
            // Older than the week floor: shown read-only, every write for it is refused.
            'beforeFloor' => WeekOf::isBeforeFloor($weekStart),
        ];
    }

    /**
     * The section's troopers with this week's marks, last week's practice marks (the pre-fill
     * suggestion, 3.7), each trooper's leave for the week from `LoaCoverage` (3.4, 4.4), the at-risk
     * flags from the shared KPI service (AD-21), and when the roster and the leave data they come
     * from were last synced (AD-20). The rows come from {@see RollcallRoster}, which the template
     * editor's preview of a real section reads too; the leave and the attendance strip are added here.
     *
     * @return array<string, mixed>
     */
    private function rosterProps(Unit $section, CarbonImmutable $weekStart, CarbonImmutable $currentWeek): array
    {
        $week = $this->roster->forWeek($section, $weekStart);
        $practice = $week->practice;
        $trooperIds = array_column($week->troopers, 'id');
        $history = $this->history(collect($trooperIds), $weekStart);
        $lastSync = $this->rosterSync->current();
        // The one LOA definition (4.4, AD-21), the same the Command refuses a practice mark by: a covered trooper's
        // status is derived as `loa`, so the screen locks the row and never sends one for them (3.4).
        $covers = $this->loaCoverage->forTroopers($trooperIds, $weekStart);
        // Leave starting the week after this one, for the leader planning the next practice (read-only).
        $leaveFrom = $this->upcomingLeave->startingAfter($trooperIds, $weekStart);
        // The automatic Excused of a first week after a transfer or joining (2026-10-30), with why and since when, and
        // whether a leader counted the week anyway ("Count this week", 13DEC26). Only a default: the screen shows it on
        // whichever of the two facts nobody recorded, and a leader's choice wins.
        $autoExcused = $this->autoExcused->detailsFor($trooperIds, $weekStart);
        // The game each trooper placed here has no identity linked for, so the capture cannot see them; read-only.
        $missingGame = $this->missingIdentities->placedIn([$section->id]);
        // The section, when it needs a slot and has none (#392), with whether its game is read automatically.
        $slotMissing = $this->sectionsWithoutSlot->among([$section->id]);

        return [
            'troopers' => array_map(fn (array $row) => [
                ...$row,
                // `LoaCover::toArray()` for a trooper with leave this week (covered or needs review), the badge's
                // shape; null with none. A leave that needs review derives no status, so that row stays markable.
                'loa' => $covers[$row['id']]->hasLeave() ? $covers[$row['id']]->toArray() : null,
                'leaveFrom' => $leaveFrom[$row['id']] ?? null,
                // `recruit` or `transfer` while the week is excused automatically, null otherwise (a counted week too).
                'excused' => isset($autoExcused[$row['id']]) && ! $autoExcused[$row['id']]['counted'] ? $autoExcused[$row['id']]['reason'] : null,
                // `AutoExcused::detailsFor()`'s {reason, on, counted, countedBy}, counted or not, for the reason line and
                // its Count this week / Excuse again; null when the portal excuses nothing this week.
                'autoExcused' => $autoExcused[$row['id']] ?? null,
                'history' => $history[$row['id']],
                'missingGame' => ($missingGame[$row['id']] ?? null)?->name,
                // The game's slug, for linking an identity from the row (Story 10.13).
                'missingPlatform' => ($missingGame[$row['id']] ?? null)?->slug,
                // Whether that game's server is read automatically; the warning leaves out what the capture misses when not.
                'missingGameAutomatic' => isset($missingGame[$row['id']]) && $this->automatic->reads($missingGame[$row['id']]),
            ], $week->troopers),
            'priorWeekMarked' => $week->priorWeekMarked,
            // Where the leave data comes from and how fresh it is (4.3, AD-20), shown with every LOA badge.
            'loaSync' => $this->loaProvenance->current()->toArray(),
            // The section's real report for the week was sent (AD-12): the rollcall is read-only.
            // A draft, no report, or a generated demo report (#115) leaves it open.
            'locked' => $this->reports->isSentFor($section->id, $weekStart),
            'weekStatus' => $this->weekStatus($section, $currentWeek, $trooperIds),
            ...$this->followUps($section, $weekStart),
            'roster' => [
                'source' => $lastSync->source,
                'syncedAt' => $lastSync->lastSyncedAt?->toIso8601String(),
            ],
            ...$this->captureProps($practice, $section->id),
            // Troopers from other sections recorded at this practice (JSAM evidence, 2026-10-23): what the capture saw
            // and who the leader added by hand, for the practice step's "Guests" area.
            // A hand-added guest whose makeup is missing (its step failed after the entry was saved) is offered a retry.
            'guests' => $this->guests->forPractice($practice, $this->guestMakeupsMissing($practice)),
            'telemetry' => $this->telemetryProps($section->id, $practice),
            // The section's weekly practice slot and this week's practice (#392), or null when it has none.
            'practiceSlot' => $this->schedule->props($section->id, $weekStart, $practice),
            // The Cav week (`Y-m-d`) a slot change made now starts with: the current week, or the next when it is held.
            'practiceSlotChangesFrom' => $this->setPracticeSlot->changesFrom($section->id)->toDateString(),
            // True when the section needs a slot and has none (plays a game, has troopers): the page warns at the top.
            'practiceSlotMissing' => $slotMissing !== [],
            // Whether the section's game is read from its server at all; the warning says what a slot changes only then.
            'practiceSlotAutomatic' => (bool) ($slotMissing[0]['automatic'] ?? false),
            'practice' => [
                'lastMarkedAt' => $week->marks->max(fn (Attendance $row) => $row->updated_at)?->toIso8601String(),
                'posted' => $this->postedProps($practice),
                // "Read replies now" and the Admins' test signer on a posted roll call.
                'replies' => app(RollcallReplyReads::class)->props(request()->user(), $section, $practice, $weekStart),
                'confirmation' => $this->confirmationProps($practice),
                // When the week's practice hour ends (#634), or null with no hour (no slot, or cancelled): confirming
                // is refused before then.
                'endsAt' => PracticeTiming::hourEnd($weekStart, $practice, $this->schedule->slotOf($section->id))?->toIso8601String(),
            ],
        ];
    }

    /**
     * Where each of the section's last {@see STATUS_WEEKS} past weeks stands, newest first, so the
     * week navigation can flag the ones still needing work: `unmarked` troopers placed in the section
     * now with no practice mark (LOA counts as marked, as on the screen: a trooper whose leave covers
     * the week, by `LoaCoverage`, has nothing to mark), and whether the rollcall is `posted` with no
     * mark changed since. A week with no practice row has everyone not on leave unmarked and nothing
     * posted. An empty roster has nothing to do, so it sends no weeks.
     *
     * @param  list<int>  $trooperIds  the troopers placed in the section now
     * @return list<array{date: string, unmarked: int, posted: bool}>
     */
    private function weekStatus(Unit $section, CarbonImmutable $currentWeek, array $trooperIds): array
    {
        if ($trooperIds === []) {
            return [];
        }

        $firstWeek = $currentWeek->subWeeks(self::STATUS_WEEKS);
        $covered = [];
        foreach ($this->loaCoverage->forTroopersOverWeeks($trooperIds, $firstWeek, self::STATUS_WEEKS) as $trooperId => $weeks) {
            foreach ($weeks as $date => $cover) {
                if ($cover->isCovered()) {
                    $covered[$date][] = $trooperId;
                }
            }
        }
        // An automatically excused week has nothing left to mark either; each trooper still counts once.
        foreach ($this->autoExcused->forTroopersOverWeeks($trooperIds, $firstWeek, self::STATUS_WEEKS) as $trooperId => $weeks) {
            foreach (array_keys($weeks) as $date) {
                if (! in_array($trooperId, $covered[$date] ?? [], true)) {
                    $covered[$date][] = $trooperId;
                }
            }
        }

        $practices = $this->practices->weekStatuses($section->id, $firstWeek, $currentWeek->subWeek(), $covered);
        $strength = count($trooperIds);

        return array_map(function (int $back) use ($currentWeek, $practices, $strength, $covered) {
            $date = $currentWeek->subWeeks($back)->toDateString();
            $practice = $practices->get($date);

            return [
                'date' => $date,
                'unmarked' => max(0, $strength - count($covered[$date] ?? []) - ($practice?->marked ?? 0)),
                'posted' => $practice?->posted ?? false,
            ];
        }, range(1, self::STATUS_WEEKS));
    }

    /**
     * Each trooper's Section Practice marks over the {@see HISTORY_WEEKS} completed Cav weeks before `$weekStart`,
     * oldest first, for the card's attendance strip: the same counting marks the roster matrix reads (for the
     * rollcall's troopers) and LOA from the one coverage definition, as the KPI service reads it (one query). A week with no
     * practice row has a null `status` and is not `held`; `loa` is true when leave covers the week or the week was
     * marked `loa`. A leave that needs review is not shown as LOA, since nothing says the trooper was away (AD-4).
     * `excused` is the automatic Excused of that week ({@see AutoExcused}), `recruit` or `transfer`, or null.
     *
     * @param  Collection<int, int>  $trooperIds
     * @return array<int, list<array{week: string, status: ?string, source: ?string, held: bool, loa: bool, excused: ?string}>>
     */
    private function history(Collection $trooperIds, CarbonImmutable $weekStart): array
    {
        $first = $weekStart->subWeeks(self::HISTORY_WEEKS);
        $weeks = array_map(fn (int $offset) => $first->addWeeks($offset)->toDateString(), range(0, self::HISTORY_WEEKS - 1));

        // The rollcall's own troopers wherever they were placed: on a week that has ended, some may have moved or left since.
        $marks = $this->attendance->countingMarksOf($trooperIds->all(), $first, $weekStart->subWeek(), includeDeparted: true)
            ->groupBy(fn (CountingMark $mark) => $mark->trooperId)
            ->map(fn (Collection $marks) => $marks->keyBy(fn (CountingMark $mark) => $mark->weekStart->toDateString()));
        $covers = $this->loaCoverage->forTroopersOverWeeks($trooperIds, $first, self::HISTORY_WEEKS);
        $excused = $this->autoExcused->forTroopersOverWeeks($trooperIds, $first, self::HISTORY_WEEKS);

        return $trooperIds->mapWithKeys(fn (int $id) => [$id => array_map(function (string $week) use ($id, $marks, $covers, $excused) {
            $mark = $marks->get($id)?->get($week);

            return [
                'week' => $week,
                'status' => $mark?->status?->value,
                'source' => $mark?->source?->value,
                'held' => $mark?->held ?? false,
                'loa' => $covers[$id][$week]->isCovered() || $mark?->status === AttendanceStatus::Loa,
                'excused' => $excused[$id][$week] ?? null,
            ];
        }, $weeks)])->all();
    }

    /**
     * How the section's post shows fireteams, and whether the viewer may change it: a leader who commands the section
     * (its SL or ASL, the command above it, or an Admin) sets its fireteams and display; the company's command sets the
     * company's policy. A staff grant reads the rollcall but changes neither, and a view-as preview changes nothing.
     *
     * @return array<string, mixed>
     */
    private function fireteamProps(User $user, Unit $section): array
    {
        $writable = $this->scope->activeViewAs($user) === null;
        $company = $this->fireteams->companyOf($section);

        return $this->fireteams->options(
            $section,
            canEdit: $writable && $this->scope->commandsUnit($user, $section),
            canEditPolicy: $writable && $company !== null && $this->scope->commandsUnit($user, $company),
        );
    }

    /**
     * What the capture run left for the leader (7.7): the players no trooper is linked to, once the
     * practice has been captured. `capture` drives the capture banner (7.8); the drawer renders only
     * when there are players. A practice with no capture gets `telemetry` instead (7.9). `dismissed`
     * are the players this practice's capture saw that a leader dismissed, for the drawer's
     * "Dismissed" list and its Undo (#176), in the same shape. `departed` are the players linked to a trooper who has
     * left, with that trooper's name: listed so they are not lost, with nothing to link or mark.
     *
     * `serverName` is the display name of the section game's training server(s) a capture reads, for the line's
     * "Read from 7Cav HLL #2" (Story 10.13 story match); null when none is stored (the line then names the source).
     *
     * @return array{capture: ?array{source: string, capturedAt: string, seen: int, matched: int, serverName: ?string}, unmatched: list<array<string, string>>, dismissed: list<array<string, string>>, departed: list<array<string, ?string>>}
     */
    private function captureProps(?SectionPractice $practice, int $sectionId): array
    {
        if ($practice?->captured_at === null) {
            return ['capture' => null, 'unmatched' => [], 'dismissed' => [], 'departed' => []];
        }

        $shape = fn (PracticeCapturePlayer $player) => [
            'platform' => $player->game->slug,
            'platformLabel' => $player->game->name,
            // As the game server sent it, with any hidden character written out (as Settings > Games shows them), so a
            // direction override or zero-width character in a player's name cannot disguise it or reorder the text
            // around it. The ID is sent as reported: the drawer posts it back to link or dismiss that player.
            'playerName' => GameIdentityText::reveal($player->player_name),
            'platformId' => $player->platform_id,
            // A retired game takes no new links (#388), so the drawer offers no Link for its players.
            'retired' => $player->game->isRetired(),
            // Set when the ID is a service's own number, not a game ID (`battlemetrics`): read through the fallback, never linked.
            'idSource' => $player->id_source,
            // Time on the server inside the practice window (#176), null when the source only knows they were seen.
            'minutes' => $player->minutes,
            // What the source already knows about who the player is (#155, DCS Dragnet), for the drawer's suggestions
            // only (#177): never a link on its own (AD-19).
            'hintForumName' => $player->hint_forum_name,
            'hintMilpacId' => $player->hint_milpac_id,
        ];

        $unmatched = $this->capturePlayers->unmatchedFor($practice->id)->map($shape)->values()->all();
        $dismissed = $this->capturePlayers->dismissedFor($practice->id)->map($shape)->values()->all();
        $seen = $this->capturePlayers->seenCountFor($practice->id);
        $departed = $this->capturePlayers->departedFor($practice->id)
            ->map(fn (PracticeCapturePlayer $player) => [...$shape($player), 'trooperName' => $player->trooper?->display_name])
            ->values()->all();

        return [
            // `seen` and `matched` for the status line (Story 10.13): every player the run saw, and those now linked
            // to a serving trooper (not waiting for one, not dismissed as not ours, not linked to a departed trooper).
            'capture' => [
                'source' => $practice->capture_source,
                'capturedAt' => $practice->captured_at->toIso8601String(),
                'seen' => $seen,
                'matched' => max(0, $seen - count($unmatched) - count($dismissed) - count($departed)),
                'serverName' => $this->serverNameOf($sectionId),
            ],
            'unmatched' => $unmatched,
            'dismissed' => $dismissed,
            'departed' => $departed,
        ];
    }

    /**
     * The display name of the training server(s) the section's game is read from, joined; null with none stored.
     */
    private function serverNameOf(int $sectionId): ?string
    {
        $game = $this->telemetry->gameOf($sectionId);
        $names = $game === null ? [] : $this->servers->trainingServersFor($game)->pluck('name')->filter()->unique()->values()->all();

        return $names === [] ? null : implode(', ', $names);
    }

    /**
     * Why the practice has no server data, when it has none (7.9, AD-20): `state` is `not_configured`
     * (the game's env keys are unset, nothing was attempted) or `failed` (the last capture found no
     * source that could answer, at `lastAttemptAt`). Null when the practice was captured or never
     * attempted. The failure is never read as an empty practice: the marks stay the manual ones.
     * `feeds` names the sources that were tried, so the banner says which feed is down (#176).
     *
     * `detail` is {@see CaptureTelemetry::$detail}.
     *
     * @return array{state: string, platformLabel: ?string, feeds: list<string>, lastAttemptAt: ?string, canRetry: bool, detail: ?string}|null
     */
    private function telemetryProps(int $sectionId, ?SectionPractice $practice): ?array
    {
        $state = $this->telemetry->stateFor($sectionId, $practice);

        return $state instanceof CaptureTelemetry ? [
            'state' => $state->state->value,
            'platformLabel' => $state->game?->name,
            'feeds' => $state->feeds,
            'lastAttemptAt' => $state->lastAttemptAt?->format(DATE_ATOM),
            'canRetry' => $state->canRetry,
            'detail' => $state->detail,
        ] : null;
    }

    /**
     * The section's setup gaps for the page: as {@see RollcallSetupGaps::forSection()} gives them, with `fix` kept for an
     * Admin, who can open the screen that fixes the gap, and null for everyone else, who passes the code on to S6. None in
     * the hands-on tutorial.
     *
     * @return list<array{code: string, short: string, title: string, message: string, replaces: ?string, fix: ?array{label: string, href: ?string}}>
     */
    private function setupGapProps(User $user, Unit $section): array
    {
        // The tutorial's practice game is made up and its attendance comes ready in the practice world, so a gap there
        // would only tell the leader to contact S6 about something that does not exist.
        if ($this->sandbox->entered()) {
            return [];
        }

        $admin = $this->scope->isAdmin($user);

        return array_map(fn (array $gap) => [...$gap, 'fix' => $admin ? $gap['fix'] : null], $this->setupGaps->forSection($section));
    }

    /**
     * The section's at-risk troopers this week (AD-21's `TrooperAttendance::atRisk()`), with their
     * misses in the trailing window — computed by the KPI service, never here.
     *
     * @return list<array{trooperId: int, missed: int, windowWeeks: int}>
     */
    private function atRisk(Unit $section, CarbonImmutable $weekStart): array
    {
        return $this->followUps($section, $weekStart)['atRisk'];
    }

    /**
     * What the leader follows up on, from one read of the KPI service's per-trooper rows (AD-21): the at-risk troopers
     * ({@see atRisk()}) and, under `makeupOwed`, each trooper who asked for a make-up on the roll call in a window week
     * and has none recorded yet, with those weeks oldest first (`TrooperAttendance::$makeupOwedWeeks`, 2026-10-30).
     *
     * @return array{atRisk: list<array{trooperId: int, missed: int, windowWeeks: int}>, makeupOwed: list<array{trooperId: int, weeks: list<string>}>}
     */
    private function followUps(Unit $section, CarbonImmutable $weekStart): array
    {
        $rows = $this->kpis->trooperAttendance($section, $weekStart);

        return [
            'atRisk' => $this->atRiskOf($rows),
            'makeupOwed' => $rows
                ->filter(fn (TrooperAttendance $row) => $row->makeupOwedWeeks !== [])
                ->map(fn (TrooperAttendance $row) => ['trooperId' => $row->trooperId, 'weeks' => $row->makeupOwedWeeks])
                ->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, TrooperAttendance>  $rows
     * @return list<array{trooperId: int, missed: int, windowWeeks: int}>
     */
    private function atRiskOf(Collection $rows): array
    {
        return $rows
            ->filter(fn (TrooperAttendance $row) => $row->atRisk())
            ->map(fn (TrooperAttendance $row) => [
                'trooperId' => $row->trooperId,
                'missed' => $row->missed,
                'windowWeeks' => KpiService::WINDOW_WEEKS,
            ])->values()->all();
    }

    /**
     * The hand-added guests at `$practice` whose automatic makeup is missing ({@see MarkAttendanceHandler::makeupsMissing()}).
     *
     * @return list<int>
     */
    private function guestMakeupsMissing(?SectionPractice $practice): array
    {
        // Before the practice is over a guest's makeup is not due yet (#634), so nothing is missing.
        $end = $practice === null ? null : PracticeTiming::hourEnd($practice->week_start, $practice, $this->schedule->slotOf($practice->section_id));

        if ($practice === null || ($end !== null && $end->greaterThan(CarbonImmutable::now()))) {
            return [];
        }

        $manual = $this->sightings->forHostPractice($practice->id)->filter(fn (CrossSectionSighting $row) => $row->isManual())->pluck('trooper_id')->map(fn ($id) => (int) $id)->values()->all();

        return $manual === [] ? [] : $this->makeups->makeupsMissing($practice, $manual);
    }

    /**
     * The roll call's pings to sign (Epic 9, 9.1): `{last: {trooperId: {at, by, outcome}}, unlinked: [trooperId]}`, or null
     * when the page offers none.
     *
     * @return array{last: array<int, array<string, mixed>>, unlinked: list<int>}|null
     */
    private function discordPings(User $user, Unit $section, CarbonImmutable $weekStart, CarbonImmutable $currentWeek): ?array
    {
        if (! app(PingOnDiscordHandler::class)->available() || ! $weekStart->equalTo($currentWeek) || ! $this->scope->writeScope($user)->contains($section->id)) {
            return null;
        }

        $discord = app(DiscordRepository::class);
        $troopers = $this->troopers->onRollcall($section, $weekStart)->troopers;
        $unlinked = $discord->unlinked($troopers->pluck('forum_user_id')->filter()->map(fn ($id) => (int) $id)->values()->all());

        return [
            'last' => $discord->latestTo($troopers->modelKeys(), PingOnDiscord::SIGN, PingOnDiscord::subject($section->id, $weekStart))
                ->map(fn (DiscordMessage $message) => DiscordPingController::last($message))
                ->all(),
            // A list, not the filtered collection's keys: a gap in them would reach the page as an object (`includes` fails).
            'unlinked' => array_values($troopers->filter(fn (Trooper $trooper) => $trooper->forum_user_id !== null && isset($unlinked[(int) $trooper->forum_user_id]))
                ->modelKeys()),
        ];
    }
}
