<?php

namespace App\Authorization;

use App\Models\RoadmapItem;
use App\Models\User;
use App\Repositories\TrooperRepository;

/**
 * Who may see and write the roadmap board.
 *
 * - Editors (`portal.roadmap_editors`, forum user ids: a username can be changed and is not unique) do everything: add
 *   topics straight into any
 *   month, drag them, set their status, edit or remove any topic, and write the epics.
 * - S6 HQ (a serving trooper whose synced billet is one of `portal.roadmap_contributor_billets`) may add a topic. It
 *   lands in Topics as an idea, for an editor to plan.
 * - Admins read along while `portal.roadmap_open_to_admins` is on (the default), and never write. Everyone else gets a
 *   403 on the page and on every write, and no sidebar link.
 *
 * Seeing it and writing it both need the person signed in as themselves: never while someone acts as them
 * ({@see RealActor}), and never during a view-as preview (AD-9), so a preview shows what its target would see.
 */
class RoadmapAccess
{
    public function __construct(
        private readonly RealActor $real,
        private readonly ScopeResolver $scope,
        private readonly TrooperRepository $troopers,
    ) {}

    public function isEditor(User $user): bool
    {
        $forumUserId = (int) $user->forum_user_id;
        $editors = array_map('intval', (array) config('portal.roadmap_editors', []));

        return $forumUserId > 0 && in_array($forumUserId, $editors, true);
    }

    /** Whether `$user` serves on an S6 HQ billet. */
    public function isContributor(User $user): bool
    {
        if ($user->cav_id === null) {
            return false;
        }
        $billets = array_map(fn ($title) => mb_strtolower(trim((string) $title)), (array) config('portal.roadmap_contributor_billets', []));
        $trooper = $this->troopers->byCavId([(int) $user->cav_id])->get((int) $user->cav_id);

        return $trooper !== null
            && ($trooper->status?->isServing() ?? false)
            && in_array(mb_strtolower(trim((string) $trooper->billet)), $billets, true);
    }

    public function mayView(User $user): bool
    {
        return $this->signedInAsSelf($user)
            && ($this->isEditor($user) || $this->isContributor($user) || ($this->adminsReadAlong() && $this->scope->isAdmin($user)));
    }

    private function adminsReadAlong(): bool
    {
        return (bool) config('portal.roadmap_open_to_admins', true);
    }

    public function mayAdd(User $user): bool
    {
        return $this->signedInAsSelf($user) && ($this->isEditor($user) || $this->isContributor($user));
    }

    public function mayManage(User $user): bool
    {
        return $this->signedInAsSelf($user) && $this->isEditor($user);
    }

    /** Edit or remove `$item`: the editors only, whoever added it. */
    public function mayChange(User $user, RoadmapItem $item): bool
    {
        return $this->mayManage($user);
    }

    private function signedInAsSelf(User $user): bool
    {
        return $this->real->get() === null && $this->scope->activeViewAs($user) === null;
    }
}
