<?php

namespace App\Jobs;

use App\Sync\SyncRosterHandler;
use App\Sync\UnitNoLongerExistsException;
use DateTimeInterface;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The queued wrapper the scheduler and the manual-trigger controller both dispatch (Story 2.4,
 * AD-23) — a roster fetch (three sequential Cav calls) stays off the request path, and
 * {@see WithoutOverlapping} gives the two dispatch paths one shared lock, so a manual
 * trigger fired mid-scheduled-run is deferred (released back to the queue, retried a minute later)
 * rather than racing it — AD-4's single-writer guarantee would otherwise be at the mercy of
 * whichever caller happens to write last. The lock expires ten minutes after it is taken, a margin past
 * `$timeout`, so a worker killed mid-run holds up the next sync for minutes, never a whole hour (#1031).
 *
 * A release counts as an attempt, and the worker's own `--tries` (1 by default, e.g. `composer dev`'s
 * `queue:listen --tries=1`) would otherwise fail a *deferred* run outright on its first release, turning
 * "deferred" into "dropped." So the job waits by time (`retryUntil`) rather than by count, and `$maxExceptions`
 * caps genuine failures. `$timeout` bounds a hung external call under the lock's expiry, so no live run outlasts its lock.
 *
 * {@see ShouldBeUnique} guards the queue itself, which the overlap lock above cannot: that lock
 * only decides what a worker does with a job it has already picked up, so ten Admin clicks used
 * to mean ten queued syncs, each deferred and retried in turn. With one `uniqueId` for every
 * dispatch, a second dispatch while a sync is queued, deferred or running is simply not queued.
 * The pending one covers the same scope, so nothing is lost. The unique lock is held
 * until the job finishes or fails, and `$uniqueFor` matches the overlap lock's expiry so a crashed
 * worker cannot block every later dispatch for long. A dispatch still waiting in the queue past it no longer blocks a
 * second one; the overlap lock still runs the two one after the other.
 */
class SyncRosterJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Unbounded by count: a deferral (the overlap lock held by another run) is a release, and a release is an
     * attempt, so a count would drop a sync that was only ever waiting its turn. {@see retryUntil()} bounds the wait
     * instead, and `$maxExceptions` bounds real failures.
     */
    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 120;

    /** Seconds before the unique lock expires on its own, matching the overlap lock's expiry. */
    public int $uniqueFor = 600;

    /**
     * `$unitId` narrows the run to one echelon (a leader's manual sync); null is the whole roster. `$acceptDepartures`
     * lets one run depart more troopers than the partial-answer guard allows, for a real mass departure (#1020).
     */
    public function __construct(
        public readonly int|string $triggeredBy = 'system',
        public readonly ?int $unitId = null,
        public readonly bool $acceptDepartures = false,
    ) {}

    public function handle(SyncRosterHandler $handler): void
    {
        try {
            $handler->handle($this->triggeredBy, $this->unitId, $this->acceptDepartures);
        } catch (UnitNoLongerExistsException $e) {
            // Permanent: retrying cannot bring the unit back, and would hold the unique lock for every attempt.
            $this->fail($e);
        }
    }

    /** How long a sync may wait behind other runs before it is given up on. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    /**
     * One id per scope, whoever triggered it: a scheduled tick and a manual click on the whole roster are the same
     * job, and so are two clicks on one echelon. Different echelons queue separately; the overlap lock below still
     * serialises them with the full sync, which keeps the single-writer guarantee.
     */
    public function uniqueId(): string
    {
        return $this->unitId === null ? 'roster' : "roster:unit:{$this->unitId}";
    }

    /**
     * Whether a sync of this scope is already queued, deferred or running, i.e. whether dispatching it now would be
     * silently dropped by {@see ShouldBeUnique}. Lets a caller tell the user so instead of reporting a sync that was
     * never queued. Advisory: it is a check-then-dispatch, and the unique lock still decides.
     *
     * It only reads whether the unique lock is held (by an unexpired owner), and never takes it: a probe that took the
     * lock for even a moment would make a scheduler tick or another "Sync now" dispatched in that moment find it held
     * and be dropped as a duplicate of a sync that was never queued.
     */
    public function isAlreadyQueued(): bool
    {
        return Cache::lock(UniqueLock::getKey($this))->isLocked();
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('roster'))->releaseAfter(60)->expireAfter(600)];
    }

    /**
     * `SyncRosterHandler` already records each failed attempt as a `sync_runs` row (Story 2.3),
     * and the screens show the latest one (2.8). This adds a log line once the job gives up for
     * good: its third exception (`$maxExceptions`), the 30-minute {@see retryUntil()} window
     * running out, or a unit that no longer exists. A job that gave up is then told apart from one
     * failed attempt without cross-referencing `failed_jobs` against `sync_runs` by hand.
     */
    public function failed(Throwable $e): void
    {
        Log::error('Roster sync failed for good.', [
            'triggeredBy' => $this->triggeredBy,
            'scope' => $this->uniqueId(),
            'exception' => $e,
        ]);
    }
}
