<?php

namespace App\Integration\Cav\Data;

use App\Integration\Cav\CavApi;

/**
 * What one read of the serving rosters' awards found ({@see CavApi::fetchAwards()}): the awards
 * asked for, by milpac id, for every trooper the rosters list (an empty list for one who holds none of them), and the
 * rows that could not be read, which the caller leaves as they were.
 */
readonly class AwardsFetchResult
{
    /**
     * @param  array<int, list<CavAward>>  $awardsByCavId  every listed trooper, by milpac id
     * @param  list<RosterRowError>  $errors
     */
    public function __construct(
        public array $awardsByCavId,
        public array $errors = [],
    ) {}
}
