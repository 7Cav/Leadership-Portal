<?php

namespace App\Rollcall;

use App\Models\AirframeList;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\AirframeRepository;
use App\Repositories\UnitRepository;

/**
 * Airframes and vehicles (17DEC26). A platoon's leadership, or any unit's above it, keeps a list of approved airframes
 * or vehicles; every unit under it without a list of its own uses the nearest one above it. Where a section has a list,
 * its leaders pick one for each trooper, and the roll call prints it as `{{airframe}}` (or `{{vehicle}}`, the same
 * value). A unit without a list anywhere above it has no airframes: nothing to pick and nothing printed.
 *
 * Read-only. Who may change a list or a pick is the caller's to say (`canEdit`), from the ScopeResolver.
 */
final class SectionAirframes
{
    public function __construct(
        private readonly UnitRepository $units,
        private readonly AirframeRepository $airframes,
    ) {}

    /**
     * Whether a unit of this type may keep a list of its own: a platoon or anything above it, never a section.
     */
    public static function mayOwnList(Unit $unit): bool
    {
        return $unit->type !== UnitType::Section;
    }

    /**
     * The list `$unit` uses and the unit that keeps it: its own, else the nearest unit above it that has one. Null when
     * no unit up the chain has a list.
     *
     * @return array{list: AirframeList, owner: Unit}|null
     */
    public function effective(Unit $unit): ?array
    {
        $chain = $this->units->chainOf($unit);
        $lists = $this->airframes->listsFor($chain->pluck('id')->map(fn ($id) => (int) $id)->all());

        foreach ($chain as $link) {
            if (isset($lists[$link->id])) {
                return ['list' => $lists[$link->id], 'owner' => $link];
            }
        }

        return null;
    }

    /**
     * The picked airframe or vehicle of each trooper that has one, keyed by trooper id.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, string>
     */
    public function namesFor(array $trooperIds): array
    {
        return $this->airframes->namesFor($trooperIds);
    }

    /**
     * The roll call's `airframes` prop: the section's list, the word it uses, the unit that keeps it, and whether the
     * viewer may pick for its troopers. Null when the section has no list, which hides the picker and leaves the codes
     * empty.
     *
     * @return array{kind: string, label: string, options: list<string>, owner: array{id: int, designation: string}, canEdit: bool}|null
     */
    public function rollcallProps(Unit $section, bool $canEdit): ?array
    {
        $effective = $this->effective($section);

        if ($effective === null) {
            return null;
        }

        return [
            'kind' => $effective['list']->kind->value,
            'label' => $effective['list']->kind->label(),
            'options' => array_values($effective['list']->items ?? []),
            'owner' => ['id' => $effective['owner']->id, 'designation' => $effective['owner']->callsign ?? $effective['owner']->name],
            'canEdit' => $canEdit,
        ];
    }

    /**
     * The roster Admin tab's `airframes` prop for a platoon or a unit above it: its own list, the one it would use
     * without it, and whether the viewer may change it. Null for a section, or for a viewer who may not change it.
     *
     * @return array{own: array{kind: string, items: list<string>}|null, inherited: array{kind: string, items: list<string>, from: string}|null, canEdit: bool}|null
     */
    public function rosterProps(Unit $unit, bool $canEdit): ?array
    {
        if (! self::mayOwnList($unit) || ! $canEdit) {
            return null;
        }

        $chain = $this->units->chainOf($unit);
        $lists = $this->airframes->listsFor($chain->pluck('id')->map(fn ($id) => (int) $id)->all());
        $own = $lists[$unit->id] ?? null;
        $inherited = null;

        foreach ($chain->skip(1) as $link) {
            if (isset($lists[$link->id])) {
                $inherited = [
                    'kind' => $lists[$link->id]->kind->value,
                    'items' => array_values($lists[$link->id]->items ?? []),
                    'from' => $link->callsign ?? $link->name,
                ];
                break;
            }
        }

        return [
            'own' => $own === null ? null : ['kind' => $own->kind->value, 'items' => array_values($own->items ?? [])],
            'inherited' => $inherited,
            'canEdit' => $canEdit,
        ];
    }
}
