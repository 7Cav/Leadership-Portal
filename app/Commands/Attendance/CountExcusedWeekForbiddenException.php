<?php

namespace App\Commands\Attendance;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * The actor may not count or excuse a week on this roll call: the section is outside their write scope (AD-8,
 * `ScopeResolver::writeScope()`), or they are viewing the portal as someone else, which changes nothing (Story 1.13).
 * An `AuthorizationException`, so any HTTP caller that lets it propagate answers 403.
 */
class CountExcusedWeekForbiddenException extends AuthorizationException
{
    public static function outOfScope(): self
    {
        return new self('You may not change this roll call: it is outside your scope.');
    }

    public static function viewingAs(): self
    {
        return new self('View as is a read-only preview. Exit view as to make changes.');
    }
}
