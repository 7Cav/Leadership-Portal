<?php

namespace App\Commands\Ics;

use App\Authorization\ScopeResolver;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The actor may not change this unit's ICS: it is not in their write scope ({@see ScopeResolver::writeScope()}),
 * or it does not exist. An `AuthorizationException`, so an HTTP caller that lets it propagate answers 403.
 */
class IcsForbiddenException extends AuthorizationException
{
    public function __construct(int $unitId)
    {
        parent::__construct("You may not change the ICS of unit {$unitId}: only its leaders and the leaders above it can.");
    }
}
