<?php

namespace App\Commands\Console;

use App\Authorization\ConsoleAccess;
use App\Models\ConsoleSession;
use App\Models\ConsoleSessionEnd;
use App\Repositories\ConsoleSessionRepository;
use Carbon\CarbonImmutable;

/**
 * The bridge's heartbeat, every 2 seconds per tab (#834): may this session go on? It closes the session, audited, when
 * its user lost console access or Admin, or it reached its 4-hour limit; and answers how it ended when something else
 * closed it (End session, a sign-out). The bridge kills the shell on any answer but "go on", so each of those ends the
 * PTY within seconds.
 */
class CheckConsoleSession
{
    public function __construct(
        private readonly ConsoleSessionRepository $sessions,
        private readonly CloseConsoleSession $close,
        private readonly ConsoleAccess $access,
    ) {}

    /** @return ?ConsoleSessionEnd null to go on, otherwise how it ended */
    public function handle(ConsoleSession $session): ?ConsoleSessionEnd
    {
        if (! $session->isOpen()) {
            return $session->ended ?? ConsoleSessionEnd::Error;
        }

        $now = CarbonImmutable::now();
        $end = match (true) {
            ! $this->access->holds($session->user) => ConsoleSessionEnd::Revoked,
            ! $session->expires_at->isAfter($now) => ConsoleSessionEnd::Limit,
            default => null,
        };

        if ($end === null) {
            $this->sessions->seen($session, $now);

            return null;
        }

        $this->close->handle($session, $end);

        return $session->ended ?? $end;
    }
}
