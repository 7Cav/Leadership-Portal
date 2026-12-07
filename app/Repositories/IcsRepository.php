<?php

namespace App\Repositories;

use App\Models\ArtifactType;
use App\Models\IcsKindOverride;
use App\Models\IcsRecord;
use App\Models\IcsStart;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `ics_records`, `ics_starts` and `ics_kind_overrides` (AD-2, AD-22): which troopers were sent their section's ICS (B/2-7
 * feedback), who last started on one, and the kind a leader picked for a trooper (07DEC26). The message itself is a template ({@see TemplateVersionRepository}). Written by the audited ICS Commands only.
 */
interface IcsRepository
{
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

    /**
     * Who last started on the ICS of `$unitId` for each of `$trooperIds` since `$since`, keyed by trooper id, each with
     * the user who started it.
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, IcsStart>
     */
    public function startsIn(int $unitId, array $trooperIds, CarbonInterface $since): Collection;

    /** Note that `$by` started on the trooper's ICS at `$at`; starting again moves the note to the newest leader. */
    public function start(int $trooperId, int $unitId, CarbonInterface $at, ?int $by): IcsStart;

    /**
     * The kinds leaders picked for `$trooperIds` in `$unitId`, keyed by trooper id.
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, IcsKindOverride>
     */
    public function kindsIn(int $unitId, array $trooperIds): Collection;

    public function findKind(int $trooperId, int $unitId): ?IcsKindOverride;

    /** Set the trooper's ICS kind in the unit, replacing any earlier pick. */
    public function setKind(int $trooperId, int $unitId, ArtifactType $type, ?string $fromUnit, ?int $by): IcsKindOverride;

    /** Go back to the kind the portal read. Returns the removed row, or null when there was none. */
    public function clearKind(int $trooperId, int $unitId): ?IcsKindOverride;
}
