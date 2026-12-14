<?php

namespace App\Commands\Attendance;

use RuntimeException;

/**
 * A Discord message from the roll call that was not sent, with the sentence the leader reads. `$reason` tells the
 * caller how to answer: `not_configured` (no cavbot2 on this install, so the option does not exist), `unavailable`
 * (cavbot2 could not take it), `recent` (the same message went out for this week less than an hour ago), `closed`
 * (the week's signatures have closed) or `nobody` (no one to message). Nothing was sent in every case.
 */
class DiscordMessageRefusedException extends RuntimeException
{
    private function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function notConfigured(): self
    {
        return new self('CavBot is not set up on this portal, so it cannot send Discord messages.', 'not_configured');
    }

    public static function unavailable(): self
    {
        return new self('CavBot could not be reached. Nothing was sent.', 'unavailable');
    }

    public static function recent(string $who, string $at, string $by): self
    {
        return new self("{$who} were messaged on Discord at {$at} by {$by}. Nothing was sent: wait an hour between messages.", 'recent');
    }

    public static function closed(): self
    {
        return new self('Signatures for this week have closed. Nothing was sent.', 'closed');
    }

    public static function nobody(string $who): self
    {
        return new self("There is nobody to message: no trooper on this roll call {$who}.", 'nobody');
    }

    /** @param  list<string>  $names */
    public static function noForumAccount(array $names): self
    {
        return new self('Nothing was sent: CavBot finds a trooper through their forum account, and none of them has one ('.implode(', ', $names).').', 'nobody');
    }
}
