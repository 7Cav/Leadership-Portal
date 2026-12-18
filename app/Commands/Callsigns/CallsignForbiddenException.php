<?php

namespace App\Commands\Callsigns;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * The actor is not the staff of the trooper's AO (the HQ of the unit that sets its game, anyone above it, or an Admin),
 * so may not set the trooper's callsign. One message whether or not the trooper exists, so ids cannot be probed (AD-8).
 * An `AuthorizationException`, so an HTTP caller answers 403.
 */
class CallsignForbiddenException extends AuthorizationException
{
    public static function make(): self
    {
        return new self("Only the HQ of this trooper's AO can set their callsign.");
    }
}
