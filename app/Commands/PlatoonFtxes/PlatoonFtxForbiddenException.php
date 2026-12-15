<?php

namespace App\Commands\PlatoonFtxes;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * The actor may not schedule, change or delete this platoon's FTX: they do not command the platoon or a unit above it
 * (a staff grant only reads), the platoon is outside their scope, or they are previewing someone else. An
 * `AuthorizationException`, so an HTTP caller that lets it propagate answers 403.
 */
class PlatoonFtxForbiddenException extends AuthorizationException
{
    public static function write(): self
    {
        return new self("You may not schedule this platoon's FTX: you do not command it.");
    }
}
