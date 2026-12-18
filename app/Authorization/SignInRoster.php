<?php

namespace App\Authorization;

use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\PortalRoleGrantRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitActingLeadRepository;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitOversightRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Collection;

/**
 * Who can sign in now, and why: {@see PortalRole::holds()} asked of every serving trooper and every Admin by the flag at
 * once, in a fixed number of queries, with each role that lets them in. What Administration > Who can sign in lists.
 *
 * Each role is read the way {@see PortalRole::holds()} reads it for one person, from what the portal knows now (the
 * roster cache): an Admin ({@see ScopeResolver::isAdmin()}), a non-empty {@see ScopeResolver::realScope()} (a billet or
 * acting lead commanding an active unit, Regimental or battalion HQ staff, a staff grant or an oversight on an active
 * unit, the last two only while serving), a leadership billet by title, primary or secondary
 * ({@see PortalRole::leadershipTitle()}), or HQ
 * staff who send a staff report ({@see StaffReportAccess::isHqStaffNow()}). A serving trooper who has never signed in
 * is asked as the account they would have: a milpac link, no flag and no grants. Change one of those rules and this
 * class together: the tests compare the two for the same people.
 */
final class SignInRoster
{
    /** The Admin flag. */
    public const ADMIN = 'admin';

    /** An approved Admin billet (Regimental HQ, S6 1IC, S6 2IC). */
    public const ADMIN_BILLET = 'admin_billet';

    /** Their synced billet commands a unit. */
    public const LEADS = 'leads';

    /** An Admin made them acting lead of a unit. */
    public const ACTING_LEAD = 'acting_lead';

    /** Placed on the regiment on a Regimental HQ billet. */
    public const REGIMENTAL_HQ = 'regimental_hq';

    /** Placed on a battalion's own node. */
    public const BATTALION_HQ = 'battalion_hq';

    /** A staff grant in force. */
    public const STAFF_GRANT = 'staff_grant';

    /** Named a unit's overseer. */
    public const OVERSIGHT = 'oversight';

    /** A leadership billet by its title alone: a command team billet, or one of `portal.sign_in_billet_titles`. */
    public const TITLE = 'title';

    /** An S6 HQ title (`portal.admin_billet_titles`), approved as an Admin billet or not yet. */
    public const S6_HQ = 's6_hq';

    /** Placed on a platoon, company or battalion HQ: they send a weekly staff report. */
    public const HQ_STAFF = 'hq_staff';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly TrooperRepository $troopers,
        private readonly UserRepository $users,
        private readonly UnitRepository $units,
        private readonly UnitCommandMappingRepository $commands,
        private readonly UnitActingLeadRepository $actingLeads,
        private readonly UnitOversightRepository $oversights,
        private readonly PortalRoleGrantRepository $grants,
    ) {}

    /**
     * Every serving trooper, by username, each with the account linked to their milpac (null when they never signed
     * in) and the roles that let them sign in (empty when none does), then every Admin by the flag whose milpac is not
     * on a serving roster (or who has none), who signs in on the flag alone. A role names the unit it comes from in
     * `detail` where it has one (`1/A/1-7`), the matched title for {@see TITLE}, the billet for {@see ADMIN_BILLET}.
     *
     * @return array{people: Collection<int, array{trooper: ?Trooper, user: ?User, reasons: list<array{key: string, detail: ?string}>}>, troopers: Collection<int, Trooper>}
     */
    public function read(): array
    {
        $troopers = $this->troopers->serving();
        $accounts = $this->users->all();
        $byCavId = $accounts->filter(fn (User $user) => $user->cav_id !== null)->keyBy(fn (User $user) => (int) $user->cav_id);
        $cavIds = $troopers->pluck('cav_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $trooperIds = $troopers->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $linked = $troopers->map(fn (Trooper $trooper) => $byCavId->get((int) $trooper->cav_id))->filter();

        // Active units only, as every read scope expands to the active subtree: a unit an Admin deactivated gives no
        // scope. The staff report asks the unit itself, active or not ({@see StaffReportAccess::isHqStaffNow()}).
        $active = $this->units->tree()->keyBy('id');
        $any = $this->units->treeWithInactive()->keyBy('id');

        $billetAdmins = $this->scope->adminByBilletAmong($troopers)->flip();
        $commanded = $cavIds === [] ? collect() : $this->commands->commandedUnitsByCavId($cavIds);
        $acting = $this->actingLeads->unitsLedByTroopers($trooperIds);
        $overseen = $this->oversights->unitsOverseenByTroopers($trooperIds);
        $grants = $this->grants->grantedUnitIdsByUserId($linked->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
        $regimentalHq = $this->scope->regimentalHqStaff()->map(fn (Trooper $trooper) => (int) $trooper->cav_id)->flip();

        $label = fn (?Unit $unit) => $unit === null ? null : ($unit->callsign ?? $unit->name);
        $activeUnits = fn (iterable $units) => collect($units)->filter(fn (?Unit $unit) => $unit !== null && $active->has($unit->id));

        $people = $troopers->map(function (Trooper $trooper) use ($byCavId, $billetAdmins, $commanded, $acting, $overseen, $grants, $regimentalHq, $active, $any, $label, $activeUnits) {
            $cavId = (int) $trooper->cav_id;
            $user = $byCavId->get($cavId);
            $reasons = [];
            $add = function (string $key, ?string $detail = null) use (&$reasons) {
                $reasons[] = ['key' => $key, 'detail' => $detail];
            };

            if ($user?->is_admin) {
                $add(self::ADMIN);
            }
            if ($billetAdmins->has($cavId)) {
                $add(self::ADMIN_BILLET, $trooper->billet);
            }
            foreach ($activeUnits([$commanded->get($cavId)]) as $unit) {
                $add(self::LEADS, $label($unit));
            }
            foreach ($activeUnits($acting->get((int) $trooper->id, collect())) as $unit) {
                $add(self::ACTING_LEAD, $label($unit));
            }
            if ($regimentalHq->has($cavId)) {
                $add(self::REGIMENTAL_HQ);
            }
            $placed = $trooper->primary_section_id === null ? null : $active->get((int) $trooper->primary_section_id);
            if ($placed?->type === UnitType::Battalion) {
                $add(self::BATTALION_HQ, $label($placed));
            }
            if ($user !== null) {
                foreach ($activeUnits($grants->get((int) $user->id, collect())->map(fn (int $id) => $active->get($id))) as $unit) {
                    $add(self::STAFF_GRANT, $label($unit));
                }
            }
            foreach ($activeUnits($overseen->get((int) $trooper->id, collect())) as $unit) {
                $add(self::OVERSIGHT, $label($unit));
            }
            // Each billet the trooper holds, primary then secondary, once per title it matches.
            $matched = [];
            foreach ($trooper->billets() as $billet) {
                $title = PortalRole::leadershipTitle($billet);
                if ($title !== null && ! in_array($title['title'], $matched, true)) {
                    $matched[] = $title['title'];
                    $add($title['kind'] === 's6' ? self::S6_HQ : self::TITLE, $title['title']);
                }
            }
            $hq = $trooper->primary_section_id === null ? null : $any->get((int) $trooper->primary_section_id);
            if ($hq !== null && StaffReportAccess::filesFrom($hq)) {
                $add(self::HQ_STAFF, $label($hq));
            }

            return ['trooper' => $trooper, 'user' => $user, 'reasons' => $reasons];
        });

        // An Admin by the flag signs in on it whatever the roster says: those not already listed as serving troopers.
        $serving = collect($cavIds)->flip();
        $flagOnly = $accounts
            ->filter(fn (User $user) => (bool) $user->is_admin && ($user->cav_id === null || ! $serving->has((int) $user->cav_id)))
            ->map(fn (User $user) => ['trooper' => null, 'user' => $user, 'reasons' => [['key' => self::ADMIN, 'detail' => null]]]);

        return ['people' => $people->values()->concat($flagOnly->values()), 'troopers' => $troopers];
    }

    /**
     * The titles that let a holder sign in by name alone, each with the serving troopers whose billet matches it now
     * as their primary or a secondary billet ({@see PortalRole::titleMatches()}): the S6 HQ titles (`portal.admin_billet_titles`, kind `s6`) and
     * `portal.sign_in_billet_titles` (kind `listed`). A title nobody holds may be spelled other than Cav spells it.
     *
     * @param  Collection<int, Trooper>  $troopers  the serving troopers, as {@see read()} returns them
     * @return list<array{title: string, kind: string, holders: list<Trooper>}>
     */
    public function titles(Collection $troopers): array
    {
        $rows = [];
        foreach (['s6' => 'portal.admin_billet_titles', 'listed' => 'portal.sign_in_billet_titles'] as $kind => $key) {
            foreach ((array) config($key, []) as $title) {
                $title = trim((string) $title);
                if ($title === '') {
                    continue;
                }

                $rows[] = [
                    'title' => $title,
                    'kind' => $kind,
                    'holders' => $troopers->filter(fn (Trooper $trooper) => collect($trooper->billets())->contains(fn (string $billet) => PortalRole::titleMatches($billet, $title)))->values()->all(),
                ];
            }
        }

        return $rows;
    }
}
