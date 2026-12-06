<?php

namespace App\Commands\Ics;

use RuntimeException;

/**
 * An ICS mark the rules refuse: a mark for a trooper who is not in the section, or on a unit that is no section. The message is shown to the leader as it is.
 */
class InvalidIcsException extends RuntimeException
{
    public static function notInSection(): self
    {
        return new self('This trooper is not in this section any more. Reload the page.');
    }

    public static function notASection(): self
    {
        return new self('An ICS is marked on a section.');
    }
}
