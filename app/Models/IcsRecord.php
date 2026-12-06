<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A trooper was sent the ICS of a section (B/2-7 feedback): when, and who marked it. One per trooper and section, so a
 * trooper who moves on needs the new section's ICS. Written only by `IcsRepository`; the leader sends the message on
 * the forum themselves.
 */
#[Fillable(['trooper_id', 'unit_id', 'sent_at', 'sent_by'])]
class IcsRecord extends Model
{
    protected function casts(): array
    {
        return [
            'sent_at' => 'immutable_datetime',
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
