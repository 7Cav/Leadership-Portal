<?php

namespace App\Models;

/**
 * Where a roadmap topic stands. Anyone's suggestion starts as an `Idea`; an Admin who schedules it in a month makes it
 * `Planned`, and moves it on to `InProgress` and `Done` as the work goes.
 */
enum RoadmapStatus: string
{
    case Idea = 'idea';
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Idea => 'Idea',
            self::Planned => 'Planned',
            self::InProgress => 'In progress',
            self::Done => 'Done',
        };
    }
}
