<?php

namespace App\Repositories\AirframeRepository;

use App\Models\AirframeKind;
use App\Models\AirframeList;
use App\Models\TrooperAirframe;
use App\Models\UnitArms;
use App\Repositories\AirframeRepository;
use Illuminate\Support\Facades\DB;

/**
 * Each write reads its row with a lock inside a transaction and then saves it, so two leaders changing the same row
 * queue one after the other. Two first writes for the same unit or trooper at the same moment can both find no row; the
 * UNIQUE key then refuses the second, which the leader sees as an error and saves again.
 */
class Eloquent implements AirframeRepository
{
    public function listsFor(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        return AirframeList::query()->whereIn('unit_id', $unitIds)->get()->keyBy('unit_id')->all();
    }

    public function saveList(int $unitId, AirframeKind $kind, array $items): AirframeList
    {
        return DB::transaction(function () use ($unitId, $kind, $items) {
            $row = AirframeList::query()->where('unit_id', $unitId)->lockForUpdate()->first() ?? new AirframeList(['unit_id' => $unitId]);
            $row->fill(['kind' => $kind, 'items' => array_values($items)])->save();

            return $row;
        }, 2);
    }

    public function removeList(int $unitId): ?AirframeList
    {
        return DB::transaction(function () use ($unitId) {
            $row = AirframeList::query()->where('unit_id', $unitId)->lockForUpdate()->first();
            $row?->delete();

            return $row;
        });
    }

    public function namesFor(array $trooperIds): array
    {
        if ($trooperIds === []) {
            return [];
        }

        return TrooperAirframe::query()
            ->whereIn('trooper_id', $trooperIds)
            ->whereNotNull('name')
            ->pluck('name', 'trooper_id')
            ->map(fn ($name) => (string) $name)
            ->all();
    }

    public function setFor(int $trooperId, ?string $name): TrooperAirframe
    {
        return DB::transaction(function () use ($trooperId, $name) {
            $row = TrooperAirframe::query()->where('trooper_id', $trooperId)->lockForUpdate()->first() ?? new TrooperAirframe(['trooper_id' => $trooperId]);
            $row->name = $name;
            $row->save();

            return $row;
        }, 2);
    }

    public function armsFor(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        return UnitArms::query()->whereIn('unit_id', $unitIds)->get()->keyBy('unit_id')->all();
    }

    public function saveArms(int $unitId, bool $aviation, bool $armor, bool $combinedArms): UnitArms
    {
        return DB::transaction(function () use ($unitId, $aviation, $armor, $combinedArms) {
            $row = UnitArms::query()->where('unit_id', $unitId)->lockForUpdate()->first() ?? new UnitArms(['unit_id' => $unitId]);
            $row->fill(['aviation' => $aviation, 'armor' => $armor, 'combined_arms' => $combinedArms])->save();

            return $row;
        }, 2);
    }
}
