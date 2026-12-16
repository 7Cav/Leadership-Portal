<?php

namespace App\Http\Controllers;

use App\Commands\Discord\DiscordPingRefusedException;
use App\Commands\Discord\PingOnDiscord;
use App\Commands\Discord\PingOnDiscordForbiddenException;
use App\Commands\Discord\PingOnDiscordHandler;
use App\Models\DiscordMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * "Ping on Discord" (Epic 9, 9.1): the roll call's ping to sign and Home's ping to post, through the audited
 * {@see PingOnDiscordHandler}. A view-as preview is refused before it gets here (`ReadOnlyWhileViewingAs`).
 *
 * Answers JSON: `{message, last}` on a send (`last` the logged ping the button shows), 403 outside scope, 404 without
 * cavbot2, 409 with `confirm` when the same ping went out within the hour (send again with `confirm: true`) or `busy`,
 * 429 with `limit` past the daily limit, 422 when there is nothing to ping for, and 503 with `unavailable` when cavbot2
 * could not take it. Every refusal says nothing was sent.
 */
class DiscordPingController extends Controller
{
    public function __invoke(Request $request, PingOnDiscordHandler $handler): JsonResponse
    {
        $data = $request->validate([
            'section' => ['required', 'integer'],
            'trooper' => ['nullable', 'integer'],
            'reason' => ['required', Rule::in(PingOnDiscord::REASONS)],
            'week' => ['required', 'date_format:Y-m-d'],
            'confirm' => ['sometimes', 'boolean'],
        ]);

        $command = new PingOnDiscord(
            (int) $data['section'],
            isset($data['trooper']) ? (int) $data['trooper'] : null,
            (string) $data['reason'],
            CarbonImmutable::createFromFormat('!Y-m-d', (string) $data['week'], 'UTC'),
            (bool) ($data['confirm'] ?? false),
        );

        try {
            $result = $handler->handle($request->user(), $command);
        } catch (PingOnDiscordForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (DiscordPingRefusedException $e) {
            $status = match ($e->reason) {
                'not_configured' => 404,
                'unavailable' => 503,
                'confirm', 'busy' => 409,
                'limit' => 429,
                default => 422,
            };

            return response()->json(['message' => $e->getMessage(), $e->reason => true], $status);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error sending the ping. It was not sent.'], 500);
        }

        return response()->json(['message' => $result->message, 'last' => self::last($result->logged)]);
    }

    /**
     * A logged ping as the button shows it: when, by whom, and whether it reached them.
     *
     * @return array{at: string, by: ?string, outcome: string}
     */
    public static function last(DiscordMessage $message): array
    {
        return [
            'at' => $message->created_at->toIso8601ZuluString(),
            'by' => $message->sender?->username,
            'outcome' => $message->outcome,
        ];
    }
}
