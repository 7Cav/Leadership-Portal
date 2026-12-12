<?php

namespace App\Http\Controllers;

use App\Commands\Attendance\RepliesReadBusyException;
use App\Commands\Attendance\RollcallRepliesForbiddenException;
use App\Commands\Attendance\RollcallReplyReads;
use App\Commands\Attendance\RollcallWeekLockedException;
use App\Commands\Attendance\UnreadableThreadException;
use App\Commands\Demo\WipeDemoWeekHandler;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

/**
 * "Read replies now" on a posted roll call, and the Admins' test signer ({@see RollcallReplyReads}). A view-as preview is
 * refused before it gets here (`ReadOnlyWhileViewingAs`). Answers JSON for the screen: 403 outside scope, 422 when the
 * week cannot be read, 409 with `locked` once the report is sent, 409 with `busy` while another read runs.
 */
class RollcallRepliesController extends Controller
{
    public function __construct(private readonly RollcallReplyReads $reads) {}

    public function read(Request $request, int $unit): JsonResponse
    {
        $week = $this->week($request, ['auto' => ['sometimes', 'boolean']]);

        if ($week instanceof JsonResponse) {
            return $week;
        }

        try {
            $read = $this->reads->readNow($request->user(), $unit, $week, $request->boolean('auto'));
        } catch (RollcallRepliesForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RollcallWeekLockedException $e) {
            return response()->json(['message' => $e->getMessage(), 'locked' => true], 409);
        } catch (RepliesReadBusyException $e) {
            return response()->json(['message' => $e->getMessage(), 'busy' => true], 409);
        } catch (UnreadableThreadException $e) {
            return response()->json(['message' => 'The thread could not be read: '.$e->getMessage().'.'], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error reading the replies. Try again in a moment.'], 500);
        }

        return response()->json([
            'signed' => $read->signed,
            'cleared' => $read->cleared,
            'unrecognised' => $read->unrecognised,
        ]);
    }

    public function testSigner(Request $request, int $unit): JsonResponse
    {
        $week = $this->week($request, ['trooper_id' => ['nullable', 'integer']]);

        if ($week instanceof JsonResponse) {
            return $week;
        }

        try {
            $signer = $this->reads->setTestSigner($request->user(), $unit, $week, $request->filled('trooper_id') ? (int) $request->input('trooper_id') : null);
        } catch (RollcallRepliesForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (UnreadableThreadException) {
            return response()->json(['message' => 'Mark the roll call posted with its thread link first.'], 422);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error setting the test signer. Try again in a moment.'], 500);
        }

        return response()->json(['testSigner' => $signer === null ? null : [
            'trooperId' => $signer->trooperId,
            'until' => $signer->until->toIso8601String(),
            'mine' => true,
        ]]);
    }

    /** Demo mode's wipe of this section's week (Admins only): answers a one-line summary for the toast. */
    public function wipe(Request $request, int $unit, WipeDemoWeekHandler $handler): JsonResponse
    {
        $week = $this->week($request);

        if ($week instanceof JsonResponse) {
            return $week;
        }

        try {
            $done = $handler->handle($request->user(), $unit, $week);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error wiping the demo changes. Reload to see what is left.'], 500);
        }

        $parts = array_filter([
            $done['practiceRemoved'] ? 'roll call removed' : null,
            $done['marks'] ? $done['marks'].($done['marks'] === 1 ? ' mark' : ' marks').' removed' : null,
            $done['guests'] ? $done['guests'].($done['guests'] === 1 ? ' guest' : ' guests').' removed' : null,
            match ($done['report']) {
                'deleted' => 'report removed', 'unsent' => 'report back to a draft', default => null
            },
        ]);

        return response()->json(['summary' => $parts === [] ? 'Nothing from the demo was left on this week.' : ucfirst(implode(', ', $parts)).'.']);
    }

    /** @param  array<string, mixed>  $rules */
    private function week(Request $request, array $rules = []): CarbonImmutable|JsonResponse
    {
        $validator = Validator::make($request->all(), ['week' => ['required', 'date_format:Y-m-d'], ...$rules]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        return WeekOf::start(CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->input('week'), 'UTC'));
    }
}
