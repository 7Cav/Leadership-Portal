<?php

namespace App\Commands\Discord;

use App\Commands\Attendance\RollcallReplyAlerts;
use App\Integration\Cavbot\CavbotApi;
use App\Models\DiscordSubscription;
use App\Models\User;
use App\Notifications\Reminder;
use App\Repositories\DiscordRepository;
use App\Support\Audit\ActingFor;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * "Also send my notifications to Discord" (Epic 9, 9.4): each new notification in someone's bell is queued as a Discord
 * direct message ({@see SendNotificationToDiscord}) when they said yes to {@see DiscordSubscription::NOTIFICATIONS}.
 * Listens for Laravel's `NotificationSent` on the database channel, so a notification is copied only once it is in
 * the bell, and the bell works as before whatever happens on Discord.
 *
 * Left out:
 *  - anything sent while an Admin acts as someone, so nobody's Discord fills with what an Admin did in their name;
 *  - roll call reply alerts, which already reach the section's leaders on Discord on their own
 *    ({@see RollcallReplyAlerts});
 *  - the bell's reminders for someone who said yes to Discord reminders (9.3), who get those on Discord already.
 */
class CopyNotificationToDiscord
{
    /** Notification kinds that already reach Discord another way. */
    public const NOT_COPIED = ['rollcall_reply'];

    public function __construct(
        private readonly CavbotApi $cavbot,
        private readonly DiscordRepository $discord,
        private readonly ActingFor $acting,
    ) {}

    public function handle(NotificationSent $event): void
    {
        $user = $event->notifiable;

        if ($event->channel !== 'database' || ! $user instanceof User || ! $this->cavbot->isConfigured() || $this->acting->admin() !== null) {
            return;
        }

        $data = $event->notification->toArray($user);
        $kind = (string) ($data['kind'] ?? '');
        $message = trim((string) ($data['message'] ?? ''));

        if ($message === '' || in_array($kind, self::NOT_COPIED, true)) {
            return;
        }

        $topics = $this->discord->topicsOf((int) $user->forum_user_id);

        if (! in_array(DiscordSubscription::NOTIFICATIONS, $topics, true)
            || ($kind === Reminder::KIND && in_array(DiscordSubscription::REMINDERS, $topics, true))) {
            return;
        }

        $url = filled($data['url'] ?? null) ? url((string) $data['url']) : route('home');

        SendNotificationToDiscord::dispatch($user->id, (int) $user->forum_user_id, (string) $user->username, (string) $event->notification->id, $message, $url);
    }
}
