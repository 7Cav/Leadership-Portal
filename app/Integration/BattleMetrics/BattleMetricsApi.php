<?php

namespace App\Integration\BattleMetrics;

use App\Integration\BattleMetrics\Requests\FetchPlayerRequest;
use App\Integration\BattleMetrics\Requests\FetchServerSessionsRequest;
use App\Integration\BattleMetrics\Requests\ListRconServersRequest;
use App\Integration\Crcon\Data\CrconPlayer;
use App\Integration\Crcon\Data\CrconPresence;
use App\Integration\ListedServer;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Facades\Log;
use Saloon\Http\Request;
use Throwable;

/**
 * The single door out to BattleMetrics (AD-3). A CommandHandler (the 7.5 capture run) calls
 * this; it owns the connector and request so no HTTP client to BattleMetrics exists anywhere
 * else. The Arma Reforger practice source, and the fallback for HLL when CRCON is down.
 *
 * Returns the **same presence DTO as the CRCON seam** ({@see CrconPresence}, built from
 * {@see CrconPlayer}) so the capture run treats both sources uniformly with no per-source
 * branch. Which source an HLL practice uses is the orchestrator's choice, not this seam's.
 *
 * **Read-only by construction** (proposal §9.4): the request classes are a session-history GET, one player's record
 * (#1004) and the listing of the key's own servers (#389). The key reaches this class only via injected config (AD-23).
 *
 * **Every failure leaves through {@see BattleMetricsUnavailable}** — unreachable, timeout, HTTP
 * error, bad key, malformed body, missing config. An empty presence therefore always means
 * "BattleMetrics answered and nobody was there", never "we could not ask".
 */
class BattleMetricsApi
{
    /** Safety valve on pagination so an upstream that never stops paging cannot loop forever. */
    private const MAX_PAGES = 50;

    /**
     * The identifier types that are a game ID, in the order a read takes them when its caller names none (#1004): the
     * Steam ID, the Reforger ID, the BattlEye ID, the PlayFab ID. A caller narrows this to the types its game can hold
     * (`$idTypes`, an EOS ID for a game read by it). A player with none of the types asked for falls back to the
     * BattleMetrics player id, which is stable but BattleMetrics-specific: that player is marked
     * {@see CrconPlayer::BATTLEMETRICS_PLAYER}, since the number is not a game ID.
     */
    public const DEFAULT_ID_TYPES = ['steamID', 'reforgerUUID', 'BEGUID', 'playFabID'];

    /** Every identifier type a caller may ask for. */
    public const ID_TYPES = ['steamID', 'reforgerUUID', 'eosID', 'BEGUID', 'playFabID'];

    /** The most players whose looked-up IDs are kept; past it the cache starts again, so a worker never grows without end. */
    private const MAX_CACHED_PLAYERS = 5000;

    /** How long a player looked up with no game ID is not asked about again, in seconds: their record may gain one. */
    private const NO_ID_TTL = 6 * 3600;

    /** How long lookups stay off after BattleMetrics was down, limited the key or refused it, in seconds. */
    private const LOOKUP_PAUSE = 600;

    /**
     * The game IDs each looked-up player's own record gave (#1004), type => ID, null for none, with when it was asked.
     * Kept on the singleton, so a run that reads a server day by day asks about a player once.
     *
     * @var array<string, array{0: array<string, string>|null, 1: int}>
     */
    private array $lookedUp = [];

    /** Until when no player is looked up (a Unix time): the session reads, which must answer, keep the key's quota. */
    private int $lookupsPausedUntil = 0;

    private ?BattleMetricsConnector $connector = null;

    /**
     * `?array`: `config('services.battlemetrics')` is null if the block is missing, and a
     * TypeError at container resolution would fire before any caller's guard exists.
     *
     * @param  array{base_url?: string|null, api_key?: string|null, server_id?: string|null}|null  $config
     */
    public function __construct(private readonly ?array $config = []) {}

    /**
     * Who was on the server at any point in `[$start, $end]`, one entry per platform id. `$serverId` names the server
     * (one an Admin selected, #389); omitted, it is the env's `BATTLEMETRICS_SERVER_ID`.
     *
     * `$idTypes` are the identifier types a player is read by, in order ({@see self::ID_TYPES}; null for
     * {@see self::DEFAULT_ID_TYPES}): only those the caller's game can hold, so no ID of another kind is ever taken for
     * one of its own (#1004). `$lookUp` false never asks a player's own record, for a caller that has no use for an ID
     * found there.
     *
     * @param  list<string>|null  $idTypes
     *
     * @throws BattleMetricsUnavailable when BattleMetrics cannot be read for any reason
     */
    public function fetchPresence(DateTimeInterface $start, DateTimeInterface $end, ?string $serverId = null, ?array $idTypes = null, bool $lookUp = true): CrconPresence
    {
        $windowStart = DateTimeImmutable::createFromInterface($start)->setTimezone(new DateTimeZone('UTC'));
        $windowEnd = DateTimeImmutable::createFromInterface($end)->setTimezone(new DateTimeZone('UTC'));

        if ($windowEnd < $windowStart) {
            throw BattleMetricsUnavailable::malformed('the practice window ends before it starts');
        }

        [$baseUrl, $apiKey] = $this->settings();
        $serverId = $serverId === null ? $this->configuredServerId() : trim($serverId);

        if ($serverId === '') {
            throw BattleMetricsUnavailable::misconfigured('the server id is empty');
        }

        $baseHost = parse_url($baseUrl, PHP_URL_HOST);

        // Resolved only after paging: a player's identifier may arrive on a different page than
        // their session, and resolving early would split one player across two ids.
        /** @var array<string, string> $names player id => first name seen */
        $names = [];
        /** @var array<string, array<string, string>> $identifiers */
        $identifiers = [];
        $nextQuery = null;
        $complete = false;

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $payload = $this->fetchPage($baseUrl, $apiKey, new FetchServerSessionsRequest($serverId, $windowStart, $windowEnd, $nextQuery));

            foreach ($this->identifiersByPlayer($payload['included'] ?? []) as $playerId => $found) {
                $identifiers[$playerId] = [...($identifiers[$playerId] ?? []), ...$found];
            }

            foreach ($payload['data'] as $session) {
                if (! is_array($session)) {
                    throw BattleMetricsUnavailable::malformed('a session entry was not an object');
                }

                $attributes = $session['attributes'] ?? null;

                if (! is_array($attributes)) {
                    throw BattleMetricsUnavailable::malformed('a session carried no attributes');
                }

                if (! $this->overlaps($attributes, $windowStart, $windowEnd)) {
                    continue;
                }

                $playerId = $session['relationships']['player']['data']['id'] ?? null;

                if (! is_string($playerId) && ! is_int($playerId)) {
                    throw BattleMetricsUnavailable::malformed('a session carried no player');
                }

                $name = $attributes['name'] ?? null;
                $names[(string) $playerId] ??= is_string($name) ? trim($name) : '';
            }

            $nextQuery = $this->nextQuery($payload, $baseHost, $nextQuery);

            if ($nextQuery === null) {
                $complete = true;
                break;
            }
        }

        // A truncated list would under-report attendance, so it is a failure, not a short answer.
        if (! $complete) {
            throw BattleMetricsUnavailable::malformed('the session history did not finish paging');
        }

        /** @var array<string, CrconPlayer> $byPlatformId */
        $byPlatformId = [];

        // BattleMetrics does not always include a player's game ID with their sessions (#1004), while the player's own
        // record has it: ask that record, once per player, before falling back to the BattleMetrics number.
        $order = array_values(array_intersect($idTypes ?? self::DEFAULT_ID_TYPES, self::ID_TYPES));

        foreach ($names as $playerId => $name) {
            $playerId = (string) $playerId;

            if ($lookUp && $order !== [] && $this->gameId($identifiers[$playerId] ?? [], $order) === null
                && ($found = $this->lookUpGameIds($baseUrl, $apiKey, $playerId)) !== null) {
                $identifiers[$playerId] = [...($identifiers[$playerId] ?? []), ...$found];
            }

            $platformId = $this->gameId($identifiers[$playerId] ?? [], $order) ?? $playerId;
            $idSource = $platformId === (string) $playerId ? CrconPlayer::BATTLEMETRICS_PLAYER : null;
            $byPlatformId[$platformId] ??= new CrconPlayer($name !== '' ? $name : $platformId, $platformId, $idSource);
        }

        return new CrconPresence(array_values($byPlatformId), $windowStart, $windowEnd, CarbonImmutable::now()->toDateTimeImmutable());
    }

    /**
     * The servers the API key has RCON access to, which are the regiment's own (#389), by id and name.
     *
     * @return list<ListedServer>
     *
     * @throws BattleMetricsUnavailable when BattleMetrics cannot be read for any reason
     */
    public function listServers(): array
    {
        [$baseUrl, $apiKey] = $this->settings();
        $baseHost = parse_url($baseUrl, PHP_URL_HOST);

        /** @var array<string, ListedServer> $byId */
        $byId = [];
        $nextQuery = null;

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $payload = $this->fetchPage($baseUrl, $apiKey, new ListRconServersRequest($nextQuery));

            foreach ($payload['data'] as $server) {
                $id = is_array($server) ? ($server['id'] ?? null) : null;
                $name = is_array($server) ? ($server['attributes']['name'] ?? null) : null;

                if ((! is_string($id) && ! is_int($id)) || trim((string) $id) === '') {
                    throw BattleMetricsUnavailable::malformed('a server carried no id');
                }

                $id = trim((string) $id);
                $byId[$id] ??= new ListedServer($id, is_string($name) && trim($name) !== '' ? trim($name) : "BattleMetrics server {$id}");
            }

            $nextQuery = $this->nextQuery($payload, $baseHost, $nextQuery);

            if ($nextQuery === null) {
                return array_values($byId);
            }
        }

        // A short listing would hide a server from the Admin, so it is a failure, not a short answer.
        throw BattleMetricsUnavailable::malformed('the server listing did not finish paging');
    }

    /**
     * The query of the payload's `links.next`, or null on the last page.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $previous
     * @return array<string, mixed>|null
     */
    private function nextQuery(array $payload, mixed $baseHost, ?array $previous): ?array
    {
        $next = $payload['links']['next'] ?? null;

        if ($next === null || $next === '') {
            return null;
        }

        // The key rides every request, so never follow a pagination link off the API host.
        if (! is_string($next) || parse_url($next, PHP_URL_HOST) !== $baseHost) {
            throw BattleMetricsUnavailable::malformed('the next-page link left the BattleMetrics host');
        }

        parse_str((string) parse_url($next, PHP_URL_QUERY), $query);

        if ($query === $previous) {
            throw BattleMetricsUnavailable::malformed('the next-page link did not advance');
        }

        return $query;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function settings(): array
    {
        $apiKey = $this->config['api_key'] ?? null;

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw BattleMetricsUnavailable::misconfigured('BATTLEMETRICS_API_KEY is empty');
        }

        $baseUrl = $this->config['base_url'] ?? null;

        if (! is_string($baseUrl) || trim($baseUrl) === '') {
            throw BattleMetricsUnavailable::misconfigured('BATTLEMETRICS_BASE_URL is empty');
        }

        return [trim($baseUrl), $apiKey];
    }

    private function configuredServerId(): string
    {
        $serverId = $this->config['server_id'] ?? null;

        if (! is_string($serverId) || trim($serverId) === '') {
            throw BattleMetricsUnavailable::misconfigured('BATTLEMETRICS_SERVER_ID is empty');
        }

        return trim($serverId);
    }

    /**
     * @return array{data: array<int|string, mixed>, included?: mixed, links?: array<string, mixed>}
     */
    private function fetchPage(string $baseUrl, #[\SensitiveParameter] string $apiKey, Request $request): array
    {
        try {
            $response = $this->connector($baseUrl, $apiKey)->send($request);
        } catch (Throwable $e) {
            // Broad on purpose: transport errors and PSR-7 URI errors for a malformed base URL
            // must both leave as the typed failure, never as a raw exception.
            throw BattleMetricsUnavailable::unreachable($e);
        }

        if ($response->failed()) {
            throw BattleMetricsUnavailable::httpError($response->status());
        }

        try {
            $payload = $response->json();
        } catch (Throwable $e) {
            // A valid JSON scalar raises a TypeError inside Saloon, not a JsonException.
            throw BattleMetricsUnavailable::malformed('the body was not JSON');
        }

        if (! is_array($payload) || ! isset($payload['data']) || ! is_array($payload['data'])) {
            throw BattleMetricsUnavailable::malformed('no `data` list in the body');
        }

        if (isset($payload['links']) && ! is_array($payload['links'])) {
            throw BattleMetricsUnavailable::malformed('`links` was not an object');
        }

        return $payload;
    }

    /**
     * Index the included `identifier` resources by the BattleMetrics player they belong to.
     *
     * @return array<string, array<string, string>> player id => identifier type => identifier
     */
    private function identifiersByPlayer(mixed $included): array
    {
        $byPlayer = [];

        if (! is_array($included)) {
            return $byPlayer;
        }

        foreach ($included as $resource) {
            if (! is_array($resource) || ($resource['type'] ?? null) !== 'identifier') {
                continue;
            }

            $playerId = $resource['relationships']['player']['data']['id'] ?? null;
            $type = $resource['attributes']['type'] ?? null;
            $value = $resource['attributes']['identifier'] ?? null;

            if ((is_string($playerId) || is_int($playerId)) && is_string($type) && is_string($value) && trim($value) !== '') {
                $byPlayer[(string) $playerId][$type] ??= trim($value);
            }
        }

        return $byPlayer;
    }

    /**
     * The first game ID among one player's identifiers, in `$order`, or null for none.
     *
     * @param  array<string, string>  $identifiers  type => identifier for one player
     * @param  list<string>  $order  identifier types, from {@see self::ID_TYPES}
     */
    private function gameId(array $identifiers, array $order): ?string
    {
        foreach ($order as $type) {
            if (isset($identifiers[$type])) {
                return $identifiers[$type];
            }
        }

        return null;
    }

    /**
     * The game IDs on one player's own record (#1004), type => ID for every type in {@see self::ID_TYPES}, or null for
     * none. Only identifiers that name this player count. A found set is kept until the cache starts again, none for
     * {@see self::NO_ID_TTL}. A lookup that could not be made is logged and answers null: when BattleMetrics was down,
     * limited the key or refused it, every lookup stops for {@see self::LOOKUP_PAUSE}, so the session reads keep the
     * quota; a failure of this one player's record (gone, or answered for another player) is kept as none.
     *
     * @return array<string, string>|null
     */
    private function lookUpGameIds(string $baseUrl, #[\SensitiveParameter] string $apiKey, string $playerId): ?array
    {
        $now = CarbonImmutable::now()->getTimestamp();
        $cached = $this->lookedUp[$playerId] ?? null;

        if ($cached !== null && ($cached[0] !== null || $now - $cached[1] < self::NO_ID_TTL)) {
            return $cached[0];
        }

        if ($now < $this->lookupsPausedUntil) {
            return null;
        }

        try {
            $payload = $this->fetchPage($baseUrl, $apiKey, new FetchPlayerRequest($playerId));
        } catch (BattleMetricsUnavailable $e) {
            $pause = $e->reason === BattleMetricsFailureReason::Unreachable
                || in_array($e->status, [401, 403, 429], true) || ($e->status ?? 0) >= 500;

            Log::warning('A BattleMetrics player lookup failed; the player keeps the BattleMetrics number.', [
                'player' => $playerId, 'reason' => $e->reason->value, 'status' => $e->status, 'lookups_paused' => $pause,
            ]);

            if ($pause) {
                $this->lookupsPausedUntil = $now + self::LOOKUP_PAUSE;

                return null;
            }

            return $this->remember($playerId, null, $now);
        }

        $answered = $payload['data']['id'] ?? null;

        if ((! is_string($answered) && ! is_int($answered)) || (string) $answered !== $playerId) {
            Log::warning('BattleMetrics answered a player lookup for another player; the player keeps the BattleMetrics number.', [
                'player' => $playerId, 'answered' => is_scalar($answered) ? (string) $answered : null,
            ]);

            return $this->remember($playerId, null, $now);
        }

        $own = $this->identifiersByPlayer($payload['included'] ?? [])[$playerId] ?? [];

        return $this->remember($playerId, array_intersect_key($own, array_flip(self::ID_TYPES)) ?: null, $now);
    }

    /**
     * @param  array<string, string>|null  $found
     * @return array<string, string>|null
     */
    private function remember(string $playerId, ?array $found, int $now): ?array
    {
        if (count($this->lookedUp) >= self::MAX_CACHED_PLAYERS) {
            $this->lookedUp = [];
        }

        $this->lookedUp[$playerId] = [$found, $now];

        return $found;
    }

    /**
     * Whether a session overlapped the window. A session with no `stop` is still running, so it
     * overlaps anything after its start.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function overlaps(array $attributes, DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        $from = $this->moment($attributes['start'] ?? null);

        if ($from === null) {
            throw BattleMetricsUnavailable::malformed('a session carried no usable `start`');
        }

        $till = null;

        if (($attributes['stop'] ?? null) !== null) {
            $till = $this->moment($attributes['stop']);

            if ($till === null) {
                // Treating an unparseable end as "still running" would invent attendance.
                throw BattleMetricsUnavailable::malformed('a session carried an unusable `stop`');
            }
        }

        return $from <= $end && ($till === null || $till >= $start);
    }

    private function moment(mixed $value): ?DateTimeImmutable
    {
        // BattleMetrics emits ISO-8601; DateTimeImmutable alone would also accept "now" or "2024".
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:?\d{2})?$/', trim($value))) {
            return null;
        }

        try {
            return new DateTimeImmutable($value, new DateTimeZone('UTC'));
        } catch (Throwable) {
            return null;
        }
    }

    private function connector(string $baseUrl, #[\SensitiveParameter] string $apiKey): BattleMetricsConnector
    {
        return $this->connector ??= new BattleMetricsConnector($baseUrl, $apiKey);
    }
}
