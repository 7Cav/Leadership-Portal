<?php

namespace App\Integration\Forum;

use App\Integration\Forum\Data\ForumPostPage;
use App\Integration\Forum\Data\ForumProfile;
use App\Integration\Forum\Data\ForumThread;
use App\Integration\Forum\Data\ForumThreadPage;
use App\Integration\Forum\Data\ForumThreadSummary;
use App\Integration\Forum\Data\ForumToken;
use App\Integration\Forum\Requests\ExchangeCodeRequest;
use App\Integration\Forum\Requests\ExportCalendarRequest;
use App\Integration\Forum\Requests\FetchProfileRequest;
use App\Integration\Forum\Requests\FetchThreadPostsRequest;
use App\Integration\Forum\Requests\FetchThreadRequest;
use App\Integration\Forum\Requests\InviteToConversationRequest;
use App\Integration\Forum\Requests\ListForumThreadsRequest;
use App\Integration\Forum\Requests\ReplyToConversationRequest;
use App\Integration\Forum\Requests\StartConversationRequest;
use Carbon\CarbonImmutable;
use JsonException;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Auth\TokenAuthenticator;
use Saloon\Http\Request;
use Saloon\Http\Response;
use TypeError;

/**
 * The single door out to the 7cav.us forum OAuth2 flow (AD-3). CommandHandlers call
 * this; it owns the connector and requests so no HTTP client is ever instantiated
 * elsewhere. Under the Laravel-idiomatic layer model the seam lives in Integration
 * (there is no separate Services layer) — Deptrac enforces CommandHandler → Integration
 * → External as the only path.
 *
 * The `client_secret` reaches this class only via the injected config (AD-23); it is
 * never read from the DB or the repo, and no user password is ever handled.
 *
 * It is also the only read path to the forum's leave threads (Story 4.1): {@see listLoaThreads()} and
 * {@see fetchLoaThread()}. Those use a forum API key (`api_key`, env only, AD-23) rather than a user's
 * OAuth token, are read-only, and only ever read the sections named in `loa_nodes`, so the key cannot be
 * used through this seam to read the body of any other part of the forum. A thread id alone cannot be
 * checked against a section before the request, so {@see fetchLoaThread()} compares the section after
 * the fetch and discards the thread if it is outside the configured sections.
 *
 * The one other read with that key is a roll call thread's replies: {@see fetchThreadPosts()}, for the thread a leader
 * linked when marking their section's roll call posted (#703). It is read-only, and the caller keeps only each reply's
 * author, link, date and the answer it reads from it, never the text, so a link pasted to some other thread shows no
 * more of it than who replied there.
 *
 * And it is the read path to the forum calendar (#751): {@see exportCalendar()} reads the calendar's public iCalendar
 * export, with no credential, and only that.
 *
 * Its one write path is the ICS forum PM (Epic 11): {@see startConversationAs()}, {@see inviteToConversationAs()} and
 * {@see replyInConversationAs()}. They use a super user key (`pm_api_key`, env only, AD-23) with `XF-Api-User` set to
 * the forum account of the leader who pressed Send, so the PM comes from that leader's own account (15DEC26). Every
 * call names that account; the seam has no way to post without one.
 */
class ForumApi
{
    /** What {@see exportCalendar()} hands back for a calendar with no event to export: a calendar with nothing in it. */
    public const EMPTY_CALENDAR = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nEND:VCALENDAR\r\n";

    /** The message on the page the forum shows in place of the export of a calendar with no event in it. */
    private const NO_EVENTS_TO_EXPORT = 'There are no events to export.';

    /**
     * `api_key` and `loa_nodes` are only needed for reading leave threads: `loa_nodes` maps each forum
     * section id that holds them to the kind of leave posted there (`loa` or `eloa`). `internal_url` is only where the
     * calls go; links and host checks always use `base_url`.
     *
     * @param  array{client_id: string, client_secret: string, redirect_uri: string, base_url: string, internal_url?: ?string, authorize_url: string, scopes: list<string>, api_key?: ?string, loa_nodes?: array<int, string>, paf_node?: ?int}  $config
     */
    public function __construct(private readonly array $config) {}

    /**
     * The forum sections that hold leave threads, with the kind of leave each one holds. Empty until
     * configured, in which case nothing can be read.
     *
     * @return array<int, string> forum section id => `loa` | `eloa`
     */
    public function loaNodes(): array
    {
        return $this->config['loa_nodes'] ?? [];
    }

    /**
     * Whether leave can be read from the forum at all: an API key and at least one leave section. Since leave
     * moved to the roster API (#690) that is only ELOA, so the leave sync skips this half when it is false, rather
     * than failing on a forum nobody set up.
     */
    public function canReadLeave(): bool
    {
        $key = $this->config['api_key'] ?? null;

        return is_string($key) && trim($key) !== '' && $this->loaNodes() !== [];
    }

    /**
     * One page of a leave section's threads, without their bodies. Only a configured leave section may
     * be listed; the key is checked before any request is made.
     *
     * @throws ForumRequestException when the section is not a configured one, no API key is set, or the
     *                               forum fails or returns an unusable payload
     */
    public function listLoaThreads(int $nodeId, int $page = 1): ForumThreadPage
    {
        if (! array_key_exists($nodeId, $this->loaNodes())) {
            throw ForumRequestException::notALoaSection($nodeId);
        }

        return ForumThreadPage::fromArray(
            $this->sendForJson($this->withApiKey(new ListForumThreadsRequest($nodeId, $page)), ForumRequestException::threadListFailed(...)),
        );
    }

    /**
     * One thread with the body of its first post. A thread outside the configured leave sections is
     * refused once the forum answers (an id alone does not say which section it is in) and is never
     * returned, so this stays the one door to leave threads and not a general forum reader.
     *
     * @throws ForumRequestException when no API key is set, the forum fails or returns an unusable
     *                               payload, or the thread is not in a configured leave section
     */
    public function fetchLoaThread(int $threadId): ForumThread
    {
        $thread = ForumThread::fromArray(
            $this->sendForJson($this->withApiKey(new FetchThreadRequest($threadId)), ForumRequestException::threadFetchFailed(...)),
        );

        if (! array_key_exists($thread->summary->nodeId, $this->loaNodes())) {
            throw ForumRequestException::notALoaSection($thread->summary->nodeId);
        }

        return $thread;
    }

    /**
     * The forum section where personnel action forms (PAFs) are filed, or null when it is not configured.
     */
    public function pafNode(): ?int
    {
        $node = $this->config['paf_node'] ?? null;

        return is_int($node) && $node > 0 ? $node : null;
    }

    /**
     * When a PAF thread was created, which is the day the personnel action was filed and so the day an
     * ELOA, or its return, takes effect (a leave report can be posted a day after the PAF). Only the
     * thread's own date is read, never its contents, and only from the configured PAF section.
     *
     * @throws ForumRequestException when no PAF section or key is configured, the forum fails or returns an
     *                               unusable payload, the thread is not visible, or it is not a PAF thread
     */
    public function fetchPafThreadPostedAt(int $threadId): CarbonImmutable
    {
        $pafNode = $this->pafNode() ?? throw ForumRequestException::pafNotConfigured();

        $data = $this->sendForJson(
            $this->withApiKey(new FetchThreadRequest($threadId, withFirstPost: false)),
            ForumRequestException::threadFetchFailed(...),
        );

        $thread = is_array($data['thread'] ?? null) ? ForumThreadSummary::fromArray($data['thread']) : throw ForumRequestException::malformedThread();

        if ($thread->nodeId !== $pafNode) {
            throw ForumRequestException::notAPafThread($thread->nodeId);
        }

        if (! $thread->isVisible()) {
            throw ForumRequestException::threadNotVisible();
        }

        return $thread->postedAt;
    }

    /**
     * One page of a thread's posts, oldest first, each with its author. The caller walks the pages with
     * {@see ForumPostPage::hasMore()}.
     *
     * @throws ForumRequestException when no API key is set, or the forum fails or returns an unusable payload (a
     *                               thread that is gone or out of the key's reach is a 403 or 404, which is permanent)
     */
    public function fetchThreadPosts(int $threadId, int $page = 1): ForumPostPage
    {
        return ForumPostPage::fromArray(
            $this->sendForJson($this->withApiKey(new FetchThreadPostsRequest($threadId, $page)), ForumRequestException::threadFetchFailed(...)),
        );
    }

    /**
     * The thread id in a link to a thread on this forum, as a leader pastes it: `/threads/{slug}.{id}/`, or
     * `/threads/{id}/`, with or without a page or a post anchor after it. Null for a link to another host, or to
     * anything that is not a thread (a single post's `/posts/{id}/` link says nothing about its thread).
     */
    public function threadIdFromUrl(string $url): ?int
    {
        $host = parse_url($url, PHP_URL_HOST);
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($host) || ! is_string($path) || mb_strtolower($host) !== mb_strtolower((string) parse_url($this->config['base_url'], PHP_URL_HOST))) {
            return null;
        }

        if (preg_match('~^/threads/(?:[^/]*\.)?(\d+)(?:/|$)~', $path, $match) !== 1) {
            return null;
        }

        $id = (int) $match[1];

        return $id > 0 ? $id : null;
    }

    /**
     * The 7Cav calendar as the forum exports it, iCalendar text (`BEGIN:VCALENDAR` ... `END:VCALENDAR`), unparsed: the
     * calendar sync reads it. The whole calendar, or with `$calendarId` only the events filed in that one forum calendar.
     * Read-only and public, so no key is sent with it.
     *
     * A calendar with no event still to come is not exported: the forum answers with its error page, "There are no
     * events to export.", as HTML with a 200. That is a calendar with nothing in it, so it is handed back as an empty
     * calendar ({@see EMPTY_CALENDAR}), not thrown.
     *
     * @throws ForumRequestException when the forum cannot be reached, answers with an error, or answers with
     *                               something that is not a calendar
     */
    public function exportCalendar(?int $calendarId = null): string
    {
        try {
            $response = $this->connector()->send(new ExportCalendarRequest($calendarId));
        } catch (FatalRequestException $e) {
            throw ForumRequestException::unreachable($e);
        }

        if ($response->failed()) {
            throw ForumRequestException::calendarExportFailed($response->status());
        }

        $body = $response->body();

        if (! str_contains($body, 'BEGIN:VCALENDAR')) {
            if (stripos($body, self::NO_EVENTS_TO_EXPORT) !== false) {
                return self::EMPTY_CALENDAR;
            }

            throw ForumRequestException::malformedCalendar(self::looksLikeAPage($body));
        }

        return $body;
    }

    /** Whether an answer that is not a calendar is a web page (the forum's error or sign-in page), going by its start. */
    private static function looksLikeAPage(string $body): bool
    {
        $start = mb_strtolower(ltrim(mb_substr($body, 0, 500)));

        return str_starts_with($start, '<!doctype html') || str_starts_with($start, '<html');
    }

    /**
     * The forum's address for a thread, for a row's `source_thread` when the forum did not send one.
     */
    public function threadUrl(int $threadId): string
    {
        return rtrim($this->config['base_url'], '/')."/threads/{$threadId}/";
    }

    /** Whether the portal may send ICS PMs (Epic 11): `portal.forum_pm` is on and the PM key is set. */
    public function pmConfigured(): bool
    {
        $key = $this->config['pm_api_key'] ?? null;

        return (bool) config('portal.forum_pm') && is_string($key) && trim($key) !== '';
    }

    /**
     * Starts a forum conversation from forum user `$asUserId` with `$recipientIds` (forum user ids), titled `$title`, with `$message`
     * (BBCode) as its first post: open for replies, closed to invites. Returns the conversation id.
     *
     * @param  list<int>  $recipientIds
     *
     * @throws ForumRequestException when no PM key is set, or the forum refuses, fails or answers with no conversation
     */
    public function startConversationAs(int $asUserId, array $recipientIds, string $title, string $message): int
    {
        $data = $this->sendForJson(
            $this->asUser($asUserId, new StartConversationRequest(array_values(array_unique(array_map('intval', $recipientIds))), $title, $message)),
            ForumRequestException::conversationFailed(...),
        );

        $id = $data['conversation']['conversation_id'] ?? null;

        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            throw ForumRequestException::malformedConversation();
        }

        return (int) $id;
    }

    /**
     * Has forum user `$asUserId` (the conversation's starter) invite `$recipientIds` (forum user ids) into it.
     *
     * @param  list<int>  $recipientIds
     *
     * @throws ForumRequestException when no PM key is set, or the forum refuses or fails
     */
    public function inviteToConversationAs(int $asUserId, int $conversationId, array $recipientIds): void
    {
        $this->sendForJson(
            $this->asUser($asUserId, new InviteToConversationRequest($conversationId, array_values(array_unique(array_map('intval', $recipientIds))))),
            ForumRequestException::conversationFailed(...),
        );
    }

    /**
     * Posts `$message` (BBCode) from forum user `$asUserId` in a conversation they are in.
     *
     * @throws ForumRequestException when no PM key is set, or the forum refuses or fails
     */
    public function replyInConversationAs(int $asUserId, int $conversationId, string $message): void
    {
        $this->sendForJson($this->asUser($asUserId, new ReplyToConversationRequest($conversationId, $message)), ForumRequestException::conversationFailed(...));
    }

    /** The forum's address of a conversation, for Open the PM. */
    public function conversationUrl(int $conversationId): string
    {
        return rtrim($this->config['base_url'], '/')."/conversations/{$conversationId}/";
    }

    /**
     * Applies the PM key with `XF-Api-User` set to `$asUserId`, so the forum runs the call as that person. Checked before
     * sending, so a missing key fails here.
     */
    private function asUser(int $asUserId, Request $request): Request
    {
        $key = $this->config['pm_api_key'] ?? null;

        if (! is_string($key) || trim($key) === '') {
            throw ForumRequestException::pmKeyMissing();
        }

        $request->headers()->add('XF-Api-Key', $key);
        $request->headers()->add('XF-Api-User', (string) $asUserId);

        return $request;
    }

    /**
     * Applies the forum API key as the request's credential. Checked before sending, so a missing key
     * fails here with a clear message instead of as an unauthorized response.
     */
    private function withApiKey(Request $request): Request
    {
        $key = $this->config['api_key'] ?? null;

        if (! is_string($key) || $key === '') {
            throw ForumRequestException::apiKeyMissing();
        }

        $request->headers()->add('XF-Api-Key', $key);

        return $request;
    }

    /**
     * Whether sign-in uses PKCE (S256), per `SEVENCAV_OAUTH_PKCE`. Off unless set: whether the
     * forum accepts it is confirmed against the live 7cav.us before it is turned on.
     */
    public function usesPkce(): bool
    {
        return ($this->config['pkce'] ?? false) === true;
    }

    /**
     * Build the browser redirect to the forum authorize endpoint. `$state` is the
     * caller-minted CSRF nonce echoed back on the callback. With PKCE on, `$codeVerifier`
     * goes out as its S256 challenge (RFC 7636 §4.2); with it off, it is ignored.
     */
    public function authorizeUrl(string $state, #[\SensitiveParameter] ?string $codeVerifier = null): string
    {
        $params = [
            'response_type' => 'code',
            'client_id' => $this->config['client_id'],
            'redirect_uri' => $this->config['redirect_uri'],
            'scope' => implode(' ', $this->config['scopes']),
            'state' => $state,
        ];

        if ($this->usesPkce() && $codeVerifier !== null) {
            $params['code_challenge'] = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
            $params['code_challenge_method'] = 'S256';
        }

        return $this->config['authorize_url'].'?'.http_build_query($params);
    }

    /**
     * Redeem the code. With PKCE on, `$codeVerifier` is sent as `code_verifier`; with it off,
     * it is ignored, so turning the switch off mid-flow cannot send a verifier the forum never asked for.
     */
    public function exchangeCode(#[\SensitiveParameter] string $code, #[\SensitiveParameter] ?string $codeVerifier = null): ForumToken
    {
        $request = new ExchangeCodeRequest(
            code: $code,
            clientId: $this->config['client_id'],
            clientSecret: $this->config['client_secret'],
            redirectUri: $this->config['redirect_uri'],
            codeVerifier: $this->usesPkce() ? $codeVerifier : null,
        );

        return ForumToken::fromArray(
            $this->sendForJson($request, ForumRequestException::tokenExchangeFailed(...)),
        );
    }

    public function fetchProfile(ForumToken $token): ForumProfile
    {
        $request = new FetchProfileRequest;
        $request->authenticate(new TokenAuthenticator($token->accessToken));

        return ForumProfile::fromArray(
            $this->sendForJson($request, ForumRequestException::profileFetchFailed(...)),
        );
    }

    /**
     * Send a request and decode its JSON body, translating every forum-side failure
     * mode into a {@see ForumRequestException} so the caller never sees a raw 500
     * (AC #5): connection failures (`FatalRequestException`), HTTP error statuses,
     * and unparseable bodies (`JsonException`) all funnel through one type.
     *
     * @param  callable(int, ?string): ForumRequestException  $onHttpError  given the HTTP status and, when the
     *                                                                      forum sent one, its error code
     * @return array<string, mixed>
     */
    private function sendForJson(Request $request, callable $onHttpError): array
    {
        try {
            $response = $this->connector()->send($request);
        } catch (FatalRequestException $e) {
            throw ForumRequestException::unreachable($e);
        }

        if ($response->failed()) {
            throw $onHttpError($response->status(), $this->errorCode($response));
        }

        try {
            return $response->json();
        } catch (JsonException|TypeError $e) {
            // A body that is valid JSON but not an object or list (`1`, `"ok"`, `null`) fails Saloon's
            // array-typed decode with a TypeError, not a JsonException.
            throw ForumRequestException::malformedResponse($e);
        }
    }

    /**
     * The forum's own code for a failed call (`errors.0.code`, e.g. `no_api_key_in_request`), so a
     * misconfigured key is diagnosed from the message alone. Null when the body is not the forum's error
     * format. The code is a fixed machine string; the forum's free-text message is never passed on.
     */
    private function errorCode(Response $response): ?string
    {
        try {
            $code = $response->json('errors.0.code');
        } catch (JsonException|TypeError) {
            return null;
        }

        return is_string($code) && preg_match('/^[a-z0-9_]{1,64}$/', $code) === 1 ? $code : null;
    }

    private function connector(): ForumConnector
    {
        return new ForumConnector($this->config['base_url'], $this->config['internal_url'] ?? null);
    }
}
