<?php

namespace App\Rollcall;

use App\Models\Unit;
use App\Repositories\UnitPatchRepository;
use App\Repositories\UnitRepository;

/**
 * The address `{{patch}}` prints for a section (#757): the public `/patches/{section}.png`, which serves its own patch
 * or the nearest one above it, or null when no unit up the chain has one, so the post shows nothing. One place, so the
 * roll call page and the template editor's preview of a real section send the same address.
 */
final class SectionPatch
{
    public function __construct(
        private readonly UnitRepository $units,
        private readonly UnitPatchRepository $patches,
    ) {}

    public function url(Unit $section): ?string
    {
        return $this->patches->nearest($this->units->chainOf($section)) === null
            ? null
            : route('unit.patch', ['unit' => $section->id]);
    }
}
