<?php

namespace App\Repositories;

use App\Models\IcsRecord;
use App\Models\IcsTemplate;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `ics_templates` and `ics_records` (AD-2, AD-22): the ICS message each unit's leaders wrote, and
 * which troopers were sent their section's ICS (B/2-7 feedback). Written by the audited ICS Commands only.
 */
interface IcsRepository
{
    /**
     * The templates saved on any of `$unitIds`, keyed by unit id, each with the user who saved it loaded.
     *
     * @param  iterable<int>  $unitIds
     * @return Collection<int, IcsTemplate>
     */
    public function templatesOn(iterable $unitIds): Collection;

    public function findTemplate(int $unitId): ?IcsTemplate;

    /** Save the unit's ICS, replacing its earlier one. */
    public function saveTemplate(int $unitId, string $body, ?int $by): IcsTemplate;

    /** Remove the unit's own ICS, so it uses the one above it again. Returns the removed row, or null when it had none. */
    public function removeTemplate(int $unitId): ?IcsTemplate;

    /**
     * Who among `$trooperIds` was sent the ICS of `$unitId`, keyed by trooper id, each with the user who marked it.
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, IcsRecord>
     */
    public function recordsIn(int $unitId, array $trooperIds): Collection;

    public function findRecord(int $trooperId, int $unitId): ?IcsRecord;

    /** Mark the trooper as sent the unit's ICS at `$at`. Marking again keeps the first mark. */
    public function markSent(int $trooperId, int $unitId, CarbonInterface $at, ?int $by): IcsRecord;

    /** Take the mark off. Returns the removed row, or null when there was none. */
    public function unmark(int $trooperId, int $unitId): ?IcsRecord;
}
