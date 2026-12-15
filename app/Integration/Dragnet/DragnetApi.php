<?php

namespace App\Integration\Dragnet;

use App\Integration\Crcon\Data\CrconPlayer;
use App\Integration\Crcon\Data\CrconPresence;
use App\Integration\Dragnet\Requests\FetchPresenceRequest;
use App\Integration\Dragnet\Requests\ListServersRequest;
use App\Integration\ListedServer;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Saloon\Http\Request;
use Throwable;

/**
 * The single door out to DCS Dragnet (#155, AD-3), the air wing's own attendance system: a CommandHandler (the capture
 * run) calls this; it owns the connector and requests, so no HTTP client to Dragnet, and no connection to its database,
 * exists anywhere else.
 *
 * Returns the **same presence DTO as the CRCON, BattleMetrics and Nightwatch seams** ({@see CrconPresence}, built from
 * {@see CrconPlayer}) so the capture run has no DCS branch. A player is keyed by their DCS UCID; their time on the server
 * inside the window comes back as minutes, so make-ups work as they do for CRCON. Dragnet's forum name and milpac id
 * for a player ride along as hints only ({@see CrconPlayer::$hintForumName}): resolution still goes through
 * `trooper_game_identities` alone (AD-19).
 *
 * A player whose time in the window is under `min_seconds` (`DRAGNET_MIN_SECONDS`) is left out: someone who joined and
 * left at once is noise, not attendance. The roll call's own presence minimum still applies on top.
 *
 * **Never a short list.** Dragnet copies each server's sessions in on a schedule of its own, so its answer says how far
 * it has read (`ingested_until`). A window that ends after that point raises {@see DragnetUnavailable} (`behind`): the
 * capture is left for a later "Try again" instead of reading as "nobody came".
 *
 * **Read-only by construction** (proposal §9.4): the connector refuses anything but GET under the configured base, and
 * the token reaches this class only through injected config (AD-23). Every failure leaves through
 * {@see DragnetUnavailable}. The endpoint contract is in docs/operations.md, "DCS Dragnet".
 */
class DragnetApi
{
    /** The most players one answer may hold: a DCS server seats far fewer, so more means the answer is not what we asked. */
    private const MAX_PLAYERS = 1000;

    /** The longest forum name kept as a hint. */
    private const HINT_LENGTH = 100;

    private ?DragnetConnector $connector = null;

    /**
     * `?array`: `config('services.dragnet')` is null if the block is missing, and a TypeError at container resolution
     * would fire before any caller's guard exists.
     *
     * @param  array{base_url?: string|null, api_key?: string|null, min_seconds?: int|string|null}|null  $config
     */
    public function __construct(private readonly ?array $config = []) {}

    /**
     * Who was on the DCS server `$server` (its name as Dragnet records it, one an Admin selected, #389) at any point in
     * `[$start, $end]`, one entry per UCID, with their minutes on it inside the window.
     *
     * @throws DragnetUnavailable when Dragnet cannot be read, or has not read the server up to `$end` yet
     */
    public function fetchPresence(DateTimeInterface $start, DateTimeInterface $end, string $server): CrconPresence
    {
        $windowStart = DateTimeImmutable::createFromInterface($start)->setTimezone(new DateTimeZone('UTC'));
        $windowEnd = DateTimeImmutable::createFromInterface($end)->setTimezone(new DateTimeZone('UTC'));

        if ($windowEnd < $windowStart) {
            throw DragnetUnavailable::malformed('the practice window ends before it starts');
        }

        [$baseUrl, $token] = $this->settings();
        $server = trim($server);

        if ($server === '') {
            throw DragnetUnavailable::misconfigured('the server is empty');
        }

        $payload = $this->send($baseUrl, $token, new FetchPresenceRequest($server, $windowStart, $windowEnd));

        if (array_key_exists('server', $payload) && $payload['server'] !== $server) {
            throw DragnetUnavailable::malformed('the answer was for another server');
        }

        $ingestedUntil = $this->moment($payload['ingested_until'] ?? null)
            ?? throw DragnetUnavailable::malformed('no usable `ingested_until`');

        if ($ingestedUntil < $windowEnd) {
            throw DragnetUnavailable::behind($ingestedUntil);
        }

        $players = $payload['players'] ?? null;

        if (! is_array($players) || ($players !== [] && ! array_is_list($players))) {
            throw DragnetUnavailable::malformed('no `players` list in the body');
        }

        if (count($players) > self::MAX_PLAYERS) {
            throw DragnetUnavailable::malformed('more players than a server holds');
        }

        $windowSeconds = $windowEnd->getTimestamp() - $windowStart->getTimestamp();
        $minSeconds = max(0, (int) ($this->config['min_seconds'] ?? 1));

        /** @var array<string, array{name: string, ucid: string, seconds: int, forum: string|null, milpac: int|null}> $byUcid */
        $byUcid = [];

        foreach ($players as $row) {
            if (! is_array($row)) {
                throw DragnetUnavailable::malformed('a player entry was not an object');
            }

            $ucid = is_string($row['ucid'] ?? null) ? trim($row['ucid']) : '';

            if ($ucid === '') {
                throw DragnetUnavailable::malformed('a player carried no `ucid`');
            }

            $seconds = $row['seconds'] ?? null;

            // Counting a player whose time is unusable as present, or as absent, would both be a guess.
            if (! is_int($seconds) || $seconds < 0) {
                throw DragnetUnavailable::malformed('a player carried no usable `seconds`');
            }

            $key = mb_strtolower($ucid);
            $name = is_string($row['name'] ?? null) ? trim($row['name']) : '';

            // One entry per UCID is the contract; a repeat is added up, never past the window, rather than refused.
            if (isset($byUcid[$key])) {
                $byUcid[$key]['seconds'] = min($windowSeconds, $byUcid[$key]['seconds'] + $seconds);

                continue;
            }

            $byUcid[$key] = [
                'name' => $name !== '' ? $name : $ucid,
                'ucid' => $ucid,
                'seconds' => min($windowSeconds, $seconds),
                'forum' => $this->forumHint($row['forum_name'] ?? null),
                'milpac' => $this->milpacHint($row['milpac_id'] ?? null),
            ];
        }

        $present = [];

        foreach ($byUcid as $player) {
            if ($player['seconds'] < $minSeconds) {
                continue;
            }

            $present[] = new CrconPlayer($player['name'], $player['ucid'], null, intdiv($player['seconds'], 60), $player['forum'], $player['milpac']);
        }

        return new CrconPresence($present, $windowStart, $windowEnd, CarbonImmutable::now()->toDateTimeImmutable());
    }

    /**
     * The DCS servers Dragnet records attendance for, by the name it records them under (#389).
     *
     * @return list<ListedServer>
     *
     * @throws DragnetUnavailable when Dragnet cannot be read for any reason
     */
    public function listServers(): array
    {
        [$baseUrl, $token] = $this->settings();
        $servers = $this->send($baseUrl, $token, new ListServersRequest)['servers'] ?? null;

        if (! is_array($servers) || ($servers !== [] && ! array_is_list($servers))) {
            throw DragnetUnavailable::malformed('no `servers` list in the body');
        }

        /** @var array<string, ListedServer> $byId */
        $byId = [];

        foreach ($servers as $server) {
            $id = is_array($server) ? ($server['id'] ?? null) : null;

            if (! is_string($id) || trim($id) === '') {
                throw DragnetUnavailable::malformed('a server carried no id');
            }

            $id = trim($id);
            $name = $server['name'] ?? null;
            $byId[$id] ??= new ListedServer($id, is_string($name) && trim($name) !== '' ? trim($name) : $id);
        }

        return array_values($byId);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function settings(): array
    {
        $token = $this->config['api_key'] ?? null;

        if (! is_string($token) || trim($token) === '') {
            throw DragnetUnavailable::misconfigured('DRAGNET_API_KEY is empty');
        }

        $baseUrl = $this->config['base_url'] ?? null;

        if (! is_string($baseUrl) || trim($baseUrl) === '') {
            throw DragnetUnavailable::misconfigured('DRAGNET_BASE_URL is empty');
        }

        return [trim($baseUrl), $token];
    }

    /**
     * Send one request and return its JSON object.
     *
     * @return array<string, mixed>
     */
    private function send(string $baseUrl, #[\SensitiveParameter] string $token, Request $request): array
    {
        try {
            $response = $this->connector($baseUrl, $token)->send($request);
        } catch (DragnetRequestRefused $e) {
            throw $e;
        } catch (Throwable $e) {
            // Broad on purpose: transport errors and PSR-7 URI errors for a malformed base URL must both leave as the
            // typed failure, never as a raw exception.
            throw DragnetUnavailable::unreachable($e);
        }

        if ($response->failed()) {
            throw DragnetUnavailable::httpError($response->status());
        }

        try {
            $payload = $response->json();
        } catch (Throwable) {
            // A valid JSON scalar raises a TypeError inside Saloon, not a JsonException.
            throw DragnetUnavailable::malformed('the body was not JSON');
        }

        if (! is_array($payload) || ($payload !== [] && array_is_list($payload))) {
            throw DragnetUnavailable::malformed('the body was not a JSON object');
        }

        return $payload;
    }

    private function forumHint(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, self::HINT_LENGTH);
    }

    private function milpacHint(mixed $value): ?int
    {
        if (is_string($value) && ctype_digit(trim($value))) {
            $value = (int) trim($value);
        }

        return is_int($value) && $value > 0 ? $value : null;
    }

    private function moment(mixed $value): ?DateTimeImmutable
    {
        // ISO-8601 only; DateTimeImmutable alone would also accept "now" or "2024".
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', trim($value))) {
            return null;
        }

        try {
            return (new DateTimeImmutable(trim($value)))->setTimezone(new DateTimeZone('UTC'));
        } catch (Throwable) {
            return null;
        }
    }

    private function connector(string $baseUrl, #[\SensitiveParameter] string $token): DragnetConnector
    {
        return $this->connector ??= new DragnetConnector($baseUrl, $token);
    }
}
