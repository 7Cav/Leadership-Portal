<?php

namespace App\Repositories;

use App\Models\Loa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Sole DB access for the `loas` cache (AD-2, AD-22). The LOA sync (4.2) is its one writer, through
 * {@see sync()}, {@see deleteUnseen()} and {@see deleteUnlisted()}; every other method here reads.
 */
interface LoaRepository
{
    /**
     * The row for one forum thread, the key the sync upserts on.
     */
    public function findByForumThreadId(int $forumThreadId): ?Loa;

    /**
     * Every leave row for a trooper, newest first: by start date, rows with no start (a
     * `needs_review` row) last, then by id so the order never shuffles between requests.
     *
     * @return Collection<int, Loa>
     */
    public function forTrooper(int $trooperId): Collection;

    /**
     * The leave rows that may bear on these troopers in `$weeks` consecutive Cav weeks from `$firstWeekStart`
     * (the Saturday 00:00 UTC that opens the first), for the LOA coverage resolver (4.4, 4.8).
     *
     * - A cleanly read row whose window touches any day of the range: it starts on or before its last day
     *   and ends on or after its first, or has no end at all.
     * - A row that needs review, or a row with no start date, posted on the forum from the week before the
     *   range up to the range's end (`WeekOf`, AD-11). The parser keeps no dates for it, so the post date is
     *   the only date it has, and it shields the trooper for the week it was posted in and the next, then
     *   stops: a broken post cannot keep someone out of the KPIs for good, and the first sync's backfill of
     *   old malformed posts does not cover anyone from that sync on. A row with no `posted_at` (stored before
     *   the column existed, and not read again since) is placed by `created_at` instead.
     * - A row that needs review whose post still gives usable leave dates (`review_starts_at`, `review_ends_at`)
     *   touching any day of the range: it is placed by those dates rather than the post date.
     *
     * A superset: it says which rows to look at, the resolver decides which weeks each one touches. Rows with
     * no trooper, and withdrawn rows, never match. Read-only.
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, Loa>
     *
     * @throws InvalidArgumentException when `$firstWeekStart` is not a Saturday 00:00 UTC.
     */
    public function touchingWeeks(array $trooperIds, CarbonImmutable $firstWeekStart, int $weeks): Collection;

    /**
     * Which of these forum threads are settled history: a row that read cleanly and whose leave ended before
     * `$endedBefore`. A full sync skips them, since an old, finished leave is not worth a forum request to
     * re-read. An ongoing or open-ended leave, a row that needs review, and a thread with no row are never
     * settled.
     *
     * @param  list<int>  $forumThreadIds
     * @return list<int>
     */
    public function settledThreadIds(array $forumThreadIds, CarbonImmutable $endedBefore): array;

    /**
     * Apply one sync run as a single transaction, so a failure part-way leaves the cache exactly as it was.
     *
     * Each write is an upsert keyed by `forum_thread_id` onto the row's own id, never a truncate and
     * reinsert. A row that was read cleanly before and is not now flips to `needs_review` with its dates
     * cleared, rather than keeping stale ones. A row an ELOA return has already ended keeps that end, so
     * re-reading the ELOA thread (which still says "no end") cannot reopen the leave.
     *
     * Then each return ends the trooper's latest open ELOA that started on or before it, on the return's
     * date. A return that was already applied is skipped, and one with no open ELOA to end is counted, not
     * stored.
     *
     * A write also clears `withdrawn_at`, which an earlier version of the sync set instead of deleting a row.
     *
     * @param  list<LoaWrite>  $writes
     * @param  list<LoaReturn>  $returns
     * @return array{created: int, updated: int, closed: int, unmatchedReturns: int}
     */
    public function sync(array $writes, array $returns): array;

    /**
     * After a complete full forum run: deletes every row from one of `$forumNodeIds` posted on or after `$postedFrom`
     * whose thread is not in `$seenThreadIds`: a thread that was deleted, hidden or moved out of the leave sections is
     * not leave any more, and the row goes with it. A row with no `posted_at` is left alone, since it cannot be placed
     * inside the window. A row an earlier version withdrew (`withdrawn_at`) whose thread is in `$seenThreadIds` counts
     * again. One transaction.
     *
     * @param  list<int>  $forumNodeIds  the sections the run read in full
     * @param  list<int>  $seenThreadIds  the visible threads it found there
     * @return int how many rows were deleted
     */
    public function deleteUnseen(array $forumNodeIds, array $seenThreadIds, CarbonImmutable $postedFrom): int;

    /**
     * After a complete full read of the roster API's LOA list (`$windowStart` is the `endedSince` day it asked for):
     * deletes every LOA row (type `loa`) whose thread is not among `$listedThreadIds`, because the API reads the forum
     * live and a thread that is gone is simply not listed.
     *
     * Only a row the API would have listed if its thread still existed is deleted: one posted on or after
     * `$windowStart` (a row posted earlier, or with no `posted_at`, is left alone), and either one whose leave ends on
     * or after `$windowStart`, or one that needs review and whose kept dates (`review_ends_at`), if it has any, do not
     * end before it. A leave that ended before the window is absent from the list whether or not its thread exists,
     * so its absence says nothing. One transaction.
     *
     * @param  list<int>  $listedThreadIds  every thread the API listed
     * @return int how many rows were deleted
     */
    public function deleteUnlisted(array $listedThreadIds, CarbonImmutable $windowStart): int;

    /**
     * The threads of the rows {@see deleteUnlisted()} would delete with these arguments, in id order, so the sync can
     * refuse to delete (and say why) when that is more than a list it has reason to doubt would explain.
     *
     * @param  list<int>  $listedThreadIds
     * @return list<int>
     */
    public function unlistedThreadIds(array $listedThreadIds, CarbonImmutable $windowStart): array;

    /**
     * The threads of the rows {@see deleteUnseen()} would delete with these arguments, so the sync can ask the
     * forum about each one first. In id order.
     *
     * @param  list<int>  $forumNodeIds
     * @param  list<int>  $seenThreadIds
     * @return list<int>
     */
    public function unseenThreadIds(array $forumNodeIds, array $seenThreadIds, CarbonImmutable $postedFrom): array;

    /**
     * The leave posts kept for review that still bear on today or later (a review row with no end date always does), not
     * withdrawn, newest post first with `trooper` loaded: the Roster sync page's "Not read, kept for review" (Story 10.8).
     *
     * @return Collection<int, Loa>
     */
    public function inReview(int $limit): Collection;

    /** How many rows {@see inReview()} would return without a limit. */
    public function inReviewCount(): int;
}

