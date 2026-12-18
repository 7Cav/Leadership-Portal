<?php

namespace App\Rollcall;

use App\Models\AirframeList;
use App\Models\AwardGame;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\AirframeRepository;
use App\Repositories\GameRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;

/**
 * Airframes and vehicles (17DEC26). A platoon's or a company's leadership keeps a list of approved airframes or
 * vehicles; every unit under it without a list of its own uses the nearest one above it. Where a section has a list,
 * its leaders pick one for each trooper, and the roll call prints it as `{{airframe}}` (or `{{vehicle}}`, the same
 * value). A unit without a list anywhere above it has no airframes: nothing to pick and nothing printed.
 *
 * Read-only. Who may change a list or a pick is the caller's to say (`canEdit`), from the ScopeResolver.
 */
final class SectionAirframes
{
    /**
     * The MOS codes of troopers who fly or crew a vehicle: the aviation codes (aviation officer, rotary and fixed wing
     * aviators, jet pilots, enlisted rotary crew) and the armor ones (armor officer, Bradley crew, tank crew). Cavalry
     * scout (19D) is left out: scouts serve in units that neither fly nor keep vehicles.
     */
    public const FLYING_OR_DRIVING_MOS = ['15A', '153A', '155A', '155F', '15T', '19A', '19C', '19K'];

    public function __construct(
        private readonly UnitRepository $units,
        private readonly AirframeRepository $airframes,
        private readonly TrooperRepository $troopers,
        private readonly GameRepository $games,
    ) {}

    /**
     * Whether a unit of this type may keep a list of its own: a company or a platoon (18DEC26). Never a section, which
     * uses its platoon's, and never a battalion or the regiment, whose leadership would set it for every unit under it.
     */
    public static function mayOwnList(Unit $unit): bool
    {
        return in_array($unit->type, [UnitType::Company, UnitType::Platoon], true);
    }

    /**
     * Whether the unit flies or drives (18DEC26), so Unit settings offers it the list: it plays DCS, or a serving trooper
     * placed in it or under it holds an aviation or armor MOS ({@see self::FLYING_OR_DRIVING_MOS}).
     */
    public function fliesOrDrives(Unit $unit): bool
    {
        $played = $this->units->gameOf($unit->id);
        $game = $played === null ? null : $this->games->find($played->gameId);

        if ($game !== null && in_array('dcs', AwardGame::named($game->name.' '.$game->abbreviation), true)) {
            return true;
        }

        return $this->troopers->activePlacedWithin($unit)
            ->contains(fn (Trooper $t) => in_array(strtoupper(trim((string) $t->mos)), self::FLYING_OR_DRIVING_MOS, true));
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
     * Unit settings' `airframes` prop for a company or a platoon that flies or drives, or that keeps a list already (so
     * it can still be changed or removed): its own list, the one it would use without it, and whether the viewer may
     * change it. Null for any other unit, and for a viewer who may not change it. `$afterSave` answers a save on the unit
     * whatever it is, so the panel that just removed a list keeps showing it as it now stands.
     *
     * @return array{own: array{kind: string, items: list<string>}|null, inherited: array{kind: string, items: list<string>, from: string}|null, canEdit: bool}|null
     */
    public function rosterProps(Unit $unit, bool $canEdit, bool $afterSave = false): ?array
    {
        if (! $canEdit) {
            return null;
        }

        $chain = $this->units->chainOf($unit);
        $lists = $this->airframes->listsFor($chain->pluck('id')->map(fn ($id) => (int) $id)->all());
        $own = $lists[$unit->id] ?? null;

        if (! $afterSave && $own === null && (! self::mayOwnList($unit) || ! $this->fliesOrDrives($unit))) {
            return null;
        }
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
