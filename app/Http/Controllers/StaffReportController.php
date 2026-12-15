<?php

namespace App\Http\Controllers;

use App\Authorization\DemoModeState;
use App\Authorization\ScopeResolver;
use App\Authorization\StaffReportAccess;
use App\Commands\MasterReportSheet\SendToMasterReportSheet;
use App\Commands\MasterReportSheet\SendToMasterReportSheetHandler;
use App\Commands\StaffReports\PushStaffReportToSheet;
use App\Commands\StaffReports\PushStaffReportToSheetHandler;
use App\Commands\StaffReports\SendStaffReport;
use App\Commands\StaffReports\SendStaffReportHandler;
use App\Commands\StaffReports\StaffReportForbiddenException;
use App\Commands\StaffReports\StaffReportRefusedException;
use App\Commands\Units\AccountabilityRules;
use App\Jobs\PushStaffReportToSheetJob;
use App\Jobs\SendToMasterReportSheetJob;
use App\Kpi\FirstWeek;
use App\Kpi\Headcount;
use App\Kpi\KpiService;
use App\Kpi\StaffHqHealth;
use App\Milpac\SelfReportedGame;
use App\Milpac\StaffReportWeek;
use App\Models\AuditLogEntry;
use App\Models\StaffReport;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\AuditLogRepository;
use App\Repositories\PracticeHeldState;
use App\Repositories\ReportEditWindow;
use App\Repositories\ReportRevisionTrail;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitGame;
use App\Repositories\UnitRepository;
use App\Rollcall\WeekEvents;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The weekly staff report: a platoon, company or battalion HQ staff member says whether they attended a
 * section practice or an FTX that week, and which, with the other events they attended and their notes. One page per
 * staff member and week. `/staff-report` opens the viewer's own for the running week, which can be sent before it ends;
 * a report for the week before that is still owed is pointed at from there ({@see StaffReportOwed}). Orchestration only: the send
 * is one audited Command whose handler decides who may ({@see StaffReportAccess}: the staff member alone) and which
 * week; a view-as preview is refused before it gets here (`ReadOnlyWhileViewingAs`).
 *
 * Reading one: the staff member, the chain above their HQ (as the unit above it is read) and Admins. Anyone else, and a
 * trooper who files no report for that week, answers 404, like a page that does not exist (AD-8).
 */
class StaffReportController extends Controller
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly StaffReportAccess $access,
        private readonly TrooperRepository $troopers,
        private readonly UnitRepository $units,
        private readonly StaffReportWeek $week,
        private readonly Headcount $headcount,
        private readonly PushStaffReportToSheetHandler $sheet,
        private readonly StaffHqHealth $health,
        private readonly AccountabilityRules $accountability,
        private readonly SectionPracticeRepository $practices,
        private readonly FirstWeek $firstWeek,
    ) {}

    /**
     * The viewer's own staff report, always for the running week: a report still owed for the week before is warned
     * about there, with a link to it.
     */
    public function own(Request $request): RedirectResponse
    {
        $trooper = $this->access->ownTrooper($request->user()) ?? abort(404);

        return redirect()->route('staff-report.show', [
            'trooper' => $trooper->id,
            'week' => WeekOf::start(CarbonImmutable::now())->toDateString(),
        ]);
    }

    public function show(Request $request, AuditLogRepository $audit, ReportEditProps $editProps, SelfReportedGame $selfReported, StaffReportOwed $owed, WeekEvents $weekEvents, int $trooper, string $week): Response|RedirectResponse
    {
        // A link with another day of the week opens the week (its Saturday), before anything else is read.
        if (($opens = WeekOf::otherDayOf($week)) !== null) {
            return redirect()->route('staff-report.show', ['trooper' => $trooper, 'week' => $opens->toDateString()]);
        }

        $trooper = $this->troopers->find($trooper) ?? abort(404);
        $weekStart = $this->weekStart($week);
        $user = $request->user();
        $self = $this->scope->isOwnTrooper($user, $trooper);
        $hq = $this->access->hqInWeek($trooper, $weekStart);

        // The staff member always reaches their own page, to read that a week has no report for them; anyone else only
        // a report that exists for them to read.
        abort_unless($self || ($hq !== null && $this->access->mayRead($user, $trooper, $hq)), 404);

        $report = $this->week->report($trooper, $weekStart);
        $beforeFloor = WeekOf::isBeforeFloor($weekStart);
        $canSend = $self && $report === null && $hq !== null && $trooper->status->isServing() && ! $beforeFloor
            && $this->access->maySend($user, $trooper);
        // Sent: the staff member may send it again, with a reason, until it locks at its deadline, or until the time an
        // approved request to edit it unlocked it to.
        $sentRow = $report === null ? null : $this->week->find($trooper, $weekStart);
        $unlockedUntil = $sentRow?->unlocked_until;
        $mayAsk = $self && $hq !== null && $trooper->status->isServing() && $this->access->maySend($user, $trooper);
        $canEdit = $mayAsk && $report !== null && ! $beforeFloor && ReportEditWindow::mayEdit($weekStart, $unlockedUntil);
        $current = WeekOf::start(CarbonImmutable::now());

        return Inertia::render('StaffReport', [
            'trooper' => ['id' => $trooper->id, 'displayName' => $trooper->display_name],
            'self' => $self,
            'hq' => $hq === null ? null : ['id' => $hq->id, 'label' => $hq->callsign ?? $hq->name, 'type' => $hq->type->value],
            'week' => [
                'date' => $weekStart->toDateString(),
                'start' => $weekStart->toIso8601String(),
                'due' => WeekOf::reportDue($weekStart)->toIso8601String(),
                // As on a unit's report: an unsent one stops being called overdue once the week leaves the KPI window.
                'overdueUntil' => WeekOf::next($weekStart, KpiService::WINDOW_WEEKS)->toIso8601String(),
                'previous' => $weekStart->subWeek()->toDateString(),
                'next' => $weekStart->addWeek()->lessThanOrEqualTo($current) ? $weekStart->addWeek()->toDateString() : null,
                'beforeFloor' => $beforeFloor,
                // Before the portal was in use ({@see FirstWeek}): never due, so no deadline, countdown or overdue notice.
                'notDue' => $this->firstWeek->isBefore($weekStart),
                // The week before, while the staff member still owes its report (not on leave that week): the page
                // warns and links to it. Their own page only.
                'owed' => $self ? $owed->previousWeek($trooper, $weekStart) : null,
            ],
            'report' => $report === null ? null : [
                ...$this->withOwn($report, $hq),
                // The versions an edit replaced, newest first.
                'revisions' => $this->revisionRows($this->week->find($trooper, $weekStart), $trooper, $audit),
            ],
            // Whether the reports Google Sheet is set up, so a reader is told when a row has not gone to it yet.
            'sheetConfigured' => $this->sheet->sheetConfigured(),
            'canSend' => $canSend,
            'canEdit' => $canEdit,
            // Demo mode's "Delete this staff report" (Admins, a sent report only).
            'canDemoDelete' => $sentRow !== null && app(DemoModeState::class)->isOn() && $this->scope->actsAsAdmin($user),
            // Locked: asking a leader above to unlock it, and their decision ({@see ReportEditProps}).
            'editRequest' => $sentRow === null || $beforeFloor || ($sentRow->unit_id ?? $hq?->id) === null ? null
                : $editProps->for($user, $sentRow->unit_id ?? $hq->id, $trooper->id, $weekStart, $unlockedUntil, $mayAsk, $this->scope->activeViewAs($user) !== null),
            // What the picker starts from: the week's staff practice entries (ticked, with who entered each) and the
            // practices the game server saw them at (a hint, never ticked for them).
            'entries' => $report === null ? $this->week->entries($trooper, $weekStart) : [],
            'seen' => $canSend || $canEdit ? $this->week->seenSectionIds($trooper, $weekStart) : [],
            'sections' => $canSend || $canEdit ? $this->sections($hq, $weekStart) : [],
            // What the HQ reports under its accountability options, and how far the picker reaches.
            'accountability' => ($canSend || $canEdit) && $hq !== null ? array_diff_key($this->accountability->staff($hq), ['counts' => true]) : null,
            // The week's 7Cav calendar events for the HQ's game (#553), as the roll call lists them: an FTX, operation or
            // class is picked from those of its kind, filling in its name and date. Which of the three the report offers
            // is the HQ's accountability options. Typing them stays the fallback when none is listed.
            'events' => ($canSend || $canEdit) && $hq !== null ? $weekEvents->forSection($hq, $weekStart) : null,
            'maxPractices' => SendStaffReportHandler::MAX_PRACTICES,
            'limits' => [
                'ftxName' => SendStaffReportHandler::MAX_FTX_NAME,
                'otherEvents' => SendStaffReportHandler::MAX_OTHER_EVENTS,
                'notes' => SendStaffReportHandler::MAX_NOTES,
                'officeHourNote' => SendStaffReportHandler::MAX_OFFICE_HOUR_NOTE,
            ],
            // The sections whose practice the sent report claims but the section marked as not held: everyone who reads
            // it, the staff member too. It only flags the report; what it met stands as sent.
            'conflict' => $sentRow === null ? null : ($this->week->conflicts([$sentRow], $weekStart)[$trooper->id] ?? null),
            // Where the game server disagrees with the sent report: readers only, never the staff member themselves.
            'discrepancy' => $report === null || $self ? null
                : ($this->week->discrepancies([$this->week->find($trooper, $weekStart)], $weekStart)[$trooper->id] ?? null),
            // A reader's view only: how the HQ's unit stood that week and the weeks before, and how many of its staff
            // kept to the one practice rule. Never on the staff member's own page.
            'health' => $self || $hq === null ? null : $this->healthOf($hq, $weekStart),
            // The HQ's game when its attendance can never be read: one notice in place of the "No game server data" alerts.
            'selfReported' => $hq === null ? null : $selfReported->for($hq->id),
        ]);
    }

    public function send(Request $request, SendStaffReportHandler $handler, SendToMasterReportSheetHandler $masterSheet, Dispatcher $bus, int $trooper, string $week): RedirectResponse
    {
        $found = $this->troopers->find($trooper);
        abort_unless($found !== null && ($this->scope->isOwnTrooper($request->user(), $found) || $this->scope->canSee($request->user(), $found)), 404);
        $weekStart = $this->weekStart($week);

        $data = $request->validate([
            'attended' => ['required', 'boolean'],
            'section_ids' => ['present', 'array', 'max:'.SendStaffReportHandler::MAX_PRACTICES],
            'section_ids.*' => ['integer'],
            // The rules on what goes with what (an FTX's name and date, the week) are the handler's; these bound the request.
            'practice_type' => ['nullable', 'string', 'in:sp,ftx,operation,class,event'],
            'presence_type' => ['nullable', 'string', 'in:public_server,office_hour,none'],
            'ftx_name' => ['nullable', 'string', 'max:'.SendStaffReportHandler::MAX_FTX_NAME],
            'ftx_date' => ['nullable', 'string', 'max:10'],
            'other_events' => ['nullable', 'string', 'max:'.SendStaffReportHandler::MAX_OTHER_EVENTS],
            'notes' => ['nullable', 'string', 'max:'.SendStaffReportHandler::MAX_NOTES],
            'office_hour_date' => ['nullable', 'string', 'max:10'],
            'office_hour_note' => ['nullable', 'string', 'max:'.SendStaffReportHandler::MAX_OFFICE_HOUR_NOTE],
            // Required by the handler when this edits a report already sent.
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'attended.required' => 'Answer Yes or No.',
            'section_ids.max' => 'Pick at most :max practices.',
            'practice_type.in' => 'Pick what it was.',
            'presence_type.in' => 'Pick Public server hour, Office hour or No.',
            'office_hour_note.max' => 'Keep the office hour note to :max characters.',
            'ftx_name.max' => 'Keep the FTX name to :max characters.',
            'other_events.max' => 'Keep the other events to :max characters.',
            'notes.max' => 'Keep the notes to :max characters.',
            'reason.max' => 'Keep the reason to :max characters.',
        ]);

        try {
            $report = $handler->handle($request->user(), new SendStaffReport(
                $found->id,
                $weekStart,
                (bool) $data['attended'],
                array_map('intval', $data['section_ids']),
                $data['practice_type'] ?? null,
                $data['ftx_name'] ?? null,
                $data['ftx_date'] ?? null,
                $data['other_events'] ?? null,
                $data['notes'] ?? null,
                $data['office_hour_date'] ?? null,
                $data['office_hour_note'] ?? null,
                $data['reason'] ?? null,
                presenceType: $data['presence_type'] ?? null,
            ));
        } catch (StaffReportForbiddenException $e) {
            abort(403, $e->getMessage());
        } catch (StaffReportRefusedException $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }

        // The copy to the reports sheet is queued and never part of the send: if it cannot even be queued, the report
        // stands and reads "Not sent to the sheet yet". S6 HQ's Master report sheet endpoint (#185) takes it when set
        // up, else the Google Sheets copy does.
        if ($masterSheet->isConfigured()) {
            rescue(fn () => $bus->dispatch(new SendToMasterReportSheetJob(new SendToMasterReportSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id))));
        } elseif ($this->sheet->copies()) {
            rescue(fn () => $bus->dispatch(new PushStaffReportToSheetJob(new PushStaffReportToSheet($report->id))));
        }

        return redirect()->route('staff-report.show', ['trooper' => $found->id, 'week' => $weekStart->toDateString()]);
    }

    /**
     * Every section with troopers in it (#442) that the HQ's accountability options count ({@see AccountabilityRules::staff()};
     * by default their own platoon or company, or for battalion HQ staff the battalion). The send refuses any other.
     * The host's rollcall lists them there as a staff guest. `group` names the HQ, so the picker groups them, then in order of battle (company letter, platoon,
     * section; {@see battleKey()}). `platoon` names the section's parent unit, which the picker uses as a small heading.
     *
     * Unless "another game" is ticked, only sections that play the HQ's game are offered ({@see UnitGame}, inherited
     * down the tree): an HLL HQ sees HLL sections. When the HQ or a section has no game on its chain, that section is kept, since nothing says it plays
     * another game.
     *
     * `held` says where the section's practice that week stands ({@see PracticeHeldState}): `held`, `unmarked` or
     * `not_held` once its time has passed, which can be ticked; `upcoming`, `no_slot` or `cancelled`, which cannot. The
     * send refuses a section practice that cannot be ticked.
     *
     * @return list<array{id: int, label: string, own: bool, group: ?string, platoon: ?string, held: string}>
     */
    private function sections(?Unit $hq, CarbonImmutable $weekStart): array
    {
        $tree = $this->units->tree();
        $byId = $tree->keyBy('id');
        $ancestors = [];
        for ($node = $hq, $guard = 0; $node !== null && $guard < 8 && $node->type !== UnitType::Regiment; $guard++) {
            $ancestors[] = $node;
            $node = $node->parent_id === null ? null : $byId->get($node->parent_id);
        }

        if ($hq === null) {
            return [];
        }

        $counts = $this->accountability->staff($hq)['counts'];
        $offered = $this->headcount->withoutEmptyLineUnits($tree->filter(fn (Unit $unit) => $unit->type === UnitType::Section && $counts($unit)));
        $held = $this->practices->heldStates($offered->pluck('id')->map(fn ($id) => (int) $id)->values()->all(), $weekStart);

        return $offered
            ->map(function (Unit $unit, int $order) use ($hq, $ancestors, $byId, $held) {
                $rank = count($ancestors);
                $group = null;
                foreach ($ancestors as $i => $ancestor) {
                    if (str_starts_with($unit->path, $ancestor->path)) {
                        [$rank, $group] = [$i, $ancestor->callsign ?? $ancestor->name];
                        break;
                    }
                }

                return [
                    'id' => $unit->id,
                    'label' => $unit->callsign ?? $unit->name,
                    'own' => $hq !== null && str_starts_with($unit->path, $hq->path),
                    'group' => $group,
                    'platoon' => ($parent = $byId->get($unit->parent_id)) === null ? null : ($parent->callsign ?? $parent->name),
                    'held' => $held[$unit->id] ?? PracticeHeldState::NO_SLOT,
                    'rank' => $rank,
                    'order' => $order,
                    'battle' => self::battleKey($unit->callsign),
                ];
            })
            ->sort(fn (array $a, array $b) => ($a['rank'] <=> $b['rank']) ?: self::battleCompare($a['battle'], $b['battle']) ?: ($a['order'] <=> $b['order']))
            ->map(fn (array $row) => array_diff_key($row, ['rank' => true, 'order' => true, 'battle' => true]))
            ->values()
            ->all();
    }

    /**
     * A sort key in order of battle from a callsign read top down: "2/1/D/1-7" is battalion 1, company D, platoon 1,
     * section 2. Battalions of the regiment ("1-7", "2-7") come first by number, then companies by letter, then
     * platoons and sections by number. Anything else (DEVCOM and similar, or no callsign) sorts after them, and ties
     * keep the unit tree's order. The tree alone is not enough: siblings there sit in creation order, which follows
     * the org sync and not the order of battle.
     *
     * @return list<int|string>
     */
    private static function battleKey(?string $callsign): array
    {
        $segments = $callsign === null || trim($callsign) === '' ? [] : array_reverse(explode('/', trim($callsign)));
        if ($segments === [] || preg_match('/^(\d+)-\d+$/', $segments[0], $battalion) !== 1) {
            return [1, $callsign ?? ''];
        }

        $key = [0, (int) $battalion[1]];
        foreach (array_slice($segments, 1) as $segment) {
            // Numbers before letters at one level, numbers by value, letters A to Z.
            $key[] = ctype_digit($segment) ? sprintf('0%08d', (int) $segment) : '1'.strtoupper($segment);
        }

        return $key;
    }

    /**
     * Two {@see battleKey()} keys compared level by level (PHP's array `<=>` would compare their lengths first), a
     * shorter key that is a prefix of the other first.
     *
     * @param  list<int|string>  $a
     * @param  list<int|string>  $b
     */
    private static function battleCompare(array $a, array $b): int
    {
        foreach ($a as $i => $value) {
            if (! array_key_exists($i, $b)) {
                return 1;
            }
            $order = is_int($value) && is_int($b[$i]) ? $value <=> $b[$i] : strcmp((string) $value, (string) $b[$i]);
            if ($order !== 0) {
                return $order;
            }
        }

        return count($a) <=> count($b);
    }

    /**
     * {@see StaffHqHealth} for the HQ's unit, with how many of the HQ's staff that week sent a report that keeps to the
     * one practice rule.
     *
     * @return array<string, mixed>
     */
    private function healthOf(Unit $hq, CarbonImmutable $weekStart): array
    {
        $staff = $this->week->hqStaff($hq, $weekStart);

        return [
            ...$this->health->forUnit($hq, $weekStart),
            'staff' => [
                'total' => count($staff),
                'met' => count(array_filter($staff, fn (array $row) => $row['report'] !== null
                    && StaffReportWeek::metRule(StaffReportWeek::reportProps($row['report'])))),
            ],
        ];
    }

    /**
     * @param  array{sentAt: string, attended: bool, practices: list<array{sectionId: int, section: ?string}>}  $report
     * @return array<string, mixed>
     */
    /**
     * The earlier versions of a sent staff report, newest first, each as the page reads a sent report, with who sent it
     * again, when and why (`replaced`: `{at, by, reason}`, null when the trail has no entry for it).
     *
     * @return list<array<string, mixed>>
     */
    private function revisionRows(?StaffReport $report, Trooper $trooper, AuditLogRepository $audit): array
    {
        $revisions = array_values($report?->revisions ?? []);

        if ($report === null || $revisions === []) {
            return [];
        }

        $trail = ReportRevisionTrail::pair($revisions, $audit->forTarget($report, [SendStaffReportHandler::EDITED]), SendStaffReportHandler::EDITED);
        // Only the staff member sends their report, so each version is theirs; an actor is named as the roster has them.
        $by = fn (AuditLogEntry $entry) => $entry->actor?->cav_id === $trooper->cav_id ? $trooper->display_name : $entry->actor?->username;

        $rows = [];
        foreach ($revisions as $i => $revision) {
            $replaced = $trail[$i]['replaced'];
            $rows[] = [
                // Read back as the report it was, so it is shown the way the sent report is.
                ...StaffReportWeek::reportProps((new StaffReport)->forceFill($revision)),
                'sentBy' => $trooper->display_name,
                'replaced' => $replaced === null ? null : [
                    'at' => $replaced->created_at?->toIso8601String(),
                    'by' => $by($replaced),
                    'reason' => $replaced->reason,
                ],
            ];
        }

        return array_reverse($rows);
    }

    private function withOwn(array $report, ?Unit $hq): array
    {
        $paths = $this->units->tree()->keyBy('id');

        return [
            ...$report,
            'practices' => array_map(fn (array $practice) => [
                ...$practice,
                'own' => $hq !== null && ($section = $paths->get($practice['sectionId'])) instanceof Unit && str_starts_with($section->path, $hq->path),
            ], $report['practices']),
        ];
    }

    /** `YYYY-MM-DD` of a Saturday that opens a Cav week no later than the current one (AD-11), else 404. */
    private function weekStart(string $week): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $week, 'UTC');

        abort_if($date === false || $date->toDateString() !== $week || ! WeekOf::start($date)->equalTo($date)
            || $date->greaterThan(WeekOf::start(CarbonImmutable::now())), 404);

        return $date;
    }
}
