<?php

namespace App\Commands\GameIdentities;

use App\Authorization\ScopeResolver;
use App\Models\Trooper;
use App\Models\User;
use App\Repositories\TrooperRepository;

/**
 * The scope gate shared by the link and unlink handlers (AD-8): a trooper may be changed only when
 * their primary unit (a section, an HQ node or a group) is in the actor's write scope — command authority, never a staff grant, and
 * a view-as preview narrows it, so a previewing leader cannot reach further than the target they are
 * viewing as.
 *
 * A guest link ({@see servingTrooper()}) is the one way past it: a leader of the practice's section links a player the
 * server saw there to a trooper from anywhere in the regiment, who is then listed as a guest. Only a first ID on that
 * game, never a replace, and the caller has checked the practice's section against the write scope already.
 */
trait AuthorizesGameIdentityChange
{
    /**
     * @throws GameIdentityForbiddenException
     */
    private function authorizedTrooper(User $actor, int $trooperId, ScopeResolver $scope, TrooperRepository $troopers): Trooper
    {
        $trooper = $troopers->find($trooperId);

        if ($trooper === null
            || ! $trooper->status->isServing()
            || $trooper->primary_section_id === null
            || ! $scope->writeScope($actor)->contains($trooper->primary_section_id)) {
            throw GameIdentityForbiddenException::forTrooper($trooperId);
        }

        return $trooper;
    }

    /**
     * The trooper of a guest link: any serving trooper, wherever they are placed (a section, an HQ, a group or none),
     * since the leader vouches for what their own practice's server saw, not for the trooper's unit. The callers keep
     * it to a first ID on the game and the player their own practice's capture stored.
     *
     * @throws GameIdentityForbiddenException
     */
    private function servingTrooper(int $trooperId, TrooperRepository $troopers): Trooper
    {
        $trooper = $troopers->find($trooperId);

        if ($trooper === null || ! $trooper->status->isServing()) {
            throw GameIdentityForbiddenException::forTrooper($trooperId);
        }

        return $trooper;
    }

    /** Whether the trooper's own unit is in the actor's write scope, so the full link and replace apply (AD-8). */
    private function inWriteScope(User $actor, Trooper $trooper, ScopeResolver $scope): bool
    {
        return $trooper->primary_section_id !== null && $scope->writeScope($actor)->contains($trooper->primary_section_id);
    }
}
