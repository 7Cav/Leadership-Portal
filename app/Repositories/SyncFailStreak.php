<?php

namespace App\Repositories;

use DateTimeImmutable;

/**
 * The runs of one sync that ended badly since its last clean run ({@see SyncRunRepository::failStreak()}): how many
 * failed or finished with problems, when the first of them started, and the newest one's outcome and error. `failures`
 * is 0, and the rest null, when the newest finished run succeeded or no run has finished yet.
 */
final readonly class SyncFailStreak
{
    public function __construct(
        public int $failures = 0,
        public ?DateTimeImmutable $failingSince = null,
        public int $failed = 0,
        public ?string $latestError = null,
    ) {}

    /** How many runs of the streak finished with problems (partial) rather than failed outright. */
    public function partial(): int
    {
        return $this->failures - $this->failed;
    }
}
