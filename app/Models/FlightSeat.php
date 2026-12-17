<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One trooper's seat in their section's flights (17DEC26): flight `flight`, place `seat`, read as "1-2". Seat 1 is the
 * flight lead; a flight may have no lead. The aviation take on {@see FireteamAssignment}, used where a section groups
 * by flights. Portal-owned (AD-22), written only through `FireteamRepository` by the audited `SetFlightSeat` Command.
 */
#[Fillable(['section_id', 'trooper_id', 'flight', 'seat'])]
class FlightSeat extends Model
{
    /** Flights 1 to 9, so a seat always reads as two digits: 1-1 to 9-4. */
    public const MAX_FLIGHTS = 9;

    /** Four aircraft to a flight: the lead (1) and three wingmen. */
    public const SEATS = 4;

    protected function casts(): array
    {
        return [
            'section_id' => 'integer',
            'trooper_id' => 'integer',
            'flight' => 'integer',
            'seat' => 'integer',
        ];
    }

    /** How the seat is written: "1-2". */
    public static function label(int $flight, int $seat): string
    {
        return "{$flight}-{$seat}";
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'section_id');
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }
}
