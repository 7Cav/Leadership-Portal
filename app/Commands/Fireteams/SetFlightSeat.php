<?php

namespace App\Commands\Fireteams;

/**
 * Give a trooper a seat in their section's flights (17DEC26): seat `$seat` of flight `$flight`, read as "1-2", or (both
 * null) no seat. Seat 1 is the flight lead. Handled by {@see SetFlightSeatHandler}.
 */
final readonly class SetFlightSeat
{
    public function __construct(
        public int $sectionId,
        public int $trooperId,
        public ?int $flight,
        public ?int $seat,
    ) {}
}
