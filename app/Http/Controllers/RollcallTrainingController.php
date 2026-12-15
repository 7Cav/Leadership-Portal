<?php

namespace App\Http\Controllers;

use App\Commands\Attendance\CreateRollcall;
use App\Commands\Attendance\CreateRollcallForbiddenException;
use App\Commands\Attendance\CreateRollcallHandler;
use App\Commands\Attendance\CreateRollcallRefusedException;
use App\Commands\Attendance\InvalidAttendanceMarkException;
use App\Commands\Attendance\RollcallWeekLockedException;
use App\Commands\Practices\InvalidPracticeSlotException;
use App\Commands\Practices\PracticeSchedule;
use App\Commands\WeeklyReports\InvalidReportContentException;
use App\Commands\WeeklyReports\SaveReportNotes;
use App\Commands\WeeklyReports\SaveReportNotesHandler;
use App\Commands\WeeklyReports\SendWeeklyReportForbiddenException;
use App\Commands\WeeklyReports\SetSectionTrainingSubject;
use App\Commands\WeeklyReports\SetSectionTrainingSubjectHandler;
use App\Commands\WeeklyReports\TrainingSubjectEnforcedException;
use App\Repositories\ReportEditWindow;
use App\Repositories\UnitRepository;
use App\Repositories\WeeklyReportAlreadySentException;
use App\Repositories\WeeklyReportRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * The roll call's weekly cycle (#703): creating a week's roll call with its training date and topic, and the topic on
 * its own, which is the weekly report's training subject. Each write is an audited Command gated by the section's
 * write scope (AD-8); a view-as preview is refused before it gets here (`ReadOnlyWhileViewingAs`). Answers JSON with
 * the props it changed as they now stand, so the page takes the server's word: 403 outside scope, 422 for a value that
 * cannot be saved, 409 with `locked` for a sent week (AD-12), and for the notes of a reopened one, 409 with `editing`.
 */
class RollcallTrainingController extends Controller
{
    public function __construct(
        private readonly RollcallCycleProps $cycle,
        private readonly UnitRepository $units,
        private readonly PracticeSchedule $schedule,
        private readonly WeeklyReportRepository $reports,
    ) {}

    /**
     * Create the week's roll call (flow 2). Answers the `flow`, `training` and `practiceSlot` props as they now stand.
     */
    public function create(Request $request, int $unit, CreateRollcallHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            // An ISO 8601 instant in the week; the page sends it in Zulu. Null leaves this week's date as it is.
            'moved_to' => ['nullable', 'date'],
            'cancelled' => ['sometimes', 'boolean'],
            // No key leaves the topic as it is (the page sends none for a locked topic). An empty one, which arrives as
            // null (`ConvertEmptyStringsToNull`), clears the section's own entry.
            'subject' => ['nullable', 'string', 'max:255'],
        ], ['subject.max' => 'Keep the training topic to :max characters.']);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $weekStart = WeekOf::start(CarbonImmutable::createFromFormat('!Y-m-d', $request->input('week'), 'UTC'));

        // Next week's roll call may be created early (it is posted early too); further ahead may not.
        if ($weekStart->greaterThan(WeekOf::upcoming(CarbonImmutable::now()))) {
            return response()->json(['message' => 'Only next week\'s roll call can be created early.'], 422);
        }

        try {
            $handler->handle($request->user(), new CreateRollcall(
                $unit,
                $weekStart->toDateTimeImmutable(),
                $request->filled('moved_to') ? CarbonImmutable::parse($request->input('moved_to'))->utc()->toDateTimeImmutable() : null,
                $request->boolean('cancelled'),
                $request->has('subject') ? (string) $request->input('subject') : null,
            ));
        } catch (CreateRollcallForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidAttendanceMarkException|CreateRollcallRefusedException|InvalidPracticeSlotException|InvalidReportContentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (TrainingSubjectEnforcedException) {
            return response()->json(['message' => "Your platoon set this week's training topic and locked it, so it cannot be changed here. Reload the page to see it."], 422);
        } catch (RollcallWeekLockedException|WeeklyReportAlreadySentException) {
            return response()->json(['message' => 'The report for this week has been sent, so its roll call is locked.', 'locked' => true], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error creating the roll call. Try again in a moment.'], 500);
        }

        $section = $this->units->find($unit);

        return response()->json([
            'flow' => $this->cycle->flow($section, $weekStart),
            'training' => $this->cycle->training($section, $weekStart, true),
            'practiceSlot' => $this->schedule->props($unit, $weekStart, null),
        ]);
    }

    /**
     * The report's notes and the reasons for its unaccounted troopers, from the close step (#703). Answers the
     * `reportDraft` prop as it now stands.
     */
    public function notes(Request $request, int $unit, SaveReportNotesHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            'notes' => ['present', 'nullable', 'string', 'max:5000'],
            'unaccounted' => ['present', 'array', 'max:200'],
            'unaccounted.*.trooper_id' => ['required', 'integer'],
            'unaccounted.*.reason' => ['required', 'string'],
        ], ['notes.max' => 'Keep the notes to :max characters.']);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $weekStart = WeekOf::start(CarbonImmutable::createFromFormat('!Y-m-d', $request->input('week'), 'UTC'));

        if ($weekStart->greaterThan(WeekOf::start(CarbonImmutable::now()))) {
            return response()->json(['message' => 'A future week cannot be changed yet.'], 422);
        }

        try {
            $handler->handle($request->user(), new SaveReportNotes(
                $unit,
                $weekStart->toDateTimeImmutable(),
                $request->input('notes'),
                array_map(fn (array $row) => ['trooper_id' => (int) $row['trooper_id'], 'reason' => (string) $row['reason']], $request->input('unaccounted', [])),
            ));
        } catch (SendWeeklyReportForbiddenException) {
            return response()->json(['message' => 'This section is outside your scope.'], 403);
        } catch (InvalidReportContentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (TrainingSubjectEnforcedException) {
            return response()->json(['message' => "Your platoon changed this week's training topic. Reload the page to see it."], 422);
        } catch (WeeklyReportAlreadySentException) {
            // A report reopened with Edit report (#1021) takes its notes on the report page, with the re-send: refused
            // without `locked`, since the roll call itself is open and reloading would not change the answer.
            if (ReportEditWindow::isEditing($this->reports->find($unit, $weekStart))) {
                return response()->json(['message' => 'This report is being edited. Change its notes and reasons on the report page, then send it again there.', 'editing' => true], 409);
            }

            return response()->json(['message' => 'The report for this week has been sent, so its roll call is locked.', 'locked' => true], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error saving the notes. Try again in a moment.'], 500);
        }

        return response()->json(['reportDraft' => $this->cycle->draft($this->units->find($unit), $weekStart)]);
    }

    public function topic(Request $request, int $unit, SetSectionTrainingSubjectHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'week' => ['required', 'date_format:Y-m-d'],
            'subject' => ['present', 'nullable', 'string', 'max:255'],
        ], ['subject.max' => 'Keep the training topic to :max characters.']);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $weekStart = WeekOf::start(CarbonImmutable::createFromFormat('!Y-m-d', $request->input('week'), 'UTC'));

        // The topic goes in the post, so next week's may be set with its early roll call.
        if ($weekStart->greaterThan(WeekOf::upcoming(CarbonImmutable::now()))) {
            return response()->json(['message' => 'A week after next cannot be changed yet.'], 422);
        }

        try {
            $handler->handle($request->user(), new SetSectionTrainingSubject($unit, $weekStart->toDateTimeImmutable(), $request->input('subject')));
        } catch (SendWeeklyReportForbiddenException) {
            return response()->json(['message' => 'This section is outside your scope.'], 403);
        } catch (InvalidReportContentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (TrainingSubjectEnforcedException) {
            return response()->json(['message' => "Your platoon set this week's training topic and locked it, so it cannot be changed here. Reload the page to see it."], 422);
        } catch (WeeklyReportAlreadySentException) {
            return response()->json(['message' => 'The report for this week has been sent, so its roll call is locked.', 'locked' => true], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error saving the training topic. Try again in a moment.'], 500);
        }

        return response()->json(['training' => $this->cycle->training($this->units->find($unit), $weekStart, true)]);
    }
}
