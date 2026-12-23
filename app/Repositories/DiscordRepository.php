<?php

namespace App\Repositories;

use App\Models\DiscordMessage;
use App\Models\DiscordSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sole DB access for the portal's side of cavbot2 (AD-2, Epic 9): `discord_messages`, the log of every Discord direct
 * message the portal asked cavbot2 to send one person, and `discord_links`, the cache of which forum accounts have a
 * Discord account linked. Messages are written by the Discord Commands inside the audit envelope; links only by the link
 * sync.
 */
interface DiscordRepository
{
    /**
     * Log one message to one person. `$outcome` is {@see DiscordMessage::SENT} or {@see DiscordMessage::UNLINKED}.
     */
    public function record(
        string $reason,
        ?int $forumUserId,
        ?string $username,
        ?int $trooperId,
        ?int $userId,
        ?int $senderId,
        ?string $subject,
        string $outcome,
    ): DiscordMessage;

    /**
     * The latest message with `$reason` and `$subject` to each of these troopers, keyed by trooper id, `sender`
     * loaded: what the ping button says ("Pinged 16 20Z by Vasquez.R").
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, DiscordMessage>
     */
    public function latestTo(array $trooperIds, string $reason, string $subject): Collection;

    /**
     * The latest message with `$reason` for each of `$subjects`, keyed by subject, `sender` loaded: the last ping to
     * post each section's roll call, whoever got it.
     *
     * @param  list<string>  $subjects
     * @return Collection<string, DiscordMessage>
     */
    public function latestFor(string $reason, array $subjects): Collection;

    /**
     * How many messages with one of `$reasons` went to the trooper since `$since`, whatever their outcome.
     *
     * @param  list<string>  $reasons
     */
    public function countTo(int $trooperId, array $reasons, CarbonImmutable $since): int;

    /**
     * Which of these forum accounts already got a message with `$reason` and `$subject`, whatever its outcome: a
     * reminder goes once.
     *
     * @param  list<int>  $forumUserIds
     * @return list<int>
     */
    public function alreadySent(string $reason, string $subject, array $forumUserIds): array;

    /**
     * The forum accounts among these with no Discord account linked, as last known, keyed by forum user id with when it
     * was learned: the link sync said so, or the latest message to them came back unlinked. A message that went
     * through after the check, or a later check, clears it.
     *
     * @param  list<int>  $forumUserIds
     * @return array<int, CarbonImmutable>
     */
    public function unlinked(array $forumUserIds): array;

    /**
     * Store what one check of the links said: each forum account in `$linked` has a Discord account linked, each in
     * `$unlinked` has none, both as of `$at`. Upserted by forum user id. How many rows were written.
     *
     * @param  list<int>  $linked
     * @param  list<int>  $unlinked
     */
    public function rememberLinks(array $linked, array $unlinked, CarbonImmutable $at): int;

    /**
     * How many messages with `$reason` went to each of these forum accounts since `$since`, whatever their outcome,
     * keyed by forum user id; an account with none is left out. How the portal's own messages stay under a daily cap.
     *
     * @param  list<int>  $forumUserIds
     * @return array<int, int>
     */
    public function countsSince(string $reason, array $forumUserIds, CarbonImmutable $since): array;

    /**
     * Which of these forum accounts said yes to Discord messages on `$topic` ({@see DiscordSubscription::TOPICS}).
     *
     * @param  list<int>  $forumUserIds
     * @return list<int>
     */
    public function subscribedAmong(string $topic, array $forumUserIds): array;

    /**
     * Every forum account that said yes to `$topic`.
     *
     * @return list<int>
     */
    public function subscribersOf(string $topic): array;

    /**
     * The topics this forum account said yes to.
     *
     * @return list<string>
     */
    public function topicsOf(int $forumUserId): array;

    /**
     * Turn `$topic` on or off for the forum account; `$via` says where ({@see DiscordSubscription::VIA_PORTAL}). The row as
     * it now stands, or as it stood before it was removed (`exists` false), for the audit log.
     */
    public function setSubscription(int $forumUserId, string $topic, bool $on, string $via): DiscordSubscription;
}
