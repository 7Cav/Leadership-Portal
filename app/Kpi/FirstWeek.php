<?php

namespace App\Kpi;

use App\Models\SyncRun;
use App\Repositories\SyncRunRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The first Cav week the portal was in use: nothing before it is ever due. A weekly report, a staff report or a roll
 * call for an earlier week is not due, not overdue, not owed and not called missed, since nobody could have filled it
 * in (13DEC26: on go-live day every unit and staff member was shown as owing the week before).
 *
 * `portal.first_week` (a date, Y-m-d) sets it; any date in a week counts as that week. Left empty, it is the week of
 * the first roster sync that wrote troopers (a partial run too): the install's first day with troopers in it. Null before any such sync, when
 * no week is held back. Read once per request.
 */
final class FirstWeek
{
    private bool $read = false;

    private ?CarbonImmutable $start = null;

    public function __construct(private readonly SyncRunRepository $syncRuns) {}

    /** The start (Saturday 00:00 UTC) of the first week the portal was in use, or null when none is known yet. */
    public function start(): ?CarbonImmutable
    {
        if (! $this->read) {
            $this->read = true;
            $set = trim((string) config('portal.first_week'));
            $from = $set !== '' ? CarbonImmutable::parse($set, 'UTC') : $this->syncRuns->firstSuccessfulAt(SyncRun::SOURCE_ROSTER);
            $this->start = $from === null ? null : WeekOf::start($from);
        }

        return $this->start;
    }

    /** Whether the week containing `$week` came before the portal was in use, so nothing in it is due. */
    public function isBefore(CarbonInterface $week): bool
    {
        $start = $this->start();

        return $start !== null && WeekOf::start($week)->lessThan($start);
    }

    /** `$week`, or the first week when `$week` is before it: the week whose report cycle a page should open on. */
    public function clamp(CarbonImmutable $week): CarbonImmutable
    {
        return $this->isBefore($week) ? $this->start() : $week;
    }
}
