<?php

namespace App\Integration\Forum;

use GuzzleHttp\Exception\ConnectException;
use RuntimeException;
use Throwable;

/**
 * A forum OAuth/API call failed or returned an unusable payload. Thrown from the
 * Integration layer; CompleteForumLogin (a CommandHandler) catches it and rethrows
 * a CommandHandler-layer `ForumLoginException` the controller can convert into the
 * "back to login, no partial session" response (AC #5) — the controller must not
 * depend on this Integration-layer type directly (Deptrac). No FQCN reference here
 * on purpose: Pint would promote it to a use-import and create Integration → Commands.
 */
class ForumRequestException extends RuntimeException
{
    /** The HTTP status the forum answered with, when it answered. */
    public ?int $httpStatus = null;

    /**
     * Whether retrying cannot help: the forum said no (forbidden, not found, gone) or the thread is not
     * what was asked for. A temporary failure (unreachable, a 5xx) is not permanent, so a caller retries it.
     */
    public bool $permanent = false;

    /**
     * For a calendar export the forum answered with something that is not a calendar: `page` for a web page (its error
     * or sign-in page), `other` for anything else. Null otherwise.
     */
    public ?string $notACalendar = null;

    /** Whether the forum answered, and the thread or section is not one of the configured leave sections. */
    public bool $outsideLeaveSections = false;

    /**
     * Whether the call certainly never reached the forum, or the forum turned it away before doing anything (it could not
     * be connected to, or it answered 429 or 503), so whatever it asked for did not happen and sending it again cannot do it
     * twice. A timeout is never this: the forum may have done it and not said so.
     */
    public bool $notDelivered = false;

    public function isPermanent(): bool
    {
        return $this->permanent || in_array($this->httpStatus, [403, 404, 410], true);
    }

    /**
     * Whether the forum said what was asked for does not exist (404 or 410): a deleted thread. A 403 is not this, since the
     * thing may be there and only hidden from the key's account.
     */
    public function isGone(): bool
    {
        return in_array($this->httpStatus, [404, 410], true);
    }

    public static function tokenExchangeFailed(int $status): self
    {
        return new self("Forum token exchange failed (HTTP {$status}).");
    }

    public static function profileFetchFailed(int $status): self
    {
        return new self("Forum profile fetch failed (HTTP {$status}).");
    }

    public static function malformedToken(): self
    {
        return new self('Forum token response did not contain an access token.');
    }

    public static function malformedProfile(): self
    {
        return new self('Forum profile response was missing a user id or username.');
    }

    public static function threadListFailed(int $status, ?string $code = null): self
    {
        $exception = new self("Forum thread list failed (HTTP {$status}".($code === null ? '' : ", {$code}").').');
        $exception->httpStatus = $status;

        return $exception;
    }

    public static function threadFetchFailed(int $status, ?string $code = null): self
    {
        $exception = new self("Forum thread fetch failed (HTTP {$status}".($code === null ? '' : ", {$code}").').');
        $exception->httpStatus = $status;

        return $exception;
    }

    public static function malformedThread(): self
    {
        return new self('The forum returned a thread payload that was missing a field the portal needs.');
    }

    public static function apiKeyMissing(): self
    {
        return new self('No forum API key is configured, so the forum cannot be read. Set SEVENCAV_FORUM_API_KEY.');
    }

    public static function notALoaSection(int $nodeId): self
    {
        $exception = new self("Forum section {$nodeId} is not a configured LOA section, so it is not read.");
        $exception->outsideLeaveSections = true;

        return $exception;
    }

    public static function pafNotConfigured(): self
    {
        return new self('No PAF forum section is configured, so a PAF thread cannot be read. Set SEVENCAV_FORUM_PAF_NODE.');
    }

    public static function notAPafThread(int $nodeId): self
    {
        $exception = new self("Thread is in forum section {$nodeId}, not the configured PAF section, so it is not read.");
        $exception->permanent = true;

        return $exception;
    }

    public static function threadNotVisible(): self
    {
        $exception = new self('The thread is not visible (deleted or awaiting moderation).');
        $exception->permanent = true;

        return $exception;
    }

    public static function calendarExportFailed(int $status): self
    {
        $exception = new self("The forum calendar export failed (HTTP {$status}).");
        $exception->httpStatus = $status;

        return $exception;
    }

    /** `$page`: the forum answered with a web page, its error or sign-in page, rather than with nothing usable at all. */
    public static function malformedCalendar(bool $page = false): self
    {
        $exception = new self($page
            ? 'The forum calendar export did not answer with a calendar: it showed a web page.'
            : 'The forum calendar export did not answer with a calendar.');
        $exception->notACalendar = $page ? 'page' : 'other';

        return $exception;
    }

    public static function unreachable(Throwable $previous): self
    {
        $exception = new self('The 7Cav forum could not be reached.', previous: $previous);
        $exception->notDelivered = self::neverConnected($previous);

        return $exception;
    }

    /** No IMO.Bot key on this install (Epic 11). */
    /** The leader who pressed Send no longer has a forum account linked: the PM cannot come from them. */
    public static function noSender(): self
    {
        return new self('The leader who sent it has no forum account linked any more, so it cannot come from them.');
    }

    public static function pmKeyMissing(): self
    {
        $exception = new self('The portal has no forum PM key, so it cannot send the PM. Set FORUM_PM_API_KEY.');
        $exception->notDelivered = true;

        return $exception;
    }

    /** The forum refused or failed a conversation call from IMO.Bot, with its own error code when it sent one. */
    public static function conversationFailed(int $status, ?string $code = null): self
    {
        $exception = new self("The forum did not take IMO.Bot's conversation (HTTP {$status}".($code === null ? '' : ", {$code}").').');
        $exception->httpStatus = $status;
        $exception->notDelivered = in_array($status, [429, 503], true);

        return $exception;
    }

    public static function malformedConversation(): self
    {
        return new self('The forum answered IMO.Bot without the conversation it started.');
    }

    /**
     * Whether `$e` (or an exception it wraps) is a connection that was never made: the host could not be resolved or
     * connected to (cURL errors 5, 6 and 7). A timeout (28) is not: the request may have arrived.
     */
    private static function neverConnected(Throwable $e): bool
    {
        for ($at = $e; $at !== null; $at = $at->getPrevious()) {
            if ($at instanceof ConnectException) {
                return in_array((int) ($at->getHandlerContext()['errno'] ?? 0), [5, 6, 7], true);
            }
        }

        return false;
    }

    public static function malformedResponse(Throwable $previous): self
    {
        return new self('The 7Cav forum returned a response that could not be parsed.', previous: $previous);
    }
}
