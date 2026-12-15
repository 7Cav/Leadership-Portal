<?php

namespace App\Repositories\TelemetryConnectionRepository;

use App\Models\TelemetryConnection;
use App\Models\TelemetryInterface;
use App\Repositories\TelemetryConnectionRepository;
use App\Repositories\TelemetryReadStreak;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Eloquent implements TelemetryConnectionRepository
{
    public function record(int $gameId, ?int $gameServerId, TelemetryInterface $interface, bool $succeeded, ?string $reason, ?int $alertAfter = null): TelemetryReadStreak
    {
        return DB::transaction(function () use ($gameId, $gameServerId, $interface, $succeeded, $reason, $alertAfter) {
            $target = TelemetryConnection::targetFor($gameServerId, $interface);
            $row = TelemetryConnection::query()->where('game_id', $gameId)->where('target', $target)->lockForUpdate()->first()
                ?? new TelemetryConnection(['game_id' => $gameId, 'target' => $target, 'consecutive_failures' => 0]);
            $row->fill(['game_server_id' => $gameServerId, 'interface' => $interface]);
            $failures = (int) $row->consecutive_failures;
            $since = $row->failing_since;

            if ($succeeded) {
                $streak = new TelemetryReadStreak($failures, $since?->toDateTimeImmutable(), recovered: $row->alerted_at !== null);
                $row->fill(['last_succeeded_at' => now(), 'consecutive_failures' => 0, 'failing_since' => null, 'alerted_at' => null])->save();

                return $streak;
            }

            $failures++;
            $since ??= now()->toImmutable();
            $due = $alertAfter !== null && $alertAfter > 0 && $failures >= $alertAfter && $row->alerted_at === null;
            $row->fill([
                'last_failed_at' => now(),
                'last_failure_reason' => Str::limit((string) $reason, 250),
                'consecutive_failures' => $failures,
                'failing_since' => $since,
                ...($due ? ['alerted_at' => now()] : []),
            ])->save();

            return new TelemetryReadStreak($failures, $since->toDateTimeImmutable(), alertDue: $due);
        });
    }

    public function allByGame(): array
    {
        $byGame = [];

        foreach (TelemetryConnection::query()->orderBy('id')->get() as $connection) {
            $byGame[$connection->game_id][$connection->target] = $connection;
        }

        return $byGame;
    }
}
