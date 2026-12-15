<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A platoon or company leader asked the portal to add them to every new ICS conversation it starts below that unit (Epic 11).
 * One per leader and unit. Read when a send is queued, and only while the leader still commands the unit. Written only by
 * `IcsRepository`, through the audited `SetIcsAutoAdd` Command.
 */
#[Fillable(['user_id', 'unit_id'])]
class IcsAutoAdd extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
