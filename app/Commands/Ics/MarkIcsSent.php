<?php

namespace App\Commands\Ics;

/**
 * A leader marks that a trooper was sent their section's ICS, or takes the mark off with `sent` false (B/2-7 feedback).
 * Handled by {@see MarkIcsSentHandler}.
 */
final readonly class MarkIcsSent
{
    public function __construct(
        public int $sectionId,
        public int $trooperId,
        public bool $sent = true,
    ) {}
}
