<?php

namespace App\Authorization;

use App\Models\User;
use App\Repositories\StaffReportRepository;
use App\Repositories\WeeklyReportRepository;
use Carbon\CarbonImmutable;

/**
 * The reports a user still owes for one Cav week: the weekly report of each line unit they command (billet or acting
 * lead, the units whose report they send) while it is not sent, and their own staff report while they owe one and
 * have not sent it. One rule for the shell's due banner and the bell reminder, so the two never disagree.
 */
class ReportsOwed
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly StaffReportAccess $staffReports,
        private readonly WeeklyReportRepository $weeklyReports,
        private readonly StaffReportRepository $sentStaffReports,
    ) {}

    /**
     * Each report owed, unit reports first: `kind` (`unit` or `staff`), the unit's `label` (null for the staff report)
     * and the `href` that opens it.
     *
     * @return list<array{kind: string, label: ?string, href: string}>
     */
    public function of(User $user, CarbonImmutable $weekStart): array
    {
        $week = $weekStart->toDateString();
        $units = $this->scope->commandedBy($user)->filter(fn ($unit) => $unit->isLine())->values();
        // One query for the week's reports; a reopened report is a draft again, so it is owed.
        $sent = $units->isEmpty() ? collect() : $this->weeklyReports->forUnits($units->pluck('id')->all(), $weekStart)
            ->filter(fn ($report) => $report->status->value === 'sent');
        $reports = $units
            ->reject(fn ($unit) => $sent->has($unit->id))
            ->map(fn ($unit) => [
                'kind' => 'unit',
                'label' => $unit->callsign ?? $unit->name,
                'href' => route('reports.show', ['unit' => $unit->id, 'week' => $week]),
            ])
            ->values();

        $trooper = $this->staffReports->ownTrooper($user);
        if ($trooper !== null && $this->staffReports->owes($trooper, $weekStart) !== null && $this->sentStaffReports->find($trooper->id, $weekStart) === null) {
            $reports->push([
                'kind' => 'staff',
                'label' => null,
                'href' => route('staff-report.show', ['trooper' => $trooper->id, 'week' => $week]),
            ]);
        }

        return $reports->all();
    }
}
