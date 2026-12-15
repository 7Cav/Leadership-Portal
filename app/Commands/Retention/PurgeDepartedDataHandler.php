<?php

namespace App\Commands\Retention;

use App\Models\SyncRun;
use App\Repositories\DepartedCutoffs;
use App\Repositories\DepartedDataRepository;
use App\Repositories\DepartedPurgeCounts;
use App\Repositories\SyncRunRepository;
use App\Support\Audit\AuditEnvelope;
use Throwable;

/**
 * The daily retention purge (#1089, `portal:purge-departed`): the data of troopers who left longer ago than its period
 * in `config('portal.retention')`, and the portal accounts never admitted, removed or anonymised as
 * {@see DepartedDataRepository} describes. Every period is null until S1 agrees it, and null removes nothing, so with
 * none set a run does nothing at all.
 *
 * Troopers and accounts are taken {@see CHUNK} at a time, each chunk in its own transaction, so no run holds a long
 * lock. A run is one `sync_runs` row under {@see SyncRun::SOURCE_RETENTION} and one system audit entry
 * (`retention.purged`) about it with the counts, written also when the run stops on an error, with what it had done by
 * then (the chunks before the error stay committed).
 */
class PurgeDepartedDataHandler
{
    public const ACTION = 'retention.purged';

    public const CHUNK = 200;

    public function __construct(
        private readonly DepartedDataRepository $departed,
        private readonly SyncRunRepository $syncRuns,
        private readonly AuditEnvelope $audit,
    ) {}

    public function handle(PurgeDepartedData $command): DepartedDataPurged
    {
        $periods = self::periods();

        if ((new DepartedDataPurged($command->dryRun, $periods))->isOff()) {
            return new DepartedDataPurged($command->dryRun, $periods);
        }

        $before = fn (?int $days) => $days === null ? null : $command->now->subDays($days);
        $cutoffs = new DepartedCutoffs(
            gameIdentities: $before($periods['game_identities_days']),
            loaDetails: $before($periods['loa_details_days']),
            identity: $before($periods['identity_days']),
        );
        $usersCutoff = $before($periods['unadmitted_users_days']);

        $run = null;
        if (! $command->dryRun) {
            $this->syncRuns->failOrphaned(SyncRun::SOURCE_RETENTION);
            $run = $this->syncRuns->open(SyncRun::SOURCE_RETENTION, 'system');
        }

        $troopers = new DepartedPurgeCounts;
        $users = 0;
        // By reference: the counts so far, read when the run ends or stops.
        $tally = function () use ($command, $periods, &$troopers, &$users) {
            return new DepartedDataPurged($command->dryRun, $periods, $troopers->gameIdentities, $troopers->loas, $troopers->troopers, $users);
        };

        try {
            if ($cutoffs->latest() !== null) {
                $after = 0;
                while (($ids = $this->departed->departedBefore($cutoffs->latest(), $after, self::CHUNK)) !== []) {
                    $troopers = $troopers->plus($this->departed->purge($ids, $cutoffs, $command->dryRun));
                    $after = max($ids);
                }
            }

            if ($usersCutoff !== null) {
                $after = 0;
                while (($ids = $this->departed->unadmittedUsersBefore($usersCutoff, $after, self::CHUNK)) !== []) {
                    $users += $this->departed->deleteUnadmittedUsers($ids, $usersCutoff, $command->dryRun);
                    $after = max($ids);
                }
            }
        } catch (Throwable $e) {
            if ($run !== null) {
                $this->syncRuns->fail($run, $e->getMessage(), internal: true);
                $this->audit->recordAsSystem(self::ACTION, fn () => $run, [...$tally()->lines(), 'Stopped on an error: '.$e->getMessage()]);
            }

            throw $e;
        }

        $result = $tally();

        if ($run !== null) {
            $this->audit->recordAsSystem(self::ACTION, function () use ($run, $result) {
                $this->syncRuns->complete($run, 0, $result->rowsChanged(), 0, 0);

                return $run;
            }, $result->lines());
        }

        return $result;
    }

    /**
     * The retention periods in days, null for a kind never removed. The config already turns anything but a whole
     * number of days, 1 or more, into null; this checks again, so a value set some other way cannot purge everything.
     *
     * @return array{game_identities_days: int|null, loa_details_days: int|null, identity_days: int|null, unadmitted_users_days: int|null}
     */
    public static function periods(): array
    {
        $days = function (string $key): ?int {
            $value = config("portal.retention.{$key}");

            return is_int($value) && $value >= 1 ? $value : null;
        };

        return [
            'game_identities_days' => $days('game_identities_days'),
            'loa_details_days' => $days('loa_details_days'),
            'identity_days' => $days('identity_days'),
            'unadmitted_users_days' => $days('unadmitted_users_days'),
        ];
    }
}
