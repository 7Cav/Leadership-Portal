<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameServer;
use App\Repositories\GameRepository;
use App\Repositories\GameServerRepository;
use App\Repositories\ServerStatsRepository;
use App\Repositories\TrooperRepository;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Server stats: who plays on the regiment's game servers, public and training, from the hourly reads of
 * `portal:collect-server-stats`. For everyone who can sign in. Read-only, so there is no Command; reads
 * `ServerStatsRepository` directly.
 *
 * A player is shown by the name they were last seen under; a member also by their Cav name. A platform ID is never
 * sent to the page. "Hours" counts the hours a player was seen in, one per server and hour, so a source that only
 * knows who was there (BattleMetrics, Nightwatch) counts the same way as one that knows the minutes (CRCON).
 */
class ServerStatsController extends Controller
{
    /** The spans the page offers, in days; `all` is everything kept. */
    public const SPANS = ['7' => 7, '30' => 30, '90' => 90, 'all' => null];

    /** Rows in each top list. */
    public const TOP = 25;

    public function __construct(
        private readonly ServerStatsRepository $stats,
        private readonly GameRepository $games,
        private readonly GameServerRepository $servers,
        private readonly TrooperRepository $troopers,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'span' => ['nullable', 'in:'.implode(',', array_keys(self::SPANS))],
            'game' => ['nullable', 'integer'],
            'server' => ['nullable', 'integer'],
            'who' => ['nullable', 'in:all,members,guests'],
        ]);

        $span = $filters['span'] ?? '30';
        $who = $filters['who'] ?? 'all';
        $days = self::SPANS[$span];
        $now = CarbonImmutable::now('UTC');
        // A span of N days is today and the N - 1 days before it, whole UTC days, as the activity log reads them.
        $since = $days === null ? null : $now->startOfDay()->subDays($days - 1);

        $games = $this->games->all()->keyBy('id');
        $servers = $this->servers->all()->filter(fn (GameServer $server) => $server->selected && $server->game_id !== null);
        $gameId = isset($filters['game']) && $games->has((int) $filters['game']) ? (int) $filters['game'] : null;
        $server = isset($filters['server']) ? $servers->firstWhere('id', (int) $filters['server']) : null;
        $serverId = $server?->id;
        if ($server !== null && $gameId !== null && $server->game_id !== $gameId) {
            $serverId = null;
        }

        $top = $this->stats->topPlayers($since, $gameId, $serverId, $who, self::TOP);
        $troopers = $this->troopers->byIds(array_values(array_unique(array_filter(array_column($top, 'trooperId')))));
        $byHour = $this->stats->playersByHour($since, $gameId, $serverId);
        $lastReads = $this->stats->lastReads();
        $gamesWithServers = $servers->pluck('game_id')->unique()->all();

        return Inertia::render('ServerStats', [
            'filters' => ['span' => $span, 'game' => $gameId, 'server' => $serverId, 'who' => $who],
            'spans' => array_keys(self::SPANS),
            'games' => $games->filter(fn (Game $game) => in_array($game->id, $gamesWithServers, true))
                ->map(fn (Game $game) => ['id' => $game->id, 'name' => $game->name, 'abbreviation' => $game->abbreviation])->values(),
            'servers' => $servers->map(fn (GameServer $server) => [
                'id' => $server->id,
                'name' => $server->name,
                'gameId' => $server->game_id,
                'type' => $server->type->value,
                'lastRead' => $lastReads[$server->id] ?? null,
            ])->values(),
            'summary' => [...$this->stats->summary($since, $gameId, $serverId), 'peak' => $this->peak($byHour)],
            'top' => array_map(fn (array $row) => [
                'name' => $row['name'],
                'game' => $games->get($row['gameId'])?->abbreviation,
                'member' => $row['trooperId'] === null ? null : ($troopers->get($row['trooperId'])?->display_name ?? 'Member'),
                'hours' => $row['hours'],
                'days' => $row['days'],
                'minutes' => $row['minutes'],
                'lastSeen' => $row['lastSeen'],
            ], $top),
            'daily' => $this->stats->daily($since ?? $now->startOfDay()->subDays(89), $gameId, $serverId),
            'heatmap' => $this->heatmap($byHour),
            'enabled' => (bool) config('portal.server_stats.enabled'),
            'retentionDays' => (int) config('portal.server_stats.retention_days'),
        ]);
    }

    /**
     * The busiest hour read: when, and how many players were on the filtered servers together.
     *
     * @param  array<string, int>  $byHour
     * @return array{at: string, players: int}|null
     */
    private function peak(array $byHour): ?array
    {
        if ($byHour === []) {
            return null;
        }

        $players = max($byHour);
        $at = array_search($players, $byHour, true);

        return $players === 0 ? null : ['at' => CarbonImmutable::parse((string) $at, 'UTC')->toIso8601String(), 'players' => $players];
    }

    /**
     * The average players on at each UTC hour of each weekday (Monday first), over the hours read: 7 rows of 24, null
     * where no hour was read.
     *
     * @param  array<string, int>  $byHour
     * @return list<list<float|null>>
     */
    private function heatmap(array $byHour): array
    {
        $sum = array_fill(0, 7, array_fill(0, 24, 0));
        $count = array_fill(0, 7, array_fill(0, 24, 0));

        foreach ($byHour as $hour => $players) {
            $at = CarbonImmutable::parse($hour, 'UTC');
            $day = (int) $at->format('N') - 1; // ISO day number, Monday 1
            $sum[$day][$at->hour] += $players;
            $count[$day][$at->hour]++;
        }

        $grid = [];
        foreach ($sum as $day => $hours) {
            foreach ($hours as $hour => $total) {
                $grid[$day][$hour] = $count[$day][$hour] === 0 ? null : round($total / $count[$day][$hour], 1);
            }
        }

        return $grid;
    }
}
