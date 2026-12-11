<?php

namespace App\Commands\Console;

use RuntimeException;

/**
 * A developer console action that may not go ahead (#834): the user cannot hold console access, their 7cav.us sign-in
 * is too old to open a session, a token was refused, or the session is no longer open. `$why` is safe to show them.
 */
class ConsoleRefused extends RuntimeException
{
    public const NO_ACCESS = 'no-access';

    public const SIGN_IN_STALE = 'sign-in-stale';

    public const TOKEN = 'token';

    public const CLOSED = 'closed';

    public function __construct(public readonly string $why, string $message)
    {
        parent::__construct($message);
    }
}
