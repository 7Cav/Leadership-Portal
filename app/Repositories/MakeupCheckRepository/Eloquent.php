<?php

namespace App\Repositories\MakeupCheckRepository;

use App\Models\MakeupCheck;
use App\Repositories\MakeupCheckRepository;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class Eloquent implements MakeupCheckRepository
{
    public function record(array $values): MakeupCheck
    {
        return MakeupCheck::query()->create($values + ['created_at' => CarbonImmutable::now()]);
    }

    public function between(CarbonInterface $from, CarbonInterface $until): Collection
    {
        return MakeupCheck::query()
            ->with(['trooper', 'markedByTrooper'])
            ->where('week_start', '>=', $from)
            ->where('week_start', '<', $until)
            ->orderByDesc('week_start')
            ->orderByDesc('id')
            ->get()
            ->toBase();
    }
}
