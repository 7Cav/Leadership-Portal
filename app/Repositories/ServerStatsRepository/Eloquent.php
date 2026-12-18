<?php

namespace App\Repositories\ServerStatsRepository;

use App\Models\ServerPlayerHour;
use App\Models\ServerStatRead;
use App\Repositories\ServerStatsRepository;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Eloquent implements ServerStatsRepository
{
    public function readHours(int $serverId, DateTimeInterface $since): array
    {
        return ServerStatRead::query()
            ->where('game_server_id', $serverId)
            ->where('succeeded', true)
            ->where('hour_start', '>=', self::at($since))
            ->orderBy('hour_start')
            ->pluck('hour_start')
            ->map(fn (CarbonImmutable $hour) => $hour->utc()->format('Y-m-d H:00:00'))
            ->values()
            ->all();
    }

    public function recordHour(int $serverId, int $gameId, DateTimeInterface $hourStart, ?array $players, ?string $reason, DateTimeInterface $readAt): void
    {
        $hour = CarbonImmutable::instance($hourStart)->utc()->startOfHour();

        DB::transaction(function () use ($serverId, $gameId, $hour, $players, $reason, $readAt) {
            $rows = [];
            if ($players !== null) {
                ServerPlayerHour::query()->where('game_server_id', $serverId)->where('hour_start', $hour->format('Y-m-d H:i:s'))->delete();

                // One row per player: a source can list a player twice (a reconnect read as two stays).
                foreach ($players as $player) {
                    $id = mb_strtolower(trim($player['platform_id']));
                    if ($id === '' || mb_strlen($id) > 64) {
                        continue;
                    }
                    $minutes = $player['minutes'] === null ? null : max(0, min(60, $player['minutes']));
                    $known = $rows[$id]['minutes'] ?? null;
                    $rows[$id] = [
                        'game_server_id' => $serverId,
                        'game_id' => $gameId,
                        'hour_start' => $hour->format('Y-m-d H:i:s'),
                        'day' => $hour->toDateString(),
                        'platform_id' => $id,
                        'id_source' => $player['id_source'] === null ? null : Str::limit($player['id_source'], 16, ''),
                        'player_name' => Str::limit(trim($player['player_name']) === '' ? $id : trim($player['player_name']), 188),
                        'minutes' => $known === null || $minutes === null ? ($minutes ?? $known) : min(60, $known + $minutes),
                    ];
                }

                foreach (array_chunk(array_values($rows), 500) as $chunk) {
                    ServerPlayerHour::query()->insert($chunk);
                }
            }

            $read = ServerStatRead::query()->firstOrNew(['game_server_id' => $serverId, 'hour_start' => $hour->format('Y-m-d H:i:s')]);
            // A failed retry never overwrites an hour that was read: the players stored for it still stand.
            if ($players === null && $read->exists && $read->succeeded) {
                return;
            }
            $read->fill([
                'game_id' => $gameId,
                'succeeded' => $players !== null,
                'reason' => $players === null ? Str::limit((string) $reason, 250) : null,
                'players' => count($rows),
                'read_at' => $readAt,
            ])->save();
        });
    }

    public function pruneBefore(DateTimeInterface $cutoff, int $chunk = 1000): int
    {
        $at = self::at($cutoff);
        $deleted = 0;

        do {
            $ids = ServerPlayerHour::query()->where('hour_start', '<', $at)->orderBy('id')->limit($chunk)->pluck('id');
            $deleted += $ids->isEmpty() ? 0 : ServerPlayerHour::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === $chunk);

        do {
            $ids = ServerStatRead::query()->where('hour_start', '<', $at)->orderBy('id')->limit($chunk)->pluck('id');
            if ($ids->isNotEmpty()) {
                ServerStatRead::query()->whereIn('id', $ids)->delete();
            }
        } while ($ids->count() === $chunk);

        return $deleted;
    }

    /** @param  int|list<int>|null  $gameId */
    public function summary(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId): array
    {
        $players = DB::query()->fromSub(
            $this->hours($since, $gameId, $serverId)
                ->selectRaw('h.game_id, h.platform_id, MAX(ti.trooper_id) as trooper_id, COUNT(*) as hours')
                ->groupBy('h.game_id', 'h.platform_id'),
            'p',
        )->selectRaw('COUNT(*) as players, SUM(CASE WHEN trooper_id IS NULL THEN 0 ELSE 1 END) as members, SUM(hours) as player_hours')->first();

        $reads = $this->reads($since, $gameId, $serverId)
            ->selectRaw('SUM(CASE WHEN succeeded THEN 1 ELSE 0 END) as ok, SUM(CASE WHEN succeeded THEN 0 ELSE 1 END) as failed, MIN(hour_start) as first_hour')
            ->first();

        $total = (int) ($players->players ?? 0);
        $members = (int) ($players->members ?? 0);

        return [
            'players' => $total,
            'members' => $members,
            'guests' => $total - $members,
            'playerHours' => (int) ($players->player_hours ?? 0),
            'hoursRead' => (int) ($reads->ok ?? 0),
            'hoursFailed' => (int) ($reads->failed ?? 0),
            'firstHour' => $reads->first_hour === null ? null : CarbonImmutable::parse($reads->first_hour, 'UTC')->toIso8601String(),
        ];
    }

    /** @param  int|list<int>|null  $gameId */
    public function topPlayers(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId, string $who, int $limit = 25): array
    {
        $query = $this->hours($since, $gameId, $serverId)
            ->selectRaw('h.game_id, h.platform_id, MAX(ti.trooper_id) as trooper_id, COUNT(*) as hours, COUNT(DISTINCT h.day) as days, SUM(h.minutes) as minutes, MAX(h.hour_start) as last_seen')
            ->groupBy('h.game_id', 'h.platform_id')
            ->orderByDesc('hours')
            ->orderByDesc('last_seen')
            ->orderBy('h.platform_id')
            ->limit($limit);

        match ($who) {
            'members' => $query->whereNotNull('ti.trooper_id'),
            'guests' => $query->whereNull('ti.trooper_id'),
            default => null,
        };

        $rows = $query->get();
        if ($rows->isEmpty()) {
            return [];
        }

        // The name each was last seen under, in one read: the newest row of each player wins.
        $names = [];
        DB::table('server_player_hours')
            ->select(['game_id', 'platform_id', 'player_name', 'hour_start'])
            ->where(function (Builder $query) use ($rows) {
                foreach ($rows as $row) {
                    $query->orWhere(fn (Builder $one) => $one->where('game_id', $row->game_id)->where('platform_id', $row->platform_id));
                }
            })
            ->when($since !== null, fn (Builder $query) => $query->where('hour_start', '>=', self::at($since)))
            ->orderBy('hour_start')
            ->orderBy('id')
            ->get()
            ->each(function ($row) use (&$names) {
                $names["{$row->game_id}|{$row->platform_id}"] = $row->player_name;
            });

        return $rows->map(fn ($row) => [
            'gameId' => (int) $row->game_id,
            'name' => $names["{$row->game_id}|{$row->platform_id}"] ?? '',
            'trooperId' => $row->trooper_id === null ? null : (int) $row->trooper_id,
            'hours' => (int) $row->hours,
            'days' => (int) $row->days,
            'minutes' => $row->minutes === null ? null : (int) $row->minutes,
            'lastSeen' => CarbonImmutable::parse($row->last_seen, 'UTC')->toIso8601String(),
        ])->values()->all();
    }

    /** @param  int|list<int>|null  $gameId */
    public function daily(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId): array
    {
        return DB::query()->fromSub(
            $this->hours($since, $gameId, $serverId)
                ->selectRaw('h.day, h.game_id, h.platform_id, MAX(ti.trooper_id) as trooper_id')
                ->groupBy('h.day', 'h.game_id', 'h.platform_id'),
            'p',
        )
            ->selectRaw('day, SUM(CASE WHEN trooper_id IS NULL THEN 0 ELSE 1 END) as members, SUM(CASE WHEN trooper_id IS NULL THEN 1 ELSE 0 END) as guests')
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($row) => ['day' => substr((string) $row->day, 0, 10), 'members' => (int) $row->members, 'guests' => (int) $row->guests])
            ->values()
            ->all();
    }

    /** @param  int|list<int>|null  $gameId */
    public function playersByHour(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId): array
    {
        return $this->reads($since, $gameId, $serverId)
            ->where('succeeded', true)
            ->selectRaw('hour_start, SUM(players) as players')
            ->groupBy('hour_start')
            ->orderBy('hour_start')
            ->get()
            ->mapWithKeys(fn ($row) => [CarbonImmutable::parse($row->hour_start, 'UTC')->format('Y-m-d H:00:00') => (int) $row->players])
            ->all();
    }

    public function lastReads(): array
    {
        $latest = DB::table('server_stat_reads')->selectRaw('game_server_id, MAX(hour_start) as hour_start')->groupBy('game_server_id');

        return DB::table('server_stat_reads as r')
            ->joinSub($latest, 'l', fn (JoinClause $join) => $join->on('l.game_server_id', '=', 'r.game_server_id')->on('l.hour_start', '=', 'r.hour_start'))
            ->select(['r.game_server_id', 'r.hour_start', 'r.succeeded', 'r.reason', 'r.read_at'])
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->game_server_id => [
                'hourStart' => CarbonImmutable::parse($row->hour_start, 'UTC')->toIso8601String(),
                'succeeded' => (bool) $row->succeeded,
                'reason' => $row->reason,
                'readAt' => CarbonImmutable::parse($row->read_at, 'UTC')->toIso8601String(),
            ]])
            ->all();
    }

    /**
     * The filtered player hours as `h`, each joined to the identity it is linked to as `ti` (none for a guest).
     *
     * @param  int|list<int>|null  $gameId
     */
    private function hours(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId): Builder
    {
        return DB::table('server_player_hours as h')
            ->leftJoin('trooper_game_identities as ti', fn (JoinClause $join) => $join
                ->on('ti.game_id', '=', 'h.game_id')
                ->on(DB::raw('LOWER(ti.platform_id)'), '=', 'h.platform_id'))
            ->when($since !== null, fn (Builder $query) => $query->where('h.hour_start', '>=', self::at($since)))
            ->when($gameId !== null, fn (Builder $query) => $query->whereIn('h.game_id', (array) $gameId))
            ->when($serverId !== null, fn (Builder $query) => $query->where('h.game_server_id', $serverId));
    }

    /** @param  int|list<int>|null  $gameId */
    private function reads(?DateTimeInterface $since, int|array|null $gameId, ?int $serverId): Builder
    {
        return DB::table('server_stat_reads')
            ->when($since !== null, fn (Builder $query) => $query->where('hour_start', '>=', self::at($since)))
            ->when($gameId !== null, fn (Builder $query) => $query->whereIn('game_id', (array) $gameId))
            ->when($serverId !== null, fn (Builder $query) => $query->where('game_server_id', $serverId));
    }

    private static function at(DateTimeInterface $at): string
    {
        return CarbonImmutable::instance($at)->utc()->format('Y-m-d H:i:s');
    }
}
