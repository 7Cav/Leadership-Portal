<?php

namespace App\Models;

/**
 * Where a roadmap topic stands, in order. Anyone's suggestion starts as an `Idea`; an Admin who plans it in a month
 * makes it `Planned`, then moves it through pre-development and development to `Finished` (built, not released yet) and
 * `Live` (released on the portal).
 */
enum RoadmapStatus: string
{
    case Idea = 'idea';
    case Planned = 'planned';
    case PreDevelopment = 'pre_development';
    case InDevelopment = 'in_development';
    case Finished = 'finished';
    case Live = 'live';

    public function label(): string
    {
        return match ($this) {
            self::Idea => 'Idea',
            self::Planned => 'Planned',
            self::PreDevelopment => 'In pre-development',
            self::InDevelopment => 'In development',
            self::Finished => 'Development finished',
            self::Live => 'Live',
        };
    }
}
