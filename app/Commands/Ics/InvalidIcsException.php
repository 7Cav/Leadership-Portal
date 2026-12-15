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

    public static function botOff(): self
    {
        return new self('Sending through IMO.Bot is not switched on. Send the ICS by forum PM.');
    }

    public static function noForumAccount(): self
    {
        return new self('This trooper has no forum account the portal knows of. Send the ICS by forum PM.');
    }

    public static function botBusy(): self
    {
        return new self('IMO.Bot already has this trooper\'s ICS. The list now shows it.');
    }

    public static function botLimit(): self
    {
        return new self('You sent a lot of ICS messages through IMO.Bot in the last hour. Try again later, or send by forum PM.');
    }

    public static function emptyMessage(): self
    {
        return new self('The message is empty.');
    }

    public static function noConversation(): self
    {
        return new self('IMO.Bot has not sent this trooper an ICS yet.');
    }

    public static function notAbove(): self
    {
        return new self('Auto-add is set on a platoon or company you command.');
    }

    public static function joinFailed(): self
    {
        return new self('The forum did not add you to the conversation. Try again in a minute.');
    }
}
