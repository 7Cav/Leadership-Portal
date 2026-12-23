<?php

namespace App\Commands\Syncs;

use App\Notifications\SyncFailing;
use App\Repositories\SyncAlertRepository;
use App\Repositories\SyncFailStreak;
use App\Repositories\SyncRunRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Notification;

/**
 * Tells S6 when one of the portal's syncs keeps going wrong, so a sync that stopped working is noticed in hours, not
 * found days later on a stale banner. Run by `portal:check-syncs` every 10 minutes, it reads what each sync of
 * `portal.sync_alerts.sources` recorded in `sync_runs`; the syncs themselves are untouched.
 *
 * A run that failed and a run that finished with problems (partial: the sync stored what it could, but a forum section,
 * a thread or a row could not be read) both count. When a sync's runs since its last clean one reach
 * `portal.sync_alerts.after_failures` (3; a daily sync 1; 0 turns the alert off), the serving holders of
 * `portal.sync_alerts.billets` (S6 1IC, S6 2IC) who have a portal account are told in the bell ({@see SyncFailing}),
 * with the newest run's error, once for that streak (`sync_alerts`). When a run is clean again they are told that too.
 */
class SyncFailureAlerts
{
    /** The most of a run's error the bell message quotes; the whole of it is on the runs page. */
    private const ERROR_LENGTH = 300;

    public function __construct(
        private readonly SyncRunRepository $syncRuns,
        private readonly SyncAlertRepository $alerts,
        private readonly TrooperRepository $troopers,
        private readonly UserRepository $users,
    ) {}

    /** Check every watched sync once. Returns how many bell messages went out, failing and working again together. */
    public function handle(): int
    {
        $after = (int) config('portal.sync_alerts.after_failures', 0);

        if ($after <= 0) {
            return 0;
        }

        $sent = 0;

        foreach ((array) config('portal.sync_alerts.sources', []) as $source => $sync) {
            $sent += $this->check((string) $source, (array) $sync, ($sync['daily'] ?? false) ? 1 : $after);
        }

        return $sent;
    }

    /** @param array{label?: string, route?: string, params?: array<string, string>} $sync */
    private function check(string $source, array $sync, int $after): int
    {
        $streak = $this->syncRuns->failStreak($source);
        $alert = $this->alerts->find($source);
        $label = (string) ($sync['label'] ?? $source);
        $url = route((string) ($sync['route'] ?? 'settings.roster-sync'), (array) ($sync['params'] ?? []), false);
        $sent = 0;

        // The streak S6 was told about is over: a clean run came, though another streak may have begun since.
        if ($alert !== null && ($streak->failures === 0 || $streak->failingSince?->getTimestamp() !== $alert->failing_since->getTimestamp())) {
            $sent += $this->tell(
                sprintf('%s works again: a run was clean, after it had gone wrong since %s.', $label, self::when($alert->failing_since->toDateTimeImmutable())),
                $url,
                true,
            );
            $this->alerts->clear($source);
            $alert = null;
        }

        if ($alert === null && $streak->failures >= $after && $streak->failingSince !== null) {
            $told = $this->tell($this->failingMessage($label, $streak), $url, false);

            // With nobody to tell, nothing is remembered, so a holder who signs in later still hears of it.
            if ($told > 0) {
                $this->alerts->raise($source, $streak->failingSince);
                $sent += $told;
            }
        }

        return $sent;
    }

    private function failingMessage(string $label, SyncFailStreak $streak): string
    {
        $what = match (true) {
            $streak->partial() === 0 => 'failed',
            $streak->failed === 0 => 'finished with problems',
            default => 'failed or finished with problems',
        };

        $error = trim((string) $streak->latestError);
        $error = $error === '' ? 'no error was recorded' : mb_strimwidth($error, 0, self::ERROR_LENGTH, '...');

        $runs = $streak->failures === 1
            ? sprintf('%s %s its run of %s', $label, $what, self::when($streak->failingSince))
            : sprintf('%s has %s %s runs in a row since %s', $label, $what, number_format($streak->failures), self::when($streak->failingSince));

        return "{$runs}. Latest: {$error}";
    }

    /** The portal's date and Zulu time: 16DEC26 1615Z. */
    private static function when(?DateTimeImmutable $moment): string
    {
        return $moment === null ? 'then' : strtoupper($moment->setTimezone(new DateTimeZone('UTC'))->format('dMy Hi')).'Z';
    }

    /** @return int how many people were told */
    private function tell(string $message, string $url, bool $recovered): int
    {
        $holders = $this->troopers->servingCavIdsByBillet(array_values((array) config('portal.sync_alerts.billets', [])));
        $recipients = $this->users->withCavIds($holders);

        if ($recipients->isEmpty()) {
            return 0;
        }

        Notification::send($recipients, new SyncFailing($message, $url, $recovered));

        return $recipients->count();
    }
}
