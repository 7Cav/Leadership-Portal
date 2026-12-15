<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A leader chose "Count this week" (13DEC26): the trooper's automatically excused week (`Kpi\AutoExcused`, the first
 * week after joining or a transfer) counts like any other week instead. One per trooper and Cav week; `week_start` is
 * a Saturday 00:00 UTC (AD-11). `section_id` is the roll call it was set on, `created_by` who set it. Written only by
 * `ExcusedWeekOverrideRepository`, through the audited `CountExcusedWeek` Command. Never updated: "Excuse again"
 * deletes the row.
 */
#[Fillable(['trooper_id', 'week_start', 'section_id', 'created_by'])]
class ExcusedWeekOverride extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'week_start' => 'immutable_datetime',
        ];
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'section_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
