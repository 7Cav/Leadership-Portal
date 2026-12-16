<?php

namespace App\Commands\Ics;

/**
 * A platoon or company leader turns "Auto-add me to new ICS PMs" on or off for a unit they command (Epic 11, #885):
 * while on, every portal ICS PM started in a section under it adds them. {@see SetIcsAutoAddHandler}.
 */
final readonly class SetIcsAutoAdd
{
    public function __construct(
        public int $unitId,
        public bool $on,
    ) {}
}
