<?php

namespace App\Jobs;

use App\Commands\GameIdentities\AutoLink\AutoLinkStatus;
use App\Commands\GameIdentities\AutoLink\LinkMissingIdentitiesHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The queued wrapper of the game identity link (#1002, {@see LinkMissingIdentitiesHandler}): the nightly run
 * (`'system'`) and a run a leader or Admin starts from Game identities (their user id). A run reads every training server
 * day by day over {@see LinkMissingIdentitiesHandler::LIVE_DAYS} days, within the handler's read budget
 * ({@see LinkMissingIdentitiesHandler::READ_BUDGET_SECONDS}, kept below this job's timeout), so it stays off the
 * request path, gets several minutes, and runs one at a time: two runs at once would
 * only race each other to the same links. A run that finds another going waits for it, put back on the queue for up to
 * {@see self::WAIT_MINUTES} minutes; a release is not a failure. A run that fails is not tried again (the next night's
 * reads afresh), and the person who started it is told on Game identities, however it failed.
 */
class LinkMissingIdentitiesJob implements ShouldQueue
{
    use Queueable;

    /** How long a run may wait for another to finish before it gives up. */
    public const WAIT_MINUTES = 45;

    /** One real attempt: an exception fails the job at once; only releases while another run holds the lock repeat. */
    public int $maxExceptions = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int|string $triggeredBy = 'system',
    ) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(self::WAIT_MINUTES);
    }

    public function handle(LinkMissingIdentitiesHandler $handler): void
    {
        $handler->handleStartedBy($this->triggeredBy);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('game-identity-auto-link'))->releaseAfter(60)->expireAfter(1200)];
    }

    /**
     * Every way the job can fail (an exception, its timeout, waiting too long for another run) ends here, so the person
     * who started it is never left reading "queued". The handler records a failed run in `sync_runs`.
     */
    public function failed(Throwable $e): void
    {
        if (is_int($this->triggeredBy)) {
            AutoLinkStatus::failed($this->triggeredBy);
        }

        Log::warning('The game identity link failed.', [
            'triggeredBy' => $this->triggeredBy,
            'exception' => $e,
        ]);
    }
}
