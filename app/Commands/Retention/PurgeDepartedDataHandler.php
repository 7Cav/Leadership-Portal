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

    /**
     * The fewest days each period may be. The LOA details and the identity stay over a year: the daily full LOA sync
     * re-reads a year of leave threads, and would write a newer thread's forum text back, or lose its link to a trooper
     * whose name was cleared (changing past weeks' coverage).
     */
    public const MINIMUM_DAYS = [
        'game_identities_days' => 1,
        'loa_details_days' => 366,
        'identity_days' => 366,
        'unadmitted_users_days' => 1,
    ];

    public function __construct(
        private readonly DepartedDataRepository $departed,
        private readonly SyncRunRepository $syncRuns,
        private readonly AuditEnvelope $audit,
        private readonly int $chunk = self::CHUNK,
    ) {}

    public function handle(PurgeDepartedData $command): DepartedDataPurged
    {
        ['periods' => $periods, 'invalid' => $invalid] = self::periods();

        if ((new DepartedDataPurged($command->dryRun, $periods))->isOff()) {
            return new DepartedDataPurged($command->dryRun, $periods, invalid: $invalid);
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
        $tally = function () use ($command, $periods, $invalid, &$troopers, &$users) {
            return new DepartedDataPurged($command->dryRun, $periods, $troopers->gameIdentities, $troopers->loas, $troopers->troopers, $users, $invalid);
        };
        // Each chunk commits on its own: its counts are saved on the run as it goes, so a run killed before it can close
        // still shows how much it had removed.
        $saveCounts = function () use ($run, $tally) {
            if ($run !== null) {
                $this->syncRuns->saveCursor($run, ['counts' => $tally()->lines()]);
            }
        };

        try {
            if ($cutoffs->latest() !== null) {
                $after = 0;
                while (($ids = $this->departed->departedBefore($cutoffs->latest(), $after, $this->chunk)) !== []) {
                    $troopers = $troopers->plus($this->departed->purge($ids, $cutoffs, $command->dryRun));
                    $after = max($ids);
                    $saveCounts();
                }
            }

            if ($usersCutoff !== null) {
                $after = 0;
                while (($ids = $this->departed->unadmittedUsersBefore($usersCutoff, $after, $this->chunk)) !== []) {
                    $users += $this->departed->deleteUnadmittedUsers($ids, $usersCutoff, $command->dryRun);
                    $after = max($ids);
                    $saveCounts();
                }
            }
        } catch (Throwable $e) {
            // Never the exception's message: a query error carries ids and values, and the audit log is never pruned. The
            // worker log keeps the detail. Each step is tried on its own, so a failing database here cannot hide `$e`.
            $why = 'Stopped on an unexpected error ('.class_basename($e).'); the chunks before it stay removed.';

            if ($run !== null) {
                try {
                    $this->syncRuns->fail($run, $why, internal: true);
                } catch (Throwable $failed) {
                    report($failed);
                }

                try {
                    $this->audit->recordAsSystem(self::ACTION, fn () => $run, [...$tally()->lines(), $why]);
                } catch (Throwable $failed) {
                    report($failed);
                }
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
     * The retention periods in days, read from `config('portal.retention')`: null for a kind never removed. Unset (null
     * or empty) is never. Anything but plain digits, or fewer days than {@see MINIMUM_DAYS}, is refused rather than
     * guessed at: `true` (which `env()` makes of "true") is not one day, nor "0400" four hundred. A refused kind is never
     * removed and is listed in `invalid`, for the command to say so and fail.
     *
     * @return array{periods: array<string, int|null>, invalid: list<string>}
     */
    public static function periods(): array
    {
        $periods = [];
        $invalid = [];

        foreach (self::MINIMUM_DAYS as $key => $minimum) {
            $value = config("portal.retention.{$key}");
            $digits = is_int($value) ? (string) $value : (is_string($value) ? trim($value) : null);

            if ($value === null || $digits === '') {
                $periods[$key] = null;
            } elseif ($digits !== null && preg_match('/^[1-9][0-9]{0,5}$/', $digits) === 1 && (int) $digits >= $minimum) {
                $periods[$key] = (int) $digits;
            } else {
                $periods[$key] = null;
                $invalid[] = $key;
            }
        }

        return ['periods' => $periods, 'invalid' => $invalid];
    }
}
