<?php

namespace App\Commands\WeeklyReports;

use App\Commands\Attendance\MakeupBasis;
use DateTimeImmutable;

/**
 * Send — freeze — a unit's weekly report for the Cav week containing `$week` (any moment in that
 * week; the handler maps it to `week_start` through `WeekOf`, AD-11). `$reason` is required
 * (AD-16: report sends are reason-required); `$notes`, `$trainingSubject` and `$unaccounted` are
 * the leader's content exactly as confirmed in the pre-send overview (5.5), frozen as given.
 * `$makeupChecks` answers, for a section, whether each trooper who still owes a make-up for the week made it up.
 * Handled by {@see SendWeeklyReportHandler}.
 */
final readonly class SendWeeklyReport
{
    /**
     * @param  list<array{trooper_id: int, reason: string}>  $unaccounted
     * @param  list<array{trooper_id: int, done: bool, makeup?: ?MakeupBasis}>  $makeupChecks  a `done` answer carries what the make-up stood for (#661)
     */
    public function __construct(
        public int $unitId,
        public DateTimeImmutable $week,
        public ?string $reason,
        public ?string $notes,
        public ?string $trainingSubject = null,
        public array $unaccounted = [],
        public array $makeupChecks = [],
        // Where the send started (#703): `rollcall` or `report`, null when not said. Recorded, never checked.
        public ?string $sentFrom = null,
    ) {}
}
