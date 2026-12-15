<?php

namespace App\Repositories;

use App\Models\ReportEditRequest;
use App\Models\Unit;
use App\Models\WeeklyReport;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;

/**
 * Sole DB access for `weekly_reports` (AD-2, AD-12, AD-22). Portal-owned: this repository is the
 * table's only writer — `send()` driven by 5.6's audited send Command, `saveDraft()` for a draft —
 * and no `Sync/` handler ever writes it. One row per `(unit_id, week_start)` — the UNIQUE key — so
 * every write below creates that row if absent or updates it in place, never adding a second.
 *
 * Storage-shaped by design: `$kpis` goes in and comes back (`WeeklyReport::$kpis`) as the plain
 * array that is stored — the six KPIs with numerators/denominators and deltas. Mapping 5.1's typed
 * result to and from it, and computing `$contentDigest`, belong to the caller.
 *
 * A sent report is frozen (AD-12): any write to a sent unit-week throws
 * `WeeklyReportAlreadySentException` and leaves the row untouched, with one exception: a report
 * reopened inside its edit window ({@see ReportEditWindow}) may be sent again, which freezes a new
 * snapshot and keeps the one it replaces in `revisions`. A draft is never saved over a sent report,
 * reopened or not.
 *
 * Every `$weekStart` must be a Saturday 00:00 UTC (AD-11), given in any timezone (it is compared
 * as an instant); anything else throws `InvalidArgumentException` rather than keying a report to
 * a non-week.
 */
interface WeeklyReportRepository
{
    /**
     * The unit's report for the week, or null when none has been saved — a read that never
     * creates one.
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function find(int $unitId, CarbonInterface $weekStart): ?WeeklyReport;

    /**
     * Whether the unit's report for the week has been **really** sent: status sent and not a
     * generated demo report (`is_demo`, #115). A sent report freezes its week's facts (AD-12), so
     * the rollcall of that unit-week is locked from then on; a draft, no report at all, or a demo
     * report leaves it open — the demo design relies on a leader marking over a demo week to make
     * it real. A sent report reopened inside its edit window ({@see ReportEditWindow::isEditing()})
     * leaves it open too, until it is sent again or its deadline passes. A read that never creates a row.
     *
     * Takes a shared lock on the unit-week's row (or, when there is none yet, on the gap its key
     * would go into), so called inside a write transaction it holds until that transaction ends: a
     * concurrent `send()` — which locks the same row for update before flipping it to sent — waits
     * for the write to commit, and a write that starts after a send waits for the send and then
     * sees it. A save and a send of one unit-week therefore never interleave.
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function isSentFor(int $unitId, CarbonInterface $weekStart): bool;

    /**
     * The week's reports — draft or sent — of every unit in `$unitIds` that has one, keyed by
     * `unit_id`, in one query: a roll-up reads all its children's reports at once (5.7, AD-13).
     * A unit with no report is simply absent. Never creates a row.
     *
     * @param  list<int>  $unitIds
     * @return Collection<int, WeeklyReport>
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function forUnits(array $unitIds, CarbonInterface $weekStart): Collection;

    /**
     * The unit's **sent** reports for weeks before `$weekStart`, newest first, at most `$limit`,
     * each with its `sender` loaded — the report screen's history, trend and delta baseline
     * (5.4). Never creates a row.
     *
     * @return Collection<int, WeeklyReport>
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function sentBefore(int $unitId, CarbonInterface $weekStart, int $limit): Collection;

    /**
     * The **sent** reports of any of `$unitIds` for the weeks `$firstWeek` to `$lastWeek`
     * inclusive, oldest week first — the dashboard's sparkline history (5.9). Drafts are never
     * history. One query however many units. Never creates a row.
     *
     * @param  list<int>  $unitIds
     * @return Collection<int, WeeklyReport>
     *
     * @throws InvalidArgumentException when either week is not a Saturday 00:00 UTC.
     */
    public function sentWithin(array $unitIds, CarbonInterface $firstWeek, CarbonInterface $lastWeek): Collection;

    /**
     * Save the unit-week's draft — `kpis`, `notes`, the training subject and the unaccounted
     * troopers' reasons as given — creating the row if absent.
     *
     * @param  array<string, mixed>  $kpis
     * @param  list<array{trooper_id: int, reason: string}>  $unaccounted
     *
     * @throws InvalidArgumentException when `$unitId` is not a `units` row, or `$weekStart` is
     *                                  not a Saturday 00:00 UTC.
     * @throws WeeklyReportAlreadySentException when the unit-week is already sent.
     */
    public function saveDraft(
        int $unitId,
        CarbonInterface $weekStart,
        array $kpis,
        ?string $notes,
        ?string $trainingSubject = null,
        array $unaccounted = [],
    ): WeeklyReport;

    /**
     * Freeze the unit-week: write the final `kpis`/`notes`/training subject/unaccounted snapshot, flip `status` to sent and
     * record `sent_at` (now), `sent_by`, `content_digest` and the template version resolved at
     * send — creating the row if no draft was saved, promoting the draft in place otherwise.
     * `$templateVersionId` is a `template_versions` row or null; the send path passes null until
     * the weekly report has a template of its own (see `SendWeeklyReportHandler`).
     *
     * @param  array<string, mixed>  $kpis
     * @param  list<array{trooper_id: int, reason: string}>  $unaccounted
     * @param  list<array{trooper_id: int, done: bool}>|null  $makeupChecks  a section's answers on owed make-ups, null for none asked
     *
     * `$sentFrom` is where the send started, `rollcall` or `report` (#703), kept for counting only.
     *
     * `$calendarEvents` is a section's roll call events for the week as it listed them at the send (#751,
     * `Rollcall\WeekEvents`), kept so the post keeps them; null for a platoon or company. Not part of the digest: it is
     * what the post printed, not what was reported.
     *
     * `$sentByAdmin` is the Admin who sent it while acting as `$sentBy` (#379), named beside them; `$sentAsUnit` the
     * unit whose billet `$sentBy` (an Admin) held when sending it. Null otherwise.
     *
     * @throws InvalidArgumentException when `$unitId` is not a `units` row, `$sentBy` is not a
     *                                  `users` row, `$templateVersionId` is not a
     *                                  `template_versions` row, or `$weekStart` is not a Saturday
     *                                  00:00 UTC.
     * @throws WeeklyReportAlreadySentException when the unit-week is already sent and not reopened inside
     *                                          its edit window.
     */
    public function send(
        int $unitId,
        CarbonInterface $weekStart,
        array $kpis,
        ?string $notes,
        int $sentBy,
        string $contentDigest,
        ?int $templateVersionId,
        ?string $trainingSubject = null,
        array $unaccounted = [],
        ?int $sentByAdmin = null,
        ?int $sentAsUnit = null,
        ?array $makeupChecks = null,
        ?string $sentFrom = null,
        ?array $calendarEvents = null,
    ): WeeklyReport;

    /**
     * Lock the unit-week's row for update — creating a draft placeholder when none exists — and
     * refuse it if already sent, inside the caller's open transaction, and write nothing else. The
     * send path (5.6) takes this lock **before** it computes the KPI snapshot it freezes: a save
     * holds `isSentFor()`'s shared lock on the same row until it commits, so once this returns
     * every save that got in first has committed and is in the numbers, and every later one waits
     * for the send and then finds the week locked (AD-12). `send()` in the same transaction then
     * re-takes the lock it already holds.
     *
     * @throws InvalidArgumentException when `$unitId` is not a `units` row, or `$weekStart` is
     *                                  not a Saturday 00:00 UTC.
     * @throws WeeklyReportAlreadySentException when the unit-week is already sent.
     * @throws LogicException when called outside a transaction, where the lock would end at once.
     */
    public function lockForSend(int $unitId, CarbonInterface $weekStart): void;

    /**
     * Reopen the unit-week's sent report for editing: record `reopened_at` (now) and `reopened_by`, and change
     * nothing else, so its snapshot stays the record until it is sent again. Reopening one already reopened leaves it
     * as it is.
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     * @throws WeeklyReportAlreadySentException when its deadline has passed: it is locked.
     * @throws LogicException when the unit-week has no sent report.
     */
    public function reopen(int $unitId, CarbonInterface $weekStart, int $reopenedBy): WeeklyReport;

    /**
     * Let the sent report be edited after its deadline until `$until` (an approved {@see ReportEditRequest}),
     * under a row lock. Null when the unit-week has no sent report. Call inside the audited transaction.
     */
    public function unlock(int $unitId, CarbonInterface $weekStart, CarbonInterface $until): ?WeeklyReport;

    /**
     * Whether `$unit` has any report, draft or sent, in any week — `weekly_reports.unit_id`
     * restricts deletes, so `DeleteUnit` checks this first to refuse with a reason instead of a
     * raw constraint error.
     */
    public function hasReportsFor(Unit $unit): bool;

    /** A report by id, draft or sent, or null. */
    public function findById(int $id): ?WeeklyReport;

    /**
     * Note that the sent report went to the Master report sheet now (#185), with the digest of the record that went,
     * so the same record is not sent again. Only that bookkeeping is written: a sent report stays frozen. Returns the
     * row, or null when it is gone.
     */
    public function markSentToMasterSheet(int $id, string $digest): ?WeeklyReport;
}
