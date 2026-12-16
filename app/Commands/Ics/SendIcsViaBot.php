<?php

namespace App\Commands\Ics;

/**
 * A leader sends one or more troopers their section's ICS through the portal (Epic 11, #883): a forum conversation the
 * bot starts with the trooper, the section's SL and ASL and the leader. `$messages` maps trooper id to the text the
 * leader previewed (and may have edited). Handled by {@see SendIcsViaBotHandler}.
 */
final readonly class SendIcsViaBot
{
    /**
     * @param  array<int, string>  $messages  trooper id => message
     */
    public function __construct(
        public int $sectionId,
        public array $messages,
    ) {}
}
