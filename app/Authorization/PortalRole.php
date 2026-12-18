<?php

namespace App\Authorization;

use App\Models\CommandRole;
use App\Models\UnitType;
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
 *  - a **leadership billet by title**: any command team billet (SGM, ACD's and DEVCOM's 1IC and 2IC among them), and
 *    the titles in `portal.sign_in_billet_titles` (DEVCOM Lead, Lead Support Coordinator, RDC Commander), held as the
 *    primary billet or as a secondary one (18DEC26);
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
            || $this->holdsLeadershipBillet($user)
            || $this->staffReports->isHqStaffNow($user);
    }

    /**
     * A serving trooper with a synced billet, primary or secondary, that is a leadership billet by its title alone
     * ({@see leadershipTitle()}), whatever the org import mapped it to.
     */
    private function holdsLeadershipBillet(User $user): bool
    {
        $trooper = $user->cav_id === null ? null : $this->troopers->byCavId([(int) $user->cav_id])->get((int) $user->cav_id);

        if (! ($trooper?->status?->isServing() ?? false)) {
            return false;
        }

        foreach ($trooper->billets() as $billet) {
            if (self::leadershipTitle($billet) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * What makes `$billet` a leadership billet by its title alone, or null when nothing does: an S6 HQ title
     * (`portal.admin_billet_titles`, kind `s6`), one of `portal.sign_in_billet_titles` (DEVCOM Lead, Lead Support
     * Coordinator, RDC Commander; kind `listed`), each as it is written there, or a command team billet of any echelon
     * ({@see CommandRole}: SL and ASL, PL and PSG, CO, XO and 1SG, a battalion's CO, XO and SGM, ACD's and DEVCOM's
     * command teams, the regiment's; kind `command`, by its short name). The one place the title rule is written, for
     * sign-in and for Administration > Who can sign in.
     *
     * @return ?array{kind: string, title: string}
     */
    public static function leadershipTitle(?string $billet): ?array
    {
        if (blank($billet)) {
            return null;
        }

        foreach (['s6' => 'portal.admin_billet_titles', 'listed' => 'portal.sign_in_billet_titles'] as $kind => $key) {
            foreach ((array) config($key, []) as $title) {
                if (self::titleMatches((string) $billet, (string) $title)) {
                    return ['kind' => $kind, 'title' => trim((string) $title)];
                }
            }
        }

        foreach ([UnitType::Section, UnitType::Platoon, UnitType::Company, UnitType::Battalion, UnitType::Regiment] as $echelon) {
            $role = CommandRole::fromBillet($billet, $echelon);
            if ($role !== null) {
                return ['kind' => 'command', 'title' => $role->value];
            }
        }

        return null;
    }

    /** Whether `$billet` is the listed `$title`: the same without case, or starting with it as its first words. */
    public static function titleMatches(string $billet, string $title): bool
    {
        $billet = mb_strtolower(trim($billet));
        $title = mb_strtolower(trim($title));

        return $title !== '' && ($billet === $title || str_starts_with($billet, $title.' '));
    }
}
