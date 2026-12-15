<?php

namespace App\Commands\Capture;

/**
 * Read one calendar event's game servers for one game that claims it (#891), over the event's own length on the
 * calendar. `$triggeredBy` is `'system'` for the scheduled run, else the Admin who pressed Retry. With `$ftxId` it reads
 * a platoon FTX instead (13DEC26), over its own start and end for the game it was scheduled in; `$eventId` is then 0.
 */
final readonly class CaptureEvent
{
    public function __construct(
        public int $eventId,
        public int $gameId,
        public int|string $triggeredBy = 'system',
        public ?int $ftxId = null,
    ) {}

    public static function forFtx(int $ftxId, int $gameId, int|string $triggeredBy = 'system'): self
    {
        return new self(0, $gameId, $triggeredBy, $ftxId);
    }

    /** The key one read is locked and remembered by. */
    public function key(): string
    {
        return $this->ftxId === null ? "{$this->eventId}:{$this->gameId}" : "ftx{$this->ftxId}:{$this->gameId}";
    }
}
