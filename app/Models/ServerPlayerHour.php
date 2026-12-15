<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One player seen on one selected game server in one hour, for the server statistics. `platform_id` is lowercased;
 * `minutes` is null when the source only knows the player was there (BattleMetrics, Nightwatch). Never shown as is:
 * the stats page shows the name and counts, never the platform ID.
 */
#[Fillable(['game_server_id', 'game_id', 'hour_start', 'day', 'platform_id', 'id_source', 'player_name', 'minutes'])]
class ServerPlayerHour extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'hour_start' => 'immutable_datetime',
            'minutes' => 'integer',
        ];
    }
}
