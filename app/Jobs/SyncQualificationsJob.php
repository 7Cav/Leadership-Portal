<?php

namespace App\Jobs;

use App\Sync\SyncQualificationsHandler;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The queued wrapper the scheduler dispatches for the daily sync of the skill badges on the milpacs
 * ({@see SyncQualificationsHandler}), like {@see SyncCalendarJob}: the full roster read stays off the request path, and
 * {@see WithoutOverlapping} keeps it to one run at a time. A run reads three large rosters, so it gets a few minutes; a
 * failed one is tried again a few times, and the next day's run reads the rosters afresh anyway.
 */
class SyncQualificationsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** A minute between tries, so a forum that is down for a moment is not asked again at once. */
    public int $backoff = 60;

    public int $timeout = 330;

    /** Releases the uniqueness lock even if a worker is killed mid-run. */
    public int $uniqueFor = 600;

    public function __construct(
        public readonly int|string $triggeredBy = 'system',
    ) {}

    public function uniqueId(): string
    {
        return 'qualifications';
    }

    public function handle(SyncQualificationsHandler $handler): void
    {
        $handler->handle($this->triggeredBy);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('qualifications'))->releaseAfter(60)->expireAfter(600)];
    }

    /** The handler records each failed run in `sync_runs`; this leaves a trace once the job gives up. */
    public function failed(Throwable $e): void
    {
        Log::warning('The qualification sync gave up after its retries.', [
            'triggeredBy' => $this->triggeredBy,
            'exception' => $e->getMessage(),
        ]);
    }
}
