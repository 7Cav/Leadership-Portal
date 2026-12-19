<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether cavbot2 knows a Discord account for a forum account (Epic 9), as its last check said. A cache row (AD-22):
 * written only by `Sync\SyncDiscordLinksHandler`. It holds no Discord account: the one cavbot2 messages stays with
 * cavbot2 (`troopers.discord_id` is Cav's roster field, only for a profile link, #1228).
 */
#[Fillable(['forum_user_id', 'linked', 'checked_at'])]
class DiscordLink extends Model
{
    protected $primaryKey = 'forum_user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'forum_user_id' => 'integer',
            'linked' => 'boolean',
            'checked_at' => 'immutable_datetime',
        ];
    }
}
