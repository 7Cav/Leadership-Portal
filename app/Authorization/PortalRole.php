<?php

namespace App\Authorization;

use App\Models\User;
use App\Repositories\TrooperRepository;

/**
 * Whether an account has anything to do in the portal (decided 13DEC26): the portal is for leadership, so a serving
 * trooper with no role in it does not get a session. Asked at sign-in, after the serving check
 * (`Commands\Auth\AdmitServingMember`), and on every request by `EnsureServingMember`, so a role that ends signs its
 * holder out on their next click.
 *
 * A role is any one of:
 *
 *  - an **Admin**, by the flag or by an approved billet ({@see ScopeResolver::isAdmin()});
 *  - a **leader**: whoever commands a unit by their synced billet or as an acting lead;
 *  - **Regimental HQ** staff, and battalion HQ staff, who read their echelon ({@see ScopeResolver::realScope()});
 *  - **S6 HQ**: a serving trooper on one of `portal.admin_billet_titles`, approved as an Admin billet or not yet;
 *  - a **staff grant** or an oversight an Admin gave them, while they serve;
 *  - platoon, company or battalion **HQ staff**, who send their own weekly staff report
 *    ({@see StaffReportAccess::isHqStaffNow()}).
 *
 * Read from what the portal knows now (the roster cache), never cached past the request. `portal.sign_in_requires_role`
 * turns the rule off as a whole.
 */
class PortalRole
{
    public const MESSAGE = 'The portal is for 7Cav leadership, and your milpac holds no leadership billet the portal knows of. If that is wrong, open a ticket for S6.';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly StaffReportAccess $staffReports,
        private readonly TrooperRepository $troopers,
    ) {}

    /** Whether the rule is on for this portal. */
    public function required(): bool
    {
        return (bool) config('portal.sign_in_requires_role');
    }

    /** Whether `$user` must be kept out: the rule is on and they hold none of the roles. */
    public function refuses(User $user): bool
    {
        return $this->required() && ! $this->holds($user);
    }

    public function holds(User $user): bool
    {
        return $this->scope->isAdmin($user)
            || $this->scope->realScope($user)->isNotEmpty()
            || $this->isS6Hq($user)
            || $this->staffReports->isHqStaffNow($user);
    }

    /** A serving trooper whose synced billet title is one of the S6 HQ titles, compared without case. */
    private function isS6Hq(User $user): bool
    {
        $trooper = $user->cav_id === null ? null : $this->troopers->byCavId([(int) $user->cav_id])->get((int) $user->cav_id);

        if ($trooper === null || ! ($trooper->status?->isServing() ?? false) || blank($trooper->billet)) {
            return false;
        }

        $titles = array_map(fn ($title) => mb_strtolower(trim((string) $title)), (array) config('portal.admin_billet_titles', []));

        return in_array(mb_strtolower(trim((string) $trooper->billet)), $titles, true);
    }
}
