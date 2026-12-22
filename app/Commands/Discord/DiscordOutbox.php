<?php

namespace App\Commands\Discord;

use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\CavbotUnavailable;
use App\Integration\Cavbot\Data\CavbotRecipient;
use App\Models\DiscordMessage;
use App\Repositories\DiscordRepository;
use App\Support\Audit\AuditEnvelope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The Discord direct messages the portal sends on its own through cavbot2 (Epic 9): reminders (9.3), copies of the
 * bell's notifications (9.4) and the clock-change messages to platoon leaders (9.2). Leaders' own pings (9.1) go
 * through {@see PingOnDiscordHandler} instead.
 *
 * Each message is about a `subject` (a week, a roll call, a notification) and goes to each person **once**: anyone who
 * already got this `reason` and `subject` is left out, whatever came of it. Nobody gets more than
 * {@see self::DAILY_LIMIT} messages with the same `reason` in 24 hours, and nobody the portal knows has no Discord
 * account linked is asked about at all ({@see DiscordRepository::unlinked()}).
 *
 * Each person messaged is logged in `discord_messages` with the outcome cavbot2 gave (sent, or no Discord linked),
 * audited as `discord.message.<reason>` with nobody behind it. A send cavbot2 could not take logs nothing and throws
 * {@see CavbotUnavailable}, so the next run (or the queued job's next try) sends it again.
 */
class DiscordOutbox
{
    /** Messages with the same reason one person may get in 24 hours. */
    public const DAILY_LIMIT = 3;

    public function __construct(
        private readonly CavbotApi $cavbot,
        private readonly DiscordRepository $discord,
        private readonly AuditEnvelope $audit,
    ) {}

    /** Whether the portal sends anything to Discord at all: only with cavbot2 configured. */
    public function available(): bool
    {
        return $this->cavbot->isConfigured();
    }

    /**
     * Send `$message` with a link to `$url` to each recipient who has not had this `$reason` and `$subject` yet. How
     * many were sent to (cavbot2 reached them on Discord).
     *
     * `$notes` go on each audit entry, under its subject (what the message was about, such as the sections it named).
     *
     * @param  list<DiscordRecipient>  $recipients
     * @param  list<string>  $notes
     *
     * @throws CavbotUnavailable when cavbot2 could not take the request; nothing is logged, so a later try sends it
     */
    public function send(string $reason, string $subject, array $recipients, string $message, string $url, array $notes = []): int
    {
        if (! $this->available() || $recipients === []) {
            return 0;
        }

        $lock = Cache::lock("discord-outbox:{$reason}:{$subject}", 120);

        if (! $lock->get()) {
            return 0;
        }

        try {
            $due = $this->due($reason, $subject, $recipients);

            if ($due === []) {
                return 0;
            }

            $delivery = $this->cavbot->sendDirectMessages(
                array_map(fn (DiscordRecipient $to) => new CavbotRecipient($to->forumUserId, $to->username), $due),
                $message,
                $url,
                $reason,
            );

            $sent = 0;

            foreach ($due as $to) {
                $key = (string) $to->forumUserId;
                $outcome = in_array($key, $delivery->unknown, true) && ! in_array($key, $delivery->sent, true)
                    ? DiscordMessage::UNLINKED
                    : DiscordMessage::SENT;
                $sent += $outcome === DiscordMessage::SENT ? 1 : 0;

                $this->audit->recordAsSystem("discord.message.{$reason}", fn () => $this->discord->record(
                    $reason,
                    $to->forumUserId,
                    $to->username,
                    $to->trooperId,
                    $to->userId,
                    null,
                    $subject,
                    $outcome,
                ), $notes);
            }

            return $sent;
        } finally {
            $lock->release();
        }
    }

    /**
     * The recipients still owed this message: one each, not sent it already, not known to have no Discord linked and
     * under the daily cap.
     *
     * @param  list<DiscordRecipient>  $recipients
     * @return list<DiscordRecipient>
     */
    private function due(string $reason, string $subject, array $recipients): array
    {
        $byId = [];

        foreach ($recipients as $to) {
            $byId[$to->forumUserId] ??= $to;
        }

        $ids = array_keys($byId);
        $skip = array_flip($this->discord->alreadySent($reason, $subject, $ids)) + $this->discord->unlinked($ids);
        $counts = $this->discord->countsSince($reason, $ids, CarbonImmutable::now()->subDay());

        return array_values(array_filter(
            $byId,
            fn (DiscordRecipient $to) => ! isset($skip[$to->forumUserId]) && ($counts[$to->forumUserId] ?? 0) < self::DAILY_LIMIT,
        ));
    }
}
