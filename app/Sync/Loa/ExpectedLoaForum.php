<?php

namespace App\Sync\Loa;

use App\Models\LoaForum;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitKind;
use App\Models\UnitType;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use Illuminate\Support\Collection;

/**
 * The LOA forum each trooper should post leave in, by where they sit on the portal now: the forum of the line
 * battalion above their primary unit (1-7, 2-7, 3-7 or the ACD), and the Regimental forum for anyone placed off those
 * battalions (Regimental HQ, a staff department, DEVCOM, the Reservists, New Recruits). A trooper on ELOA is judged by
 * the line unit they left. A trooper with no placement, or whose unit is no longer in the tree, has no expected forum,
 * so nothing is flagged for them. Read-only.
 *
 * Only the primary billet is known: a trooper who also holds a regimental staff billet and posts in the Regimental forum
 * is flagged all the same, for a leader to wave through.
 */
final class ExpectedLoaForum
{
    public function __construct(
        private readonly TrooperRepository $troopers,
        private readonly UnitRepository $units,
    ) {}

    /**
     * @param  list<int>  $trooperIds
     * @return array<int, LoaForum> by trooper id; a trooper with no expected forum is absent
     */
    public function forTroopers(array $trooperIds): array
    {
        $troopers = $this->troopers->byIds(array_values(array_unique($trooperIds)));

        if ($troopers->isEmpty()) {
            return [];
        }

        $tree = $this->units->tree()->keyBy('id');
        $expected = [];

        foreach ($troopers as $trooper) {
            $forum = $this->forUnit($tree, $this->judgedUnitId($tree, $trooper));

            if ($forum !== null) {
                $expected[$trooper->id] = $forum;
            }
        }

        return $expected;
    }

    /** The unit a trooper is judged by: their primary unit, or, while it is the ELOA group, the line unit they left. */
    private function judgedUnitId(Collection $tree, Trooper $trooper): ?int
    {
        $unit = $trooper->primary_section_id === null ? null : $tree->get($trooper->primary_section_id);

        if ($unit?->kind === UnitKind::Eloa && $trooper->last_line_unit_id !== null) {
            return $trooper->last_line_unit_id;
        }

        return $trooper->primary_section_id;
    }

    /**
     * @param  Collection<int, Unit>  $tree
     */
    private function forUnit(Collection $tree, ?int $unitId): ?LoaForum
    {
        $unit = $unitId === null ? null : $tree->get($unitId);

        if ($unit === null) {
            return null;
        }

        // Up to the battalion, if the unit sits under one. Bounded by the tree's depth; the guard only stops a broken
        // parent loop from running for ever.
        for ($hops = 0; $hops < 10; $hops++) {
            if ($unit->type === UnitType::Battalion) {
                return LoaForum::forBattalion($unit->callsign) ?? LoaForum::Regimental;
            }

            // The regiment itself, or a group off the line, reached the root without passing a battalion.
            if ($unit->parent_id === null) {
                return LoaForum::Regimental;
            }

            $unit = $tree->get($unit->parent_id);

            // A unit above it that is no longer in the tree: where it sits cannot be told.
            if ($unit === null) {
                return null;
            }
        }

        return null;
    }
}
