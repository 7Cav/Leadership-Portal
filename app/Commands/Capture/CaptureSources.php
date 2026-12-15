<?php

namespace App\Commands\Capture;

use App\Integration\BattleMetrics\BattleMetricsApi;
use App\Integration\BattleMetrics\BattleMetricsUnavailable;
use App\Integration\Crcon\CrconApi;
use App\Integration\Crcon\CrconUnavailable;
use App\Integration\Dragnet\DragnetApi;
use App\Integration\Dragnet\DragnetFailureReason;
use App\Integration\Dragnet\DragnetRequestRefused;
use App\Integration\Dragnet\DragnetUnavailable;
use App\Integration\Nightwatch\NightwatchApi;
use App\Integration\Nightwatch\NightwatchFailureReason;
use App\Integration\Nightwatch\NightwatchRequestRefused;
use App\Integration\Nightwatch\NightwatchUnavailable;
use App\Integration\Nightwatch\NightwatchWindowExpired;
use App\Models\Game;
use App\Models\GameServer;
use App\Models\IdKindFormat;
use App\Models\TelemetryInterface;
use App\Repositories\GameServerRepository;
use Closure;
use DateTimeImmutable;

/**
 * Which game servers a game's practice is captured from (#389), each with the sources that can answer for it.
 *
 * - A game an Admin has selected servers for reads **only its selected training servers**, each by its own
 *   interface, a CRCON one falling back to its BattleMetrics twin. Public servers are never read: they would credit
 *   troopers who were only playing publicly.
 * - A game with no selected server at all reads the **legacy env server** of its interface (#388): CRCON falling back
 *   to BattleMetrics, BattleMetrics, or Nightwatch. An install keeps its capture when it upgrades. Each env server is
 *   one game's ({@see self::LEGACY_GAMES}), so only that game reads it, and only while it keeps the interface it had: a
 *   game an Admin added or switched to another interface reads nothing until a training server is selected for it,
 *   never the server another game is played on.
 * - A game read by no interface (`none`) is not captured, whatever servers it has.
 *
 * - A staff member's public server hour reads the game's **selected public servers** ({@see publicFor()}), the same
 *   way, and never the training ones or the env server: it is not a practice capture.
 * - The server statistics read **every selected server of the game, training and public** ({@see statsFor()}), one
 *   hour at a time. Never the env server: the stats are kept per stored server.
 *
 * Adding a source (DCS 7.11) is one more interface, one more seam call here, and one more legacy entry — the handler
 * does not change.
 */
final class CaptureSources
{
    /**
     * The game each interface's env server is played on, by slug: the three games the install had before servers could
     * be selected (#388), with the interface each had. HLL's BattleMetrics fallback is part of its CRCON entry.
     */
    public const LEGACY_GAMES = [
        'crcon' => 'hll',
        'battlemetrics' => 'arma',
        'nightwatch' => 'wardogs',
    ];

    /**
     * @param  array<string, list<CaptureSource>>  $byInterface  the legacy env server's sources, keyed by {@see TelemetryInterface} value
     * @param  (Closure(Game): (list<CaptureServer>|null))|null  $selected  a game's selected training servers, or null when it has no selected server
     * @param  array<string, string>|null  $legacyGames  which game reads each interface's env server (interface value => slug); null lets any game read it
     * @param  (Closure(Game): list<CaptureServer>)|null  $public  a game's selected public servers
     * @param  (Closure(Game): list<CaptureServer>)|null  $stats  a game's selected servers of both types, for the server statistics
     */
    public function __construct(
        private readonly array $byInterface,
        private readonly ?Closure $selected = null,
        private readonly ?array $legacyGames = null,
        private readonly ?Closure $public = null,
        private readonly ?Closure $stats = null,
    ) {}

    /**
     * The production sources: the legacy env servers, and the selected servers stored by an Admin.
     *
     * @param  array<string, mixed>|null  $crconConfig
     * @param  array<string, mixed>|null  $battleMetricsConfig
     * @param  array<string, mixed>|null  $nightwatchConfig
     */
    public static function default(CrconApi $crcon, BattleMetricsApi $battleMetrics, ?array $crconConfig, ?array $battleMetricsConfig, NightwatchApi $nightwatch, ?array $nightwatchConfig, GameServerRepository $servers, TelemetryCredentials $credentials, ?DragnetApi $dragnet = null): self
    {
        $source = function (TelemetryInterface $interface, ?string $serverId, ?int $gameServerId, bool $configured, bool $noServer = false, ?array $idTypes = null, bool $lookUp = true) use ($crcon, $battleMetrics, $nightwatch, $dragnet, $crconConfig, $battleMetricsConfig, $nightwatchConfig): CaptureSource {
            return match ($interface) {
                TelemetryInterface::Crcon => new CaptureSource(
                    'crcon',
                    (string) (parse_url((string) ($crconConfig['base_url'] ?? ''), PHP_URL_HOST) ?: 'crcon'),
                    function (DateTimeImmutable $start, DateTimeImmutable $end) use ($crcon, $serverId) {
                        try {
                            return $crcon->fetchPresence($start, $end, $serverId);
                        } catch (CrconUnavailable $e) {
                            throw new CaptureSourceUnavailable(self::reason('crcon', $e->reason->value, $e->status), previous: $e);
                        }
                    },
                    $configured,
                    $gameServerId,
                    $noServer,
                ),
                TelemetryInterface::BattleMetrics => new CaptureSource(
                    'battlemetrics',
                    'battlemetrics:'.($serverId ?? (string) ($battleMetricsConfig['server_id'] ?? '')),
                    function (DateTimeImmutable $start, DateTimeImmutable $end) use ($battleMetrics, $serverId, $idTypes, $lookUp) {
                        try {
                            return $battleMetrics->fetchPresence($start, $end, $serverId, $idTypes, $lookUp);
                        } catch (BattleMetricsUnavailable $e) {
                            throw new CaptureSourceUnavailable(self::reason('battlemetrics', $e->reason->value, $e->status), previous: $e);
                        }
                    },
                    $configured,
                    $gameServerId,
                    $noServer,
                ),
                // A window past Nightwatch's retention is as unanswerable as an outage: same typed failure. A refused
                // request can only come from a NIGHTWATCH_BASE_URL outside /api/public/stats here, a deployment fault
                // that no retry fixes, so it is recorded as a misconfigured source instead of failing the job.
                TelemetryInterface::Nightwatch => new CaptureSource(
                    'nightwatch',
                    'nightwatch:'.($serverId ?? (string) ($nightwatchConfig['server_ids'] ?? '')),
                    function (DateTimeImmutable $start, DateTimeImmutable $end) use ($nightwatch, $serverId) {
                        try {
                            return $nightwatch->fetchPresence($start, $end, $serverId);
                        } catch (NightwatchUnavailable $e) {
                            throw new CaptureSourceUnavailable(self::reason('nightwatch', $e->reason->value, $e->status), previous: $e);
                        } catch (NightwatchWindowExpired $e) {
                            throw new CaptureSourceUnavailable("nightwatch: window expired ({$e->retentionHours}h retention)", previous: $e);
                        } catch (NightwatchRequestRefused $e) {
                            throw new CaptureSourceUnavailable('nightwatch: '.NightwatchFailureReason::Misconfigured->value, previous: $e);
                        }
                    },
                    $configured,
                    $gameServerId,
                    $noServer,
                ),
                // DCS Dragnet (#155) has no env server: only a selected server is read. Dragnet not yet caught up with the
                // window is as unanswerable as an outage, so a capture never stores a false empty.
                TelemetryInterface::Dragnet => new CaptureSource(
                    'dragnet',
                    'dragnet:'.($serverId ?? ''),
                    function (DateTimeImmutable $start, DateTimeImmutable $end) use ($dragnet, $serverId) {
                        if ($dragnet === null || $serverId === null) {
                            throw new CaptureSourceUnavailable('dragnet: '.DragnetFailureReason::Misconfigured->value);
                        }

                        try {
                            return $dragnet->fetchPresence($start, $end, $serverId);
                        } catch (DragnetUnavailable $e) {
                            throw new CaptureSourceUnavailable(self::reason('dragnet', $e->reason->value, $e->status), previous: $e);
                        } catch (DragnetRequestRefused $e) {
                            throw new CaptureSourceUnavailable('dragnet: '.DragnetFailureReason::Misconfigured->value, previous: $e);
                        }
                    },
                    $configured && $dragnet !== null,
                    $gameServerId,
                    $noServer,
                ),
                TelemetryInterface::None, TelemetryInterface::Impossible => throw new \LogicException("No source reads the `{$interface->value}` interface."),
            };
        };

        $crconSource = $source(TelemetryInterface::Crcon, null, null, self::filled($crconConfig, 'base_url', 'api_key'));
        // The env BattleMetrics and Nightwatch servers also need their server id(s): with the key set and no id, no server
        // is selected, which is not the same as missing credentials (#631). The env BattleMetrics server is Arma
        // Reforger's (any game ID), and as HLL's CRCON twin it reads a player by the Steam ID CRCON reports (#1004).
        $battleMetricsConfigured = self::filled($battleMetricsConfig, 'base_url', 'api_key', 'server_id');
        $battleMetricsNoServer = self::filled($battleMetricsConfig, 'base_url', 'api_key') && ! self::filled($battleMetricsConfig, 'server_id');
        $battleMetricsSource = $source(TelemetryInterface::BattleMetrics, null, null, $battleMetricsConfigured, $battleMetricsNoServer);
        $battleMetricsTwin = $source(TelemetryInterface::BattleMetrics, null, null, $battleMetricsConfigured, $battleMetricsNoServer, ['steamID']);
        $nightwatchSource = $source(TelemetryInterface::Nightwatch, null, null, self::filled($nightwatchConfig, 'base_url', 'api_key', 'server_ids'), self::filled($nightwatchConfig, 'base_url', 'api_key') && ! self::filled($nightwatchConfig, 'server_ids'));

        // An exhaustive `match`, so a new interface case without its sources fails here (and in CaptureSourcesTest)
        // instead of reading as "not configured" on every rollcall of a game that uses it.
        $byInterface = [];
        foreach (TelemetryInterface::cases() as $interface) {
            $byInterface[$interface->value] = match ($interface) {
                TelemetryInterface::Crcon => [$crconSource, $battleMetricsTwin],
                TelemetryInterface::BattleMetrics => [$battleMetricsSource],
                TelemetryInterface::Nightwatch => [$nightwatchSource],
                TelemetryInterface::Dragnet, TelemetryInterface::None, TelemetryInterface::Impossible => [],
            };
        }

        // A BattleMetrics read takes only the game IDs the game can hold (#1004, {@see self::battleMetricsIdTypes()}). A
        // public server's hour has no use for an ID BattleMetrics' own record holds, so it never asks for one.
        $serverSource = fn (GameServer $server, Game $game, bool $twin, bool $public) => $source(
            $server->interface, $server->external_id, $server->id, $credentials->areSet($server->interface), false,
            self::battleMetricsIdTypes($game, $twin), ! $public,
        );
        $captureServer = fn (GameServer $server, Game $game, bool $public = false) => new CaptureServer(
            $server->id,
            $server->name,
            [$serverSource($server, $game, false, $public), ...($server->fallback === null ? [] : [$serverSource($server->fallback, $game, true, $public)])],
        );

        return new self($byInterface, function (Game $game) use ($servers, $captureServer): ?array {
            if (! $servers->hasSelectedFor($game)) {
                return null;
            }

            return $servers->trainingServersFor($game)->map(fn (GameServer $server) => $captureServer($server, $game))->values()->all();
        }, self::LEGACY_GAMES, fn (Game $game): array => $servers->publicServersFor($game)->map(fn (GameServer $server) => $captureServer($server, $game, true))->values()->all(),
            // The server statistics only count who was on, so like a public hour they never ask for an ID record.
            fn (Game $game): array => $servers->trainingServersFor($game)->concat($servers->publicServersFor($game))->map(fn (GameServer $server) => $captureServer($server, $game, true))->values()->all());
    }

    /**
     * Every selected server of the game, training first, then public, each with its sources in order: what the
     * server statistics read each hour. Empty for a game read by no interface, or with no server selected.
     *
     * @return list<CaptureServer>
     */
    public function statsFor(Game $game): array
    {
        if (! $game->interface->reads() || $this->stats === null) {
            return [];
        }

        return ($this->stats)($game);
    }

    /**
     * The BattleMetrics identifier types a read for `$game` takes, in order (#1004): only IDs the game can hold, so none
     * is ever stored as a kind it is not.
     *
     * - A game read by its EOS ID ({@see Game::requiredIdKind()}: Squad, Hell Let Loose: Vietnam): the EOS ID first. On a
     *   BattleMetrics server of its own (Squad, #178), a game that also asks for a Steam ID takes it second: BattleMetrics
     *   may know a player only by their Steam ID, and that player is then found by the Steam ID a trooper linked, not
     *   given a BattleMetrics number nobody can link. A CRCON server's twin keeps the EOS ID alone, as CRCON does.
     * - A CRCON server's BattleMetrics twin: the Steam ID alone, the ID CRCON itself reports for a Steam player.
     * - A game whose every kind is free-form ({@see IdKindFormat} knows no shape for it) and none a console's, such as
     *   Arma Reforger's "Player ID": the Steam, Reforger, BattlEye and PlayFab IDs.
     * - Otherwise the Steam ID when the game takes one, else none.
     *
     * @return list<string>
     */
    public static function battleMetricsIdTypes(Game $game, bool $twin): array
    {
        if ($game->requiredIdKind() === Game::LOGGED_ID_KIND) {
            return ! $twin && self::asksForSteamId($game) ? ['eosID', 'steamID'] : ['eosID'];
        }

        if ($twin) {
            return ['steamID'];
        }

        $kinds = $game->id_kinds ?? [];
        $name = self::kindName(...);

        // Only a game whose every kind is free-form, and none a console's, holds any of them (Arma Reforger's "Player
        // ID"): next to a shaped kind, a BattlEye GUID would pass for an Epic ID, a PlayFab ID be stored as the default.
        $freeForm = $kinds !== [] && array_filter($kinds, fn (string $kind) => IdKindFormat::for($kind) !== null
            || in_array($name($kind), ['xboxid', 'playstationid'], true)) === [];

        if ($freeForm) {
            return BattleMetricsApi::DEFAULT_ID_TYPES;
        }

        return self::asksForSteamId($game) ? ['steamID'] : [];
    }

    /** Whether one of the game's kinds is a Steam ID, named as IdKindFormat names it: case and spaces ignored, "Steam ID" or "SteamID64". */
    private static function asksForSteamId(Game $game): bool
    {
        return array_filter($game->id_kinds ?? [], fn (string $kind) => in_array(self::kindName($kind), ['steamid', 'steamid64'], true)) !== [];
    }

    private static function kindName(string $kind): string
    {
        return strtolower(preg_replace('/\s+/', '', $kind) ?? '');
    }

    /**
     * The game's selected public servers, each with its sources in order: where a staff member's public server hour
     * is read. Empty for a game read by no interface, or with no public server selected.
     *
     * @return list<CaptureServer>
     */
    public function publicFor(Game $game): array
    {
        if (! $game->interface->reads() || $this->public === null) {
            return [];
        }

        return ($this->public)($game);
    }

    /**
     * The failure a source is recorded with: the typed reason, and for an HTTP error its status and what to check
     * (#632). Built only from the reason and the status, so no key, address or response body can reach it.
     */
    public static function reason(string $source, string $reason, ?int $status): string
    {
        if ($status === null) {
            return "{$source}: {$reason}";
        }

        $hint = match ($status) {
            401, 403 => ' The key was rejected.',
            404 => ' Check the server ID or address.',
            default => '',
        };

        return "{$source}: {$reason} (HTTP {$status}).{$hint}";
    }

    /** True when every named key is set: the legacy env server's check, which also needs its server id(s). */
    private static function filled(?array $config, string ...$keys): bool
    {
        foreach ($keys as $key) {
            if (blank($config[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether any server of the game has a source with its credentials set (AD-23). False means a capture would not
     * be attempted at all: no selected training server, no credentials, or a game read by no interface.
     */
    public function isConfigured(Game $game): bool
    {
        foreach ($this->for($game) as $server) {
            if ($server->configuredSources() !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The servers a capture of the game reads, in order. Every one must answer.
     *
     * @return list<CaptureServer>
     */
    public function for(Game $game): array
    {
        if (! $game->interface->reads()) {
            return [];
        }

        $selected = $this->selected === null ? null : ($this->selected)($game);

        if ($selected !== null) {
            return $selected;
        }

        if (! $this->ownsEnvServer($game)) {
            return [];
        }

        $legacy = $this->byInterface[$game->interface->value] ?? [];

        return $legacy === [] ? [] : [new CaptureServer(null, "{$game->name} server", $legacy)];
    }

    /**
     * Whether a capture of the game reads its interface's env server: it has no selected server, and the env server is
     * its own ({@see self::LEGACY_GAMES}). False for a game read by no interface.
     */
    public function readsEnvServer(Game $game): bool
    {
        return $game->interface->reads()
            && $this->ownsEnvServer($game)
            && ($this->selected === null || ($this->selected)($game) === null);
    }

    private function ownsEnvServer(Game $game): bool
    {
        return $this->legacyGames === null || ($this->legacyGames[$game->interface->value] ?? null) === $game->slug;
    }
}
