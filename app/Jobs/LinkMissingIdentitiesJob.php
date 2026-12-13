<?php

namespace App\Jobs;

use App\Commands\GameIdentities\AutoLink\LinkMissingIdentitiesHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The queued wrapper of the game identity link (#1002, {@see LinkMissingIdentitiesHandler}): the nightly run
 * (`'system'`) and a run a leader or Admin starts from Game identities (their user id). A run reads every training server
 * over two weeks, so it stays off the request path, gets several minutes, and runs one at a time: two runs at once would
 * only race each other to the same links. A failed run is not tried again; the next night's run reads afresh.
 */
class LinkMissingIdentitiesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int|string $triggeredBy = 'system',
    ) {}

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

    /** The handler records the failed run in `sync_runs`; this leaves a trace for the log too. */
    public function failed(Throwable $e): void
    {
        Log::warning('The game identity link failed.', [
            'triggeredBy' => $this->triggeredBy,
            'exception' => $e->getMessage(),
        ]);
    }
}
