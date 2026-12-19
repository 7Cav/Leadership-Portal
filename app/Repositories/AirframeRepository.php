<?php

namespace App\Repositories;

use App\Models\AirframeKind;
use App\Models\AirframeList;
use App\Models\TrooperAirframe;
use App\Models\UnitArms;

/**
 * Sole DB access for `airframe_lists`, `trooper_airframes` and `unit_arms` (AD-2): the approved airframes or vehicles a
 * unit's leadership keeps, the one each trooper's section leaders picked for them, and what a unit flies or drives.
 * Written only by the audited airframe Commands (`SetAirframeList`, `SetTrooperAirframe`, `SetUnitArms`); read by the
 * roll call, Unit settings and the ICS page.
 */
interface AirframeRepository
{
    /**
     * The lists set on any of the units, keyed by unit id. Units without one are left out.
     *
     * @param  list<int>  $unitIds
     * @return array<int, AirframeList>
     */
    public function listsFor(array $unitIds): array;

    /**
     * Write the unit's list, creating it if needed. Returns the row as it now stands.
     *
     * @param  list<string>  $items
     */
    public function saveList(int $unitId, AirframeKind $kind, array $items): AirframeList;

    /**
     * Remove the unit's own list, so it uses the one above it again. Returns the removed row (its attributes still
     * set), or null when it had none.
     */
    public function removeList(int $unitId): ?AirframeList;

    /**
     * The airframe or vehicle picked for each trooper that has one, keyed by trooper id. Troopers with none, or one
     * cleared, are left out.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, string>
     */
    public function namesFor(array $trooperIds): array;

    /**
     * Set or clear (`$name` null) the trooper's airframe or vehicle. Returns the row as it now stands.
     */
    public function setFor(int $trooperId, ?string $name): TrooperAirframe;

    /**
     * What each of the units flies or drives, keyed by unit id. Units with no row are left out.
     *
     * @param  list<int>  $unitIds
     * @return array<int, UnitArms>
     */
    public function armsFor(array $unitIds): array;

    /**
     * Write what the unit flies or drives, creating its row if needed. Returns the row as it now stands.
     */
    public function saveArms(int $unitId, bool $aviation, bool $armor, bool $combinedArms): UnitArms;
}
