<?php

namespace App\Jobs;

use App\Commands\Ics\DeliverIcsViaBot;
use App\Commands\Ics\DeliverIcsViaBotHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Queued wrapper for the portal sending one trooper's ICS (Epic 11): the forum call stays off the leader's request. A
 * send that never reached the forum is put back on the queue with growing pauses ({@see DeliverIcsViaBotHandler}
 * decides); anything else is not retried, so a trooper is never sent the ICS twice.
 *
 * The payload is the send's id alone: no message and no key sit on the queue or in `failed_jobs`.
 */
class SendIcsViaBotJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    /** Seconds before each retry of a send that never reached the forum. */
    private const PAUSES = [60, 300, 900];

    public function __construct(public readonly DeliverIcsViaBot $command, public readonly int $retry = 0) {}

    public function handle(DeliverIcsViaBotHandler $handler): void
    {
        if ($handler->handle($this->command)) {
            // A fresh job rather than release(): the sync queue (tests, a single host) cannot release.
            self::dispatch($this->command, $this->retry + 1)->delay(self::PAUSES[min($this->retry, count(self::PAUSES) - 1)]);
        }
    }

    public function failed(Throwable $e): void
    {
        app(DeliverIcsViaBotHandler::class)->giveUp($this->command, 'The PM could not be sent. Try again, or use Open forum PM.');
    }
}
