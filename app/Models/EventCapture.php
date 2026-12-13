<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One read of a calendar event's game servers for one game that claims it (#891): an operation, an FTX or an S7 class,
 * over the event's own length on the calendar. `kind` is the calendar kind (`Game::eventKind()`) when it was read.
 * `captured` when every server answered, with who was seen in {@see EventSighting}; `failed` with the `error` when one
 * could not be read, so the next run tries again. Written only by `Commands\Capture\CaptureEventHandler` through
 * `EventCaptureRepository`.
 */
#[Fillable(['calendar_event_id', 'game_id', 'kind', 'status', 'error', 'window_start', 'window_end', 'captured_at', 'sync_run_id'])]
class EventCapture extends Model
{
    public const CAPTURED = 'captured';

    public const FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'calendar_event_id' => 'integer',
            'game_id' => 'integer',
            'sync_run_id' => 'integer',
            'window_start' => 'immutable_datetime',
            'window_end' => 'immutable_datetime',
            'captured_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<CalendarEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
    }

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** @return HasMany<EventSighting, $this> */
    public function sightings(): HasMany
    {
        return $this->hasMany(EventSighting::class);
    }
}
