<?php

use App\Jobs\SyncLoasJob;
use App\Jobs\SyncRosterJob;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

// Story 4.2: the leave sync's queued wrapper and its place on the schedule, mirroring the roster job's.

it('releases a job back to the queue, rather than running it, when the leave lock is already held', function () {
    $lock = Cache::store('array')->lock('laravel-queue-overlap:'.SyncLoasJob::class.':loa');
    $lock->get();

    try {
        $job = new SyncLoasJob(1);

        $underlyingJob = Mockery::mock(QueueJobContract::class);
        $underlyingJob->shouldReceive('release')->once()->with(60);
        $job->setJob($underlyingJob);

        $ran = false;
        $job->middleware()[0]->handle($job, function () use (&$ran) {
            $ran = true;
        });

        expect($ran)->toBeFalse();
    } finally {
        $lock->release();
    }
});

it('does not wait on a roster sync: the two sources lock separately', function () {
    $lock = Cache::store('array')->lock('laravel-queue-overlap:'.SyncRosterJob::class.':roster');
    $lock->get();

    try {
        $ran = false;
        $job = new SyncLoasJob(1);
        $job->middleware()[0]->handle($job, function () use (&$ran) {
            $ran = true;
        });

        expect($ran)->toBeTrue();
    } finally {
        $lock->release();
    }
});

it('waits its turn by time, not by a count of tries, so a sync deferred behind a long run is not dropped', function () {
    $this->travelTo(now()->startOfMinute());
    $job = new SyncLoasJob;

    // tries = 0 is unbounded: each deferral is a release, and five of them a minute apart used to drop a click
    // made during a run that takes up to the timeout.
    expect($job->tries)->toBe(0)
        ->and($job->maxExceptions)->toBe(3)
        ->and($job->retryUntil()->getTimestamp())->toBeGreaterThanOrEqual(now()->addSeconds(2 * $job->timeout)->getTimestamp())
        ->and($job->timeout)->toBeGreaterThan(0);
});

it('expires its locks shortly after a run could have finished, so a killed worker blocks the next sync for minutes, not an hour (#1031)', function () {
    $job = new SyncLoasJob;
    $lockExpiry = $job->middleware()[0]->expiresAfter;

    expect($lockExpiry)->toBeGreaterThan($job->timeout)
        ->and($lockExpiry)->toBeLessThanOrEqual($job->timeout + 600)
        ->and($job->uniqueFor)->toBe($lockExpiry);
});

it('logs when every retry is exhausted', function () {
    Log::shouldReceive('error')->once()->with(
        'LOA sync exhausted every retry.',
        ['triggeredBy' => 7, 'exception' => 'Forum unreachable'],
    );

    (new SyncLoasJob(7))->failed(new Exception('Forum unreachable'));
});

it('carries who triggered it and whether it is a full run', function () {
    expect((new SyncLoasJob)->triggeredBy)->toBe('system')
        ->and((new SyncLoasJob)->full)->toBeFalse()
        ->and((new SyncLoasJob(3, true))->triggeredBy)->toBe(3)
        ->and((new SyncLoasJob(3, true))->full)->toBeTrue();
});

/** The scheduled `portal:sync-loas` runs, the incremental one unless `$full`. */
function loasEvent(bool $full = false)
{
    test()->artisan('list');

    return collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'portal:sync-loas')
        && str_contains((string) $event->command, '--full') === $full);
}

describe('on the schedule', function () {

    it('runs portal:sync-loas at a quarter past the hour, offset from the roster run', function () {
        test()->artisan('list');
        $roster = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'portal:sync-roster'));

        expect(loasEvent())->not->toBeNull()
            ->and(loasEvent()->getExpression())->toBe('15 * * * *')
            ->and(loasEvent()->getExpression())->not->toBe($roster->getExpression());
    });

    it('does not run until the roster API key, or a forum key and an ELOA section, is configured', function (?string $key, ?string $forumKey, array $nodes) {
        config(['services.cav.api_key' => $key, 'services.sevencav.api_key' => $forumKey, 'services.sevencav.loa_nodes' => $nodes]);

        expect(loasEvent()->filtersPass($this->app))->toBeFalse()
            ->and(loasEvent(full: true)->filtersPass($this->app))->toBeFalse()
            ->and(SyncLoasJob::isConfigured())->toBeFalse();
    })->with([
        'no key' => [null, null, []],
        'empty key' => ['', '', []],
        'a forum key but no section' => [null, 'forum-key', []],
        'an ELOA section but no forum key' => [null, null, [341 => 'eloa']],
    ]);

    it('runs for ELOA alone, with a forum key and a section but no roster API key', function () {
        config(['services.cav.api_key' => null, 'services.sevencav.api_key' => 'forum-key', 'services.sevencav.loa_nodes' => [341 => 'eloa']]);

        expect(loasEvent()->filtersPass($this->app))->toBeTrue()->and(SyncLoasJob::isConfigured())->toBeTrue();
    });

    it('runs once the roster API key is configured, with or without a forum key for ELOA', function (?string $forumKey) {
        config(['services.cav.api_key' => 'cav7_key', 'services.sevencav.api_key' => $forumKey, 'services.sevencav.loa_nodes' => []]);

        expect(loasEvent()->filtersPass($this->app))->toBeTrue()
            ->and(loasEvent(full: true)->filtersPass($this->app))->toBeTrue()
            ->and(SyncLoasJob::isConfigured())->toBeTrue();
    })->with([
        'no forum key' => [null],
        'a forum key' => ['forum-key'],
    ]);

    it('also has a daily full run at 03:30, a different time from the hourly ones', function () {
        expect(loasEvent(full: true))->not->toBeNull()
            ->and(loasEvent(full: true)->getExpression())->toBe('30 3 * * *');
    });
});

describe('portal:sync-loas', function () {

    beforeEach(fn () => config(['services.cav.api_key' => 'cav7_key']));

    it('queues an incremental sync stamped as triggered by system', function () {
        Queue::fake();

        $this->artisan('portal:sync-loas')->expectsOutput('LOA sync queued.')->assertSuccessful();

        Queue::assertPushed(SyncLoasJob::class, fn (SyncLoasJob $job) => $job->triggeredBy === 'system' && $job->full === false);
    });

    it('queues a full run with --full', function () {
        Queue::fake();

        $this->artisan('portal:sync-loas', ['--full' => true])->expectsOutput('Full LOA sync queued.')->assertSuccessful();

        Queue::assertPushed(SyncLoasJob::class, fn (SyncLoasJob $job) => $job->triggeredBy === 'system' && $job->full === true);
    });

    it('runs in the foreground with --now', function () {
        Bus::fake();

        $this->artisan('portal:sync-loas', ['--now' => true])->expectsOutput('LOA sync finished.')->assertSuccessful();

        Bus::assertDispatchedSync(SyncLoasJob::class, fn (SyncLoasJob $job) => $job->triggeredBy === 'system' && $job->full === false);
    });

    it('refuses, queueing nothing, until the roster API key is configured', function () {
        config(['services.cav.api_key' => null]);
        Queue::fake();

        $this->artisan('portal:sync-loas')
            ->expectsOutput('The LOA sync is not configured. Set CAV_API_KEY in .env (a key with the read:loas scope), or a forum key and an ELOA section for ELOA alone.')
            ->assertFailed();

        Queue::assertNothingPushed();
    });
});

it('is unique per kind, so repeated triggers do not stack, while a full run is its own kind', function () {
    expect((new SyncLoasJob(1))->uniqueId())->toBe((new SyncLoasJob('system'))->uniqueId())
        ->and((new SyncLoasJob(1, true))->uniqueId())->not->toBe((new SyncLoasJob(1))->uniqueId())
        ->and(new SyncLoasJob)->toBeInstanceOf(ShouldBeUnique::class);
});

it('gives the one follow-up of each kind an id of its own, so there is at most one, and it shares the run lock', function () {
    expect((new SyncLoasJob(1, false, true))->uniqueId())->toBe((new SyncLoasJob(2, false, true))->uniqueId())
        ->and((new SyncLoasJob(1, false, true))->uniqueId())->not->toBe((new SyncLoasJob(1))->uniqueId())
        ->and((new SyncLoasJob(1, true, true))->uniqueId())->not->toBe((new SyncLoasJob(1, false, true))->uniqueId())
        ->and((new SyncLoasJob(1, false, true))->middleware()[0]->key)->toBe((new SyncLoasJob(1))->middleware()[0]->key);
});

it('says whether a sync of its kind is already queued without taking the lock', function () {
    $job = new SyncLoasJob(1);
    expect($job->isAlreadyQueued())->toBeFalse();

    $lock = Cache::lock(UniqueLock::getKey($job), 60);
    $lock->get();

    try {
        expect($job->isAlreadyQueued())->toBeTrue()
            ->and((new SyncLoasJob(1, true))->isAlreadyQueued())->toBeFalse()
            ->and((new SyncLoasJob(1, false, true))->isAlreadyQueued())->toBeFalse();
    } finally {
        $lock->release();
    }

    expect($job->isAlreadyQueued())->toBeFalse();
});
