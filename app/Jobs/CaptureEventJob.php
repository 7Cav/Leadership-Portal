<?php

namespace App\Jobs;

use App\Commands\Capture\CaptureEvent;
use App\Commands\Capture\CaptureEventHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use InvalidArgumentException;

/**
 * Queued wrapper for one event capture (#891): the reads stay off the request path, and one event is read for one game
 * at a time. A server that could not be read is recorded by the handler, not retried here; the next scheduled run does.
 */
class CaptureEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 180;

    public function __construct(public readonly CaptureEvent $command) {}

    public function handle(CaptureEventHandler $handler): void
    {
        try {
            $handler->handle($this->command);
        } catch (InvalidArgumentException $e) {
            // The event or game is gone, or no longer filed as a kind that is read: nothing to retry.
            $this->fail($e);
        }
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("event-capture:{$this->command->eventId}:{$this->command->gameId}"))->releaseAfter(60)->expireAfter(600)];
    }
}
