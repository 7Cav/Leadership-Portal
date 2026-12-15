<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A player a capture run observed in a practice window but did not credit (Story 7.7): `trooper_id`
 * null means unmatched (no identity link, AD-19), set means linked to a trooper whose primary
 * section is elsewhere. Written only by the capture handler through `PracticeCapturePlayerRepository`,
 * replaced on every run. `id_source` is set when `platform_id` is not a game ID but a service's own number for the
 * player (`battlemetrics`: a BattleMetrics player number read through CRCON's fallback); such a player is never linked.
 * `minutes` is how long the capture saw them inside the window (#176), null when the source only knows they were seen.
 * `hint_forum_name` and `hint_milpac_id` are who another system believes the player is (DCS Dragnet, #155): shown or used
 * to order a suggestion only, never to link or mark anyone (AD-19).
 */
#[Fillable(['section_practice_id', 'game_id', 'player_name', 'platform_id', 'trooper_id', 'id_source', 'minutes', 'hint_forum_name', 'hint_milpac_id'])]
class PracticeCapturePlayer extends Model
{
    protected function casts(): array
    {
        return ['minutes' => 'integer', 'hint_milpac_id' => 'integer'];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }

    public function practice(): BelongsTo
    {
        return $this->belongsTo(SectionPractice::class, 'section_practice_id');
    }
}
