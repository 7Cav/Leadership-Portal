<?php

namespace App\Commands\Attendance;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * The actor's write scope (AD-8, `ScopeResolver::writeScope()`) does not cover the section whose troopers they tried
 * to message on Discord. An `AuthorizationException`, so any HTTP caller that lets it propagate answers 403.
 */
class MessageOnDiscordForbiddenException extends AuthorizationException
{
    public function __construct()
    {
        parent::__construct('You may not message the troopers of this section: it is outside your scope.');
    }
}
