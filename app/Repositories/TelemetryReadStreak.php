<?php

namespace App\Repositories;

use DateTimeImmutable;

/**
 * Where a source's run of failed reads stands after one read was recorded ({@see TelemetryConnectionRepository::record()}).
 *
 * - After a failure: `failures` is the streak so far, counted from `failingSince`, and `alertDue` is true on the one read
 *   that took it to the alert threshold first. The flag is set and cleared inside the same locked write, so two runs
 *   failing at once never both see it.
 * - After an answer: `failures` is the streak it ended (0 when there was none), `failingSince` when that streak began,
 *   and `recovered` is true when S6 had been told about it.
 */
final readonly class TelemetryReadStreak
{
    public function __construct(
        public int $failures,
        public ?DateTimeImmutable $failingSince,
        public bool $alertDue = false,
        public bool $recovered = false,
    ) {}
}
