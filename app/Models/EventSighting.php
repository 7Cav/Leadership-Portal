<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A linked trooper the game servers saw during a calendar event (#891), with their minutes there (null when the server
 * keeps no time). Part of an {@see EventCapture}, replaced whole when the event is read again.
 */
#[Fillable(['event_capture_id', 'trooper_id', 'minutes'])]
class EventSighting extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'event_capture_id' => 'integer',
            'trooper_id' => 'integer',
            'minutes' => 'integer',
        ];
    }

    /** @return BelongsTo<EventCapture, $this> */
    public function capture(): BelongsTo
    {
        return $this->belongsTo(EventCapture::class, 'event_capture_id');
    }
}
