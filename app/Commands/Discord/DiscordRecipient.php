<?php

namespace App\Commands\Discord;

/**
 * One person the portal messages on Discord on its own ({@see DiscordOutbox}), named by their forum account, which
 * cavbot2 maps to Discord. The trooper and portal account, when known, go in the log beside it.
 */
final class DiscordRecipient
{
    public function __construct(
        public readonly int $forumUserId,
        public readonly string $username,
        public readonly ?int $trooperId = null,
        public readonly ?int $userId = null,
    ) {}
}
