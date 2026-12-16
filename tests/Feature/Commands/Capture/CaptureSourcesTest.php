<?php

use App\Commands\Capture\CaptureServer;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\CaptureSourceUnavailable;
use App\Commands\Capture\TelemetryCredentials;
use App\Integration\BattleMetrics\BattleMetricsApi;
use App\Integration\Crcon\CrconApi;
use App\Integration\Nightwatch\NightwatchApi;
use App\Models\Game;
use App\Models\GameServer;
use App\Models\GameServerType;
use App\Models\TelemetryInterface;
use App\Repositories\GameServerRepository;
use Carbon\CarbonImmutable;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

// 7.5 / #388 / #389: the servers a game's practice is read from, each with its sources in order. Unconfigured seams
// fail typed, without any HTTP.

function defaultSources(?array $crcon = null, ?array $bm = null, ?array $nw = null): CaptureSources
{
    $crcon ??= ['base_url' => 'https://crcon.example.test/path', 'api_key' => null];
    $bm ??= ['base_url' => 'https://bm.example.test', 'server_id' => '4242', 'api_key' => null];
    $nw ??= ['base_url' => 'https://nightwatch.example.test/api/public/stats', 'api_key' => null, 'server_ids' => 'srv-a'];

    return CaptureSources::default(
        new CrconApi($crcon), new BattleMetricsApi($bm), $crcon, $bm, new NightwatchApi($nw), $nw,
        app(GameServerRepository::class),
        new TelemetryCredentials(['crcon' => $crcon, 'battlemetrics' => $bm, 'nightwatch' => $nw]),
    );
}

/** @param list<CaptureServer> $servers */
function sourceNames(array $servers): array
{
    return array_map(fn (CaptureServer $server) => array_map(fn ($s) => $s->name, $server->sources), $servers);
}

describe('with no server selected for the game (the legacy env server)', function () {
    it('reads CRCON first for HLL with BattleMetrics as fallback, and BattleMetrics for Arma', function () {
        $sources = defaultSources();
        $hll = $sources->for(game('hll'));

        expect(sourceNames($hll))->toBe([['crcon', 'battlemetrics']])
            ->and($hll[0]->gameServerId)->toBeNull()
            ->and(sourceNames($sources->for(game('arma'))))->toBe([['battlemetrics']])
            ->and($hll[0]->sources[0]->serverRef)->toBe('crcon.example.test')
            ->and($hll[0]->sources[1]->serverRef)->toBe('battlemetrics:4242')
            ->and(sourceNames($sources->for(game('wardogs'))))->toBe([['nightwatch']])
            ->and($sources->for(game('wardogs'))[0]->sources[0]->serverRef)->toBe('nightwatch:srv-a');
    });

    it('reads an env server only for the game it belongs to, with the interface that game had', function () {
        $sources = defaultSources();

        expect($sources->readsEnvServer(game('hll')))->toBeTrue()
            ->and($sources->readsEnvServer(game('arma')))->toBeTrue()
            ->and($sources->readsEnvServer(game('wardogs')))->toBeTrue();
    });

    it('reads nothing for a game added or switched to an interface whose env server belongs to another game', function () {
        $sources = defaultSources(crcon: ['base_url' => 'https://crcon.test', 'api_key' => 'k'], bm: ['base_url' => 'https://bm.test', 'api_key' => 'k', 'server_id' => '4242']);
        $vietnam = game('hll-vietnam');
        $vietnam->interface = TelemetryInterface::Crcon;
        $squad = Game::factory()->create(['interface' => TelemetryInterface::Nightwatch]);
        $hll = game('hll');
        $hll->interface = TelemetryInterface::BattleMetrics;

        foreach ([$vietnam, $squad, $hll] as $game) {
            expect($sources->for($game))->toBe([])
                ->and($sources->isConfigured($game))->toBeFalse()
                ->and($sources->readsEnvServer($game))->toBeFalse();
        }
    });

    it('reads the selected server of a switched game once one is picked', function () {
        $vietnam = game('hll-vietnam');
        $vietnam->forceFill(['interface' => TelemetryInterface::Crcon])->save();
        $server = GameServer::factory()->trainingFor($vietnam->id)->create(['interface' => TelemetryInterface::Crcon, 'external_id' => 'crcon-vn']);

        $servers = defaultSources()->for($vietnam);

        expect(array_map(fn (CaptureServer $s) => $s->gameServerId, $servers))->toBe([$server->id])
            ->and(defaultSources()->readsEnvServer($vietnam))->toBeFalse();
    });

    it('translates each seam\'s typed failure into the source-agnostic one', function () {
        foreach ([...defaultSources()->for(game('hll'))[0]->sources, ...defaultSources()->for(game('wardogs'))[0]->sources] as $source) {
            $now = new DateTimeImmutable;

            expect(fn () => ($source->fetch)($now, $now))->toThrow(CaptureSourceUnavailable::class, "{$source->name}: misconfigured");
        }
    });

    it('is not configured while none of its interface\'s keys are set', function () {
        expect(defaultSources()->isConfigured(game('hll')))->toBeFalse()
            ->and(defaultSources(crcon: ['base_url' => 'https://crcon.test', 'api_key' => 'k'])->isConfigured(game('hll')))->toBeTrue();
    });
});

it('has no server, and so is not configured, for a game read by no interface, even with servers selected', function (TelemetryInterface $interface) {
    $none = Game::factory()->create(['interface' => $interface]);
    GameServer::factory()->trainingFor($none->id)->create();
    GameServer::factory()->create(['game_id' => $none->id, 'selected' => true, 'type' => GameServerType::Public]);

    expect(defaultSources()->for($none))->toBe([])
        ->and(defaultSources()->publicFor($none))->toBe([])
        ->and(defaultSources()->readsEnvServer($none))->toBeFalse()
        ->and(defaultSources()->isConfigured($none))->toBeFalse();
})->with([
    'none (not set up yet)' => [TelemetryInterface::None],
    'none (impossible)' => [TelemetryInterface::Impossible],
]);

describe('with servers selected for the game', function () {
    it('reads only its selected training servers, each by its own interface, a CRCON one with its BattleMetrics twin', function () {
        $twin = GameServer::factory()->create(['external_id' => '777', 'selected' => true]);
        $crcon = GameServer::factory()->trainingFor(game('hll')->id)->create(['interface' => TelemetryInterface::Crcon, 'external_id' => 'crcon', 'fallback_server_id' => $twin->id]);
        $bm = GameServer::factory()->trainingFor(game('hll')->id)->create(['external_id' => '888']);
        GameServer::factory()->create(['game_id' => game('hll')->id, 'selected' => true, 'type' => GameServerType::Public, 'external_id' => '999']);
        GameServer::factory()->create(['game_id' => game('hll')->id, 'selected' => false, 'type' => GameServerType::Training, 'external_id' => '555']);

        $servers = defaultSources()->for(game('hll'));

        expect(array_map(fn (CaptureServer $s) => $s->gameServerId, $servers))->toBe([$crcon->id, $bm->id])
            ->and(sourceNames($servers))->toBe([['crcon', 'battlemetrics'], ['battlemetrics']])
            ->and($servers[0]->sources[1]->serverRef)->toBe('battlemetrics:777')
            ->and($servers[0]->sources[1]->gameServerId)->toBe($twin->id)
            ->and($servers[1]->sources[0]->serverRef)->toBe('battlemetrics:888');
    });

    it('stops reading the legacy env server once any server is selected, even a public one', function () {
        GameServer::factory()->create(['game_id' => game('arma')->id, 'selected' => true, 'type' => GameServerType::Public]);
        $sources = defaultSources(bm: ['base_url' => 'https://bm.test', 'api_key' => 'k', 'server_id' => '4242']);

        expect($sources->for(game('arma')))->toBe([])
            ->and($sources->isConfigured(game('arma')))->toBeFalse();
    });

    it('is configured when the interface of one training server has its credentials, and marks the others unconfigured', function () {
        GameServer::factory()->trainingFor(game('arma')->id)->create();
        GameServer::factory()->trainingFor(game('arma')->id)->create(['interface' => TelemetryInterface::Nightwatch]);

        $sources = defaultSources(bm: ['base_url' => 'https://bm.test', 'api_key' => 'k']);
        $servers = $sources->for(game('arma'));

        expect($sources->isConfigured(game('arma')))->toBeTrue()
            ->and($servers[0]->configuredSources())->toHaveCount(1)
            ->and($servers[1]->configuredSources())->toBe([]);
    });

    it('leaves out a training server that is another\'s fallback: it is read only in that server\'s place', function () {
        $twin = GameServer::factory()->trainingFor(game('hll')->id)->create(['external_id' => '777']);
        $crcon = GameServer::factory()->trainingFor(game('hll')->id)->create(['interface' => TelemetryInterface::Crcon, 'external_id' => 'crcon', 'fallback_server_id' => $twin->id]);

        $servers = defaultSources()->for(game('hll'));

        expect(array_map(fn (CaptureServer $s) => $s->gameServerId, $servers))->toBe([$crcon->id])
            ->and(sourceNames($servers))->toBe([['crcon', 'battlemetrics']]);
    });

    it('sends each selected server\'s read to that server, never to the env one', function () {
        $env = ['base_url' => 'https://bm.test', 'api_key' => 'k', 'server_id' => '4242'];
        $nw = ['base_url' => 'https://nw.test/api/public/stats', 'api_key' => 'k', 'server_ids' => 'srv-env'];
        $twin = GameServer::factory()->create(['external_id' => '777', 'selected' => true]);
        GameServer::factory()->trainingFor(game('hll')->id)->create(['interface' => TelemetryInterface::Crcon, 'external_id' => 'crcon', 'fallback_server_id' => $twin->id]);
        GameServer::factory()->trainingFor(game('arma')->id)->create(['external_id' => '31337']);
        GameServer::factory()->trainingFor(game('wardogs')->id)->create(['interface' => TelemetryInterface::Nightwatch, 'external_id' => 'srv-9']);
        $asked = [];
        $session = ['data' => [], 'links' => []];
        MockClient::global([
            'bm.test/*' => function (PendingRequest $request) use (&$asked, $session) {
                $asked[] = $request->getUri()->getPath();

                return MockResponse::make($session);
            },
            'nw.test/*' => function (PendingRequest $request) use (&$asked) {
                $asked[] = $request->query()->get('server');

                return MockResponse::make(['matches' => []]);
            },
        ]);
        CarbonImmutable::setTestNow('2026-10-10 22:00:00');
        $sources = defaultSources(bm: $env, nw: $nw);
        $window = [new DateTimeImmutable('2026-10-10 19:00:00'), new DateTimeImmutable('2026-10-10 21:00:00')];

        ($sources->for(game('hll'))[0]->sources[1]->fetch)(...$window);
        ($sources->for(game('arma'))[0]->sources[0]->fetch)(...$window);
        ($sources->for(game('wardogs'))[0]->sources[0]->fetch)(...$window);
        CarbonImmutable::setTestNow();

        expect($asked)->toBe(['/servers/777/relationships/sessions', '/servers/31337/relationships/sessions', 'srv-9']);
    });

    it('reads a BattleMetrics player by only the game IDs the game can hold, its CRCON twin by what CRCON reports (#1004)', function () {
        game('hll-vietnam')->forceFill(['interface' => TelemetryInterface::Crcon])->save();
        game('hll')->forceFill(['interface' => TelemetryInterface::Crcon])->save();
        $vietnamTwin = GameServer::factory()->create(['external_id' => '11', 'selected' => true]);
        GameServer::factory()->trainingFor(game('hll-vietnam')->id)->create(['interface' => TelemetryInterface::Crcon, 'external_id' => 'v', 'fallback_server_id' => $vietnamTwin->id]);
        $hllTwin = GameServer::factory()->create(['external_id' => '12', 'selected' => true]);
        GameServer::factory()->trainingFor(game('hll')->id)->create(['interface' => TelemetryInterface::Crcon, 'external_id' => 'h', 'fallback_server_id' => $hllTwin->id]);
        GameServer::factory()->trainingFor(game('arma')->id)->create(['external_id' => '13']);
        // One player with every ID; their record is never asked for here.
        $id = fn (string $type, string $value) => ['type' => 'identifier', 'id' => $type, 'attributes' => ['type' => $type, 'identifier' => $value], 'relationships' => ['player' => ['data' => ['type' => 'player', 'id' => '9']]]];
        MockClient::global(['bm.test/*' => MockResponse::make([
            'data' => [['type' => 'session', 'id' => 's', 'attributes' => ['name' => 'P', 'start' => '2026-10-10T19:10:00Z', 'stop' => null], 'relationships' => ['player' => ['data' => ['type' => 'player', 'id' => '9']]]]],
            'included' => [$id('eosID', '0002aaaaaaaaaaaaaaaaaaaaaaaaaaaa'), $id('BEGUID', 'bbbb'), $id('reforgerUUID', 'uuid'), $id('steamID', '76561190000000001')],
            'links' => [],
        ])]);
        $sources = defaultSources(bm: ['base_url' => 'https://bm.test', 'api_key' => 'k']);
        $window = [new DateTimeImmutable('2026-10-10 19:00:00'), new DateTimeImmutable('2026-10-10 21:00:00')];
        $read = fn (CaptureServer $server, int $source) => ($server->sources[$source]->fetch)(...$window)->players[0]->platformId;

        expect($read($sources->for(game('hll-vietnam'))[0], 1))->toBe('0002aaaaaaaaaaaaaaaaaaaaaaaaaaaa')
            ->and($read($sources->for(game('hll'))[0], 1))->toBe('76561190000000001')
            ->and($read($sources->for(game('arma'))[0], 0))->toBe('76561190000000001');
    });

    it('asks a game\'s BattleMetrics reads for the ID types its kinds can hold', function (array $kinds, bool $twin, array $types) {
        $game = new Game(['id_kinds' => $kinds]);

        expect(CaptureSources::battleMetricsIdTypes($game, $twin))->toBe($types);
    })->with([
        'Squad, read by its EOS ID' => [['EOS ID'], false, ['eosID']],
        'Squad, also asking for a Steam ID (#178)' => [['EOS ID', 'Steam ID'], false, ['eosID', 'steamID']],
        'HLL Vietnam on a BattleMetrics server of its own' => [['Steam ID', 'Epic ID', 'EOS ID'], false, ['eosID', 'steamID']],
        'HLL Vietnam\'s twin' => [['Steam ID', 'Epic ID', 'EOS ID'], true, ['eosID']],
        'HLL WW2\'s twin' => [['Steam ID', 'Epic ID', 'Xbox ID'], true, ['steamID']],
        'Arma Reforger, a free-form kind' => [['Player ID'], false, ['steamID', 'reforgerUUID', 'BEGUID', 'playFabID']],
        'a Steam game' => [['Steam ID'], false, ['steamID']],
        'HLL WW2 on a BattleMetrics server of its own' => [['Steam ID', 'Epic ID', 'Xbox ID', 'PlayStation ID'], false, ['steamID']],
        'a free-form kind next to a shaped one' => [['Player ID', 'Epic ID'], false, []],
        'a console kind alone' => [['Xbox ID'], false, []],
        'a game with no Steam or free-form kind' => [['Epic ID'], false, []],
    ]);

    it('never asks BattleMetrics for a player\'s record on a public server hour', function () {
        GameServer::factory()->create(['game_id' => game('arma')->id, 'selected' => true, 'type' => GameServerType::Public, 'external_id' => '14']);
        $mock = MockClient::global([
            'bm.test/servers/*' => MockResponse::make(['data' => [['type' => 'session', 'id' => 's', 'attributes' => ['name' => 'P', 'start' => '2026-10-10T19:10:00Z', 'stop' => null], 'relationships' => ['player' => ['data' => ['type' => 'player', 'id' => '9']]]]], 'links' => []]),
            'bm.test/players/*' => MockResponse::make(['data' => ['id' => '9'], 'included' => []]),
        ]);
        $server = defaultSources(bm: ['base_url' => 'https://bm.test', 'api_key' => 'k'])->publicFor(game('arma'))[0];

        ($server->sources[0]->fetch)(new DateTimeImmutable('2026-10-10 19:00:00'), new DateTimeImmutable('2026-10-10 21:00:00'));

        $mock->assertSentCount(1);
    });

    it('needs no BATTLEMETRICS_SERVER_ID: a selected server reads its own id', function () {
        GameServer::factory()->trainingFor(game('arma')->id)->create(['external_id' => '31337']);

        $source = defaultSources(bm: ['base_url' => 'https://bm.test', 'api_key' => 'k'])->for(game('arma'))[0]->sources[0];

        expect($source->configured)->toBeTrue()->and($source->serverRef)->toBe('battlemetrics:31337');
    });
});

it('records a Nightwatch base URL outside /api/public/stats as misconfigured, so the job does not retry it', function () {
    $nw = ['base_url' => 'https://nightwatch.example.test/api/v2', 'api_key' => 'NWKEY-0123456789-REST', 'server_ids' => 'srv-a'];
    $sources = CaptureSources::default(new CrconApi([]), new BattleMetricsApi([]), [], [], new NightwatchApi($nw), $nw, app(GameServerRepository::class), new TelemetryCredentials(['nightwatch' => $nw]));
    $now = new DateTimeImmutable;

    expect(fn () => ($sources->for(game('wardogs'))[0]->sources[0]->fetch)($now->modify('-1 hour'), $now))
        ->toThrow(CaptureSourceUnavailable::class, 'nightwatch: misconfigured');
});

// #631: a key without a server id is "no server selected", not "credentials not set".
it('marks the env BattleMetrics and Nightwatch sources as having no server when only the server id is missing', function () {
    $sources = defaultSources(
        bm: ['base_url' => 'https://bm.test', 'api_key' => 'k', 'server_id' => null],
        nw: ['base_url' => 'https://nw.test/api/public/stats', 'api_key' => 'k', 'server_ids' => ''],
    );
    $arma = $sources->for(game('arma'))[0]->sources[0];
    $wardogs = $sources->for(game('wardogs'))[0]->sources[0];

    expect($arma->configured)->toBeFalse()->and($arma->noServer)->toBeTrue()
        ->and($wardogs->configured)->toBeFalse()->and($wardogs->noServer)->toBeTrue();
});

it('says the credentials are not set, not that no server is selected, when the key is missing', function () {
    $source = defaultSources(bm: ['base_url' => 'https://bm.test', 'api_key' => null, 'server_id' => null])->for(game('arma'))[0]->sources[0];

    expect($source->configured)->toBeFalse()->and($source->noServer)->toBeFalse();
});

// #632: an HTTP error carries its status and what to check, and nothing else.
it('words a failure with its HTTP status and what to check', function (?int $status, string $expected) {
    expect(CaptureSources::reason('battlemetrics', 'http_error', $status))->toBe($expected);
})->with([
    'rejected key' => [401, 'battlemetrics: http_error (HTTP 401). The key was rejected.'],
    'forbidden' => [403, 'battlemetrics: http_error (HTTP 403). The key was rejected.'],
    'not found' => [404, 'battlemetrics: http_error (HTTP 404). Check the server ID or address.'],
    'outage' => [500, 'battlemetrics: http_error (HTTP 500).'],
    'no status' => [null, 'battlemetrics: http_error'],
]);

it('reports each interface\'s HTTP error with its status, without the key, the address or the response body', function (string $slug, int $source, string $host, string $expected) {
    $crcon = ['base_url' => 'https://crcon.test', 'api_key' => 'SECRETKEY-crcon'];
    $bm = ['base_url' => 'https://bm.test', 'api_key' => 'SECRETKEY-bm', 'server_id' => '4242'];
    $nw = ['base_url' => 'https://nw.test/api/public/stats', 'api_key' => 'SECRETKEY-nw', 'server_ids' => 'srv-a'];
    MockClient::global(["{$host}/*" => MockResponse::make('BODY-SECRET', $source === 0 ? 401 : 404)]);
    $sources = defaultSources($crcon, $bm, $nw);
    $now = new DateTimeImmutable;

    try {
        ($sources->for(game($slug))[0]->sources[0]->fetch)($now->modify('-1 hour'), $now);
        $message = null;
    } catch (CaptureSourceUnavailable $e) {
        $message = $e->getMessage();
    }

    expect($message)->toBe($expected)
        ->not->toContain('SECRETKEY')->not->toContain('BODY-SECRET')->not->toContain('.test');
})->with([
    'crcon' => ['hll', 0, 'crcon.test', 'crcon: http_error (HTTP 401). The key was rejected.'],
    'battlemetrics' => ['arma', 1, 'bm.test', 'battlemetrics: http_error (HTTP 404). Check the server ID or address.'],
    'nightwatch' => ['wardogs', 1, 'nw.test', 'nightwatch: http_error (HTTP 404). Check the server ID or address.'],
]);
