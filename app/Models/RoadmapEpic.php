<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A larger piece of work on the roadmap that groups topics, which may be scheduled across several months. `starts_month`
 * (`YYYY-MM`) is when it starts, when known. Only Admins write epics. Portal-owned (AD-22), written only by the audited
 * `app/Commands/Roadmap` Commands through `RoadmapRepository`. Removing one leaves its topics on the board without an
 * epic.
 */
#[Fillable(['title', 'details', 'starts_month', 'issue_number', 'created_by', 'updated_by'])]
class RoadmapEpic extends Model
{
    /** @return HasMany<RoadmapItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RoadmapItem::class, 'epic_id');
    }

    protected function casts(): array
    {
        return [
            'issue_number' => 'integer',
        ];
    }
}
