<?php

namespace App\Authorization;

use App\Models\User;
use App\Repositories\TrooperRepository;

/**
 * Who may turn Settings > Data transfer on and off (temporary, removed with data transfer once the move is done):
 * Admins, and S6 HQ, a serving trooper on one of `portal.admin_billet_titles`, approved as an Admin billet or not yet.
 * Export and import stay with Admins.
 */
class DataTransferAccess
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly TrooperRepository $troopers,
    ) {}

    public function mayFlip(User $user): bool
    {
        if ($this->scope->isAdmin($user)) {
            return true;
        }
        if ($user->cav_id === null) {
            return false;
        }
        $trooper = $this->troopers->byCavId([(int) $user->cav_id])->get((int) $user->cav_id);
        $titles = array_map(fn ($title) => mb_strtolower(trim((string) $title)), (array) config('portal.admin_billet_titles', []));

        return $trooper !== null
            && ($trooper->status?->isServing() ?? false)
            && in_array(mb_strtolower(trim((string) $trooper->billet)), $titles, true);
    }
}
