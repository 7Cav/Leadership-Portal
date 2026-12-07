<?php

namespace App\Commands\Ics;

use App\Authorization\ScopeResolver;
use App\Models\IcsStart;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\IcsRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\ActingFor;
use Carbon\CarbonImmutable;

/**
 * Notes that a leader started on a trooper's ICS (07DEC26: "so no doubles get sent"). The same rule as marking it
 * sent: the section's write scope, a section, and a trooper in it now. Nothing is noted once the trooper is marked sent.
 * Not audited: it is the page's own bookkeeping, like a sync run's status, and the mark stays the audited record.
 */
class StartIcsHandler
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly IcsRepository $ics,
        private readonly ActingFor $acting,
    ) {}

    /**
     * @throws IcsForbiddenException when the section is outside the actor's write scope, or does not exist.
     * @throws InvalidIcsException when the unit is not a section, or the trooper is not in it.
     */
    public function handle(User $actor, StartIcs $command): ?IcsStart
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

        if ($this->ics->findRecord($command->trooperId, $section->id) !== null) {
            return null;
        }

        [$by] = $this->acting->attribute($actor->id);

        return $this->ics->start($command->trooperId, $section->id, CarbonImmutable::now(), $by);
    }
}
