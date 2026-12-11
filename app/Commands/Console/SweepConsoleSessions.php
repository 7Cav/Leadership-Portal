<?php

namespace App\Commands\Console;

use App\Models\ConsoleSessionEnd;
use App\Repositories\ConsoleSessionRepository;
use Carbon\CarbonImmutable;

/**
 * Close the console sessions nothing holds any more (#834), every minute: a tab whose bridge stopped checking in (the
 * container restarted, the bridge died) is dropped, a token never claimed is unclaimed, and anything past its 4-hour
 * limit is closed at the limit. Without it such a session would read "Open now" in Console history for ever.
 */
class SweepConsoleSessions
{
    /** How long the bridge may go without checking in (it checks every 2 seconds). */
    public const SILENT_SECONDS = 60;

    public function __construct(
        private readonly ConsoleSessionRepository $sessions,
        private readonly CloseConsoleSession $close,
    ) {}

    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $closed = 0;

        foreach ($this->sessions->stale($now->subSeconds(self::SILENT_SECONDS), $now) as $session) {
            $end = match (true) {
                ! $session->expires_at->isAfter($now) => ConsoleSessionEnd::Limit,
                $session->connected_at !== null => ConsoleSessionEnd::Dropped,
                default => ConsoleSessionEnd::Unclaimed,
            };
            $closed += $this->close->handle($session, $end) ? 1 : 0;
        }

        return $closed;
    }
}
