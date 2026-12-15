<?php

namespace App\Sync;

use App\Integration\Cavbot\CavbotApi;
use App\Models\SyncRun;
use App\Repositories\DiscordRepository;
use App\Repositories\SyncRunRepository;
use App\Repositories\TrooperRepository;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The sole writer of the `discord_links` cache (AD-4, AD-22, Epic 9): asks cavbot2 which serving troopers have a
 * Discord account linked to their forum account ({@see CavbotApi::discordLinks()}), a few hundred at a time, and stores
 * the answer, so a leader sees who cannot be reached on Discord before pinging them. The portal never learns the Discord
 * account itself: cavbot2 keeps the link from the forum account.
 *
 * A forum account cavbot2 did not answer for keeps what the portal knew. A batch that fails fails the run, and the
 * batches stored before it stay. The run is recorded in `sync_runs` under {@see SyncRun::SOURCE_DISCORD_LINKS}.
 */
class SyncDiscordLinksHandler
{
    /** How many forum accounts one request asks about. */
    public const BATCH = 200;

    public function __construct(
        private readonly CavbotApi $cavbot,
        private readonly TrooperRepository $troopers,
        private readonly DiscordRepository $discord,
        private readonly SyncRunRepository $syncRuns,
    ) {}

    public static function isConfigured(): bool
    {
        return app(CavbotApi::class)->isConfigured();
    }

    /**
     * @throws Throwable the failure that stopped the run, after it has been recorded
     */
    public function handle(int|string $triggeredBy = 'system'): void
    {
        $this->syncRuns->failOrphaned(SyncRun::SOURCE_DISCORD_LINKS);

        $run = $this->syncRuns->open(SyncRun::SOURCE_DISCORD_LINKS, $triggeredBy);

        try {
            $linked = 0;
            $unlinked = 0;

            foreach (array_chunk($this->troopers->servingForumUserIds(), self::BATCH) as $batch) {
                $answer = $this->cavbot->discordLinks($batch);
                $this->discord->rememberLinks($answer->linked, $answer->unlinked, CarbonImmutable::now());
                $linked += count($answer->linked);
                $unlinked += count($answer->unlinked);
            }

            // `inserted` counts the accounts with Discord linked, `inactivated` those without.
            $this->syncRuns->complete($run, inserted: $linked, updated: 0, inactivated: $unlinked, errored: 0);
        } catch (Throwable $e) {
            $this->syncRuns->fail($run, $e->getMessage());

            throw $e;
        }
    }
}
