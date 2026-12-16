<?php

namespace App\Repositories;

/**
 * What one chunk of `DepartedDataRepository::purge()` removed, or on a dry run would remove: rows of each kind.
 */
final readonly class DepartedPurgeCounts
{
    public function __construct(
        public int $gameIdentities = 0,
        public int $loas = 0,
        public int $troopers = 0,
    ) {}

    public function plus(self $other): self
    {
        return new self(
            $this->gameIdentities + $other->gameIdentities,
            $this->loas + $other->loas,
            $this->troopers + $other->troopers,
        );
    }

    public function total(): int
    {
        return $this->gameIdentities + $this->loas + $this->troopers;
    }
}
