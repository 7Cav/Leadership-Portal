<?php

namespace App\Commands\Units;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * The actor may not change this unit's patch: they do not command it (`ScopeResolver::commandsUnit()`), or it does
 * not exist. An `AuthorizationException`, so an HTTP caller that lets it propagate answers 403.
 */
class PatchForbiddenException extends AuthorizationException
{
    public function __construct(int $unitId)
    {
        parent::__construct("You may not change the patch of unit {$unitId}: only its command and the command above it can.");
    }
}
