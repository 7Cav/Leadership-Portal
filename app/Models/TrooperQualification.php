<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A skill badge on a trooper's milpac ({@see QualificationBadge}), cached by the daily qualification sync (AD-4, AD-5:
 * Cav-authoritative, never edited here). `details` is the award's citation, which names the game it was earned in, and `same_day_records` the service records
 * dated the day of the award, which name it when the citation does not, and `prior_course` the aviation course passed in
 * the days before it, which names it when neither does; `image_url` is the badge image Cav serves, an https address on 7cav.us or null. Written only by
 * `TrooperQualificationRepository::sync()`.
 */
#[Fillable(['trooper_id', 'award', 'details', 'same_day_records', 'prior_course', 'awarded_on', 'image_url', 'award_uid'])]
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

    /**
     * Whether this badge counts in a section that plays `$game` ({@see AwardGame::counts()}). Wings never count in a
     * game the regiment flies nothing in ({@see AwardGame::hasAircraft()}).
     */
    public function countsIn(?Game $game): bool
    {
        if (($this->badge()?->isWings() ?? false) && ! AwardGame::hasAircraft($game)) {
            return false;
        }

        return AwardGame::counts($this->details, $this->same_day_records, $game, $this->prior_course);
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }
}
