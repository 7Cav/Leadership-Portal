<?php

use App\Commands\Capture\CaptureSectionPractice;
use App\Commands\Capture\CaptureSectionPracticeHandler;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\TelemetryCredentials;
use App\Integration\BattleMetrics\BattleMetricsApi;
use App\Integration\Crcon\CrconApi;
use App\Integration\Nightwatch\NightwatchApi;
use App\Models\Attendance;
use App\Models\Game;
use App\Models\GameServer;
use App\Models\SectionPractice;
use App\Models\TelemetryInterface;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\GameServerRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

// #178 (7.17): Squad is read through the BattleMetrics seam by EOS ID, from the training servers an Admin selected for
// it. Real seam, Saloon-faked with the shape BattleMetrics answers in, invented players and IDs.

const SQUAD_SESSIONS = 'bm.test/servers/5550001/relationships/sessions*';

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 20:00:00', 'UTC'));
    $this->section = Unit::factory()->create(['type' => UnitType::Section]);
    $this->practice = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => '2026-10-03 00:00:00']);
    $this->squad = Game::factory()->create(['slug' => 'squad', 'name' => 'Squad', 'id_kinds' => ['EOS ID', 'Steam ID'], 'interface' => TelemetryInterface::BattleMetrics]);
    GameServer::factory()->trainingFor($this->squad->id)->create(['interface' => TelemetryInterface::BattleMetrics, 'external_id' => '5550001', 'name' => 'Squad training']);

    $crcon = ['base_url' => 'https://crcon.example.test', 'api_key' => null];
    $bm = ['base_url' => 'https://bm.test', 'api_key' => 'test-key'];
    $nw = ['base_url' => 'https://nw.test/api/public/stats', 'api_key' => null];
    app()->instance(CaptureSources::class, CaptureSources::default(new CrconApi($crcon), new BattleMetricsApi($bm), $crcon, $bm, new NightwatchApi($nw), $nw, app(GameServerRepository::class), new TelemetryCredentials(['crcon' => $crcon, 'battlemetrics' => $bm, 'nightwatch' => $nw])));
});

afterEach(fn () => Carbon::setTestNow());

function captureSquad(object $test)
{
    return app(CaptureSectionPracticeHandler::class)->handle(new CaptureSectionPractice(
        $test->practice->id,
        $test->squad->id,
        CarbonImmutable::parse('2026-10-08 18:00:00', 'UTC')->toDateTimeImmutable(),
        CarbonImmutable::parse('2026-10-08 19:30:00', 'UTC')->toDateTimeImmutable(),
        'system',
    ));
}

/** One BattleMetrics session, as `relationships/sessions` lists it. */
function squadSession(string $playerId, string $name, string $start, ?string $stop): array
{
    return [
        'type' => 'session',
        'id' => "sess-{$playerId}",
        'attributes' => ['start' => $start, 'stop' => $stop, 'firstTime' => false, 'name' => $name, 'private' => false],
        'relationships' => [
            'player' => ['data' => ['type' => 'player', 'id' => $playerId]],
            'server' => ['data' => ['type' => 'server', 'id' => '5550001']],
        ],
    ];
}

/** One identifier BattleMetrics includes with the sessions. */
function squadIdentifier(string $playerId, string $type, string $value): array
{
    return [
        'type' => 'identifier',
        'id' => "{$type}-{$playerId}",
        'attributes' => ['type' => $type, 'identifier' => $value, 'lastSeen' => '2026-10-08T19:00:00.000Z', 'private' => false, 'metadata' => null],
        'relationships' => ['player' => ['data' => ['type' => 'player', 'id' => $playerId]]],
    ];
}

it('captures a Squad practice by EOS ID, and by Steam ID for a player BattleMetrics knows only by that', function () {
    $byEos = Trooper::factory()->create(['primary_section_id' => $this->section->id]);
    TrooperGameIdentity::factory()->create(['trooper_id' => $byEos->id, 'game_id' => $this->squad->id, 'platform_id' => '0002aaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'id_kind' => 'EOS ID']);
    $bySteam = Trooper::factory()->create(['primary_section_id' => $this->section->id]);
    TrooperGameIdentity::factory()->create(['trooper_id' => $bySteam->id, 'game_id' => $this->squad->id, 'platform_id' => '76561190000000222', 'id_kind' => 'Steam ID']);

    MockClient::global([
        SQUAD_SESSIONS => MockResponse::make([
            'data' => [
                squadSession('101', '=7Cav= Alpha', '2026-10-08T17:55:00.000Z', '2026-10-08T19:20:00.000Z'),
                squadSession('102', 'Bravo', '2026-10-08T18:10:00.000Z', null),
                squadSession('103', 'Charlie', '2026-10-08T18:30:00.000Z', '2026-10-08T18:50:00.000Z'),
            ],
            'included' => [
                // Alpha has both IDs: the EOS ID is the one read.
                squadIdentifier('101', 'steamID', '76561190000000111'),
                squadIdentifier('101', 'eosID', '0002aaaaaaaaaaaaaaaaaaaaaaaaaaaa'),
                squadIdentifier('101', 'name', '=7Cav= Alpha'),
                // Bravo is known only by a Steam ID.
                squadIdentifier('102', 'steamID', '76561190000000222'),
            ],
            'links' => [],
        ]),
        // Charlie came with no ID at all, and their own record has none either.
        'bm.test/players/*' => MockResponse::make(['data' => ['type' => 'player', 'id' => '103'], 'included' => []]),
    ]);

    $result = captureSquad($this);
    $practice = $this->practice->fresh();

    expect($result->captured)->toBeTrue()
        ->and($practice->capture_source)->toBe('battlemetrics')
        ->and($practice->server_ref)->toBe('battlemetrics:5550001')
        ->and(array_column($result->matched, 'trooperId'))->toBe([$byEos->id, $bySteam->id])
        ->and(array_map(fn ($player) => $player->platformId, $result->unmatched))->toBe(['103'])
        ->and(Attendance::query()->count())->toBe(2);
});

it('captures an empty Squad practice as an empty success, not a failure', function () {
    MockClient::global([SQUAD_SESSIONS => MockResponse::make(['data' => [], 'included' => [], 'links' => []])]);

    $result = captureSquad($this);

    expect($result->captured)->toBeTrue()
        ->and($result->seen())->toBe(0)
        ->and($this->practice->fresh()->captured_at)->not->toBeNull();
});

it('leaves a Squad practice un-captured when BattleMetrics cannot be read', function () {
    MockClient::global([SQUAD_SESSIONS => MockResponse::make(['errors' => [['status' => '503']]], 503)]);

    $result = captureSquad($this);

    expect($result->captured)->toBeFalse()
        ->and($this->practice->fresh()->captured_at)->toBeNull()
        ->and(Attendance::query()->count())->toBe(0);
});
