<?php

namespace App\Commands\Ics;

/**
 * A leader started on a trooper's ICS: copied the message or opened the forum PM (07DEC26). Handled by
 * {@see StartIcsHandler}.
 */
final readonly class StartIcs
{
    public function __construct(
        public int $sectionId,
        public int $trooperId,
    ) {}
}
