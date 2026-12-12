<?php

namespace App\Commands\Fireteams;

use App\Authorization\ScopeResolver;
use App\Models\FireteamAssignment;
use App\Models\FireteamRole;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\FireteamRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\SectionFireteams;
use App\Support\Audit\AuditEnvelope;
use Illuminate\Support\Collection;

/**
 * Sets a trooper's fireteam role in their section as one audited action (AD-16): `fireteam.leader_set`,
 * `fireteam.member_assigned`, `fireteam.leader_unset` (which also takes the FTL's members out of the fireteam) or
 * `fireteam.member_unassigned`. Taking out a trooper who is in no fireteam changes nothing and logs nothing.
 *
 * Only a leader who commands the section may do it ({@see ScopeResolver::commandsUnit()}: its SL or ASL, the platoon
 * or company command above it, or an Admin); a staff grant reads the rollcall but does not change it. Both troopers
 * must be placed in the section now; a member's leader must already be one of its FTLs; and an FTL is unmarked before
 * joining another fireteam. The SL and ASL are always listed first, so they are never a member of a fireteam, and lead
 * one only while their company's policy allows it (`sl_asl_lead_fireteams`, off unless a company turns it on).
 *
 * A new fireteam takes the first free letter (Charlie when Alpha and Bravo exist), or the one asked for when no other
 * fireteam has it, and keeps it: leaders still lettered by post order get their letters written down at the same
 * time, so adding a fireteam never renames the others.
 */
class SetFireteamRoleHandler
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly UnitCommandMappingRepository $commands,
        private readonly FireteamRepository $fireteams,
        private readonly AuditEnvelope $audit,
        private readonly SectionFireteams $sectionFireteams,
    ) {}

    /**
     * @return FireteamAssignment|null the row written or removed; null when there was nothing to remove.
     *
     * @throws FireteamForbiddenException when the actor does not command the section (or it does not exist).
     * @throws InvalidFireteamException when the change breaks one of the rules above.
     */
    public function handle(User $actor, SetFireteamRole $command): ?FireteamAssignment
    {
        $section = $this->commandedSection($actor, $command->sectionId);
        $placed = $this->troopers->placedIn($section->id)->keyBy('id');
        $trooper = $placed->get($command->trooperId) ?? throw InvalidFireteamException::notPlaced($command->trooperId);

        if ($command->role === null) {
            return $this->remove($actor, $section, $trooper);
        }

        $sectionLeader = $this->commands->commandersOf([$section->id])->get($section->id);
        $slAslLead = $this->slAslMayLead($section);

        if ($command->role === FireteamRole::Member || ! $slAslLead) {
            $this->refuseSectionLeader($section, $trooper, $sectionLeader);
        }

        if ($command->role === FireteamRole::Leader) {
            ['letters' => $letters, 'unkept' => $unkept] = $this->sectionFireteams->letters($section, $placed->values());
            $team = $this->letterFor($trooper, $command->team, $letters);
            $keep = array_intersect_key($letters, array_flip(array_diff($unkept, [$trooper->id])));

            return $this->audit->record(
                actorId: $actor->id,
                action: 'fireteam.leader_set',
                reason: null,
                reasonRequired: false,
                mutation: function () use ($section, $trooper, $team, $keep) {
                    // The leaders still lettered by post order keep the letters they had, so the new one renames nobody.
                    $this->fireteams->keepLetters($section->id, $keep);

                    return $this->fireteams->makeLeader($section->id, $trooper->id, $team);
                },
            );
        }

        $leader = $this->memberLeader($command, $placed, $sectionLeader, $section, $slAslLead);

        if ($this->fireteams->assignmentsIn($section->id)->get($trooper->id)?->role === FireteamRole::Leader) {
            throw InvalidFireteamException::leadsFireteam($trooper->display_name);
        }

        return $this->audit->record(
            actorId: $actor->id,
            action: 'fireteam.member_assigned',
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->fireteams->makeMember($section->id, $trooper->id, $leader->id),
        );
    }

    /**
     * The section, once the actor is known to command it. A unit that does not exist is refused like one outside the
     * actor's command, so ids cannot be probed (AD-8).
     */
    private function commandedSection(User $actor, int $sectionId): Unit
    {
        $section = $this->units->find($sectionId);

        if ($section === null || ! $this->scope->commandsUnit($actor, $section)) {
            throw new FireteamForbiddenException($sectionId);
        }

        if ($section->type !== UnitType::Section) {
            throw InvalidFireteamException::notASection($sectionId);
        }

        return $section;
    }

    /**
     * Whether the section's company lets its SL and ASL lead a fireteam. A section with no company never does.
     */
    private function slAslMayLead(Unit $section): bool
    {
        $company = $this->units->owningCompany($section);

        return $company !== null && ($this->fireteams->settingFor($company->id)?->sl_asl_lead_fireteams ?? false);
    }

    /**
     * The letter the trooper's fireteam goes by: the one asked for, when no other fireteam has it; else the one they
     * lead under now; else the first letter no fireteam has.
     *
     * @param  array<int, int>  $letters  the section's fireteams now, by leader ({@see SectionFireteams::letters()})
     */
    private function letterFor(Trooper $trooper, ?int $asked, array $letters): int
    {
        $others = array_diff_key($letters, [$trooper->id => true]);

        if ($asked !== null) {
            if ($asked < 0 || $asked >= SectionFireteams::MAX_FIRETEAMS) {
                throw InvalidFireteamException::noSuchLetter();
            }

            if (in_array($asked, $others, true)) {
                throw InvalidFireteamException::letterTaken();
            }

            return $asked;
        }

        if (isset($letters[$trooper->id])) {
            return $letters[$trooper->id];
        }

        $free = array_values(array_diff(range(0, SectionFireteams::MAX_FIRETEAMS - 1), $others));

        return $free[0] ?? throw InvalidFireteamException::tooManyFireteams();
    }

    private function refuseSectionLeader(Unit $section, Trooper $trooper, ?Trooper $sectionLeader): void
    {
        $role = $trooper->roleUnder($section, $sectionLeader);

        if ($role !== null) {
            throw InvalidFireteamException::leadsSection($trooper->display_name, $role);
        }
    }

    /**
     * The FTL a new member follows: placed in the section, not the member themselves, and already one of its FTLs. An
     * SL or ASL counts only while the company lets them lead a fireteam.
     *
     * @param  Collection<int, Trooper>  $placed
     */
    private function memberLeader(SetFireteamRole $command, Collection $placed, ?Trooper $sectionLeader, Unit $section, bool $slAslLead): Trooper
    {
        if ($command->leaderTrooperId === null) {
            throw InvalidFireteamException::memberNeedsLeader();
        }

        if ($command->leaderTrooperId === $command->trooperId) {
            throw InvalidFireteamException::ownFireteam();
        }

        $leader = $placed->get($command->leaderTrooperId);

        if ($leader === null
            || (! $slAslLead && $leader->roleUnder($section, $sectionLeader) !== null)
            || $this->fireteams->assignmentsIn($section->id)->get($leader->id)?->role !== FireteamRole::Leader) {
            throw InvalidFireteamException::notALeader($command->leaderTrooperId);
        }

        return $leader;
    }

    /**
     * The read below picks the action to log; the repository then removes the row under a lock. A racing request
     * that removed it in between leaves nothing to remove, the same no-op as finding no row here, and one that
     * changed the trooper's role in between would make the logged action wrong, so the change is read once more and
     * logged under the role the trooper has now. Either way the losing attempt rolls back without an entry.
     */
    private function remove(User $actor, Unit $section, Trooper $trooper, bool $retried = false): ?FireteamAssignment
    {
        $current = $this->fireteams->assignmentsIn($section->id)->get($trooper->id);

        if ($current === null) {
            return null;
        }

        try {
            return $this->audit->record(
                actorId: $actor->id,
                action: $current->role === FireteamRole::Leader ? 'fireteam.leader_unset' : 'fireteam.member_unassigned',
                reason: null,
                reasonRequired: false,
                mutation: function () use ($section, $trooper, $current) {
                    $removed = $this->fireteams->remove($section->id, $trooper->id);

                    if ($removed?->role !== $current->role) {
                        throw new FireteamUnchangedException;
                    }

                    return $removed;
                },
            );
        } catch (FireteamUnchangedException) {
            return $retried ? null : $this->remove($actor, $section, $trooper, retried: true);
        }
    }
}
