<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A trooper's aviator callsign in one AO (17DEC26), the AO being the game their primary unit plays, with the story of
 * where it comes from or the "Unknown" tick. One row per trooper per game, so a trooper with wings in several AOs keeps a
 * callsign in each. It asks for wings earned in that game, unless the AO's HQ overrode that (`wings_override`).
 * `{{wings_callsign}}` prints the callsign; the story is read only by the AO's HQ, never printed.
 * Portal-owned (AD-22), written only through `CallsignRepository` by the audited `SetTrooperCallsign` Command.
 */
#[Fillable(['trooper_id', 'game_id', 'callsign', 'story', 'story_unknown', 'wings_override'])]
class TrooperCallsign extends Model
{
    /** The longest callsign, in characters. */
    public const MAX_CALLSIGN = 40;

    /** The longest story, in characters. */
    public const MAX_STORY = 2000;

    protected function casts(): array
    {
        return [
            'trooper_id' => 'integer',
            'game_id' => 'integer',
            'story_unknown' => 'boolean',
            'wings_override' => 'boolean',
        ];
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
