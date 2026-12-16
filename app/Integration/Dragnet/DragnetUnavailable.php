<?php

namespace App\Integration\Dragnet;

use App\Integration\Crcon\Data\CrconPresence;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/**
 * Dragnet could not tell us who was present. The seam raises this instead of returning an empty list so a caller can
 * never mistake "Dragnet down" for "nobody attended": an empty {@see CrconPresence} means Dragnet answered, had read the
 * server past the window's end, and the window was genuinely empty.
 */
class DragnetUnavailable extends RuntimeException
{
    private function __construct(
        public readonly DragnetFailureReason $reason,
        string $message,
        ?Throwable $previous = null,
        public readonly ?int $status = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function misconfigured(string $detail): self
    {
        return new self(DragnetFailureReason::Misconfigured, "Dragnet is not configured: {$detail}.");
    }

    public static function unreachable(Throwable $previous): self
    {
        return new self(DragnetFailureReason::Unreachable, 'Dragnet could not be reached.', $previous);
    }

    public static function httpError(int $status): self
    {
        return new self(DragnetFailureReason::HttpError, "Dragnet answered with an error (HTTP {$status}).", status: $status);
    }

    public static function malformed(string $detail): self
    {
        return new self(DragnetFailureReason::Malformed, "Dragnet response was unusable: {$detail}.");
    }

    public static function behind(DateTimeImmutable $ingestedUntil): self
    {
        return new self(DragnetFailureReason::Behind, 'Dragnet has only read the server up to '.$ingestedUntil->format('Y-m-d H:i').'Z, before the end of the window.');
    }
}
