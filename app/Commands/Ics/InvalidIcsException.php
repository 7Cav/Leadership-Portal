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
        return new self('Sending the PM from the portal is not switched on. Use Open forum PM.');
    }

    public static function notWhileActing(): self
    {
        return new self('The PM would come from the account you are acting as. Exit Act as to send it from your own.');
    }

    public static function senderHasNoForumAccount(): self
    {
        return new self('Your portal account has no forum account linked, so the PM cannot come from you. Use Open forum PM.');
    }

    public static function noForumAccount(): self
    {
        return new self('This trooper has no forum account the portal knows of. Use Open forum PM.');
    }

    public static function botBusy(): self
    {
        return new self('The portal is already sending this trooper\'s ICS. The list now shows it.');
    }

    public static function botLimit(): self
    {
        return new self('You sent a lot of ICS PMs from the portal in the last hour. Try again later, or use Open forum PM.');
    }

    public static function emptyMessage(): self
    {
        return new self('The message is empty.');
    }

    public static function noConversation(): self
    {
        return new self('The portal has not sent this trooper an ICS PM yet.');
    }

    public static function notAbove(): self
    {
        return new self('Always add me is set on a platoon or higher unit you command.');
    }

    public static function joinFailed(): self
    {
        return new self('The forum did not add you to the conversation. Try again in a minute.');
    }
}
