<?php

namespace App\Repositories\ExcusedWeekOverrideRepository;

use App\Models\ExcusedWeekOverride;
use App\Repositories\ExcusedWeekOverrideRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class Eloquent implements ExcusedWeekOverrideRepository
{
    public function countedBetween(array $trooperIds, CarbonInterface $from, CarbonInterface $until): array
    {
        if ($trooperIds === []) {
            return [];
        }

        $counted = [];

        $rows = ExcusedWeekOverride::query()
            ->leftJoin('users', 'users.id', '=', 'excused_week_overrides.created_by')
            ->whereIn('excused_week_overrides.trooper_id', $trooperIds)
            ->where('excused_week_overrides.week_start', '>=', $from)
            ->where('excused_week_overrides.week_start', '<', $until)
            ->toBase()
            ->get(['excused_week_overrides.trooper_id', 'excused_week_overrides.week_start', 'users.username']);

        foreach ($rows as $row) {
            $counted[(int) $row->trooper_id][CarbonImmutable::parse($row->week_start, 'UTC')->toDateString()] = $row->username;
        }

        return $counted;
    }

    public function find(int $trooperId, CarbonInterface $weekStart): ?ExcusedWeekOverride
    {
        return ExcusedWeekOverride::query()
            ->with(['trooper', 'section'])
            ->where('trooper_id', $trooperId)
            ->where('week_start', WeekOf::requireStart($weekStart))
            ->first();
    }

    public function count(int $trooperId, CarbonInterface $weekStart, int $sectionId, ?int $by): ExcusedWeekOverride
    {
        $weekStart = WeekOf::requireStart($weekStart);

        // An insert that leaves an existing row alone, on the UNIQUE `(trooper_id, week_start)` key: two leaders counting
        // the same week at once both land on the one row, and the first one's name stays on it.
        ExcusedWeekOverride::query()->insertOrIgnore([
            'trooper_id' => $trooperId,
            'week_start' => $weekStart,
            'section_id' => $sectionId,
            'created_by' => $by,
            'created_at' => CarbonImmutable::now(),
        ]);

        return ExcusedWeekOverride::query()
            ->with(['trooper', 'section'])
            ->where('trooper_id', $trooperId)
            ->where('week_start', $weekStart)
            ->sole();
    }

    public function uncount(int $trooperId, CarbonInterface $weekStart): ?ExcusedWeekOverride
    {
        $override = $this->find($trooperId, $weekStart);
        $override?->delete();

        return $override;
    }
}
