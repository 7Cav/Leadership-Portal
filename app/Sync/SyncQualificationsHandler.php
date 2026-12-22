<?php

namespace App\Sync;

use App\Integration\Cav\CavApi;
use App\Integration\Cav\Data\CavAward;
use App\Models\QualificationBadge;
use App\Models\SyncRun;
use App\Repositories\SyncRunRepository;
use App\Repositories\TrooperQualificationRepository;
use App\Repositories\TrooperQualificationWrite;
use App\Repositories\TrooperRepository;
use Throwable;

/**
 * The sole writer of the `trooper_qualifications` cache (AD-4, AD-22): reads the awards on every serving trooper's
 * milpac from the full roster ({@see CavApi::fetchAwards()}), keeps the skill badges the roll call shows
 * ({@see QualificationBadge}), and replaces each trooper's stored badges with them, so a badge Cav takes away goes too.
 * Run once a day: the full roster is far larger than the `/lite` one the hourly roster sync reads, and badges change
 * rarely.
 *
 * A milpac id the portal has no trooper for (the roster sync has not run since they joined) is skipped, and so is one
 * that more than one trooper carries. A row Cav sent that could not be read leaves that trooper's badges as they were
 * and makes the run partial. A failed read records a failed run and writes nothing, so the roll call keeps the badges
 * it had. The run is recorded in `sync_runs` under {@see SyncRun::SOURCE_QUALIFICATIONS}.
 */
class SyncQualificationsHandler
{
    public function __construct(
        private readonly CavApi $cav,
        private readonly TrooperRepository $troopers,
        private readonly TrooperQualificationRepository $qualifications,
        private readonly SyncRunRepository $syncRuns,
    ) {}

    /**
     * @throws Throwable the failure that stopped the run, after it has been recorded
     */
    public function handle(int|string $triggeredBy = 'system'): void
    {
        $this->syncRuns->failOrphaned(SyncRun::SOURCE_QUALIFICATIONS);

        $run = $this->syncRuns->open(SyncRun::SOURCE_QUALIFICATIONS, $triggeredBy);

        try {
            $read = $this->cav->fetchAwards(QualificationBadge::allNames());

            $trooperIds = $this->troopers->idsByCavId(array_keys($read->awardsByCavId));
            $byTrooper = [];

            foreach ($read->awardsByCavId as $cavId => $awards) {
                $ids = $trooperIds[$cavId] ?? [];

                // No trooper yet, or more than one carrying the id: nothing to pin the badges on without guessing.
                if (count($ids) === 1) {
                    $byTrooper[$ids[0]] = array_map(fn (CavAward $award) => new TrooperQualificationWrite(
                        name: $award->name,
                        details: $award->details,
                        sameDayRecords: $award->sameDayRecords,
                        priorCourse: $award->priorCourse,
                        awardedOn: $award->awardedOn,
                        imageUrl: $award->imageUrl,
                        uid: $award->uid,
                    ), $awards);
                }
            }

            $counts = $this->qualifications->sync($byTrooper);
            $errored = count($read->errors);

            $this->syncRuns->complete(
                $run,
                inserted: $counts['inserted'],
                updated: $counts['updated'],
                inactivated: $counts['deleted'],
                errored: $errored,
                error: $errored > 0 ? "{$errored} roster rows could not be read, so those troopers keep the badges they had." : null,
            );
        } catch (Throwable $e) {
            $this->syncRuns->fail($run, $e->getMessage());

            throw $e;
        }
    }
}
