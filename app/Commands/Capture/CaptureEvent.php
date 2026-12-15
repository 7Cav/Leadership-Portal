<?php

namespace App\Commands\Capture;

/**
 * Read one calendar event's game servers for one game that claims it (#891), over the event's own length on the
 * calendar. `$triggeredBy` is `'system'` for the scheduled run, else the Admin who pressed Retry.
 */
final readonly class CaptureEvent
{
    public function __construct(
        public int $eventId,
        public int $gameId,
        public int|string $triggeredBy = 'system',
    ) {}
}
