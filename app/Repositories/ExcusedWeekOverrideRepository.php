<?php

namespace App\Repositories;

use App\Models\ExcusedWeekOverride;
use Carbon\CarbonInterface;

/**
 * Sole DB access for `excused_week_overrides` (AD-2): the weeks a leader chose to count although the portal would
 * excuse them automatically (13DEC26, "Count this week"). Read by `Kpi\AutoExcused`, the one definition of an automatic
 * Excused, so every reader of it follows; written only by the audited `CountExcusedWeek` Command.
 */
interface ExcusedWeekOverrideRepository
{
    /**
     * The counted weeks of these troopers from `$from` up to (not including) `$until`, in one query: trooper id =>
     * `week_start` date (`Y-m-d`) => the username of who counted it (null once that account is gone). A trooper with
     * none is absent.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, array<string, ?string>>
     */
    public function countedBetween(array $trooperIds, CarbonInterface $from, CarbonInterface $until): array;

    public function find(int $trooperId, CarbonInterface $weekStart): ?ExcusedWeekOverride;

    /**
     * Count the trooper's week, set from `$sectionId`'s roll call by `$by`. Counting a week already counted keeps the
     * first row. Returns the row, with its trooper and section loaded.
     *
     * @throws \InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function count(int $trooperId, CarbonInterface $weekStart, int $sectionId, ?int $by): ExcusedWeekOverride;

    /** Excuse the week again: take the row off. Returns the removed row, or null when there was none. */
    public function uncount(int $trooperId, CarbonInterface $weekStart): ?ExcusedWeekOverride;
}
