<?php

namespace App\Integration\Cavbot;

use RuntimeException;
use Throwable;

/**
 * cavbot2 could not take the message: not configured, unreachable, an error answer or one the portal cannot read. Every
 * failure of the seam leaves through this, so a caller tells the leader "not sent" and nothing else waits on the bot.
 */
class CavbotUnavailable extends RuntimeException
{
    private function __construct(string $message, ?Throwable $previous = null, public readonly ?int $status = null)
    {
        parent::__construct($message, previous: $previous);
    }

    public static function misconfigured(): self
    {
        return new self('CavBot is not configured.');
    }

    public static function unreachable(Throwable $previous): self
    {
        return new self('CavBot could not be reached.', $previous);
    }

    public static function httpError(int $status): self
    {
        return new self("CavBot answered with an error (HTTP {$status}).", status: $status);
    }

    public static function malformed(string $detail): self
    {
        return new self("CavBot's answer was unusable: {$detail}.");
    }
}
