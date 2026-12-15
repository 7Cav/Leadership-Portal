<?php

use App\Jobs\SyncRosterJob;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Story 2.4, AC #2/#7 — a manual trigger (or a second scheduled tick) fired while a roster
 * sync is already running must be *deferred*, never dropped and never run concurrently.
 * Config-only assertions on the middleware can't catch a regression that breaks the release
 * path itself (e.g. the worker's own `--tries` failing a released job outright), so this drives
 * the real `WithoutOverlapping` lock end to end.
 */
it('releases a job back to the queue, rather than running it, when the roster lock is already held', function () {
    $lock = Cache::store('array')->lock('laravel-queue-overlap:'.SyncRosterJob::class.':roster');
    $lock->get();

    try {
        $job = new SyncRosterJob(1);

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

it('waits out a deferral by time rather than by attempt count, so a deferred run is not dropped on release', function () {
    // A release counts as an attempt; a worker's own `--tries=1` (e.g. `composer dev`'s
    // `queue:listen --tries=1`) would otherwise fail a deferred run outright on its first release, turning
    // "deferred" into "dropped" (see SyncRosterJob's docblock). A job-level retryUntil overrides that.
    $job = new SyncRosterJob;

    expect($job->retryUntil()->getTimestamp())->toBeGreaterThan(now()->addMinutes(10)->getTimestamp())
        ->and($job->maxExceptions)->toBeGreaterThan(0);
});

it('expires its locks shortly after a run could have finished, so a killed worker blocks the next sync for minutes, not an hour (#1031)', function () {
    $job = new SyncRosterJob;
    $lockExpiry = $job->middleware()[0]->expiresAfter;

    expect($job->timeout)->toBeGreaterThan(0)
        ->and($lockExpiry)->toBeGreaterThan($job->timeout)
        ->and($lockExpiry)->toBeLessThanOrEqual($job->timeout + 600)
        ->and($job->uniqueFor)->toBe($lockExpiry);
});

it('logs when the job fails for good, naming its scope, so a failure has a trace beyond sync_runs (Story 2.8 reads that table, nothing does yet)', function () {
    $e = new Exception('Cav API unreachable');
    Log::shouldReceive('error')->once()->with(
        'Roster sync failed for good.',
        ['triggeredBy' => 7, 'scope' => 'roster:unit:3', 'exception' => $e],
    );

    (new SyncRosterJob(7, 3))->failed($e);
});
