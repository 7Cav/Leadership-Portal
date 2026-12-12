<?php

namespace App\Commands\Demo;

use App\Authorization\ScopeResolver;
use App\Commands\Attendance\MakeupWithdrawal;
use App\Commands\Attendance\MarkAttendanceHandler;
use App\Models\CrossSectionSighting;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\CrossSectionSightingRepository;
use App\Repositories\DemoRecordDeletes;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

/**
 * Demo mode's delete buttons: an Admin deletes one record made during a live demo, as if it never happened. Each kind
 * has its own button: a section's roll call for the week (the practice and everything on it), the section's report
 * for the week, a made-up server read ({@see FakeServerPresenceHandler}), and a staff report. Only while demo mode is
 * on, and only what the demo made: a record from before demo mode went on stays, so real data cannot be lost from a
 * demo screen. Make-ups that a deleted roll call or server read gave troopers of other sections go with it, unless
 * something else that week still supports them. Each delete is audited: `demo-mode.rollcall-deleted`,
 * `demo-mode.report-deleted`, `demo-mode.server-read-deleted`, `demo-mode.staff-report-deleted`.
 */
class DeleteDemoRecordHandler
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly DemoMode $demoMode,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly DemoRecordDeletes $records,
        private readonly CrossSectionSightingRepository $sightings,
        private readonly MarkAttendanceHandler $attendance,
        private readonly AuditEnvelope $audit,
    ) {}

    /** The section's roll call for the week: the practice, its marks, replies, guests and capture. */
    public function rollcall(User $actor, int $sectionId, CarbonImmutable $week): string
    {
        [$since, $section, $week] = $this->guardSection($actor, $sectionId, $week);
        $practice = $this->records->practice($sectionId, $week) ?? throw new InvalidArgumentException('There is no roll call for this week.');

        if ($practice->created_at?->lessThan($since) && $this->records->hasRowsBefore($practice, $since)) {
            throw new InvalidArgumentException('This roll call holds data from before demo mode went on, so it stays.');
        }

        $report = $this->records->report($sectionId, $week);

        if ($report !== null && $report->created_at?->lessThan($since)) {
            throw new InvalidArgumentException('This week\'s report was made before demo mode went on, so the roll call stays.');
        }

        if ($report !== null) {
            $this->records->deleteReport($report, $practice, $since);
        }

        $guests = $this->records->sightedTroopers($practice);
        $marks = $this->records->deletePractice($practice);
        $makeups = $this->withdrawMakeups($guests, $week, $actor);

        $this->audit->recordEvent($actor->id, 'demo-mode.rollcall-deleted', $section, [
            'Week of '.self::day($week).': the roll call made during the demo was deleted.',
            self::count($marks, 'mark').', '.self::count($makeups, 'make-up').' taken back'.($report !== null ? ', the report deleted.' : '.'),
        ]);

        return ucfirst(self::count($marks, 'mark')).' deleted'.($makeups ? ', '.self::count($makeups, 'make-up').' taken back' : '').($report !== null ? ', report deleted' : '').'.';
    }

    /** The section's report for the week, and the practice's confirmation made with it. */
    public function report(User $actor, int $sectionId, CarbonImmutable $week): string
    {
        [$since, $section, $week] = $this->guardSection($actor, $sectionId, $week);
        $report = $this->records->report($sectionId, $week) ?? throw new InvalidArgumentException('There is no report for this week.');

        if ($report->created_at?->lessThan($since)) {
            throw new InvalidArgumentException('This report was made before demo mode went on, so it stays.');
        }

        $this->records->deleteReport($report, $this->records->practice($sectionId, $week), $since);
        $this->audit->recordEvent($actor->id, 'demo-mode.report-deleted', $section, [
            'Week of '.self::day($week).': the section report made during the demo was deleted.',
        ]);

        return 'Report deleted.';
    }

    /** A made-up server read: its automatic marks, the players it saw, its make-ups and its capture stamps. */
    public function serverRead(User $actor, int $sectionId, CarbonImmutable $week): string
    {
        [, , $week] = $this->guardSection($actor, $sectionId, $week);
        $practice = $this->records->practice($sectionId, $week);

        if ($practice?->capture_source !== 'demo') {
            throw new InvalidArgumentException('This week has no made-up server read.');
        }

        $guests = $this->records->sightedTroopers($practice, CrossSectionSighting::SOURCE_CAPTURE);
        $marks = $this->records->clearServerRead($practice);
        $makeups = $this->withdrawMakeups($guests, $week, $actor);

        $this->audit->recordEvent($actor->id, 'demo-mode.server-read-deleted', $practice, [
            'Week of '.self::day($week).': the made-up server read was deleted.',
            self::count($marks, 'automatic mark').', '.self::count($makeups, 'make-up').' taken back.',
        ]);

        return ucfirst(self::count($marks, 'mark')).' deleted'.($makeups ? ', '.self::count($makeups, 'make-up').' taken back' : '').'.';
    }

    /** A staff member's staff report for the week. */
    public function staffReport(User $actor, int $trooperId, CarbonImmutable $week): string
    {
        $since = $this->guard($actor);
        $week = WeekOf::start($week);
        $trooper = $this->troopers->find($trooperId) ?? throw new InvalidArgumentException('There is no such trooper.');
        $report = $this->records->staffReport($trooperId, $week) ?? throw new InvalidArgumentException('There is no staff report for this week.');

        if ($report->created_at?->lessThan($since)) {
            throw new InvalidArgumentException('This staff report was sent before demo mode went on, so it stays.');
        }

        $this->records->deleteStaffReport($report);
        $this->audit->recordEvent($actor->id, 'demo-mode.staff-report-deleted', $trooper, [
            'Week of '.self::day($week).': '.$trooper->display_name.'\'s staff report sent during the demo was deleted.',
        ]);

        return 'Staff report deleted.';
    }

    /** @return CarbonImmutable when demo mode went on */
    private function guard(User $actor): CarbonImmutable
    {
        if (! $this->scope->isAdmin($actor)) {
            throw new AuthorizationException('Only an Admin can delete demo records.');
        }

        return $this->demoMode->since() ?? throw new InvalidArgumentException('Demo mode is off, so nothing can be deleted here.');
    }

    private function guardSection(User $actor, int $sectionId, CarbonImmutable $week): array
    {
        $since = $this->guard($actor);
        $section = $this->units->find($sectionId);

        if ($section?->type !== UnitType::Section) {
            throw new InvalidArgumentException('Only a section\'s records can be deleted here.');
        }

        return [$since, $section, WeekOf::start($week)];
    }

    /** Take back the make-ups the deleted sightings gave, where nothing else that week supports them. */
    private function withdrawMakeups(array $trooperIds, CarbonImmutable $week, User $actor): int
    {
        $taken = 0;

        foreach ($trooperIds as $trooperId) {
            if (! $this->sightings->existsForTrooperInWeek($trooperId, $week)
                && $this->attendance->withdrawMakeup($trooperId, $week, $actor->id) === MakeupWithdrawal::Withdrawn) {
                $taken++;
            }
        }

        return $taken;
    }

    private static function count(int $n, string $what): string
    {
        return $n.' '.$what.($n === 1 ? '' : 's');
    }

    private static function day(CarbonImmutable $week): string
    {
        return strtoupper($week->format('dMy'));
    }
}
