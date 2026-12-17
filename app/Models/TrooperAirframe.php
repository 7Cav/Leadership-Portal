<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The airframe or vehicle a trooper's section leaders picked for them (17DEC26) from the approved list over the section
 * ({@see AirframeList}), which `{{airframe}}` prints on the roll call. One per trooper, kept when they move; null once
 * cleared. Portal-owned (AD-22), written only through `AirframeRepository` by the audited `SetTrooperAirframe` Command.
 */
#[Fillable(['trooper_id', 'name'])]
class TrooperAirframe extends Model
{
    protected function casts(): array
    {
        return [
            'trooper_id' => 'integer',
        ];
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }
}
