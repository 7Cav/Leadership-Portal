<?php

namespace App\Commands\Attendance;

use Illuminate\Auth\Access\AuthorizationException;

/** The actor may not read this section's roll call replies now, or may not set a test signer (Admins only). */
class RollcallRepliesForbiddenException extends AuthorizationException
{
    public static function outsideScope(): self
    {
        return new self('You may not read the replies of this section\'s roll call: it is outside your scope.');
    }

    public static function notAdmin(): self
    {
        return new self('Only an Admin can set a test signer.');
    }
}
