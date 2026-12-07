<?php

namespace App\Commands\Ics;

use App\Authorization\ScopeResolver;
use App\Models\ArtifactType;
use App\Models\IcsKindOverride;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\IcsRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\ActingFor;
use App\Support\Audit\AuditEnvelope;

/**
 * Sets which ICS a trooper gets, or goes back to the kind the portal read (07DEC26: leaders "should be able to
 * change ics type"), as one audited action (`ics.kind_set` or `ics.kind_cleared`, no reason). The same rule as marking
 * sent: the section's write scope, a section, and a trooper in it now. Setting the same kind and origin again, or
 * clearing a kind that was never set, writes and logs nothing. Where a transfer came from is kept for a transfer only.
 */
class SetIcsKindHandler
{
    public const SET = 'ics.kind_set';

    public const CLEARED = 'ics.kind_cleared';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly IcsRepository $ics,
        private readonly AuditEnvelope $audit,
        private readonly ActingFor $acting,
    ) {}

    /**
     * @throws IcsForbiddenException when the section is outside the actor's write scope, or does not exist.
     * @throws InvalidIcsException when the unit is not a section, the trooper is not in it, or the kind is no ICS.
     */
    public function handle(User $actor, SetIcsKind $command): ?IcsKindOverride
    {
        $section = $this->units->find($command->sectionId);

        if ($section === null || ! $this->scope->writeScope($actor)->contains($section->id)) {
            throw new IcsForbiddenException($command->sectionId);
        }

        if ($section->type !== UnitType::Section) {
            throw InvalidIcsException::notASection();
        }

        if ($this->troopers->idsPlacedIn($section->id, [$command->trooperId])->isEmpty()) {
            throw InvalidIcsException::notInSection();
        }

        $current = $this->ics->findKind($command->trooperId, $section->id);

        if ($command->type === null) {
            return $current === null ? null : $this->audit->record(
                actorId: $actor->id,
                action: self::CLEARED,
                reason: null,
                reasonRequired: false,
                mutation: fn () => $this->ics->clearKind($command->trooperId, $section->id),
            );
        }

        if (! $command->type->isIcs()) {
            throw InvalidIcsException::notAKind();
        }

        $from = $command->type === ArtifactType::IcsTransfer ? (trim((string) $command->fromUnit) ?: null) : null;

        if ($current !== null && $current->type === $command->type && $current->from_unit === $from) {
            return $current;
        }

        [$by] = $this->acting->attribute($actor->id);

        return $this->audit->record(
            actorId: $actor->id,
            action: self::SET,
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->ics->setKind($command->trooperId, $section->id, $command->type, $from, $by),
        );
    }
}
