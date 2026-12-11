<?php

namespace App\Commands\Console;

use App\Models\ConsoleSessionEnd;
use App\Repositories\ConsoleSessionRepository;

/** Signing out ends the console tabs opened in that portal session (#834); the bridge kills their shells on its next check. */
class CloseSignedOutConsoleSessions
{
    public function __construct(
        private readonly ConsoleSessionRepository $sessions,
        private readonly CloseConsoleSession $close,
    ) {}

    public function handle(string $webSessionId): int
    {
        $closed = 0;
        foreach ($this->sessions->openInWebSession(hash('sha256', $webSessionId)) as $session) {
            $closed += $this->close->handle($session, ConsoleSessionEnd::SignedOut) ? 1 : 0;
        }

        return $closed;
    }
}
