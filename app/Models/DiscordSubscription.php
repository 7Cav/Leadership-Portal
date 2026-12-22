<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One forum account's "yes" to a kind of Discord message from CavBot (Epic 9): {@see self::REMINDERS} (9.3, roll call
 * and report reminders) or {@see self::NOTIFICATIONS} (9.4, a copy of each new notification in the bell). No row means
 * off, and both start off. Keyed by forum account, so CavBot could later opt in a trooper who cannot sign in to the
 * portal; `via` says where it was turned on ({@see self::VIA_PORTAL}, {@see self::VIA_CAVBOT}). Written only through
 * `DiscordRepository`.
 */
#[Fillable(['forum_user_id', 'topic', 'via'])]
class DiscordSubscription extends Model
{
    public const REMINDERS = 'reminders';

    public const NOTIFICATIONS = 'notifications';

    public const TOPICS = [self::REMINDERS, self::NOTIFICATIONS];

    public const VIA_PORTAL = 'portal';

    public const VIA_CAVBOT = 'cavbot';

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'forum_user_id';

    protected function casts(): array
    {
        return [
            'forum_user_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
