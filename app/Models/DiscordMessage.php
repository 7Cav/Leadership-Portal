<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Discord direct message the portal asked cavbot2 to send one person (Epic 9): a leader's ping, a reminder, a
 * notification. `reason` says why (`rollcall-sign`, `rollcall-post`, ...), `subject` what about (a roll call, a week),
 * `sender_id` who asked (null when the portal sent it on its own) and `outcome` whether cavbot2 reached them:
 * {@see self::SENT}, or {@see self::UNLINKED} when no Discord account is linked to their forum account. A send cavbot2
 * could not take leaves no row: nothing went out. Written only through `DiscordRepository`, inside the audit envelope.
 */
#[Fillable(['reason', 'forum_user_id', 'username', 'trooper_id', 'user_id', 'sender_id', 'subject', 'outcome'])]
class DiscordMessage extends Model
{
    public const SENT = 'sent';

    public const UNLINKED = 'unlinked';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'forum_user_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }
}
