<?php

namespace App\Http\Controllers;

use App\Authorization\ScopeResolver;
use App\Authorization\StaffReportAccess;
use App\Commands\Attendance\InvalidAttendanceMarkException;
use App\Commands\Attendance\MakeupBasis;
use App\Commands\Attendance\MakeupSources;
use App\Commands\MasterReportSheet\SendToMasterReportSheet;
use App\Commands\MasterReportSheet\SendToMasterReportSheetHandler;
use App\Commands\Practices\ConfirmClockChange;
use App\Commands\Practices\PracticeSchedule;
use App\Commands\Practices\SectionsWithoutSlot;
use App\Commands\WeeklyReports\ClockChangeNotConfirmedException;
use App\Commands\WeeklyReports\InvalidPlatoonTrainingTopicException;
use App\Commands\WeeklyReports\InvalidReportContentException;
use App\Commands\WeeklyReports\MakeupChecksIncompleteException;
use App\Commands\WeeklyReports\PracticeNotConfirmedException;
use App\Commands\WeeklyReports\PracticeSlotMissingException;
use App\Commands\WeeklyReports\ReopenWeeklyReport;
use App\Commands\WeeklyReports\ReopenWeeklyReportHandler;
use App\Commands\WeeklyReports\SaveReportDraft;
use App\Commands\WeeklyReports\SaveReportDraftHandler;
use App\Commands\WeeklyReports\SendWeeklyReport;
use App\Commands\WeeklyReports\SendWeeklyReportHandler;
use App\Commands\WeeklyReports\SetPlatoonTrainingTopic;
use App\Commands\WeeklyReports\SetPlatoonTrainingTopicHandler;
use App\Commands\WeeklyReports\TrainingSubjectEnforcedException;
use App\Commands\WeeklyReports\WeeklyReportLockedException;
use App\Jobs\SendToMasterReportSheetJob;
use App\Kpi\AutoExcused;
use App\Kpi\ChildReport;
use App\Kpi\ChildReportStatus;
use App\Kpi\FirstWeek;
use App\Kpi\KpiDelta;
use App\Kpi\KpiService;
use App\Kpi\ReportKpisUnavailableException;
use App\Kpi\ReportSnapshot;
use App\Kpi\RollupKpis;
use App\Kpi\TrooperAttendance;
use App\Kpi\UnaccountedSuggestions;
use App\Kpi\UnitKpis;
use App\Kpi\WeeklyReportKpis;
use App\Loa\LoaCoverage;
use App\Loa\LoaProvenance;
use App\Milpac\RosterProvenance;
use App\Milpac\SelfReportedGame;
use App\Milpac\StaffReportWeek;
use App\Models\AuditLogEntry;
use App\Models\MakeupKind;
use App\Models\PlatoonTrainingTopic;
use App\Models\Trooper;
use App\Models\UnaccountedReason;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportStatus;
use App\Repositories\AttendanceRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CountingMark;
use App\Repositories\PlatoonTrainingTopicRepository;
use App\Repositories\ReportEditWindow;
use App\Repositories\ReportRevisionTrail;
use App\Repositories\RollcallReplyRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitGuidonRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use App\Repositories\WeeklyReportAlreadySentException;
use App\Repositories\WeeklyReportRepository;
use App\Rollcall\LateSignature;
use App\Rollcall\RollcallRoster;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use ErrorException;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use TypeError;

/**
 * The weekly report compose screen (5.3–5.5, binding design: mockups/v2/report-p3.html). One
 * unit-week: a section's draft computed live from attendance (AD-12) with its readiness facts,
 * a non-leaf unit's roll-up of its children's sent snapshots (5.7), or — once sent — the frozen
 * snapshot, read back as stored and never recomputed. Writes go through the audited
 * `SaveReportDraft` and `SendWeeklyReport` Commands.
 *
 * Every unit is checked against `ScopeResolver::resolve()` (AD-8, narrowed by view-as, AD-9): a
 * unit outside it is a 403, whether or not it exists.
 */
class ReportController extends Controller
{
    /** How many earlier sent reports the history and trend read. */
    private const HISTORY_WEEKS = 12;

    /** The trend chart's span, this week included. */
    private const TREND_WEEKS = 8;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly WeeklyReportRepository $reports,
        private readonly WeeklyReportKpis $snapshots,
        private readonly KpiService $kpis,
        private readonly RollupKpis $rollups,
        private readonly TrooperRepository $troopers,
        private readonly AttendanceRepository $attendance,
        private readonly RosterProvenance $rosterSync,
        private readonly UserRepository $users,
        private readonly LoaProvenance $loaProvenance,
        private readonly PlatoonTrainingTopicRepository $topics,
        private readonly StaffReportAccess $staffReportAccess,
        private readonly StaffReportWeek $staffReportWeek,
        private readonly AutoExcused $autoExcused,
        private readonly UnitGuidonRepository $guidons,
        private readonly SectionPracticeRepository $practices,
        private readonly PracticeSchedule $schedule,
        private readonly RollcallRoster $rollcallRoster,
        private readonly LoaCoverage $loaCoverage,
        private readonly SectionsWithoutSlot $withoutSlot,
        private readonly ConfirmClockChange $clockChange,
        private readonly UnitCommandMappingRepository $commands,
        private readonly RollcallReplyRepository $replies,
        private readonly FirstWeek $firstWeek,
    ) {}

    public function show(Request $request, UnaccountedSuggestions $suggestions, AuditLogRepository $audit, ReportEditProps $editProps, SelfReportedGame $selfReported, int $unit, string $week): Response|RedirectResponse
    {
        // A link with another day of the week opens the week (its Saturday), before anything else is read.
        if (($opens = WeekOf::otherDayOf($week)) !== null) {
            return redirect()->route('reports.show', ['unit' => $unit, 'week' => $opens->toDateString()]);
        }

        $unit = $this->unitInScope($request, $unit);
        $weekStart = $this->weekStart($week);
        $report = $this->reports->find($unit->id, $weekStart);
        // A sent report reopened inside its edit window is composed again like a draft until it is sent again;
        // everywhere else on this screen "sent" means frozen.
        $sent = ReportEditWindow::isFrozen($report);
        $editing = ReportEditWindow::isEditing($report);
        $history = $this->reports->sentBefore($unit->id, $weekStart, self::HISTORY_WEEKS);
        $isLeaf = $unit->type === UnitType::Section;
        $canWrite = $this->scope->writeScope($request->user())->contains($unit->id);

        $snapshot = null;
        $kpiError = null;

        if ($sent) {
            // A sent report is read back as frozen, never recomputed (AD-12).
            $snapshot = $this->frozen($report);
            $kpiError = $snapshot === null ? "This report's frozen snapshot cannot be read. An admin needs to look at it." : null;
        } else {
            try {
                $snapshot = $this->snapshots->snapshot($unit, $weekStart);
            } catch (ReportKpisUnavailableException $e) {
                $kpiError = $this->unavailableMessage($e);
            }
        }

        // The children a draft rolls up and waits on: none empty (#442). A sent report keeps what it froze, so a child
        // listed as missing at send stays listed even once nobody is left in it.
        $children = $isLeaf ? collect() : $this->rollups->children($unit, $weekStart);

        if (! $isLeaf && $sent && $snapshot !== null) {
            $children = $this->units->lineChildren($unit)
                ->filter(fn (Unit $child) => $children->contains('id', $child->id) || in_array($child->id, $snapshot->missingChildren, true))
                ->values();
        }

        // The week's rollcall: who is placed in the section now, or for a week that has ended, who was in it when it ended.
        $roster = $isLeaf ? $this->troopers->onRollcall($unit, $weekStart)->troopers : collect();
        $parent = $unit->parent_id === null ? null : $this->units->find($unit->parent_id);
        $lastSync = $this->rosterSync->current();
        $senders = $this->senderLabels(collect([$report])->merge($history)->filter(fn (?WeeklyReport $r) => $r?->status === WeeklyReportStatus::Sent));
        $isPlatoon = $unit->type === UnitType::Platoon;
        // The week's training topic from the platoon: a section's draft shows its platoon's (a sent
        // report keeps the subject it froze), a platoon's own screen shows the one it set.
        $topic = match (true) {
            $isLeaf => $sent || $parent === null ? null : $this->topics->forSection($unit, $weekStart),
            $isPlatoon => $this->topics->find($unit->id, $weekStart),
            default => null,
        };

        return Inertia::render('Reports/Show', [
            'unit' => [
                ...$this->unitProps($unit),
                'isLeaf' => $isLeaf,
                'parent' => $parent === null ? null : $this->unitProps($parent),
                // The unit's guidon, or the nearest one above it (a section's or platoon's company), for the header.
                'guidon' => $this->guidons->designsFor([$unit], inherit: true)[$unit->id],
                // Who leads it by billet, named at the right of the report's head as command reads it (Story 10.17).
                'leader' => $this->commands->commandersOf([$unit->id])->get($unit->id)?->display_name,
            ],
            'week' => [
                'start' => $weekStart->toIso8601String(),
                'due' => WeekOf::reportDue($weekStart)->toIso8601String(),
                // The deadline banner stops calling an unsent report overdue once the week leaves
                // the KPI window (the current Cav week and the 3 before it).
                'overdueUntil' => WeekOf::next($weekStart, KpiService::WINDOW_WEEKS)->toIso8601String(),
                'previous' => $weekStart->subWeek()->toDateString(),
                'next' => $weekStart->addWeek()->lessThanOrEqualTo($this->currentWeek()) ? $weekStart->addWeek()->toDateString() : null,
                // Older than the week floor: shown read-only, a draft or send for it is a 404.
                'beforeFloor' => WeekOf::isBeforeFloor($weekStart),
                // Before the portal was in use ({@see FirstWeek}): never due, so no deadline, countdown or overdue notice.
                'notDue' => $this->firstWeek->isBefore($weekStart),
                // The week before, while its report is still owed and this one is not sent: a late report sent from here
                // would land in this week, so the page points at that one first.
                'owed' => $this->owedPreviousWeek($unit, $weekStart, $report?->status === WeeklyReportStatus::Sent, $canWrite),
            ],
            'report' => [
                ...$this->reportProps($report, $senders),
                'editing' => $editing,
                // "Edit report": whoever could send it now, until its deadline or the time an approved request unlocked it
                // to. A view-as preview changes nothing.
                'canEdit' => $sent && $canWrite && ReportEditWindow::mayEdit($weekStart, $report->unlocked_until) && ! WeekOf::isBeforeFloor($weekStart)
                    && $this->scope->activeViewAs($request->user()) === null,
                // Locked: asking a leader above to unlock it, and their decision ({@see ReportEditProps}).
                'editRequest' => $report?->status === WeeklyReportStatus::Sent && ! WeekOf::isBeforeFloor($weekStart)
                    ? $editProps->for($request->user(), $unit->id, null, $weekStart, $report->unlocked_until, $canWrite, $this->scope->activeViewAs($request->user()) !== null)
                    : null,
                // The children sent again since this roll-up froze: its numbers still hold their earlier reports.
                'changedChildren' => $sent && ! $isLeaf ? $this->changedChildren($report, $children) : [],
                // The versions an edit replaced, newest first, for the History tab.
                'revisions' => $report?->status === WeeklyReportStatus::Sent ? $this->revisionRows($report, $audit) : [],
            ],
            // Whether this viewer may save or send it: command authority, not a staff grant, which only reads.
            'canWrite' => $canWrite,
            'topic' => $topic === null ? null : $this->topicProps($topic, $isLeaf ? $parent : $unit),
            // Only the platoon's own chain of command (or an Admin) sets it, until the platoon's
            // report is sent, and not for a week before the floor (the write is a 404 there). A
            // staff grant reads, it does not write, and a view-as preview changes nothing.
            'canSetTopic' => $isPlatoon && ! $sent && ! WeekOf::isBeforeFloor($weekStart)
                && $this->scope->activeViewAs($request->user()) === null
                && $this->scope->commandsUnit($request->user(), $unit),
            // Carry-forward: the subject of the section's most recent sent report, offered on an
            // empty field for the leader to accept. Never saved unless they do.
            'suggestedSubject' => $isLeaf && ! $sent ? $history->first()?->training_subject : null,
            // The reason the portal's own data gives for a trooper (departed, moved out, leave that needs review), by
            // trooper id, pre-selected for the leader to keep or change. Never saved unless they send or edit.
            'suggestedReasons' => (object) ($isLeaf && ! $sent ? $suggestions->forSection($unit, $weekStart, $roster) : []),
            // The headcount beside the six: null for a report frozen before it existed, never guessed (#424).
            'kpis' => $snapshot === null ? null : [...$this->kpiProps($snapshot->kpis), 'headcount' => $snapshot->headcount],
            'delta' => $snapshot?->delta === null ? null : $this->deltaProps($snapshot->delta),
            'kpiError' => $kpiError,
            'baseline' => $this->baseline($snapshot, $sent ? $report : null, $history, $weekStart),
            'trend' => $this->trend($weekStart, $snapshot, $history),
            'troopers' => $isLeaf && ! $sent ? $this->trooperRows($unit, $weekStart, $roster) : null,
            // What a make-up answered "made it up" in the send may stand for (#661), as on the roll call. Only while the
            // send can still ask.
            'makeupChoices' => $isLeaf && ! $sent && $canWrite ? app(MakeupSources::class)->choices($unit, $weekStart) : null,
            // A section's draft with troopers on its roll call: whether the week's practice is confirmed as held or not
            // held (#634), which the send needs. Null when nothing needs confirming.
            'practice' => $isLeaf && ! $sent && $roster->isNotEmpty() ? $this->practiceProps($unit, $weekStart) : null,
            // The section's roll call for the summary at the top (#703): when it trained, and the forum thread it was posted in.
            'rollcall' => $isLeaf ? $this->rollcallProps($unit, $weekStart) : null,
            // An object even when empty: `[]` fails the page's Object prop check.
            'names' => (object) $roster->mapWithKeys(fn (Trooper $t) => [$t->id => $this->trooperLabel($t)])->all(),
            'children' => match (true) {
                $isLeaf => null,
                // A damaged snapshot cannot say who was in it.
                $sent => $snapshot === null ? null : $this->frozenChildRows($children, $snapshot->missingChildren),
                default => $this->childRows($unit, $weekStart, $children),
            },
            'missingChildren' => $snapshot?->missingChildren ?? [],
            'history' => $history->map(fn (WeeklyReport $past) => [
                ...$this->historyRow($past, $senders),
                'revisions' => $this->revisionRows($past, $audit),
            ])->values(),
            'reasons' => collect(UnaccountedReason::cases())->map(fn (UnaccountedReason $r) => ['value' => $r->value, 'label' => $r->label()])->values(),
            'rosterSync' => ['source' => $lastSync->source, 'at' => $lastSync->lastSyncedAt?->toIso8601String()],
            // A section's live draft counts leave (on LOA, at-risk), so it names the leave data's source and last sync
            // (4.3, AD-20). A sent report is frozen and a roll-up reads its children's frozen reports: neither has any.
            'loaSync' => $isLeaf && ! $sent ? $this->loaProvenance->current()->toArray() : null,
            'computedAt' => CarbonImmutable::now('UTC')->toIso8601String(),
            'staffReports' => $this->staffReportRows($request, $unit, $weekStart),
            // The unit's game (its own or the nearest above it) when its attendance can never be read: the report says so
            // once near the top, its footer drops the capture clause, and the staff panel leaves out its "No game server
            // data" alerts. Live, not frozen with a sent report.
            'selfReported' => $selfReported->for($unit->id),
        ]);
    }

    /**
     * `slotSet` is false when the section needs a weekly practice slot and has none: the send is refused until it has.
     * `clockChange` is a clock change in the week before it or the week of it that the platoon leader has yet to answer,
     * or has answered (16NOV26), else null.
     *
     * @return array{confirmed: bool, held: ?bool, slotSet: bool, clockChange: ?array<string, mixed>}
     */
    private function practiceProps(Unit $section, CarbonImmutable $weekStart): array
    {
        $practice = $this->practices->find($section->id, $weekStart);
        $confirmed = $practice?->confirmed_at !== null;

        return [
            'confirmed' => $confirmed,
            'held' => $confirmed ? ! $practice->not_held : null,
            'slotSet' => $this->withoutSlot->among([$section->id]) === [],
            'clockChange' => $this->clockChange->notice($section, $weekStart),
        ];
    }

    /**
     * A platoon's, company's or battalion's HQ staff for the week and whether each sent their staff report and attended a section
     * practice, read only and live, not frozen with this report. Only the staff whose report the
     * viewer may read are listed (the chain above the HQ, the staff member themselves, Admins), so a PL does not see
     * their PSG's here. Null for any other unit.
     *
     * @return list<array<string, mixed>>|null
     */
    private function staffReportRows(Request $request, Unit $unit, CarbonImmutable $weekStart): ?array
    {
        if (! StaffReportAccess::filesFrom($unit)) {
            return null;
        }

        $rows = collect($this->staffReportWeek->hqStaff($unit, $weekStart))
            ->filter(fn (array $row) => $this->staffReportAccess->mayRead($request->user(), $row['trooper'], $unit));
        // Where the game server disagrees with a sent report, for a reader: never on the viewer's own row.
        $discrepancies = $this->staffReportWeek->discrepancies(
            $rows->reject(fn (array $row) => $this->scope->isOwnTrooper($request->user(), $row['trooper']))->pluck('report')->filter()->values(),
            $weekStart,
        );

        return $rows
            ->map(fn (array $row) => [
                'trooperId' => $row['trooper']->id,
                'name' => $row['trooper']->display_name,
                'sent' => $row['report'] !== null,
                'attended' => $row['report']?->attended,
                'practices' => count($row['report']?->practices ?? []),
                // What else was sent, as on the staff report page.
                ...($row['report'] === null ? ['practiceType' => null, 'ftx' => null, 'officeHour' => null, 'presenceType' => null, 'otherEvents' => null, 'notes' => null, 'sheetPushedAt' => null, 'presence' => null, 'publicServer' => null]
                    : array_intersect_key(StaffReportWeek::reportProps($row['report']), array_flip(['practiceType', 'ftx', 'officeHour', 'presenceType', 'otherEvents', 'notes', 'sheetPushedAt', 'presence', 'publicServer']))),
                'discrepancy' => $discrepancies[$row['trooper']->id] ?? null,
                'href' => route('staff-report.show', ['trooper' => $row['trooper']->id, 'week' => $weekStart->toDateString()]),
            ])
            ->values()
            ->all();
    }

    public function draft(Request $request, SaveReportDraftHandler $handler, int $unit, string $week): RedirectResponse
    {
        $unit = $this->unitInScope($request, $unit);
        $weekStart = $this->writableWeekStart($week);
        $data = $request->validate($this->contentRules());

        $this->asFormErrors(fn () => $handler->handle($request->user(), new SaveReportDraft(
            $unit->id,
            $weekStart,
            $data['notes'] ?? null,
            $data['training_subject'] ?? null,
            $data['unaccounted'] ?? [],
        )));

        return redirect()->route('reports.show', ['unit' => $unit->id, 'week' => $weekStart->toDateString()]);
    }

    public function send(Request $request, SendWeeklyReportHandler $handler, SendToMasterReportSheetHandler $masterSheet, Dispatcher $bus, int $unit, string $week): RedirectResponse
    {
        $unit = $this->unitInScope($request, $unit);
        $weekStart = $this->writableWeekStart($week);
        $data = $request->validate([
            ...$this->contentRules(),
            'reason' => ['required', 'string', 'max:1000'],
            'makeup_checks' => ['nullable', 'array', 'max:200'],
            'makeup_checks.*.trooper_id' => ['required', 'integer'],
            'makeup_checks.*.done' => ['required', 'boolean'],
            // What a make-up stood for (#661), with a "made it up" answer: checked by the roll call's Command.
            'makeup_checks.*.makeup' => ['nullable', 'array'],
            'makeup_checks.*.makeup.kind' => ['required_with:makeup_checks.*.makeup', Rule::enum(MakeupKind::class)],
            'makeup_checks.*.makeup.section_id' => ['nullable', 'integer'],
            'makeup_checks.*.makeup.event_id' => ['nullable', 'integer'],
            'makeup_checks.*.makeup.note' => ['nullable', 'string', 'max:500'],
            'makeup_checks.*.makeup.confirmed' => ['nullable', Rule::in([MakeupBasis::CONFIRMED_S7, MakeupBasis::CONFIRMED_GRADUATION_POST])],
            'makeup_checks.*.makeup.link' => ['nullable', 'string', 'max:500'],
            // Where the send started (#703), for counting how many are sent from the roll call.
            'from' => ['nullable', 'string', 'in:rollcall,report'],
        ], [
            ...self::CONTENT_MESSAGES,
            'reason.required' => 'Give a reason for the record before you send the report.',
            'reason.max' => 'Keep the reason to :max characters.',
        ]);

        $result = $this->asFormErrors(fn () => $handler->handle($request->user(), new SendWeeklyReport(
            $unit->id,
            $weekStart,
            $data['reason'],
            $data['notes'] ?? null,
            $data['training_subject'] ?? null,
            $data['unaccounted'] ?? [],
            array_map(fn (array $check) => [
                'trooper_id' => (int) $check['trooper_id'],
                'done' => (bool) $check['done'],
                'makeup' => (bool) $check['done'] ? MakeupBasis::fromInput($check['makeup'] ?? null) : null,
            ], $data['makeup_checks'] ?? []),
            $data['from'] ?? null,
        )));

        // Already frozen (an earlier or concurrent send): the snapshot stands as it was, so the
        // leader learns that what they just confirmed was not what got frozen.
        if ($result->alreadySent) {
            throw ValidationException::withMessages(['report' => 'This report was already sent. It is shown as it was frozen; your latest changes were not saved.']);
        }

        // A section's report also goes to S6 HQ's Master report sheet (#185), queued and never part of the send: if it
        // cannot even be queued, the report stands. A roll-up has no record there.
        if ($unit->type === UnitType::Section && $masterSheet->isConfigured()) {
            rescue(fn () => $bus->dispatch(new SendToMasterReportSheetJob(new SendToMasterReportSheet(SendToMasterReportSheet::WEEKLY_REPORT, $result->report->id))));
        }

        return redirect()->route('reports.show', ['unit' => $unit->id, 'week' => $weekStart->toDateString()]);
    }

    /** "Edit report": reopen the sent report so it can be changed and sent again before its deadline. */
    public function edit(Request $request, ReopenWeeklyReportHandler $handler, int $unit, string $week): RedirectResponse
    {
        $unit = $this->unitInScope($request, $unit);
        $weekStart = $this->writableWeekStart($week);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Give a reason for the record before you edit the report.',
            'reason.max' => 'Keep the reason to :max characters.',
        ]);

        try {
            $handler->handle($request->user(), new ReopenWeeklyReport($unit->id, $weekStart, $data['reason']));
        } catch (WeeklyReportLockedException $e) {
            throw ValidationException::withMessages(['report' => $e->getMessage()]);
        }

        return redirect()->route('reports.show', ['unit' => $unit->id, 'week' => $weekStart->toDateString()]);
    }

    /**
     * Set the training topic for the platoon's sections this week: `enforced` locks it on their
     * reports, otherwise it is a default they may change. A blank subject clears it.
     */
    public function topic(Request $request, SetPlatoonTrainingTopicHandler $handler, int $unit, string $week): RedirectResponse
    {
        $unit = $this->unitInScope($request, $unit);
        $weekStart = $this->writableWeekStart($week);
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:255'],
            'enforced' => ['sometimes', 'boolean'],
        ], ['subject.max' => 'Keep the training topic to :max characters.']);

        return $this->writeTopic($request, $handler, $unit, $weekStart, $data['subject'] ?? null, (bool) ($data['enforced'] ?? false));
    }

    public function clearTopic(Request $request, SetPlatoonTrainingTopicHandler $handler, int $unit, string $week): RedirectResponse
    {
        $unit = $this->unitInScope($request, $unit);

        return $this->writeTopic($request, $handler, $unit, $this->writableWeekStart($week), null, false);
    }

    private function writeTopic(Request $request, SetPlatoonTrainingTopicHandler $handler, Unit $unit, CarbonImmutable $weekStart, ?string $subject, bool $enforced): RedirectResponse
    {
        try {
            $handler->handle($request->user(), new SetPlatoonTrainingTopic($unit->id, $weekStart, $subject, $enforced));
        } catch (InvalidPlatoonTrainingTopicException $e) {
            throw ValidationException::withMessages(['topic' => $e->getMessage()]);
        }

        return redirect()->route('reports.show', ['unit' => $unit->id, 'week' => $weekStart->toDateString()]);
    }

    /**
     * @return array<string, list<string>>
     */
    /** What a leader reads when a report field is too long, in the words of the report page. */
    private const CONTENT_MESSAGES = [
        'notes.max' => 'Keep the notes to :max characters.',
        'training_subject.max' => 'Keep the training subject to :max characters.',
    ];

    private function contentRules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:5000'],
            'training_subject' => ['nullable', 'string', 'max:255'],
            'unaccounted' => ['nullable', 'array', 'max:200'],
            'unaccounted.*.trooper_id' => ['required', 'integer'],
            'unaccounted.*.reason' => ['required', 'string'],
        ];
    }

    /**
     * A Command's refusal that the leader can act on becomes a form error on the page; an
     * out-of-scope refusal stays an `AuthorizationException` (403).
     */
    private function asFormErrors(callable $write): mixed
    {
        try {
            return $write();
        } catch (InvalidReportContentException) {
            // Most often a trooper moved out of the section since the page loaded.
            throw ValidationException::withMessages(['unaccounted' => 'A trooper you gave a reason for is no longer in this section, or the reason is not one of the listed ones. Reload the page to update the roster.']);
        } catch (MakeupChecksIncompleteException|InvalidAttendanceMarkException $e) {
            // A make-up that says nothing of what it was, or one the section does not count (#661): the leader's to fix.
            // Anything else: someone asked for a make-up, or had one recorded, since the page loaded.
            throw ValidationException::withMessages(['makeup_checks' => $e instanceof InvalidAttendanceMarkException && in_array($e->reason, ['makeup_refused', 'makeup_incomplete'], true)
                ? $e->getMessage()
                : 'The list of troopers who still owe a make-up has changed. Reload the page and answer for each one again.']);
        } catch (TrainingSubjectEnforcedException) {
            // The platoon leader locked the topic after this page loaded.
            throw ValidationException::withMessages(['training_subject' => "Your platoon set this week's training topic and locked it, so it cannot be changed here. Reload the page to see it."]);
        } catch (PracticeNotConfirmedException|PracticeSlotMissingException $e) {
            // A mark saved since the page loaded clears the confirmation too.
            throw ValidationException::withMessages(['practice' => $e->getMessage()]);
        } catch (ClockChangeNotConfirmedException $e) {
            throw ValidationException::withMessages(['practice' => $e->getMessage()]);
        } catch (ReportKpisUnavailableException $e) {
            throw ValidationException::withMessages(['report' => $this->unavailableMessage($e)]);
        } catch (WeeklyReportAlreadySentException) {
            throw ValidationException::withMessages(['report' => 'This report was already sent, so it can no longer be edited. Reload the page to see it as sent.']);
        }
    }

    /**
     * Leader-facing wording for why the numbers cannot be computed. A damaged snapshot, last
     * week's or a child's, is corrupt data an operator must hear about, so it is reported as well.
     */
    private function unavailableMessage(ReportKpisUnavailableException $e): string
    {
        if ($e->getPrevious() === null) {
            return 'No unit under this one has troopers in it, so there are no reports to roll up.';
        }

        report($e);

        if ($e->unreadable !== null) {
            $child = $this->units->find($e->unreadable->unit_id);
            $name = $child === null ? 'A unit under this one' : ($child->callsign ?? $child->name);

            return "{$name}'s sent report cannot be read, so this roll-up cannot be computed. An admin needs to look at it.";
        }

        return "Last week's sent report cannot be read, so this week's numbers cannot be compared with it. An admin needs to look at it.";
    }

    private function unitInScope(Request $request, int $unitId): Unit
    {
        $unit = $this->scope->resolve($request->user())->contains($unitId) ? $this->units->find($unitId) : null;

        if ($unit === null) {
            // Every unit is in an Admin's scope: to them a missing unit is a 404, not "outside your scope".
            abort_if($this->scope->isAdmin($request->user()) && $this->units->find($unitId) === null, 404);
            abort(403, 'That unit is outside your scope.');
        }

        // A group off the line has no weekly report (2026-10-24).
        abort_unless($unit->isLine(), 404);

        return $unit;
    }

    /**
     * `YYYY-MM-DD` of the week before `$weekStart` when its report is not sent and the viewer could send it, while this
     * week's is not sent either; otherwise null. Nothing before the week floor, or the first week the portal was in use,
     * is owed.
     */
    private function owedPreviousWeek(Unit $unit, CarbonImmutable $weekStart, bool $sent, bool $canWrite): ?string
    {
        $previous = $weekStart->subWeek();

        if ($sent || ! $canWrite || WeekOf::isBeforeFloor($previous) || $this->firstWeek->isBefore($previous)) {
            return null;
        }

        return $this->reports->find($unit->id, $previous)?->status === WeeklyReportStatus::Sent ? null : $previous->toDateString();
    }

    /** `YYYY-MM-DD` of a Saturday that opens a Cav week no later than the current one (AD-11). */
    private function weekStart(string $week): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $week, 'UTC');

        if ($date === false || $date->toDateString() !== $week || ! WeekOf::start($date)->equalTo($date) || $date->greaterThan($this->currentWeek())) {
            abort(404);
        }

        return $date;
    }

    /** {@see weekStart()} for a write: a week before `WeekOf::floor()` is a 404 too. */
    private function writableWeekStart(string $week): CarbonImmutable
    {
        $weekStart = $this->weekStart($week);
        abort_if(WeekOf::isBeforeFloor($weekStart), 404);

        return $weekStart;
    }

    /**
     * The week's practice start (null when there was none: no slot, or cancelled), the forum thread its roll call was
     * posted in (null when the leader gave none), the roll call's address, and each of its troopers' signature and
     * practice mark (`[{id, rollcall, status}]`), which a sent report's page has no other copy of. A sent week is locked
     * (AD-12), so these are the marks it was sent with. `loa` is the leave that covers the week (the roll call screen's
     * shape, null with none) and `excused` why the week is excused automatically, so the summary names those troopers
     * apart rather than as unsigned.
     *
     * @return array{trainingStart: ?string, threadUrl: ?string, href: string, troopers: list<array{id: int, rollcall: string, status: ?string, loa: ?array<string, mixed>, excused: ?string}>}
     */
    private function rollcallProps(Unit $section, CarbonImmutable $weekStart): array
    {
        $practice = $this->practices->find($section->id, $weekStart);
        $week = $this->schedule->props($section->id, $weekStart, $practice)['week'] ?? null;
        $rows = $this->rollcallRoster->forWeek($section, $weekStart)->troopers;
        $ids = array_column($rows, 'id');
        $covers = $this->loaCoverage->forTroopers($ids, $weekStart);
        $excused = $this->autoExcused->forTroopers($ids, $weekStart);

        return [
            'trainingStart' => ($week['cancelled'] ?? false) ? null : ($week['start'] ?? null),
            'threadUrl' => $practice?->rollcall_thread_url,
            'href' => route('rollcall.show', ['unit' => $section->id, 'week' => $weekStart->toDateString()]),
            'troopers' => array_map(fn (array $row) => [
                'id' => $row['id'],
                'rollcall' => $row['rollcall'],
                'status' => $row['status'],
                'loa' => isset($covers[$row['id']]) && $covers[$row['id']]->isCovered() ? $covers[$row['id']]->toArray() : null,
                'excused' => $excused[$row['id']] ?? null,
            ], $rows),
        ];
    }

    private function currentWeek(): CarbonImmutable
    {
        return WeekOf::start(CarbonImmutable::now('UTC'));
    }

    /**
     * @return array{id: int, name: string, callsign: ?string, type: string}
     */
    private function unitProps(Unit $unit): array
    {
        return ['id' => $unit->id, 'name' => $unit->name, 'callsign' => $unit->callsign, 'type' => $unit->type->value];
    }

    /**
     * @param  Collection<int, string>  $senders  user id => `RANK Name`
     * @return array<string, mixed>
     */
    private function reportProps(?WeeklyReport $report, Collection $senders): array
    {
        return [
            'status' => $report?->status->value ?? 'none',
            'notes' => $report?->notes,
            'trainingSubject' => $report?->training_subject,
            'unaccounted' => $report?->unaccounted ?? [],
            // A sent section report's answers on owed make-ups (`[{trooper_id, done}]`), null when none was asked.
            'makeupChecks' => $report?->makeup_checks,
            'savedAt' => $report?->updated_at?->toIso8601String(),
            'sentAt' => $report?->sent_at?->toIso8601String(),
            'sentBy' => $report?->sent_by === null ? null : $this->sentBy($report, $senders),
        ];
    }

    /**
     * The platoon's training topic for the week, with the platoon it came from and who set it
     * (`RANK Name` from the roster, or their forum username).
     *
     * @return array<string, mixed>
     */
    private function topicProps(PlatoonTrainingTopic $topic, ?Unit $platoon): array
    {
        $setter = $topic->setter;
        $trooper = $setter?->cav_id === null ? null : $this->troopers->byCavId([$setter->cav_id])->get($setter->cav_id);

        return [
            'subject' => $topic->subject,
            'enforced' => $topic->enforced,
            // Written by the platoon's approved training plan (#380): it changes through the plan, not here.
            'fromPlan' => $topic->training_plan_id !== null,
            'platoon' => $platoon === null ? null : $this->unitProps($platoon),
            // "Hale.S for SGT Vasquez.R" when an Admin acting as the setter set it, "Hale.S acting as Platoon Leader
            // 1/A/1-7" when an Admin holding the billet did (#379).
            'setBy' => ($topic->set_by_admin === null ? '' : $topic->setterAdmin?->username.' for ')
                .($trooper?->display_name ?? $setter?->username)
                .($topic->setAsUnit === null ? '' : ' acting as '.$topic->setAsUnit->billet()),
            'setAt' => $topic->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function kpiProps(UnitKpis $kpis): array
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
     * @return array<string, ?int>
     */
    private function deltaProps(KpiDelta $delta): array
    {
        return [
            'strength' => $delta->strength,
            'rcBp' => $delta->rc30dBp,
            'spBp' => $delta->sp30dBp,
            'atRisk' => $delta->atRisk,
            'onLoa' => $delta->onLoa,
            'makeups' => $delta->makeups,
        ];
    }

    /**
     * What the deltas compare against (5.4): the prior week's sent snapshot; or, when that week
     * was not sent, the most recent earlier sent week ("no prior baseline"); or nothing at all —
     * the unit's first report; or, when last week was sent but either week is a roll-up short of a child's report,
     * "incomplete", with no change shown (#625). For a sent report this is what was true when it froze: a week
     * sent late, after it, never changes how it reads.
     *
     * @param  Collection<int, WeeklyReport>  $history
     * @return array{kind: string, week: ?string}
     */
    private function baseline(?ReportSnapshot $snapshot, ?WeeklyReport $sent, Collection $history, CarbonImmutable $weekStart): array
    {
        if ($snapshot?->delta !== null) {
            return ['kind' => 'prior', 'week' => $weekStart->subWeek()->toIso8601String()];
        }

        // Last week was sent, but one of the two weeks is short of a child's report, so no change is shown (#625).
        $prior = $history->first(fn (WeeklyReport $past) => $past->week_start->equalTo($weekStart->subWeek())
            && ($sent === null || $past->sent_at?->lessThan($sent->sent_at)));

        if ($snapshot !== null && $prior !== null && ($snapshot->missingChildren !== [] || ($prior->kpis['missing_children'] ?? []) !== [])) {
            return ['kind' => 'incomplete', 'week' => $prior->week_start->toIso8601String()];
        }

        $latest = $history->first(fn (WeeklyReport $past) => $sent === null || $past->sent_at?->lessThan($sent->sent_at));

        return $latest === null
            ? ['kind' => 'first', 'week' => null]
            : ['kind' => 'no_prior', 'week' => $latest->week_start->toIso8601String()];
    }

    /**
     * RC/SP over the last {@see TREND_WEEKS} weeks: each earlier week as it was sent (a week with
     * no sent report is a gap, never estimated), and this week as shown.
     *
     * @param  Collection<int, WeeklyReport>  $history
     * @return list<array<string, mixed>>
     */
    private function trend(CarbonImmutable $weekStart, ?ReportSnapshot $snapshot, Collection $history): array
    {
        $byWeek = $history->keyBy(fn (WeeklyReport $r) => $r->week_start->toDateString());
        $points = [];

        for ($back = self::TREND_WEEKS - 1; $back >= 0; $back--) {
            $week = $weekStart->subWeeks($back);
            $kpis = $back === 0 ? $snapshot?->kpis : $this->frozenKpis($byWeek->get($week->toDateString()));

            $points[] = [
                'week' => $week->toIso8601String(),
                'current' => $back === 0,
                // Whether there is a report for the week, apart from whether its rates could be worked out.
                'reported' => $kpis !== null,
                'rc' => $kpis === null ? null : ['numerator' => $kpis->rc30d->numerator, 'denominator' => $kpis->rc30d->denominator],
                'sp' => $kpis === null ? null : ['numerator' => $kpis->sp30d->numerator, 'denominator' => $kpis->sp30d->denominator],
            ];
        }

        return $points;
    }

    /** A sent report's frozen KPIs, or null when there is none or it cannot be read. */
    private function frozenKpis(?WeeklyReport $report): ?UnitKpis
    {
        return $report === null ? null : $this->frozen($report)?->kpis;
    }

    private function frozen(WeeklyReport $report): ?ReportSnapshot
    {
        try {
            return ReportSnapshot::fromArray($report->kpis);
        } catch (InvalidArgumentException|TypeError|ErrorException $e) {
            // A corrupt sent row is shown as unreadable rather than breaking the page, and reported
            // so the corruption does not go unnoticed.
            report($e);

            return null;
        }
    }

    /**
     * Each assigned trooper's facts for the week, as the readiness checklist and the preview's
     * roster read them: rollcall signature, SP mark and its source (AD-20), and the shared
     * service's at-risk/LOA/missed reading (AD-21). The mark is the week's one counting mark
     * (AD-14), the same the KPIs count: in the week of a transfer it may sit at the section the
     * trooper left, so the row and the numbers above it agree.
     *
     * @param  Collection<int, Trooper>  $roster
     * @return list<array<string, mixed>>
     */
    private function trooperRows(Unit $section, CarbonImmutable $weekStart, Collection $roster): array
    {
        $marks = $this->attendance->countingMarksOf($roster->pluck('id')->all(), $weekStart, $weekStart, includeDeparted: true)->keyBy('trooperId');
        $kpis = $this->kpis->trooperAttendance($section, $weekStart);
        // A first week after a transfer or joining is excused automatically (2026-10-30): accounted, like leave.
        $excused = $this->autoExcused->forTroopers($roster->pluck('id')->all(), $weekStart);
        // The one LOA rule (AD-21), as the roll call and the roster read it: a covered week reads LOA on both halves.
        $covers = $this->loaCoverage->forTroopers($roster->pluck('id')->all(), $weekStart);
        $late = $this->lateSignatures($section, $weekStart);

        $week = $weekStart->toDateString();

        return $roster->map(function (Trooper $trooper) use ($marks, $kpis, $excused, $covers, $late, $week) {
            /** @var CountingMark|null $mark */
            $mark = $marks->get($trooper->id);
            /** @var TrooperAttendance|null $reading */
            $reading = $kpis->get($trooper->id);

            return [
                'id' => $trooper->id,
                'name' => $this->trooperLabel($trooper),
                'username' => $trooper->username,
                'rankShort' => $trooper->rank_short,
                'rollcall' => $mark?->rollcall->value ?? 'unsigned',
                // The mark as recorded: one on a practice not over yet still shows, though it does not count yet (#634).
                'status' => ($mark?->recorded ?? $mark?->status)?->value,
                'source' => $mark?->source?->value,
                'atRisk' => $reading?->atRisk() ?? false,
                'missed' => $reading->missed ?? 0,
                'onLoa' => $reading->onLoa ?? false,
                // The leave that covers the week (the roll call screen's shape), null with none.
                'loa' => isset($covers[$trooper->id]) && $covers[$trooper->id]->isCovered() ? $covers[$trooper->id]->toArray() : null,
                // `recruit` or `transfer` when the week is excused automatically, else null.
                'excused' => $excused[$trooper->id] ?? null,
                // Asked for a make-up on this week's roll call and none recorded: the send asks whether they made it up.
                'owesMakeup' => in_array($week, $reading->makeupOwedWeeks ?? [], true),
                // When a late signature was given ({@see LateSignature}), null when in time or set by hand.
                'lateSignedAt' => $late[$trooper->id] ?? null,
            ];
        })->values()->all();
    }

    /**
     * The section's signatures this week that a reply gave after the week ended: trooper id => when ({@see LateSignature}),
     * read off the roll call thread's replies as the roll call page reads them. Empty with no practice or no thread.
     *
     * @return array<int, string>
     */
    private function lateSignatures(Unit $section, CarbonImmutable $weekStart): array
    {
        $practice = $this->practices->find($section->id, $weekStart);

        if ($practice === null || blank($practice->rollcall_thread_url)) {
            return [];
        }

        return LateSignature::forPractice($this->attendance->forPractice($practice)->keyBy('trooper_id'), $this->replies->forPractice($practice), $weekStart);
    }

    /**
     * A sent roll-up's children as it froze them: in the total, or missing at send. Their live
     * status and numbers now would contradict the frozen total (AD-12, AD-13).
     *
     * @param  Collection<int, Unit>  $children
     * @param  list<int>  $missing
     * @return list<array<string, mixed>>
     */
    private function frozenChildRows(Collection $children, array $missing): array
    {
        return $children->map(fn (Unit $child) => [
            ...$this->unitProps($child),
            'status' => in_array($child->id, $missing, true) ? 'missing' : 'included',
            'kpis' => null,
            'sentAt' => null,
            'trainingSubject' => null,
        ])->values()->all();
    }

    /**
     * The children whose report was sent again after this roll-up was sent, in the order listed. Their numbers in the
     * roll-up are the ones it froze; nothing is updated for them, so the leader decides whether to edit and send again.
     *
     * @param  Collection<int, Unit>  $children
     * @return list<array{id: int, name: string, callsign: ?string, type: string}>
     */
    private function changedChildren(WeeklyReport $report, Collection $children): array
    {
        if ($children->isEmpty() || $report->sent_at === null) {
            return [];
        }

        $reports = $this->reports->forUnits($children->modelKeys(), $report->week_start);

        return $children
            ->filter(function (Unit $child) use ($reports, $report) {
                $sent = $reports->get($child->id);

                return $sent?->status === WeeklyReportStatus::Sent && $sent->revisions !== null && $sent->sent_at?->greaterThan($report->sent_at);
            })
            ->map(fn (Unit $child) => $this->unitProps($child))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Unit>  $children
     * @return list<array<string, mixed>>
     */
    private function childRows(Unit $unit, CarbonImmutable $weekStart, Collection $children): array
    {
        if ($children->isEmpty()) {
            return [];
        }

        $reports = $this->reports->forUnits($children->modelKeys(), $weekStart);

        try {
            $rows = collect($this->rollups->forUnit($unit, $weekStart)->children)
                ->map(fn (ChildReport $child) => ['unit' => $child->unit, 'status' => $child->status->value, 'kpis' => $child->kpis]);
        } catch (ReportKpisUnavailableException) {
            // A child's sent snapshot cannot be read (the page's `kpiError` already says so and
            // reported it): every child is still listed, the unreadable one with no numbers.
            $rows = $children->map(fn (Unit $child) => [
                'unit' => $child,
                'status' => match ($reports->get($child->id)?->status) {
                    WeeklyReportStatus::Sent => ChildReportStatus::Sent->value,
                    WeeklyReportStatus::Draft => ChildReportStatus::Draft->value,
                    null => ChildReportStatus::NotStarted->value,
                },
                'kpis' => $this->readableKpis($reports->get($child->id)),
            ]);
        }

        return $rows->map(fn (array $row) => [
            ...$this->unitProps($row['unit']),
            'status' => $row['status'],
            'kpis' => $row['kpis'] === null ? null : $this->kpiProps($row['kpis']),
            'sentAt' => $reports->get($row['unit']->id)?->sent_at?->toIso8601String(),
            'trainingSubject' => $reports->get($row['unit']->id)?->training_subject,
        ])->values()->all();
    }

    /** A sent report's frozen KPIs, or null when it is not sent or cannot be read (reported by the caller). */
    private function readableKpis(?WeeklyReport $report): ?UnitKpis
    {
        if ($report?->status !== WeeklyReportStatus::Sent) {
            return null;
        }

        try {
            return UnitKpis::fromArray($report->kpis);
        } catch (InvalidArgumentException|TypeError|ErrorException) {
            return null;
        }
    }

    /**
     * @param  Collection<int, string>  $senders
     * @return array<string, mixed>
     */
    private function historyRow(WeeklyReport $report, Collection $senders): array
    {
        $snapshot = $this->frozen($report);

        return [
            'week' => $report->week_start->toIso8601String(),
            'sentAt' => $report->sent_at?->toIso8601String(),
            'sentBy' => $this->sentBy($report, $senders),
            'kpis' => $snapshot === null ? null : $this->kpiProps($snapshot->kpis),
            'delta' => $snapshot?->delta === null ? null : $this->deltaProps($snapshot->delta),
            'missingChildren' => $snapshot->missingChildren ?? [],
            'notes' => $report->notes,
            'trainingSubject' => $report->training_subject,
            'unaccounted' => $report->unaccounted ?? [],
        ];
    }

    /**
     * The earlier versions of a sent report, newest first, each as {@see historyRow()} shows a sent report, with who
     * reopened it and who replaced it by sending again, when and why (`reopened`, `replaced`: `{at, by, reason}` or
     * null when the trail has no entry for it). Empty for a report never edited.
     *
     * @return list<array<string, mixed>>
     */
    private function revisionRows(WeeklyReport $report, AuditLogRepository $audit): array
    {
        $revisions = array_values($report->revisions ?? []);

        if ($revisions === []) {
            return [];
        }

        $trail = ReportRevisionTrail::pair(
            $revisions,
            $audit->forTarget($report, [ReopenWeeklyReportHandler::ACTION, SendWeeklyReportHandler::RESENT]),
            SendWeeklyReportHandler::RESENT,
            ReopenWeeklyReportHandler::ACTION,
        );
        $actors = collect($trail)->flatMap(fn (array $pair) => [$pair['reopened']?->actor, $pair['replaced']?->actor]);
        $labels = $this->userLabels(collect($revisions)->pluck('sent_by')->filter()->unique()->map(fn ($id) => $this->users->find((int) $id))->merge($actors));
        $event = fn (?AuditLogEntry $entry) => $entry === null ? null : [
            'at' => $entry->created_at?->toIso8601String(),
            'by' => $labels->get($entry->actor_id),
            'reason' => $entry->reason,
        ];

        $rows = [];
        foreach ($revisions as $i => $revision) {
            // Read back as the report it was, so it is shown the way any sent report is.
            $past = (new WeeklyReport)->forceFill([
                'week_start' => $report->week_start,
                'kpis' => $revision['kpis'] ?? null,
                'notes' => $revision['notes'] ?? null,
                'training_subject' => $revision['training_subject'] ?? null,
                'unaccounted' => $revision['unaccounted'] ?? [],
                'sent_at' => $revision['sent_at'] ?? null,
                'sent_by' => $revision['sent_by'] ?? null,
            ]);

            $rows[] = [
                ...$this->historyRow($past, $labels),
                'reopened' => $event($trail[$i]['reopened']),
                'replaced' => $event($trail[$i]['replaced']),
            ];
        }

        return array_reverse($rows);
    }

    /**
     * Who sent a report: the sender's label, "Hale.S for SGT Mercer.J" when an Admin acting as them sent it, or
     * "Hale.S acting as Section Leader 2/1/A/1-7" when an Admin holding the billet did (#379).
     *
     * @param  Collection<int, string>  $senders  {@see senderLabels()}
     */
    private function sentBy(WeeklyReport $report, Collection $senders): ?string
    {
        $sender = $senders->get($report->sent_by);
        $billet = $report->sent_as_unit === null ? null : $this->units->find($report->sent_as_unit)?->billet();

        return match (true) {
            $report->sent_by_admin !== null => $senders->get($report->sent_by_admin).' for '.$sender,
            $billet !== null => "{$sender} acting as {$billet}",
            default => $sender,
        };
    }

    /**
     * `RANK Name` for each sender, and each Admin who sent one while acting as them: the roster name of the trooper
     * their account is linked to, or their forum username when the roster has none.
     *
     * @param  Collection<int, WeeklyReport>  $sent
     * @return Collection<int, string> user id => label
     */
    private function senderLabels(Collection $sent): Collection
    {
        return $this->userLabels($sent->map(fn (WeeklyReport $r) => $r->relationLoaded('sender') ? $r->sender : $this->users->find($r->sent_by))
            ->merge($sent->pluck('sent_by_admin')->filter()->unique()->map(fn ($id) => $this->users->find((int) $id))));
    }

    /**
     * `RANK Name` for each user, or their forum username when the roster has none.
     *
     * @param  Collection<int, ?User>  $users
     * @return Collection<int, string> user id => label
     */
    private function userLabels(Collection $users): Collection
    {
        $users = $users->filter()->unique('id');
        $troopers = $this->troopers->byCavId($users->pluck('cav_id')->filter()->values()->all());

        return $users->mapWithKeys(fn (User $user) => [
            $user->id => $troopers->get($user->cav_id)?->display_name ?? $user->username,
        ]);
    }

    /** `SGT Vasquez.R` — the roster's own rendering of a trooper (2.10). */
    private function trooperLabel(Trooper $trooper): string
    {
        return $trooper->display_name;
    }
}
