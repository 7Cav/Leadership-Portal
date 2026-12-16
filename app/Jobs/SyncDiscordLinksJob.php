<?php

namespace App\Jobs;

use App\Sync\SyncDiscordLinksHandler;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * The queued wrapper of the daily Discord link check ({@see SyncDiscordLinksHandler}, Epic 9). One run at a time; a
 * failed run is tried again twice, and the next day's run asks afresh anyway.
 */
class SyncDiscordLinksJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 120;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(
        public readonly int|string $triggeredBy = 'system',
    ) {}

    public function uniqueId(): string
    {
        return 'discord-links';
    }

    public function handle(SyncDiscordLinksHandler $handler): void
    {
        $handler->handle($this->triggeredBy);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('discord-links'))->releaseAfter(60)->expireAfter(600)];
    }
}
