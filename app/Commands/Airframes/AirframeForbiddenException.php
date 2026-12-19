<?php

namespace App\Commands\Airframes;

use App\Authorization\ScopeResolver;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The actor does not command the unit whose approved list, or whose trooper's airframe or vehicle, they tried to set
 * ({@see ScopeResolver::commandsUnit()}: an Admin, or a leader whose command billet covers the unit). A staff grant reads
 * a unit but does not make these changes. An `AuthorizationException`, so an HTTP caller answers 403. One message
 * whether or not the unit exists, so ids cannot be probed (AD-8).
 */
class AirframeForbiddenException extends AuthorizationException
{
    public static function forList(): self
    {
        return new self("Only this unit's leadership can change its approved airframes and vehicles.");
    }

    public static function forArms(): self
    {
        return new self("Only this unit's leadership can say what it flies or drives.");
    }

    public static function forTrooper(): self
    {
        return new self("Only the leaders who command this section can set its troopers' airframes and vehicles.");
    }
}
