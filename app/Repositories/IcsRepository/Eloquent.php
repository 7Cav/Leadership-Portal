<?php

namespace App\Repositories\IcsRepository;

use App\Models\IcsRecord;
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
        return IcsRecord::query()->with(['trooper', 'unit'])->where('trooper_id', $trooperId)->where('unit_id', $unitId)->first();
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
}
