<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One hour of one selected game server, as the server statistics read it: whether it answered, and how many players
 * it showed. Written only by `portal:collect-server-stats` through `ServerStatsRepository`; a failed hour is read
 * again by the next run while it is inside the catch-up window.
 */
#[Fillable(['game_server_id', 'game_id', 'hour_start', 'succeeded', 'reason', 'players', 'read_at'])]
class ServerStatRead extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'hour_start' => 'immutable_datetime',
            'succeeded' => 'boolean',
            'players' => 'integer',
            'read_at' => 'immutable_datetime',
        ];
    }
}
