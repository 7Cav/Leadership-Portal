<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\GameServer;
use App\Models\GameServerType;
use App\Models\TelemetryInterface;
use App\Models\TrooperGameIdentity;
use App\Repositories\ServerStatsRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\RefusesOutsideDevEnvironments;
use Illuminate\Database\Seeder;

/**
 * 30 days of made-up server stats for trying the Server stats page locally: an HLL public and training server, about
 * 120 regulars and drop-ins with a busy evening, the HLL identities already linked counted as members, and two hours
 * that could not be read. Seeded with a fixed random seed, so every run draws the same. Refuses to run outside local,
 * testing and e2e.
 */
class ServerStatsSeeder extends Seeder
{
    use RefusesOutsideDevEnvironments;

    public function run(ServerStatsRepository $stats): void
    {
        $this->refuseOutsideDevEnvironments();
        mt_srand(7);

        $hll = Game::query()->where('slug', 'hll')->firstOrFail();
        $public = GameServer::query()->firstOrCreate(
            ['interface' => TelemetryInterface::BattleMetrics, 'external_id' => 'stats-demo-public'],
            ['name' => '7Cav HLL Public #1', 'game_id' => $hll->id, 'type' => GameServerType::Public, 'selected' => true],
        );
        $training = GameServer::query()->firstOrCreate(
            ['interface' => TelemetryInterface::BattleMetrics, 'external_id' => 'stats-demo-training'],
            ['name' => '7Cav HLL Training', 'game_id' => $hll->id, 'type' => GameServerType::Training, 'selected' => true],
        );

        $members = TrooperGameIdentity::query()->where('game_id', $hll->id)->limit(30)->pluck('platform_id')->all();
        $players = [];
        foreach ($members as $i => $id) {
            $players[] = ['id' => $id, 'name' => "[7Cav] Member {$i}", 'keen' => mt_rand(20, 70) / 100];
        }
        for ($i = 1; $i <= 120; $i++) {
            $players[] = ['id' => (string) (76561198000000000 + $i), 'name' => "Player{$i}", 'keen' => $i <= 15 ? mt_rand(30, 60) / 100 : mt_rand(1, 15) / 100];
        }

        $end = CarbonImmutable::now('UTC')->startOfHour()->subHour();
        for ($hour = $end->subDays(30); $hour->lessThanOrEqualTo($end); $hour = $hour->addHour()) {
            // Busy from 1800Z to 0200Z, busier at the weekend.
            $evening = in_array($hour->hour, [18, 19, 20, 21, 22, 23, 0, 1, 2], true);
            $load = ($evening ? 0.8 : 0.2) * ($hour->isWeekend() ? 1.3 : 1.0);

            foreach ([$public, $training] as $server) {
                if ($hour->equalTo($end->subHours(5)) && $server->is($public)) {
                    $stats->recordHour($server->id, $hll->id, $hour, null, 'battlemetrics: unreachable', $hour->addMinutes(5));

                    continue;
                }
                $seen = [];
                foreach ($players as $player) {
                    $chance = $player['keen'] * $load * ($server->is($training) ? (str_starts_with($player['name'], '[7Cav]') ? 0.5 : 0.02) : 1);
                    if (mt_rand(0, 1000) / 1000 < $chance) {
                        $seen[] = ['platform_id' => $player['id'], 'id_source' => null, 'player_name' => $player['name'], 'minutes' => mt_rand(10, 60)];
                    }
                }
                $stats->recordHour($server->id, $hll->id, $hour, $seen, null, $hour->addMinutes(65));
            }
        }
    }
}
