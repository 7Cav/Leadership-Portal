<?php

use App\Commands\Capture\CaptureServer;
use App\Commands\Capture\CaptureSource;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\CaptureSourceUnavailable;
use App\Commands\Capture\TestTelemetryConnection;
use App\Integration\Crcon\Data\CrconPresence;
use App\Models\GameServer;
use App\Models\TelemetryConnection;
use App\Models\TelemetryInterface;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\User;
use App\Notifications\FeedFailing;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

// The feed failure alert: a feed that fails several reads in a row is told to S6 (the S6 1IC and S6 2IC) in the bell,
// once per run of failures, and again when it answers. One answer ends the run.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-15 01:05:00', 'UTC'));

    $holder = Trooper::factory()->create(['billet' => 'S6 1IC', 'username' => 'Kade.R']);
    $this->s6 = User::factory()->create(['cav_id' => $holder->cav_id, 'username' => 'Kade.R']);
    $second = Trooper::factory()->create(['billet' => ' s6 2ic ', 'username' => 'Moss.T']);
    $this->s6Second = User::factory()->create(['cav_id' => $second->cav_id, 'username' => 'Moss.T']);
    // Held the billet once, no longer serving; and a trooper on another billet.
    $gone = Trooper::factory()->create(['billet' => 'S6 1IC', 'status' => TrooperStatus::Inactive]);
    $this->gone = User::factory()->create(['cav_id' => $gone->cav_id]);
    $other = Trooper::factory()->create(['billet' => 'Rifleman']);
    $this->other = User::factory()->create(['cav_id' => $other->cav_id]);

    // HLL reads its env CRCON server, which fails or answers as `$this->up` says.
    $this->up = false;
    $crcon = new CaptureSource('crcon', 'crcon-ref', function ($start, $end) {
        if (! $this->up) {
            throw new CaptureSourceUnavailable('crcon: unreachable');
        }

        return new CrconPresence([], $start, $end, CarbonImmutable::now()->toDateTimeImmutable());
    });
    app()->instance(CaptureSources::class, new CaptureSources(['crcon' => [$crcon], 'battlemetrics' => [], 'nightwatch' => [], 'none' => []], fn () => null, CaptureSources::LEGACY_GAMES));
    $this->test = fn () => app(TestTelemetryConnection::class)->handle(game('hll'));
});

function feedBell(User $user)
{
    return DatabaseNotification::query()->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)->orderBy('created_at')->get();
}

it('tells the serving S6 1IC and 2IC once, when a feed has failed three reads in a row', function () {
    ($this->test)();
    Carbon::setTestNow(now()->addMinutes(10));
    ($this->test)();

    expect(feedBell($this->s6))->toHaveCount(0);

    Carbon::setTestNow(now()->addMinutes(10));
    ($this->test)();

    $row = feedBell($this->s6)->sole();
    expect($row->type)->toBe(FeedFailing::class)
        ->and($row->data['kind'])->toBe('feed_failing')
        ->and($row->data['message'])->toBe('Hell Let Loose (WW2): the CRCON feed of Hell Let Loose (WW2) server has failed 3 reads in a row since 15DEC26 0105Z (crcon: unreachable). Check it on Games and servers.')
        ->and($row->data['url'])->toBe('/settings/games?tab=servers')
        ->and(feedBell($this->s6Second))->toHaveCount(1)
        ->and(feedBell($this->gone))->toHaveCount(0)
        ->and(feedBell($this->other))->toHaveCount(0);

    // More failures in the same run tell nobody again.
    ($this->test)();
    ($this->test)();
    expect(feedBell($this->s6))->toHaveCount(1);

    $connection = TelemetryConnection::query()->sole();
    expect($connection->consecutive_failures)->toBe(5)
        ->and($connection->failing_since->toIso8601String())->toBe('2026-12-15T01:05:00+00:00')
        ->and($connection->alerted_at)->not->toBeNull();
});

it('tells them when the feed answers again, and a new run alerts again', function () {
    foreach (range(1, 3) as $read) {
        ($this->test)();
    }

    Carbon::setTestNow(now()->addHour());
    $this->up = true;
    ($this->test)();

    $back = feedBell($this->s6)->last();
    expect(feedBell($this->s6))->toHaveCount(2)
        ->and($back->data['kind'])->toBe('feed_recovered')
        ->and($back->data['message'])->toBe('Hell Let Loose (WW2): the CRCON feed of Hell Let Loose (WW2) server answers again, after 3 failed reads since 15DEC26 0105Z.');

    $connection = TelemetryConnection::query()->sole();
    expect($connection->consecutive_failures)->toBe(0)
        ->and($connection->failing_since)->toBeNull()
        ->and($connection->alerted_at)->toBeNull();

    // Another answer says nothing; a new run of three alerts again. An hour on, so its bell sorts after the others.
    Carbon::setTestNow(now()->addHour());
    ($this->test)();
    $this->up = false;
    foreach (range(1, 3) as $read) {
        ($this->test)();
    }

    expect(feedBell($this->s6))->toHaveCount(3)
        ->and(feedBell($this->s6)->last()->data['kind'])->toBe('feed_failing');
});

it('starts counting again after one answer, so a feed that fails now and then never alerts', function () {
    ($this->test)();
    ($this->test)();
    $this->up = true;
    ($this->test)();
    $this->up = false;
    ($this->test)();
    ($this->test)();

    expect(feedBell($this->s6))->toHaveCount(0)
        ->and(TelemetryConnection::query()->sole()->consecutive_failures)->toBe(2);
});

it('tells nobody with the alert turned off, and still counts', function () {
    config(['portal.feed_alerts.after_failures' => 0]);

    foreach (range(1, 4) as $read) {
        ($this->test)();
    }

    expect(feedBell($this->s6))->toHaveCount(0)
        ->and(TelemetryConnection::query()->sole()->consecutive_failures)->toBe(4)
        ->and(TelemetryConnection::query()->sole()->alerted_at)->toBeNull();
});

it('names a selected server and its interface, and counts each server apart', function () {
    $server = GameServer::factory()->trainingFor(game('arma')->id)->create(['name' => 'Arma Training', 'interface' => TelemetryInterface::BattleMetrics]);
    $other = GameServer::factory()->trainingFor(game('arma')->id)->create(['name' => 'Arma Training 2', 'interface' => TelemetryInterface::BattleMetrics]);
    $failing = fn (int $id) => new CaptureSource('battlemetrics', "battlemetrics:{$id}", fn () => throw new CaptureSourceUnavailable('battlemetrics: http_error (HTTP 401). The key was rejected.'), gameServerId: $id);
    $answering = new CaptureSource('battlemetrics', 'bm-2', fn ($start, $end) => new CrconPresence([], $start, $end, CarbonImmutable::now()->toDateTimeImmutable()), gameServerId: $other->id);
    app()->instance(CaptureSources::class, new CaptureSources([], fn () => [
        new CaptureServer($server->id, 'Arma Training', [$failing($server->id)]),
        new CaptureServer($other->id, 'Arma Training 2', [$answering]),
    ], CaptureSources::LEGACY_GAMES));

    foreach (range(1, 3) as $read) {
        app(TestTelemetryConnection::class)->handle(game('arma'));
    }

    expect(feedBell($this->s6)->sole()->data['message'])
        ->toBe('Arma Reforger: the BattleMetrics feed of Arma Training has failed 3 reads in a row since 15DEC26 0105Z (battlemetrics: http_error (HTTP 401). The key was rejected.). Check it on Games and servers.')
        ->and(TelemetryConnection::query()->where('game_server_id', $other->id)->sole()->consecutive_failures)->toBe(0);
});
