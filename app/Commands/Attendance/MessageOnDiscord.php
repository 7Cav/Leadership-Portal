<?php

namespace App\Commands\Attendance;

use DateTimeImmutable;

/**
 * Message the troopers of a section's roll call who still have something to do, one Discord direct message each, through
 * cavbot2 (0.9.0 "PM the unsigned"). `$kind` says who: {@see self::UNSIGNED}, everyone with no signature yet this week,
 * or {@see self::MAKEUP}, everyone who still owes a make-up. The recipients are worked out on the server from the
 * week's marks, never sent by the page. `$week` is any moment in the week. Handled by {@see MessageOnDiscordHandler}.
 */
final readonly class MessageOnDiscord
{
    public const UNSIGNED = 'unsigned';

    public const MAKEUP = 'makeup';

    public const KINDS = [self::UNSIGNED, self::MAKEUP];

    public function __construct(
        public int $sectionId,
        public DateTimeImmutable $week,
        public string $kind,
    ) {}
}
