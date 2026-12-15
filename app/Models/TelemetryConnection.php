<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * How one of a game's telemetry sources last went (#183): when it last answered, and when and why it last failed.
 * Written by the capture run and by "Test connection" through `TelemetryConnectionRepository`; read by the Game server
 * connections page. The reason is the typed failure ("crcon: unreachable"), never a URL or a key (AD-23).
 *
 * `consecutive_failures` counts the reads that failed since it last answered, from `failing_since`; `alerted_at` is when
 * S6 was told about that streak (`Commands\Capture\FeedFailureAlerts`), null until then and again once it answers.
 */
#[Fillable(['game_id', 'target', 'game_server_id', 'interface', 'last_succeeded_at', 'last_failed_at', 'last_failure_reason', 'consecutive_failures', 'failing_since', 'alerted_at'])]
class TelemetryConnection extends Model
{
    /** The key of a source within its game: `server:{id}:{interface}` for a selected server, `env:{interface}` for env. */
    public static function targetFor(?int $gameServerId, TelemetryInterface $interface): string
    {
        return $gameServerId === null ? "env:{$interface->value}" : "server:{$gameServerId}:{$interface->value}";
    }

    protected function casts(): array
    {
        return [
            'interface' => TelemetryInterface::class,
            'last_succeeded_at' => 'immutable_datetime',
            'last_failed_at' => 'immutable_datetime',
            'consecutive_failures' => 'integer',
            'failing_since' => 'immutable_datetime',
            'alerted_at' => 'immutable_datetime',
        ];
    }
}
