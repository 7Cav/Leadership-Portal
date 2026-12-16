<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A trooper was sent the ICS of a section (B/2-7 feedback): when, and who marked it. One per trooper and section, so a
 * trooper who moves on needs the new section's ICS. Written only by `IcsRepository`. `sent_via` says how: `manual`, the
 * leader sent the forum PM themselves and marked it, or `bot`, the portal started the conversation `conversation_id` for the
 * leader in `sent_by` (Epic 11).
 */
#[Fillable(['trooper_id', 'unit_id', 'sent_at', 'sent_by', 'sent_via', 'conversation_id'])]
class IcsRecord extends Model
{
    public const VIA_MANUAL = 'manual';

    public const VIA_BOT = 'bot';

    protected function casts(): array
    {
        return [
            'sent_at' => 'immutable_datetime',
            'conversation_id' => 'integer',
        ];
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
