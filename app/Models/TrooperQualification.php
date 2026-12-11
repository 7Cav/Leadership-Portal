<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A skill badge on a trooper's milpac ({@see QualificationBadge}), cached by the daily qualification sync (AD-4, AD-5:
 * Cav-authoritative, never edited here). `details` is the award's citation, which names the game it was earned in, and `same_day_records` the service records
 * dated the day of the award, which name it when the citation does not;
 * `image_url` is the badge image Cav serves, an https address on 7cav.us or null. Written only by
 * `TrooperQualificationRepository::sync()`.
 */
#[Fillable(['trooper_id', 'award', 'details', 'same_day_records', 'awarded_on', 'image_url', 'award_uid'])]
class TrooperQualification extends Model
{
    protected function casts(): array
    {
        return [
            'awarded_on' => 'date',
        ];
    }

    /** The badge this award stands for, or null when the name is no longer one the portal shows. */
    public function badge(): ?QualificationBadge
    {
        return QualificationBadge::fromAwardName($this->award);
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }
}
