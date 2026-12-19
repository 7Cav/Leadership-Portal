<?php

namespace App\Commands\Airframes;

use App\Authorization\ScopeResolver;
use App\Models\UnitArms;
use App\Models\User;
use App\Repositories\AirframeRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\SectionAirframes;
use App\Support\Audit\AuditEnvelope;

/**
 * Tick what a company or platoon flies or drives (19DEC26): aviation, armor, combined arms, any of them. A unit ticked,
 * or under a unit ticked, keeps approved airframes or vehicles on Unit settings ({@see SectionAirframes::fliesOrDrives()}).
 * Whoever commands the unit ({@see ScopeResolver::commandsUnit()}), and Admins, may change it; only on a company or a
 * platoon, the units that keep a list. Audited as `unit_arms.set` (AD-16); a save that changes nothing is not logged.
 * Untick them all and the airframes list stays: its leadership removes it on the same tab.
 */
class SetUnitArms
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly AirframeRepository $airframes,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @throws AirframeForbiddenException when the actor does not command the unit (or it does not exist).
     * @throws InvalidAirframeException when the unit is not a company or a platoon.
     */
    public function handle(User $actor, int $unitId, bool $aviation, bool $armor, bool $combinedArms): UnitArms
    {
        $unit = $this->units->find($unitId);

        if ($unit === null || ! $this->scope->commandsUnit($actor, $unit)) {
            throw AirframeForbiddenException::forArms();
        }

        if (! SectionAirframes::mayOwnList($unit)) {
            throw InvalidAirframeException::armsNotHere();
        }

        $current = $this->airframes->armsFor([$unit->id])[$unit->id] ?? null;

        if ($current !== null && $current->aviation === $aviation && $current->armor === $armor && $current->combined_arms === $combinedArms) {
            return $current;
        }

        if ($current === null && ! $aviation && ! $armor && ! $combinedArms) {
            return new UnitArms(['unit_id' => $unit->id, 'aviation' => false, 'armor' => false, 'combined_arms' => false]);
        }

        return $this->audit->record($actor->id, 'unit_arms.set', null, false, fn () => $this->airframes->saveArms($unit->id, $aviation, $armor, $combinedArms));
    }
}
