<?php

namespace App\Commands\Airframes;

use App\Models\AirframeList;
use RuntimeException;

/**
 * An airframe change no leader may make. Thrown before anything is written, in plain words the screen shows as they
 * are (the controller answers 422 with the message).
 */
class InvalidAirframeException extends RuntimeException
{
    public static function sectionList(): self
    {
        return new self('A section uses the list of its platoon or the unit above it. Set the list there.');
    }

    public static function aboveCompany(): self
    {
        return new self('Approved airframes and vehicles are kept by a company or a platoon. Set the list there.');
    }

    public static function armsNotHere(): self
    {
        return new self('Aviation, armor and combined arms are ticked on a company or a platoon.');
    }

    public static function tooMany(): self
    {
        return new self('Keep the list to '.AirframeList::MAX_ITEMS.' names or fewer.');
    }

    public static function tooLong(string $name): self
    {
        return new self("\"{$name}\" is too long. Keep each name to ".AirframeList::MAX_NAME.' characters or fewer.');
    }

    public static function notPlaced(): self
    {
        return new self('That trooper is not placed in this section. Reload the page to see the section as it is now.');
    }

    public static function noList(): self
    {
        return new self('This section has no approved airframes or vehicles. Its platoon or company leadership can add them on Unit settings.');
    }

    public static function notOnList(string $name): self
    {
        return new self("\"{$name}\" is not on this section's approved list. Reload the page to see the list as it is now.");
    }
}
