<?php

namespace App\Commands\Airframes;

use App\Authorization\ScopeResolver;
use App\Models\AirframeKind;
use App\Models\AirframeList;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\AirframeRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\SectionAirframes;
use App\Support\Audit\AuditEnvelope;

/**
 * Set a unit's approved airframes or vehicles (17DEC26), the names its section leaders then pick from for each trooper.
 * A company's or a platoon's leadership keeps the list: whoever commands the unit
 * ({@see ScopeResolver::commandsUnit()}), and Admins. A section, a battalion and the regiment have none of their own
 * (18DEC26); one they kept from before can still be removed. An empty list removes the unit's
 * own, so it uses the one above it again. Names are trimmed, blank ones dropped and a repeat (any letter case) kept
 * once, in the order given. Audited as `airframe_list.set` or `airframe_list.removed` (AD-16); a save that changes
 * nothing is not logged.
 *
 * A trooper's pick is kept when its name leaves the list: it still prints until a leader picks another or clears it.
 */
class SetAirframeList
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly AirframeRepository $airframes,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @param  list<string>  $items
     *
     * @throws AirframeForbiddenException when the actor does not command the unit (or it does not exist).
     * @throws InvalidAirframeException when the unit is not a company or a platoon, or the list is too long.
     */
    public function handle(User $actor, int $unitId, AirframeKind $kind, array $items): ?AirframeList
    {
        $unit = $this->units->find($unitId);

        if ($unit === null || ! $this->scope->commandsUnit($actor, $unit)) {
            throw AirframeForbiddenException::forList();
        }

        $names = self::clean($items);
        $current = $this->airframes->listsFor([$unit->id])[$unit->id] ?? null;

        if (! SectionAirframes::mayOwnList($unit) && ! ($names === [] && $current !== null)) {
            throw $unit->type === UnitType::Section ? InvalidAirframeException::sectionList() : InvalidAirframeException::aboveCompany();
        }

        if ($names === []) {
            if ($current === null) {
                return null;
            }

            return $this->audit->record($actor->id, 'airframe_list.removed', null, false, fn () => $this->airframes->removeList($unit->id));
        }

        if ($current !== null && $current->kind === $kind && array_values($current->items ?? []) === $names) {
            return $current;
        }

        return $this->audit->record($actor->id, 'airframe_list.set', null, false, fn () => $this->airframes->saveList($unit->id, $kind, $names));
    }

    /**
     * The names as stored: trimmed, inner runs of spaces made one, blanks dropped, each kept once whatever its letter
     * case (the first spelling wins).
     *
     * @param  list<string>  $items
     * @return list<string>
     *
     * @throws InvalidAirframeException when a name or the list is too long.
     */
    public static function clean(array $items): array
    {
        $names = [];
        $seen = [];

        foreach ($items as $item) {
            $name = trim((string) preg_replace('/\s+/u', ' ', (string) $item));

            if ($name === '') {
                continue;
            }

            if (mb_strlen($name) > AirframeList::MAX_NAME) {
                throw InvalidAirframeException::tooLong($name);
            }

            $key = mb_strtolower($name);

            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $names[] = $name;
            }
        }

        if (count($names) > AirframeList::MAX_ITEMS) {
            throw InvalidAirframeException::tooMany();
        }

        return $names;
    }
}
