<?php

namespace App\Authorization;

use App\Models\User;

/**
 * Who may use the developer console (#834). Holding it takes the `has_console_access` grant (set only from the host
 * shell) and the `is_admin` flag both, checked again on every claim, line and heartbeat of the bridge, so revoking
 * either ends an open session within one heartbeat.
 *
 * Opening the page takes more: the real person, signed in as themselves. Not while an Admin acts as someone (the
 * request then runs as that person), not during a view-as preview, and not in the tutorial's practice copy. In all of
 * those the page is a 404, as it is for anyone without the grant.
 */
class ConsoleAccess
{
    public function __construct(private readonly ScopeResolver $scope) {}

    public function holds(User $user): bool
    {
        return (bool) $user->is_admin && (bool) $user->has_console_access;
    }

    public function mayOpenPage(User $user, bool $actingAs, bool $inTutorial): bool
    {
        return $this->holds($user) && ! $actingAs && ! $inTutorial && $this->scope->activeViewAs($user) === null;
    }
}
