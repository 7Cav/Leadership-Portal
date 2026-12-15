<?php

namespace App\Commands\Attendance;

/**
 * What a Discord message from the roll call did ({@see MessageOnDiscordHandler}): how many troopers cavbot2 messaged,
 * the display names of those it could not because no Discord account is linked to their forum account, and those left
 * out before the send because they have no forum account at all.
 */
final readonly class DiscordMessageResult
{
    /**
     * @param  list<string>  $unknown
     * @param  list<string>  $noForumAccount
     */
    public function __construct(
        public int $sent,
        public array $unknown,
        public array $noForumAccount = [],
    ) {}

    /** "Sent to 8. 2 have no Discord linked: A, B.", the sentence the leader reads and the audit entry keeps. */
    public function summary(): string
    {
        $parts = ["Sent to {$this->sent}."];

        if ($this->unknown !== []) {
            $count = count($this->unknown);
            $parts[] = sprintf('%d %s no Discord linked: %s.', $count, $count === 1 ? 'has' : 'have', implode(', ', $this->unknown));
        }

        if ($this->noForumAccount !== []) {
            $count = count($this->noForumAccount);
            $parts[] = sprintf('%d %s no forum account, so %s left out: %s.', $count, $count === 1 ? 'has' : 'have', $count === 1 ? 'was' : 'were', implode(', ', $this->noForumAccount));
        }

        return implode(' ', $parts);
    }
}
