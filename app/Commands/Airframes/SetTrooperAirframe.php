<?php

namespace App\Commands\Airframes;

use App\Authorization\ScopeResolver;
use App\Models\TrooperAirframe;
use App\Models\User;
use App\Repositories\AirframeRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\SectionAirframes;
use App\Support\Audit\AuditEnvelope;

/**
 * Pick a trooper's airframe or vehicle (17DEC26) from the approved list their section uses, or clear it (`$name`
 * null). The section's leaders and anyone above them may ({@see ScopeResolver::commandsUnit()}), and Admins; the trooper
 * must be placed in the section now. Audited as `airframe.set` (AD-16); a pick that changes nothing is not logged.
 */
class SetTrooperAirframe
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly AirframeRepository $airframes,
        private readonly SectionAirframes $sectionAirframes,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @throws AirframeForbiddenException when the actor does not command the section (or it does not exist).
     * @throws InvalidAirframeException when the trooper is not placed there, or the name is not on its list.
     */
    public function handle(User $actor, int $sectionId, int $trooperId, ?string $name): ?TrooperAirframe
    {
        $section = $this->units->find($sectionId);

        if ($section === null || ! $this->scope->commandsUnit($actor, $section)) {
            throw AirframeForbiddenException::forTrooper();
        }

        if (! $this->troopers->placedIn($section->id)->contains('id', $trooperId)) {
            throw InvalidAirframeException::notPlaced();
        }

        $name = $name === null ? null : trim($name);
        $name = $name === '' ? null : $name;

        if ($name !== null) {
            $effective = $this->sectionAirframes->effective($section) ?? throw InvalidAirframeException::noList();

            if (! in_array($name, $effective['list']->items ?? [], true)) {
                throw InvalidAirframeException::notOnList($name);
            }
        }

        if (($this->airframes->namesFor([$trooperId])[$trooperId] ?? null) === $name) {
            return null;
        }

        return $this->audit->record($actor->id, 'airframe.set', null, false, fn () => $this->airframes->setFor($trooperId, $name));
    }
}
