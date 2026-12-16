<?php

namespace App\Commands\Attendance;

use DateTimeImmutable;

/**
 * Count a trooper's automatically excused week like any other week, or excuse it again (13DEC26): the roll call's
 * "Count this week" and its undo, "Excuse again". `$count` true counts it, false takes the count off. `$sectionId` is
 * the roll call it is done from, whose write scope decides; `$week` is any moment in the week, mapped through `WeekOf`
 * (AD-11). Handled by {@see CountExcusedWeekHandler}.
 */
final readonly class CountExcusedWeek
{
    public function __construct(
        public int $sectionId,
        public int $trooperId,
        public DateTimeImmutable $week,
        public bool $count = true,
    ) {}
}
