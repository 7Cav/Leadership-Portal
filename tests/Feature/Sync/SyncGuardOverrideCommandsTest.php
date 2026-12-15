<?php

use App\Jobs\SyncLoasJob;
use App\Jobs\SyncRosterJob;
use Illuminate\Support\Facades\Bus;

/**
 * #1020, #1027: the operator's way past the sync guards, for departures or deleted LOA threads that are real. Each flag
 * reaches the job; without it the job runs guarded, as the scheduler always does.
 */
it('passes --accept-departures to the roster sync job', function () {
    Bus::fake();

    $this->artisan('portal:sync-roster', ['--now' => true, '--accept-departures' => true])->assertSuccessful();

    Bus::assertDispatchedSync(SyncRosterJob::class, fn (SyncRosterJob $job) => $job->acceptDepartures && $job->unitId === null);
});

it('runs the roster sync guarded without the flag', function () {
    Bus::fake();

    $this->artisan('portal:sync-roster')->assertSuccessful();

    Bus::assertDispatched(SyncRosterJob::class, fn (SyncRosterJob $job) => ! $job->acceptDepartures);
});

it('passes --accept-deletes to a full LOA sync', function () {
    config(['services.cav.api_key' => 'cav7_test-key']);
    Bus::fake();

    $this->artisan('portal:sync-loas', ['--full' => true, '--now' => true, '--accept-deletes' => true])->assertSuccessful();

    Bus::assertDispatchedSync(SyncLoasJob::class, fn (SyncLoasJob $job) => $job->full && $job->acceptDeletes);
});

it('ignores --accept-deletes without --full, since only a full run deletes', function () {
    config(['services.cav.api_key' => 'cav7_test-key']);
    Bus::fake();

    $this->artisan('portal:sync-loas', ['--accept-deletes' => true])->assertSuccessful();

    Bus::assertDispatched(SyncLoasJob::class, fn (SyncLoasJob $job) => ! $job->full && ! $job->acceptDeletes);
});
