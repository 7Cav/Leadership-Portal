<?php

namespace App\Integration\Cavbot\Data;

/**
 * Who a Discord message goes to, named by their forum account: cavbot2 finds the Discord account linked to it.
 */
final class CavbotRecipient
{
    public function __construct(
        public readonly ?int $forumUserId,
        public readonly string $username,
    ) {}

    /** The key cavbot2 answers with for this recipient: the forum user id when known, else the username. */
    public function key(): string
    {
        return $this->forumUserId !== null ? (string) $this->forumUserId : $this->username;
    }

    /** @return array{forum_user_id: int|null, username: string} */
    public function toArray(): array
    {
        return ['forum_user_id' => $this->forumUserId, 'username' => $this->username];
    }
}
