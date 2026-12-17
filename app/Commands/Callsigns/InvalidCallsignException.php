<?php

namespace App\Commands\Callsigns;

use App\Models\TrooperCallsign;
use RuntimeException;

/**
 * A callsign change no one may make. Thrown before anything is written, in plain words the screen shows as they are
 * (the controller answers 422 with the message).
 */
class InvalidCallsignException extends RuntimeException
{
    public static function noAo(): self
    {
        return new self('This trooper is not in a unit that plays a game yet, so they have no AO to hold a callsign in.');
    }

    public static function callsignTooLong(): self
    {
        return new self('Keep the callsign to '.TrooperCallsign::MAX_CALLSIGN.' characters or fewer.');
    }

    public static function storyTooLong(): self
    {
        return new self('Keep the story to '.TrooperCallsign::MAX_STORY.' characters or fewer.');
    }

    public static function noWings(string $game): self
    {
        return new self("They hold no wings earned in {$game}. Tick Give a callsign without wings to give one anyway.");
    }

    public static function storyNeeded(): self
    {
        return new self('Say where the callsign comes from, or tick Unknown.');
    }
}
