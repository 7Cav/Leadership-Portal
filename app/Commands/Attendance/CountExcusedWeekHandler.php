<?php

namespace App\Commands\Attendance;

use App\Authorization\ScopeResolver;
use App\Kpi\AutoExcused;
use App\Models\ExcusedWeekOverride;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\ExcusedWeekOverrideRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Repositories\WeeklyReportRepository;
use App\Support\Audit\ActingFor;
use App\Support\Audit\AuditEnvelope;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Closure;

/**
 * "Count this week" and "Excuse again" on the roll call (13DEC26): a trooper's automatically excused week ({@see
 * AutoExcused}, the first week after joining or a transfer) counts like any other week, or goes back to excused. One
 * audited action each, `rollcall.week_counted` or `rollcall.week_excused`, no reason: the choice is the leader's, as a
 * mark is. `AutoExcused` reads the stored choice, so the KPIs, the roll call and its forum post, the roster and the
 * reports all follow.
 *
 * The same rules as marking the week: the section's write scope (its SL and ASL and anyone above, AD-8), never while
 * viewing as someone else, a section, a week from `WeekOf::floor()` on, and a trooper on that section's roll call for
 * the week (`TrooperRepository::idsOnRollcall`). Counting needs a week the portal does excuse automatically. A week whose
 * report was sent is locked (AD-12): refused with `RollcallWeekLockedException`, checked again first inside the audited
 * transaction under the report's shared lock, so a send landing mid-write cannot slip one through.
 *
 * Idempotent: counting a week already counted, or excusing one that is not counted, writes and logs nothing.
 */
class CountExcusedWeekHandler
{
    public const COUNTED = 'rollcall.week_counted';

    public const EXCUSED = 'rollcall.week_excused';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly WeeklyReportRepository $reports,
        private readonly ExcusedWeekOverrideRepository $overrides,
        private readonly AutoExcused $autoExcused,
        private readonly AuditEnvelope $audit,
        private readonly ActingFor $acting,
    ) {}

    /**
     * The week's stored count after the change: the row when counted, null when excused.
     *
     * @throws CountExcusedWeekForbiddenException when the section is outside the actor's write scope, or they are viewing as someone.
     * @throws InvalidAttendanceMarkException when the unit is not a section, the week is before the floor, the trooper is not on
     *                                        the roll call, or the week is not excused automatically.
     * @throws RollcallWeekLockedException when the section's report for the week has been sent.
     */
    public function handle(User $actor, CountExcusedWeek $command): ?ExcusedWeekOverride
    {
        if ($this->scope->activeViewAs($actor) !== null) {
            throw CountExcusedWeekForbiddenException::viewingAs();
        }

        if (! $this->scope->writeScope($actor)->contains($command->sectionId)) {
            throw CountExcusedWeekForbiddenException::outOfScope();
        }

        if ($this->units->find($command->sectionId)?->type !== UnitType::Section) {
            throw InvalidAttendanceMarkException::notASection($command->sectionId);
        }

        $weekStart = WeekOf::start($command->week);

        if (WeekOf::isBeforeFloor($weekStart)) {
            throw InvalidAttendanceMarkException::weekBeforeFloor($weekStart);
        }

        if ($this->reports->isSentFor($command->sectionId, $weekStart)) {
            throw RollcallWeekLockedException::for($command->sectionId, $weekStart);
        }

        if ($this->troopers->idsOnRollcall($command->sectionId, $weekStart, [$command->trooperId])->isEmpty()) {
            throw InvalidAttendanceMarkException::notPlacedInSection([$command->trooperId], $command->sectionId);
        }

        $current = $this->overrides->find($command->trooperId, $weekStart);

        if (! $command->count) {
            if ($current !== null) {
                $this->write(self::EXCUSED, $actor, $command->sectionId, $weekStart, fn () => $this->overrides->uncount($command->trooperId, $weekStart));
            }

            return null;
        }

        if ($current !== null) {
            return $current;
        }

        if (! isset($this->autoExcused->detailsFor([$command->trooperId], $weekStart)[$command->trooperId])) {
            throw InvalidAttendanceMarkException::notAutoExcused();
        }

        [$by] = $this->acting->attribute($actor->id);

        return $this->write(self::COUNTED, $actor, $command->sectionId, $weekStart, fn () => $this->overrides->count($command->trooperId, $weekStart, $command->sectionId, $by));
    }

    /**
     * One audited write, the sent check first inside its transaction (AD-12). Answers what `$mutation` wrote or removed.
     *
     * @param  Closure(): ?ExcusedWeekOverride  $mutation
     */
    private function write(string $action, User $actor, int $sectionId, CarbonImmutable $weekStart, Closure $mutation): ExcusedWeekOverride
    {
        return $this->audit->record(
            actorId: $actor->id,
            action: $action,
            reason: null,
            reasonRequired: false,
            mutation: function () use ($sectionId, $weekStart, $mutation) {
                if ($this->reports->isSentFor($sectionId, $weekStart)) {
                    throw RollcallWeekLockedException::for($sectionId, $weekStart);
                }

                return $mutation();
            },
        );
    }
}
