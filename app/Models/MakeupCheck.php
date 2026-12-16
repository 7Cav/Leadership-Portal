<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One make-up a leader marked by hand (#661), kept as it was entered: who it was for, on which roll call and week, what
 * it stood for and who marked it. Never changed or deleted with the mark, so a later change on the roll call does not
 * hide it. Written by `MarkAttendanceHandler` in the same transaction as the mark; read only by the Admins' make-up
 * checks page (`MakeupDiscrepancies`), which compares each with what the game servers saw.
 */
#[Fillable(['trooper_id', 'section_id', 'week_start', 'kind', 'host_section_id', 'event_id', 'ftx_id', 'label', 'marked_by', 'marked_by_trooper_id', 'created_at'])]
class MakeupCheck extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'week_start' => 'immutable_datetime',
            'kind' => MakeupKind::class,
            'host_section_id' => 'integer',
            'event_id' => 'integer',
            'ftx_id' => 'integer',
            'marked_by_trooper_id' => 'integer',
        ];
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }

    public function markedByTrooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class, 'marked_by_trooper_id');
    }
}
