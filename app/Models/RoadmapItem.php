<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One topic on the roadmap board: a short title, optional plain-text details, the month it is scheduled in (`YYYY-MM`,
 * null while it waits in Topics) and its place there, its {@see RoadmapStatus}, the epic it belongs to and the GitHub
 * issue it tracks. Anyone signed in suggests a topic; an Admin schedules, edits and removes them. Portal-owned (AD-22),
 * written only by the audited `app/Commands/Roadmap` Commands through `RoadmapRepository`.
 */
#[Fillable(['title', 'details', 'month', 'position', 'status', 'epic_id', 'issue_number', 'created_by', 'updated_by'])]
class RoadmapItem extends Model
{
    /** Matches the `title` columns, for topics and epics. */
    public const MAX_TITLE_LENGTH = 120;

    public const MAX_DETAILS_LENGTH = 2000;

    /** Where an issue number links to: the portal's own repository. */
    public const ISSUE_URL = 'https://github.com/7Cav/Leadership-Portal/issues/';

    /** A month as stored: `YYYY-MM`. */
    public const MONTH_PATTERN = '/^\d{4}-(0[1-9]|1[0-2])$/';

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<RoadmapEpic, $this> */
    public function epic(): BelongsTo
    {
        return $this->belongsTo(RoadmapEpic::class, 'epic_id');
    }

    protected function casts(): array
    {
        return [
            'status' => RoadmapStatus::class,
            'position' => 'integer',
            'epic_id' => 'integer',
            'issue_number' => 'integer',
            'created_by' => 'integer',
        ];
    }
}
