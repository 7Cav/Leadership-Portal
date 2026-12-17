<?php

namespace App\Models;

/**
 * What a unit's approved list names (17DEC26): the aircraft its troopers fly, or the vehicles they crew. Only the word
 * the screens and `{{airframe_label}}` use changes; `{{airframe}}` and `{{vehicle}}` print the same value either way.
 */
enum AirframeKind: string
{
    case Airframe = 'airframe';
    case Vehicle = 'vehicle';

    /** The word for one, as a column heading: Airframe or Vehicle. */
    public function label(): string
    {
        return match ($this) {
            self::Airframe => 'Airframe',
            self::Vehicle => 'Vehicle',
        };
    }
}
