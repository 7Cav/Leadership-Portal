<?php

namespace App\Commands\Ics;

use RuntimeException;

/**
 * An ICS mark the rules refuse: a mark for a trooper who is not in the section, on a unit that is no section,
 * by a second leader after the first already marked it, or a kind that is no ICS. The message is shown to the leader as it is.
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

    public static function alreadySent(?string $by, string $on): self
    {
        return new self(($by === null ? 'Another leader' : $by)." already marked this trooper sent on {$on}. The list now shows it.");
    }

    public static function notAKind(): self
    {
        return new self('Pick new trooper, re-enlistment or incoming transfer.');
    }
}
