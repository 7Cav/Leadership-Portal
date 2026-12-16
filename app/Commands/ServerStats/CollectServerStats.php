<?php

namespace App\Commands\ServerStats;

use App\Commands\Capture\CaptureServer;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\CaptureSourceUnavailable;
use App\Integration\Crcon\Data\CrconPresence;
use App\Repositories\GameRepository;
use App\Repositories\ServerStatsRepository;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The hourly read behind the Server stats page: who was on every selected game server, public and training, in each
 * whole hour ({@see CaptureSources::statsFor()}), stored one row per player and hour. Run by
 * `portal:collect-server-stats` a few minutes past every hour.
 *
 * Each run reads the hours of the last `portal.server_stats.catch_up_hours` that a server has no successful read for,
 * oldest first, so an hour that failed, or was missed while the scheduler was down, is filled in later. A server whose
 * sources all fail is recorded as failed for that hour and left alone until the next run, so an outage costs one call
 * per server, not one per missed hour. A server none of whose sources have their credentials set is skipped without a
 * record: it is not set up, not down. Reading changes nothing on any server (the seams are read-only, proposal §9.4).
 */
class CollectServerStats
{
    public function __construct(
        private readonly CaptureSources $sources,
        private readonly GameRepository $games,
        private readonly ServerStatsRepository $stats,
    ) {}

    /**
     * Read what is due at `$now`.
     *
     * @return array{read: int, failed: int, skipped: list<string>}
     */
    public function at(DateTimeInterface $now): array
    {
        $now = CarbonImmutable::instance($now)->utc();
        $lastHour = $now->startOfHour()->subHour();
        $catchUp = max(1, min(47, (int) config('portal.server_stats.catch_up_hours', 6)));
        $firstHour = $lastHour->subHours($catchUp - 1);
        $result = ['read' => 0, 'failed' => 0, 'skipped' => []];

        foreach ($this->games->all() as $game) {
            if ($game->isRetired()) {
                continue;
            }

            foreach ($this->sources->statsFor($game) as $server) {
                if ($server->gameServerId === null) {
                    continue;
                }

                if ($server->configuredSources() === []) {
                    $result['skipped'][] = "{$server->label}: credentials not set";

                    continue;
                }

                $done = array_flip($this->stats->readHours($server->gameServerId, $firstHour));

                for ($hour = $firstHour; $hour->lessThanOrEqualTo($lastHour); $hour = $hour->addHour()) {
                    if (isset($done[$hour->format('Y-m-d H:00:00')])) {
                        continue;
                    }

                    [$presence, $reason] = $this->read($server, $hour);

                    $this->stats->recordHour($server->gameServerId, $game->id, $hour, $presence === null ? null : array_map(fn ($player) => [
                        'platform_id' => $player->platformId,
                        'id_source' => $player->idSource,
                        'player_name' => $player->playerName,
                        'minutes' => $player->minutes,
                    ], $presence->players), $reason, $now);

                    if ($presence === null) {
                        $result['failed']++;

                        break;
                    }

                    $result['read']++;
                }
            }
        }

        return $result;
    }

    /**
     * One hour of one server, through its sources in order: the first that answers, or null with the last failure.
     *
     * @return array{0: ?CrconPresence, 1: ?string}
     */
    private function read(CaptureServer $server, CarbonImmutable $hour): array
    {
        $reason = null;
        foreach ($server->configuredSources() as $source) {
            try {
                return [($source->fetch)($hour->toDateTimeImmutable(), $hour->addHour()->subSecond()->toDateTimeImmutable()), null];
            } catch (CaptureSourceUnavailable $e) {
                $reason = $e->getMessage();
            }
        }

        return [null, $reason];
    }
}
