<?php

namespace App\Commands\Reminders;

use App\Authorization\ReportsOwed;
use App\Authorization\ScopeResolver;
use App\Commands\Practices\PracticeSchedule;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Notifications\Reminder;
use App\Repositories\NotificationRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UserRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * The bell's reminders before something is late, sent by `portal:send-reminders` every hour. Each person gets each one
 * once a week ({@see Reminder::$key}), and only while the thing is still undone:
 *
 *  - **Reports due.** From {@see REPORT_HOURS_BEFORE} hours before a week's 2359Z Saturday deadline, the reports the
 *    person still owes for it, by the rule the shell's due banner uses ({@see ReportsOwed}): their line units' weekly
 *    reports and their own staff report.
 *  - **Roll call not posted.** From {@see ROLLCALL_HOURS_BEFORE} hours before a section's practice starts, to the
 *    leaders who command that section (SL and ASL by billet, or an acting lead), while its roll call is not marked
 *    posted. A cancelled week, a week confirmed not held and a section with no slot get nothing.
 *
 * Only people who command something get one, so a departed trooper (whose billet confers nothing) never does. The
 * tutorial's practice copies live in their own databases, which the scheduler never reads.
 */
class SendReminders
{
    public const REPORT_HOURS_BEFORE = 12;

    public const ROLLCALL_HOURS_BEFORE = 24;

    public function __construct(
        private readonly UserRepository $users,
        private readonly ScopeResolver $scope,
        private readonly ReportsOwed $reportsOwed,
        private readonly PracticeSchedule $schedule,
        private readonly SectionPracticeRepository $practices,
        private readonly NotificationRepository $notifications,
    ) {}

    /** Sends what is due at `$now`; how many reminders were sent. */
    public function handle(CarbonImmutable $now): int
    {
        $now = $now->utc();
        $sent = 0;

        foreach ($this->users->all() as $user) {
            $sent += $this->reports($user, $now);

            foreach ($this->scope->commandedBy($user)->filter(fn (Unit $unit) => $unit->type === UnitType::Section) as $section) {
                $sent += $this->rollcall($user, $section, $now);
            }
        }

        return $sent;
    }

    private function reportsWindowOpen(CarbonImmutable $now): bool
    {
        $due = WeekOf::reportDue(WeekOf::lastEnded($now));

        return $now->greaterThanOrEqualTo($due->subHours(self::REPORT_HOURS_BEFORE)) && $now->lessThanOrEqualTo($due);
    }

    private function reports(User $user, CarbonImmutable $now): int
    {
        if (! $this->reportsWindowOpen($now)) {
            return 0;
        }

        $weekStart = WeekOf::lastEnded($now);
        $key = 'reports:'.$weekStart->toDateString();

        if ($this->notifications->hasKeyed($user->id, Reminder::KIND, $key)) {
            return 0;
        }

        $owed = $this->reportsOwed->of($user, $weekStart);

        if ($owed === []) {
            return 0;
        }

        $names = array_map(fn (array $report) => $report['kind'] === 'staff' ? 'your staff report' : "the {$report['label']} report", $owed);

        Notification::send($user, new Reminder($key, 'Due 2359Z today: '.self::listed($names).'.', $owed[0]['href']));

        return 1;
    }

    private function rollcall(User $user, Unit $section, CarbonImmutable $now): int
    {
        $sent = 0;

        // The running week and the next: a practice early on Saturday is reminded about on the Friday before.
        foreach ([WeekOf::start($now), WeekOf::upcoming($now)] as $weekStart) {
            $practice = $this->practices->find($section->id, $weekStart);
            $window = $this->schedule->scheduledWindow($section->id, $weekStart, $practice);

            if ($window === null || $practice?->rollcall_posted_at !== null || $practice?->not_held === true
                || $now->greaterThanOrEqualTo($window->start) || $now->lessThan($window->start->subHours(self::ROLLCALL_HOURS_BEFORE))) {
                continue;
            }

            $key = "rollcall:{$weekStart->toDateString()}:{$section->id}";

            if ($this->notifications->hasKeyed($user->id, Reminder::KIND, $key)) {
                continue;
            }

            $label = $section->callsign ?? $section->name;
            $starts = strtoupper($window->start->utc()->format('dMy Hi')).'Z';

            Notification::send($user, new Reminder(
                $key,
                "The {$label} roll call is not posted yet. Practice starts {$starts}.",
                route('rollcall.show', ['unit' => $section->id, 'week' => $weekStart->toDateString()]),
            ));
            $sent++;
        }

        return $sent;
    }

    /** @param  list<string>  $items */
    private static function listed(array $items): string
    {
        if (count($items) < 2) {
            return $items[0] ?? '';
        }

        return implode(', ', array_slice($items, 0, -1)).' and '.$items[array_key_last($items)];
    }
}
