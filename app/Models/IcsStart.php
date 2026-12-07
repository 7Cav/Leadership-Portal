<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A leader started on a trooper's ICS (07DEC26): copied the message or opened the forum PM. The ICS page shows it to the
 * section's other leaders for a while, so the trooper is not sent the message twice. One per trooper and section, the
 * newest leader's. Written only by `IcsRepository`; not audited, as it records no personnel action.
 */
#[Fillable(['trooper_id', 'unit_id', 'started_at', 'started_by'])]
class IcsStart extends Model
{
    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
        ];
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }
}
