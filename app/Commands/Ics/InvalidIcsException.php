<?php

namespace App\Commands\Ics;

use RuntimeException;

/**
 * An ICS change the rules refuse: a message that is empty, too long or uses an unknown code, or a mark for a trooper
 * who is not in the section. The message is shown to the leader as it is.
 */
class InvalidIcsException extends RuntimeException
{
    public static function badMessage(string $problem): self
    {
        return new self($problem);
    }

    public static function notInSection(): self
    {
        return new self('This trooper is not in this section any more. Reload the page.');
    }

    public static function notASection(): self
    {
        return new self('An ICS is marked on a section.');
    }
}
