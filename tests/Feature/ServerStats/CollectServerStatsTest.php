<?php

use App\Commands\Capture\CaptureServer;
use App\Commands\Capture\CaptureSource;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\CaptureSourceUnavailable;
use App\Commands\Capture\TelemetryCredentials;
use App\Commands\ServerStats\CollectServerStats;
use App\Integration\BattleMetrics\BattleMetricsApi;
use App\Integration\Crcon\CrconApi;
use App\Integration\Crcon\Data\CrconPlayer;
use App\Integration\Crcon\Data\CrconPresence;
use App\Integration\Nightwatch\NightwatchApi;
use App\Models\GameServer;
use App\Models\ServerPlayerHour;
use App\Models\ServerStatRead;
use App\Repositories\GameServerRepository;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

// Server stats: every selected server, public and training, is read one whole hour at a time, the hours of the last
// `catch_up_hours` that have no successful read, oldest first. A server whose sources all fail is recorded failed for
// that hour and left until the next run. Nothing is ever fetched for real: the servers are fakes.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 12:05:00', 'UTC'));
    config(['portal.server_stats.catch_up_hours' => 3]);
    $this->reads = [];
    $this->public = GameServer::factory()->create(['game_id' => game('hll')->id, 'selected' => true, 'name' => 'Public 1']);
});

/** A fake server whose one source answers with `$players` (a closure of the hour start), or throws on null. */
function statsServer($test, GameServer $server, ?Closure $players, bool $configured = true): CaptureServer
{
    return new CaptureServer($server->id, $server->name, [new CaptureSource('crcon', "crcon:{$server->id}", function ($start, $end) use ($test, $server, $players) {
        $test->reads[] = [$server->id, $start->format('H:i:s'), $end->format('H:i:s')];
        $answer = $players === null ? null : $players($start);
        if ($answer === null) {
            throw new CaptureSourceUnavailable('crcon: unreachable');
        }

        return new CrconPresence($answer, $start, $end, CarbonImmutable::now()->toDateTimeImmutable());
    }, $configured)]);
}

/** @param  list<CaptureServer>  $servers  the servers HLL reads; every other game has none */
function statsServers(array $servers): void
{
    app()->instance(CaptureSources::class, new CaptureSources([], stats: fn ($game) => $game->slug === 'hll' ? $servers : []));
}

it('reads each of the last hours once, oldest first, and stores one row per player', function () {
    statsServers([statsServer($this, $this->public, fn () => [
        new CrconPlayer('Brandt', '76561190000000020', minutes: 45),
        new CrconPlayer('Stranger', 'ABCDEF', minutes: null),
    ])]);

    $result = app(CollectServerStats::class)->at(now());

    expect($result)->toBe(['read' => 3, 'failed' => 0, 'skipped' => []])
        ->and($this->reads)->toBe([
            [$this->public->id, '09:00:00', '09:59:59'],
            [$this->public->id, '10:00:00', '10:59:59'],
            [$this->public->id, '11:00:00', '11:59:59'],
        ])
        ->and(ServerStatRead::query()->where('succeeded', true)->count())->toBe(3)
        ->and(ServerStatRead::query()->value('players'))->toBe(2)
        ->and(ServerPlayerHour::query()->count())->toBe(6)
        ->and(ServerPlayerHour::query()->where('platform_id', 'abcdef')->value('minutes'))->toBeNull()
        ->and(ServerPlayerHour::query()->where('platform_id', '76561190000000020')->value('day'))->toStartWith('2026-12-13');

    // The next run in the same hour has nothing left to read.
    $this->reads = [];
    expect(app(CollectServerStats::class)->at(now())['read'])->toBe(0)->and($this->reads)->toBe([]);
});

it('stops a server at its first failed hour and catches the hour up on a later run', function () {
    $down = true;
    statsServers([statsServer($this, $this->public, function () use (&$down) {
        return $down ? null : [new CrconPlayer('Brandt', '76561190000000020', minutes: 60)];
    })]);

    expect(app(CollectServerStats::class)->at(now()))->toBe(['read' => 0, 'failed' => 1, 'skipped' => []])
        ->and(count($this->reads))->toBe(1)
        ->and(ServerStatRead::query()->first()->only(['succeeded', 'reason']))->toBe(['succeeded' => false, 'reason' => 'crcon: unreachable']);

    $down = false;
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 13:05:00', 'UTC'));

    // 10:00, 11:00 and 12:00 are the last three hours now; 09:00 has dropped out of the window.
    expect(app(CollectServerStats::class)->at(now())['read'])->toBe(3)
        ->and(ServerStatRead::query()->where('succeeded', true)->count())->toBe(3);
});

it('never overwrites an hour that was read with a later failure', function () {
    $down = false;
    statsServers([statsServer($this, $this->public, function () use (&$down) {
        return $down ? null : [new CrconPlayer('Brandt', '76561190000000020', minutes: 60)];
    })]);
    app(CollectServerStats::class)->at(now());

    $down = true;
    ServerStatRead::query()->where('hour_start', '2026-12-13 11:00:00')->delete();
    app(CollectServerStats::class)->at(now());

    expect(ServerStatRead::query()->where('succeeded', true)->count())->toBe(2)
        ->and(ServerStatRead::query()->where('succeeded', false)->count())->toBe(1)
        ->and(ServerPlayerHour::query()->count())->toBe(3);
});

it('skips a server whose credentials are not set, without a record', function () {
    statsServers([statsServer($this, $this->public, fn () => [], configured: false)]);

    expect(app(CollectServerStats::class)->at(now()))->toBe(['read' => 0, 'failed' => 0, 'skipped' => ['Public 1: credentials not set']])
        ->and(ServerStatRead::query()->count())->toBe(0);
});

it('reads selected training servers as well as public ones', function () {
    $training = GameServer::factory()->trainingFor(game('hll')->id)->create();
    $sources = CaptureSources::default(
        app(CrconApi::class), app(BattleMetricsApi::class), [], [],
        app(NightwatchApi::class), [], app(GameServerRepository::class), app(TelemetryCredentials::class),
    );

    expect(collect($sources->statsFor(game('hll')))->pluck('gameServerId')->all())->toBe([$training->id, $this->public->id])
        ->and($sources->statsFor(game('arma')))->toBe([]);
});

it('keeps one row for a player listed twice, adding their minutes up to the hour', function () {
    statsServers([statsServer($this, $this->public, fn () => [
        new CrconPlayer('Brandt', '76561190000000020', minutes: 40),
        new CrconPlayer('Brandt', '76561190000000020', minutes: 30),
    ])]);
    config(['portal.server_stats.catch_up_hours' => 1]);

    app(CollectServerStats::class)->at(now());

    expect(ServerPlayerHour::query()->count())->toBe(1)->and(ServerPlayerHour::query()->value('minutes'))->toBe(60);
});

it('schedules the read five past the hour while enabled, and the prune daily', function () {
    $this->artisan('list');
    $events = collect(app(Schedule::class)->events());
    $collect = $events->first(fn ($event) => str_contains((string) $event->command, 'portal:collect-server-stats'));
    $prune = $events->first(fn ($event) => str_contains((string) $event->command, 'portal:prune-server-stats'));

    expect($collect->getExpression())->toBe('5 * * * *')
        ->and($collect->filtersPass($this->app))->toBeTrue()
        ->and($prune->getExpression())->toBe('20 4 * * *');

    config(['portal.server_stats.enabled' => false]);
    expect($collect->filtersPass($this->app))->toBeFalse();
});

it('prunes hours older than the retention', function () {
    config(['portal.server_stats.retention_days' => 30]);
    statsServers([statsServer($this, $this->public, fn () => [new CrconPlayer('Brandt', '76561190000000020', minutes: 60)])]);
    app(CollectServerStats::class)->at(now());
    ServerPlayerHour::query()->where('hour_start', '2026-12-13 09:00:00')->update(['hour_start' => '2026-11-01 09:00:00']);
    ServerStatRead::query()->where('hour_start', '2026-12-13 09:00:00')->update(['hour_start' => '2026-11-01 09:00:00']);

    $this->artisan('portal:prune-server-stats')->expectsOutput('Deleted 1 server player hour older than 30 days.')->assertSuccessful();

    expect(ServerPlayerHour::query()->count())->toBe(2)->and(ServerStatRead::query()->count())->toBe(2);
});
