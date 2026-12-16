<?php

namespace App\Commands\Discord;

use App\Models\DiscordMessage;

/**
 * What one ping did: cavbot2 reached the person ({@see DiscordMessage::SENT}), or found no Discord account linked to
 * their forum account ({@see DiscordMessage::UNLINKED}), with the sentence the leader reads and the logged message the
 * button shows as the last ping.
 */
final readonly class DiscordPingResult
{
    public function __construct(
        public string $message,
        public DiscordMessage $logged,
    ) {}

    public function sent(): bool
    {
        return $this->logged->outcome === DiscordMessage::SENT;
    }
}
