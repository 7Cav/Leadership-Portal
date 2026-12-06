<?php

namespace App\Repositories\UnitPatchRepository;

use App\Models\UnitPatch;
use App\Repositories\UnitPatchRepository;

class Eloquent implements UnitPatchRepository
{
    public function find(int $unitId): ?UnitPatch
    {
        return UnitPatch::query()->with(['unit', 'updatedBy'])->where('unit_id', $unitId)->first();
    }

    public function nearest(iterable $chain): ?UnitPatch
    {
        $ids = [];
        foreach ($chain as $unit) {
            $ids[] = $unit->id;
        }
        if ($ids === []) {
            return null;
        }

        $patches = UnitPatch::query()->with(['unit', 'updatedBy'])->whereIn('unit_id', $ids)->get()->keyBy('unit_id');

        foreach ($ids as $id) {
            if ($patches->has($id)) {
                return $patches->get($id);
            }
        }

        return null;
    }

    public function save(int $unitId, string $path, int $width, int $height, string $sha256, string $source, ?string $sourceUrl, ?int $updatedBy): UnitPatch
    {
        $patch = UnitPatch::query()->firstOrNew(['unit_id' => $unitId]);
        $patch->fill([
            'path' => $path,
            'width' => $width,
            'height' => $height,
            'sha256' => $sha256,
            'source' => $source,
            'source_url' => $sourceUrl,
            'updated_by' => $updatedBy,
        ])->save();

        return $patch->load(['unit', 'updatedBy']);
    }

    public function remove(int $unitId): ?UnitPatch
    {
        $patch = UnitPatch::query()->with('unit')->where('unit_id', $unitId)->first();
        $patch?->delete();

        return $patch;
    }
}
