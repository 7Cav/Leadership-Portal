<?php

namespace App\Commands\Discord;

use App\Integration\Cavbot\CavbotUnavailable;
use App\Models\DiscordSubscription;
use App\Repositories\DiscordRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * One notification from the bell sent to its owner on Discord (9.4, {@see CopyNotificationToDiscord}), on the queue so
 * a slow or missing cavbot2 never holds up what sent it. Retried with growing waits while cavbot2 cannot take it; the
 * outbox sends each notification once ({@see DiscordOutbox}), so a retry after a send that did go out sends nothing.
 * Turning the option off before it runs stops it. The payload holds the owner's forum account, the text and the link.
 */
class SendNotificationToDiscord implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(
        public readonly int $userId,
        public readonly int $forumUserId,
        public readonly string $username,
        public readonly string $notificationId,
        public readonly string $message,
        public readonly string $url,
    ) {}

    /** Seconds before each retry while cavbot2 cannot take it. */
    public const RETRY_AFTER = [60, 300, 900, 3600];

    public function handle(DiscordOutbox $outbox, DiscordRepository $discord): void
    {
        if (! $outbox->available() || $discord->subscribedAmong(DiscordSubscription::NOTIFICATIONS, [$this->forumUserId]) === []) {
            return;
        }

        try {
            $outbox->send(
                'notification',
                "notification:{$this->notificationId}",
                [new DiscordRecipient($this->forumUserId, $this->username, null, $this->userId)],
                $this->message,
                $this->url,
            );
        } catch (CavbotUnavailable $e) {
            // Released rather than thrown, so a sync queue never fails what sent the notification; the bell has it.
            $wait = self::RETRY_AFTER[$this->attempts() - 1] ?? null;

            if ($wait === null) {
                Log::warning('A notification was not sent on Discord: CavBot could not be reached.', ['user' => $this->userId, 'exception' => $e->getMessage()]);

                return;
            }

            $this->release($wait);
        }
    }
}
