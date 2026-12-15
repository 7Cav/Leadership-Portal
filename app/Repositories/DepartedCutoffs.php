<?php

namespace App\Repositories;

use Carbon\CarbonImmutable;

/**
 * The moments before which a departed trooper's data of each kind is past its retention period (#1089): now less the
 * period in `config('portal.retention')`. Null for a kind whose period is not set, which is never removed.
 */
final readonly class DepartedCutoffs
{
    public function __construct(
        public ?CarbonImmutable $gameIdentities,
        public ?CarbonImmutable $loaDetails,
        public ?CarbonImmutable $identity,
    ) {}

    /** Whether no kind has a period set, so nothing of a departed trooper's is ever removed. */
    public function isEmpty(): bool
    {
        return $this->latest() === null;
    }

    /**
     * The latest of the set cutoffs: a trooper who departed before it is past at least one period, so is one the
     * purge looks at. Each kind is then checked against its own cutoff.
     */
    public function latest(): ?CarbonImmutable
    {
        $set = array_filter([$this->gameIdentities, $this->loaDetails, $this->identity]);

        return $set === [] ? null : max($set);
    }
}
