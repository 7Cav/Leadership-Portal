<?php

namespace App\Repositories;

use App\Integration\Cav\Data\CavAward;
use App\Models\TrooperQualification;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `trooper_qualifications` (AD-2): the skill badges on each trooper's milpac, cached by the daily
 * qualification sync (`Sync\SyncQualificationsHandler`, its one writer, AD-4). The roll call reads them for
 * `{{qualification}}`.
 */
interface TrooperQualificationRepository
{
    /**
     * Replace the badges of each trooper given with the awards read for them now, as one transaction: an award read is
     * added, one stored that was not read is deleted, and one read again keeps its row, taking the citation, date and
     * image read now. A trooper not given keeps the rows they have.
     *
     * @param  array<int, list<CavAward>>  $awardsByTrooperId  every trooper read, by trooper id, with an empty list for none
     * @return array{inserted: int, updated: int, deleted: int}
     */
    public function sync(array $awardsByTrooperId): array;

    /**
     * The badges of these troopers, grouped by trooper id. A trooper with none is absent.
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, Collection<int, TrooperQualification>>
     */
    public function forTroopers(array $trooperIds): Collection;
}
