<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a company or platoon flies or drives (19DEC26): aviation, armor, combined arms, as its leadership ticked them on
 * Unit settings. Any one ticked, on the unit or a unit above it, gives it approved airframes or vehicles. Portal-owned
 * (AD-22), written only through `AirframeRepository` by the audited `SetUnitArms` Command.
 */
#[Fillable(['unit_id', 'aviation', 'armor', 'combined_arms'])]
class UnitArms extends Model
{
    protected $table = 'unit_arms';

    /** The arms in the order the screens list them, as stored and as the write takes them. */
    public const ARMS = ['aviation', 'armor', 'combined_arms'];

    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'aviation' => 'boolean',
            'armor' => 'boolean',
            'combined_arms' => 'boolean',
        ];
    }

    /** Whether any arm is ticked. */
    public function any(): bool
    {
        return $this->aviation || $this->armor || $this->combined_arms;
    }

    /**
     * The ticked arms, as `{aviation, armor, combinedArms}` for the screens.
     *
     * @return array{aviation: bool, armor: bool, combinedArms: bool}
     */
    public function flags(): array
    {
        return ['aviation' => (bool) $this->aviation, 'armor' => (bool) $this->armor, 'combinedArms' => (bool) $this->combined_arms];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
