<?php

namespace App\Repositories;

use App\Models\Unit;
use App\Models\UnitPatch;

/**
 * Sole DB access for `unit_patches` (AD-2, AD-22): the patch image a unit's command saved or the wiki import read
 * (#757). One row per unit. The image bytes are {@see UnitPatchFiles}'.
 */
interface UnitPatchRepository
{
    public function find(int $unitId): ?UnitPatch;

    /**
     * The patch to show for a unit: its own, or the nearest one above it. `$chain` is the unit and its ancestors,
     * the unit first and the root last (`UnitRepository::chainOf()`); null when none of them has a patch.
     *
     * @param  iterable<Unit>  $chain
     */
    public function nearest(iterable $chain): ?UnitPatch;

    /**
     * Save the unit's patch, replacing any earlier row. The caller deletes the earlier file once this has committed.
     */
    public function save(int $unitId, string $path, int $width, int $height, string $sha256, string $source, ?string $sourceUrl, ?int $updatedBy): UnitPatch;

    /** Delete the unit's patch row and return it as it was, or null when it had none. */
    public function remove(int $unitId): ?UnitPatch;
}
