<?php

namespace App\Repositories\IcsRepository;

use App\Models\ArtifactType;
use App\Models\IcsKindOverride;
use App\Models\IcsRecord;
use App\Models\IcsStart;
use App\Repositories\IcsRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class Eloquent implements IcsRepository
{
    public function recordsIn(int $unitId, array $trooperIds): Collection
    {
        return $trooperIds === [] ? collect() : IcsRecord::query()
            ->with('sentBy')
            ->where('unit_id', $unitId)
            ->whereIn('trooper_id', $trooperIds)
            ->get()
            ->keyBy('trooper_id');
    }

    public function findRecord(int $trooperId, int $unitId): ?IcsRecord
    {
        return IcsRecord::query()->with(['trooper', 'unit', 'sentBy'])->where('trooper_id', $trooperId)->where('unit_id', $unitId)->first();
    }

    public function markSent(int $trooperId, int $unitId, CarbonInterface $at, ?int $by): IcsRecord
    {
        $record = IcsRecord::query()->firstOrCreate(
            ['trooper_id' => $trooperId, 'unit_id' => $unitId],
            ['sent_at' => $at, 'sent_by' => $by],
        );

        return $record->load(['trooper', 'unit']);
    }

    public function unmark(int $trooperId, int $unitId): ?IcsRecord
    {
        $record = $this->findRecord($trooperId, $unitId);
        $record?->delete();

        return $record;
    }

    public function startsIn(int $unitId, array $trooperIds, CarbonInterface $since): Collection
    {
        return $trooperIds === [] ? collect() : IcsStart::query()
            ->with('startedBy')
            ->where('unit_id', $unitId)
            ->whereIn('trooper_id', $trooperIds)
            ->where('started_at', '>=', $since)
            ->get()
            ->keyBy('trooper_id');
    }

    public function start(int $trooperId, int $unitId, CarbonInterface $at, ?int $by): IcsStart
    {
        return IcsStart::query()->updateOrCreate(
            ['trooper_id' => $trooperId, 'unit_id' => $unitId],
            ['started_at' => $at, 'started_by' => $by],
        );
    }

    public function kindsIn(int $unitId, array $trooperIds): Collection
    {
        return $trooperIds === [] ? collect() : IcsKindOverride::query()
            ->where('unit_id', $unitId)
            ->whereIn('trooper_id', $trooperIds)
            ->get()
            ->keyBy('trooper_id');
    }

    public function findKind(int $trooperId, int $unitId): ?IcsKindOverride
    {
        return IcsKindOverride::query()->with(['trooper', 'unit'])->where('trooper_id', $trooperId)->where('unit_id', $unitId)->first();
    }

    public function setKind(int $trooperId, int $unitId, ArtifactType $type, ?string $fromUnit, ?int $by): IcsKindOverride
    {
        $kind = IcsKindOverride::query()->updateOrCreate(
            ['trooper_id' => $trooperId, 'unit_id' => $unitId],
            ['type' => $type, 'from_unit' => $fromUnit, 'set_by' => $by],
        );

        return $kind->load(['trooper', 'unit']);
    }

    public function clearKind(int $trooperId, int $unitId): ?IcsKindOverride
    {
        $kind = $this->findKind($trooperId, $unitId);
        $kind?->delete();

        return $kind;
    }
}
