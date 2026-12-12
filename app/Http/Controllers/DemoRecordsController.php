<?php

namespace App\Http\Controllers;

use App\Commands\Demo\DeleteDemoRecordHandler;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

/**
 * Demo mode's delete buttons ({@see DeleteDemoRecordHandler}), Admins only: a section's roll call, its report or its
 * made-up server read for a week, and a staff report. Answers JSON with a one-line summary for the toast; 403 for anyone
 * but an Admin, 422 when demo mode is off or the record may not go.
 */
class DemoRecordsController extends Controller
{
    public function __construct(private readonly DeleteDemoRecordHandler $deletes) {}

    public function section(Request $request, int $unit, string $kind): JsonResponse
    {
        $validator = Validator::make($request->all(), ['week' => ['required', 'date_format:Y-m-d']]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $week = WeekOf::start(CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->input('week'), 'UTC'));

        return $this->answer(fn () => match ($kind) {
            'rollcall' => $this->deletes->rollcall($request->user(), $unit, $week),
            'report' => $this->deletes->report($request->user(), $unit, $week),
            'server-read' => $this->deletes->serverRead($request->user(), $unit, $week),
        });
    }

    public function staffReport(Request $request, int $trooper, string $week): JsonResponse
    {
        $start = WeekOf::start(CarbonImmutable::createFromFormat('!Y-m-d', $week, 'UTC'));

        return $this->answer(fn () => $this->deletes->staffReport($request->user(), $trooper, $start));
    }

    /** @param  Closure(): string  $delete */
    private function answer(Closure $delete): JsonResponse
    {
        try {
            return response()->json(['summary' => $delete()]);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error deleting that. Reload to see what is left.'], 500);
        }
    }
}
