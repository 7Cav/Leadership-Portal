<?php

namespace App\Commands\Console;

use App\Models\ConsoleSession;

/** A session just opened, with the plain single-use token its WebSocket claims. The token is never stored as is. */
final class OpenedConsoleSession
{
    public function __construct(
        public readonly ConsoleSession $session,
        #[\SensitiveParameter] public readonly string $token,
    ) {}
}
