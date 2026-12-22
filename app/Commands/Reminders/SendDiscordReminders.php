<?php

namespace App\Commands\Reminders;

use App\Authorization\ReportsOwed;
use App\Authorization\ScopeResolver;
use App\Commands\Discord\DiscordOutbox;
use App\Commands\Discord\DiscordRecipient;
use App\Commands\Practices\PracticeSchedule;
use App\Integration\Cavbot\CavbotUnavailable;
use App\Loa\LoaCoverage;
use App\Models\DiscordSubscription;
use App\Models\RollcallSignature;
use App\Models\SectionPractice;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Repositories\DiscordRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use App\Support\Time\WeekLabel;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Reminders on Discord from CavBot (Epic 9, 9.3), for those who said yes to {@see DiscordSubscription::REMINDERS}
 * (off until they do). Sent by `portal:send-reminders` every hour, beside the bell's reminders ({@see SendReminders}),
 * each once per person per week ({@see DiscordOutbox}):
 *
 *  - **Sign the roll call** (`reminder-sign`). From {@see SIGN_HOURS_BEFORE} hours before the week's signatures close
 *    (2359Z Friday), to each trooper still unsigned on a roll call posted with its forum thread, linking the thread. A
 *    trooper whose leave covers the week, a cancelled week and a week confirmed not held get nothing.
 *  - **Report due** (`reminder-report-due`). From {@see REPORT_HOURS_BEFORE} hours before a week's report deadline
 *    (2359Z Saturday), the reports the person still owes ({@see ReportsOwed}).
 *  - **Report overdue** (`reminder-report-overdue`). In the {@see OVERDUE_HOURS_AFTER} hours after the deadline, the
 *    reports still owed for it.
 *  - **Roll call not posted** (`reminder-post`). From {@see SendReminders::ROLLCALL_HOURS_BEFORE} hours before a
 *    section's practice, to the leaders who command it, while its roll call is not posted: the bell's reminder, on
 *    Discord.
 *
 * Kept by forum account, so it reaches anyone who said yes, whether or not they can sign in. When cavbot2 cannot be
 * reached nothing is logged, and the next hour's run sends what is still due.
 */
class SendDiscordReminders
{
    public const SIGN_HOURS_BEFORE = 24;

    public const REPORT_HOURS_BEFORE = 24;

    public const OVERDUE_HOURS_AFTER = 24;

    public const SIGN = 'reminder-sign';

    public const REPORT_DUE = 'reminder-report-due';

    public const REPORT_OVERDUE = 'reminder-report-overdue';

    public const POST = 'reminder-post';

    public function __construct(
        private readonly DiscordOutbox $outbox,
        private readonly DiscordRepository $discord,
        private readonly UserRepository $users,
        private readonly ScopeResolver $scope,
        private readonly ReportsOwed $reportsOwed,
        private readonly PracticeSchedule $schedule,
        private readonly SectionPracticeRepository $practices,
        private readonly AttendanceRepository $attendance,
        private readonly TrooperRepository $troopers,
        private readonly UnitRepository $units,
        private readonly LoaCoverage $loas,
    ) {}

    /** Sends what is due at `$now`; how many people were reached on Discord. */
    public function handle(CarbonImmutable $now): int
    {
        if (! $this->outbox->available()) {
            return 0;
        }

        $subscribers = array_flip($this->discord->subscribersOf(DiscordSubscription::REMINDERS));

        if ($subscribers === []) {
            return 0;
        }

        $now = $now->utc();
        $sent = 0;

        try {
            $sent += $this->signatures($subscribers, $now);

            foreach ($this->users->all() as $user) {
                if (! isset($subscribers[(int) $user->forum_user_id])) {
                    continue;
                }

                $sent += $this->reports($user, $now);
                $sent += $this->posts($user, $now);
            }
        } catch (CavbotUnavailable $e) {
            // Nothing past this point was logged; the next run sends what is still due.
            Log::warning('Discord reminders stopped: CavBot could not be reached.', ['exception' => $e->getMessage()]);
        }

        return $sent;
    }

    /** @param  array<int, int>  $subscribers  forum user ids as keys */
    private function signatures(array $subscribers, CarbonImmutable $now): int
    {
        $weekStart = WeekOf::start($now);
        $closes = WeekOf::next($weekStart)->subMinute();

        if ($now->lessThan($closes->subHours(self::SIGN_HOURS_BEFORE)) || $now->greaterThan($closes)) {
            return 0;
        }

        $sent = 0;

        foreach ($this->practices->postedWithThreadFrom($weekStart) as $practice) {
            /** @var SectionPractice $practice */
            if (! $practice->week_start->equalTo($weekStart) || $practice->not_held === true || $practice->slot_cancelled === true) {
                continue;
            }

            $section = $this->units->find((int) $practice->section_id);

            if ($section === null) {
                continue;
            }

            $marks = $this->attendance->forPractice($practice)->keyBy('trooper_id');
            $waiting = $this->troopers->onRollcall($section, $weekStart)->troopers->filter(
                fn ($trooper) => $trooper->forum_user_id !== null
                    && isset($subscribers[(int) $trooper->forum_user_id])
                    && ($marks->get($trooper->id)?->rollcall ?? RollcallSignature::Unsigned) === RollcallSignature::Unsigned,
            );

            if ($waiting->isEmpty()) {
                continue;
            }

            $covers = $this->loas->forTroopers($waiting->pluck('id')->all(), $weekStart);
            $recipients = $waiting
                ->reject(fn ($trooper) => isset($covers[$trooper->id]) && $covers[$trooper->id]->isCovered())
                ->map(fn ($trooper) => new DiscordRecipient((int) $trooper->forum_user_id, (string) $trooper->username, $trooper->id))
                ->values()
                ->all();

            $label = $section->callsign ?? $section->name;
            $sent += $this->outbox->send(
                self::SIGN,
                "sign:{$section->id}:{$weekStart->toDateString()}",
                $recipients,
                "Sign {$label}'s roll call for the week ending ".WeekLabel::ending($weekStart).'. Signatures close '.self::zulu($closes).'. Reply on its forum thread.',
                (string) $practice->rollcall_thread_url,
            );
        }

        return $sent;
    }

    private function reports(User $user, CarbonImmutable $now): int
    {
        $weekStart = WeekOf::lastEnded($now);
        $due = WeekOf::reportDue($weekStart);

        // Due: from 24 hours before the deadline. Overdue: in the day after it, so a week long overdue is not raised now.
        if ($now->lessThan($due->subHours(self::REPORT_HOURS_BEFORE)) || $now->greaterThan($due->addHours(self::OVERDUE_HOURS_AFTER))) {
            return 0;
        }

        $owed = $this->reportsOwed->of($user, $weekStart);

        if ($owed === []) {
            return 0;
        }

        $overdue = $now->greaterThan($due);
        $names = array_map(fn (array $report) => $report['kind'] === 'staff' ? 'your staff report' : "the {$report['label']} report", $owed);
        $week = WeekLabel::ending($weekStart);

        return $this->outbox->send(
            $overdue ? self::REPORT_OVERDUE : self::REPORT_DUE,
            "reports:{$weekStart->toDateString()}",
            [self::recipient($user)],
            $overdue
                ? 'Overdue since '.self::zulu($due).': '.self::listed($names)." for the week ending {$week}."
                : 'Due '.self::zulu($due).': '.self::listed($names)." for the week ending {$week}.",
            url($owed[0]['href']),
        );
    }

    private function posts(User $user, CarbonImmutable $now): int
    {
        $sent = 0;

        foreach ($this->scope->commandedBy($user)->filter(fn (Unit $unit) => $unit->type === UnitType::Section) as $section) {
            // The running week and the next: a practice early on Saturday is reminded about on the Friday before.
            foreach ([WeekOf::start($now), WeekOf::upcoming($now)] as $weekStart) {
                $practice = $this->practices->find($section->id, $weekStart);
                $window = $this->schedule->scheduledWindow($section->id, $weekStart, $practice);

                if ($window === null || $practice?->rollcall_posted_at !== null || $practice?->not_held === true
                    || $now->greaterThanOrEqualTo($window->start) || $now->lessThan($window->start->subHours(SendReminders::ROLLCALL_HOURS_BEFORE))) {
                    continue;
                }

                $label = $section->callsign ?? $section->name;
                $sent += $this->outbox->send(
                    self::POST,
                    "post:{$section->id}:{$weekStart->toDateString()}",
                    [self::recipient($user)],
                    "The {$label} roll call is not posted yet. Practice starts ".self::zulu($window->start).'.',
                    route('rollcall.show', ['unit' => $section->id, 'week' => $weekStart->toDateString()]),
                );
            }
        }

        return $sent;
    }

    private static function recipient(User $user): DiscordRecipient
    {
        return new DiscordRecipient((int) $user->forum_user_id, (string) $user->username, null, $user->id);
    }

    private static function zulu(CarbonImmutable $at): string
    {
        return strtoupper($at->utc()->format('dMy Hi')).'Z';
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
