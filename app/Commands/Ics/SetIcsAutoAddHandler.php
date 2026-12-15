<?php

namespace App\Commands\Ics;

use App\Authorization\ScopeResolver;
use App\Models\IcsAutoAdd;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\IcsRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * "Auto-add me to new ICS PMs" (Epic 11, #885), on or off, audited `ics.auto_add_on` / `ics.auto_add_off`. Set on a
 * platoon or company the leader commands (real authority, never a preview or a staff grant). Turning on what is on,
 * or off what is off, writes nothing. A leader who no longer commands the unit stays in the table but is not added.
 */
class SetIcsAutoAddHandler
{
    public const ON = 'ics.auto_add_on';

    public const OFF = 'ics.auto_add_off';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly IcsRepository $ics,
        private readonly AuditEnvelope $audit,
    ) {}

    /** @throws InvalidIcsException when the unit is no platoon or company the actor commands. */
    public function handle(User $actor, SetIcsAutoAdd $command): ?IcsAutoAdd
    {
        $unit = $this->units->find($command->unitId);

        if ($unit === null || ! in_array($unit->type, [UnitType::Platoon, UnitType::Company], true) || ! $this->scope->commandsUnit($actor, $unit)) {
            throw InvalidIcsException::notAbove();
        }

        $current = $this->ics->findAutoAdd($actor->id, $unit->id);

        if ($command->on === ($current !== null)) {
            return $current;
        }

        return $this->audit->record(
            actorId: $actor->id,
            action: $command->on ? self::ON : self::OFF,
            reason: null,
            reasonRequired: false,
            mutation: fn () => $command->on ? $this->ics->setAutoAdd($actor->id, $unit->id) : $this->ics->clearAutoAdd($actor->id, $unit->id),
        );
    }
}
