<?php

namespace App\Repositories;

use DateTimeInterface;

/**
 * Sole DB access for `server_stat_reads` and `server_player_hours` (AD-2): who was on each selected game server, one
 * hour at a time, for the Server stats page. Portal-owned (AD-22). `portal:collect-server-stats` is the one writer;
 * `portal:prune-server-stats` deletes what is older than the retention.
 *
 * Every read takes the same filter: hours from `$since` (null for everything kept), and optionally one game (or a list
 * of games: the AOs a viewer leads) or one server. A player is one game's player: `(game_id, platform_id)`. A member is
 * a player whose platform ID is linked to a trooper for that game (a game identity), matched without case as the
 * practice capture does.
 */
interface ServerStatsRepository
{
    /**
     * The hours of the server from `$since` on that were read successfully, as `Y-m-d H:00:00` strings (UTC).
     *
     * @return list<string>
     */
    public function readHours(int $serverId, DateTimeInterface $since): array;

    /**
     * Store one hour of one server: who was on it (replacing what an earlier read of the hour stored), and the read
     * itself. `$players` is null when the hour could not be read; `$reason` then says why.
     *
     * @param  list<array{platform_id: string, id_source: ?string, player_name: string, minutes: ?int}>|null  $players
     */
    public function recordHour(int $serverId, int $gameId, DateTimeInterface $hourStart, ?array $players, ?string $reason, DateTimeInterface $readAt): void;

    /** Delete every hour from before `$cutoff`, `$chunk` rows at a time. Returns how many player rows were deleted. */
    public function pruneBefore(DateTimeInterface $cutoff, int $chunk = 1000): int;

    /**
     * The headline numbers: distinct players, how many of them are members, player-hours, and the hours read.
     *
     * @param  int|list<int>|null  $gameId
     * @return array{players: int, members: int, guests: int, playerHours: int, hoursRead: int, hoursFailed: int, firstHour: ?string}
     */
    public function summary(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId): array;

    /**
     * The players seen in the most hours, most first, ties by the latest seen. `$who`: `all`, `members` or `guests`.
     * Each with the name they were last seen under, the trooper they are linked to (members), the hours and distinct
     * days seen, the exact minutes where the source gave them (null when none did) and when they were last seen.
     *
     * @param  int|list<int>|null  $gameId
     * @return list<array{gameId: int, name: string, trooperId: ?int, hours: int, days: int, minutes: ?int, lastSeen: string}>
     */
    public function topPlayers(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId, string $who, int $limit = 25): array;

    /**
     * Distinct players per UTC day, split into members and guests, oldest day first.
     *
     * @param  int|list<int>|null  $gameId
     * @return list<array{day: string, members: int, guests: int}>
     */
    public function daily(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId): array;

    /**
     * Players on the servers (summed over the filtered servers) for every hour read, as `Y-m-d H:00:00` => players.
     *
     * @param  int|list<int>|null  $gameId
     * @return array<string, int>
     */
    public function playersByHour(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId): array;

    /**
     * Each server's latest read, by server id.
     *
     * @return array<int, array{hourStart: string, succeeded: bool, reason: ?string, readAt: string}>
     */
    public function lastReads(): array;
}
