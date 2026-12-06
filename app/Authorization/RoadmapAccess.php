<?php

namespace App\Authorization;

use App\Models\RoadmapItem;
use App\Models\RoadmapStatus;
use App\Models\User;

/**
 * Who may write the roadmap board. Everyone signed in reads it.
 *
 * - Anyone may add a topic, signed in as themselves: never while someone acts as them ({@see RealActor}), and never
 *   during a view-as preview (AD-9).
 * - An Admin, the same way, schedules topics (drags them between months and within one), adds straight into a month,
 *   sets a topic's status, edits or removes any topic, and writes the epics.
 * - Whoever suggested a topic may still edit or remove it while it is an unscheduled idea. Once an Admin has taken it
 *   up, it is the Admins'.
 */
class RoadmapAccess
{
    public function __construct(
        private readonly RealActor $real,
        private readonly ScopeResolver $scope,
    ) {}

    public function mayAdd(User $user): bool
    {
        return $this->real->get() === null && $this->scope->activeViewAs($user) === null;
    }

    public function mayManage(User $user): bool
    {
        return $this->mayAdd($user) && $this->scope->isAdmin($user);
    }

    public function mayChange(User $user, RoadmapItem $item): bool
    {
        return $this->mayManage($user)
            || ($this->mayAdd($user) && $item->created_by === $user->id && $item->month === null && $item->status === RoadmapStatus::Idea);
    }
}
