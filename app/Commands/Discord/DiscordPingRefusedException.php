<?php

namespace App\Commands\Discord;

use RuntimeException;

/**
 * A ping that was not sent, with the sentence the leader reads. `$reason` tells the caller how to answer:
 * `not_configured` (no cavbot2 on this install), `unavailable` (cavbot2 could not take it), `confirm` (the same ping
 * went out within the hour: send again only once the leader confirms), `limit` (the daily limit for this trooper is
 * reached), `busy` (the same ping is being sent right now) and `invalid` (nothing to ping for). Nothing was sent in
 * every case.
 */
class DiscordPingRefusedException extends RuntimeException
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
        return new self('CavBot could not be reached. The ping was not sent.', 'unavailable');
    }

    public static function confirm(string $who, string $at, string $by): self
    {
        return new self("{$who} was pinged at {$at} by {$by}. Ping again?", 'confirm');
    }

    public static function limit(string $who, int $limit): self
    {
        return new self("{$who} has had {$limit} pings in the last 24 hours. The ping was not sent: try again tomorrow.", 'limit');
    }

    public static function busy(): self
    {
        return new self('This ping is being sent already.', 'busy');
    }

    public static function invalid(string $message): self
    {
        return new self($message, 'invalid');
    }
}
