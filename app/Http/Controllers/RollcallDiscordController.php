<?php

namespace App\Http\Controllers;

use App\Commands\Attendance\DiscordMessageRefusedException;
use App\Commands\Attendance\InvalidAttendanceMarkException;
use App\Commands\Attendance\MessageOnDiscord;
use App\Commands\Attendance\MessageOnDiscordForbiddenException;
use App\Commands\Attendance\MessageOnDiscordHandler;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * "Message on Discord" on the roll call's signatures step (0.9.0): the unsigned, or those who owe a make-up, each get a
 * Discord direct message from cavbot2 through the audited {@see MessageOnDiscordHandler}. Offered only while cavbot2
 * is configured; without it this answers 404, as if the route were not there. A view-as preview is refused before it
 * gets here (`ReadOnlyWhileViewingAs`).
 *
 * Answers JSON for the screen: `{message, sent, unknown, noForumAccount}` on a send, 403 outside scope, 422 for a unit
 * that is not a section, a week too far back or nobody to message, 409 with `recent` within the hour or `closed` once
 * the week's signatures have closed, and 503 with `unavailable` when cavbot2 could not take it. Every refusal says
 * nothing was sent.
 */
class RollcallDiscordController extends Controller
{
    public function __invoke(Request $request, int $unit, string $kind, MessageOnDiscordHandler $handler): JsonResponse
    {
        $validator = Validator::make($request->all(), ['week' => ['required', 'date_format:Y-m-d']]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $week = CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->input('week'), 'UTC');

        try {
            $result = $handler->handle($request->user(), new MessageOnDiscord($unit, $week, $kind));
        } catch (MessageOnDiscordForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidAttendanceMarkException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (DiscordMessageRefusedException $e) {
            $status = match ($e->reason) {
                'not_configured' => 404,
                'unavailable' => 503,
                'recent', 'closed' => 409,
                default => 422,
            };

            return response()->json(['message' => $e->getMessage(), $e->reason => true], $status);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error sending the Discord messages. Nothing was sent.'], 500);
        }

        return response()->json([
            'message' => $result->summary(),
            'sent' => $result->sent,
            'unknown' => $result->unknown,
            'noForumAccount' => $result->noForumAccount,
        ]);
    }
}
