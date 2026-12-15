<?php

namespace App\Repositories\PlatoonFtxRepository;

use App\Models\EventCapture;
use App\Models\PlatoonFtx;
use App\Models\SectionPractice;
use App\Repositories\PlatoonFtxRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Eloquent implements PlatoonFtxRepository
{
    public function find(int $id): ?PlatoonFtx
    {
        return PlatoonFtx::query()->with(['platoon', 'replacedPractices'])->find($id);
    }

    public function forPlatoon(int $platoonId, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return PlatoonFtx::query()
            ->with(['replacedPractices', 'createdBy'])
            ->where('platoon_id', $platoonId)
            ->where('starts_at', '>=', $from->utc())
            ->where('starts_at', '<', $to->utc())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    public function startingBetween(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return PlatoonFtx::query()
            ->with(['platoon', 'replacedPractices'])
            ->where('starts_at', '>=', $from->utc())
            ->where('starts_at', '<', $to->utc())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    public function endingBetween(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return PlatoonFtx::query()
            ->with(['platoon', 'replacedPractices'])
            ->where('ends_at', '>=', $from->utc())
            ->where('ends_at', '<=', $to->utc())
            ->orderBy('ends_at')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    public function save(?PlatoonFtx $ftx, array $values, array $replace, array $release): PlatoonFtx
    {
        return DB::transaction(function () use ($ftx, $values, $replace, $release) {
            $ftx ??= new PlatoonFtx;
            $ftx->fill($values)->save();

            if ($release !== []) {
                SectionPractice::query()->whereKey($release)->where('replaced_by_ftx_id', $ftx->id)
                    ->update(self::backOnSlot());
            }

            if ($replace !== []) {
                SectionPractice::query()->whereKey($replace)->update([
                    'replaced_by_ftx_id' => $ftx->id,
                    'slot_moved_to' => $ftx->starts_at->utc(),
                    'slot_moved_until' => $ftx->ends_at->utc(),
                    'slot_cancelled' => false,
                ]);
            }

            return $ftx->load(['platoon', 'replacedPractices']);
        });
    }

    public function delete(PlatoonFtx $ftx): void
    {
        DB::transaction(function () use ($ftx) {
            SectionPractice::query()->where('replaced_by_ftx_id', $ftx->id)->update(self::backOnSlot());
            $ftx->delete();
        });
    }

    public function wasRead(PlatoonFtx $ftx): bool
    {
        return EventCapture::query()->where('platoon_ftx_id', $ftx->id)->exists();
    }

    /** A week an FTX no longer stands in for goes back to its slot's hour. */
    private static function backOnSlot(): array
    {
        return ['replaced_by_ftx_id' => null, 'slot_moved_to' => null, 'slot_moved_until' => null];
    }
}
