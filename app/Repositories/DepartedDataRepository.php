<?php

namespace App\Repositories;

use Carbon\CarbonInterface;

/**
 * Sole DB access for the retention purge (#1089, `portal:purge-departed`): the data of troopers who left every serving
 * roster longer ago than its retention period, and the portal accounts that were never admitted.
 *
 * A departed trooper is one with a non-serving status and a `departed_at`. One who came back is serving again (the
 * roster sync clears `departed_at`), so is never one; one who left before `departed_at` was recorded has none, so is
 * not one either. Every write re-checks this in its own query, so a trooper the sync brings back between the read and
 * the write is left alone.
 *
 * What past weeks' totals read is kept and only stripped of who it was: attendance, placements, staff reports and the
 * LOA dates stay on the trooper's row, which keeps its milpac id. What no total reads is deleted: game identities and
 * the identities rejected for them. Counseling records are not handled here (the feature is being removed, #1091).
 *
 * The `troopers` and `loas` cache rows are otherwise written only by their syncs (AD-22); this is the one other writer,
 * and it only ever clears columns of rows the syncs no longer touch (a departed trooper is out of every roster they
 * read).
 */
interface DepartedDataRepository
{
    /**
     * Ids of the departed troopers who left before `$cutoff`, above `$afterId`, ascending, at most `$limit`: one chunk.
     *
     * @return list<int>
     */
    public function departedBefore(CarbonInterface $cutoff, int $afterId, int $limit): array;

    /**
     * Remove what each kind's cutoff makes due among `$trooperIds`, in one transaction, and say how much: game
     * identities and their rejections deleted, LOA forum text cleared, and the troopers' names, forum account, rank,
     * billet and MOS cleared. Only rows that still hold something are counted, so a second run counts none of them
     * again. `$dryRun` counts the same and writes nothing.
     *
     * @param  list<int>  $trooperIds
     */
    public function purge(array $trooperIds, DepartedCutoffs $cutoffs, bool $dryRun): DepartedPurgeCounts;

    /**
     * Ids of the portal accounts never admitted whose last sign-in is before `$cutoff`, above `$afterId`, ascending,
     * at most `$limit`. Never admitted: no `cav_id` and no Admin flag. Last sign-in: the account's newest `auth.*` audit
     * entry, or its `updated_at` when it has none newer. An account that ever acted in the portal (an audit entry of
     * any other action, or one on its behalf) is never one, since its history names it.
     *
     * @return list<int>
     */
    public function unadmittedUsersBefore(CarbonInterface $cutoff, int $afterId, int $limit): array;

    /**
     * Delete those of `$userIds` that still qualify ({@see unadmittedUsersBefore()}), in one transaction: their
     * sessions and notifications go with them (and their page visits, bookmarks and grants by cascade). Their own
     * sign-in entries in the audit log stay, as a count of sign-ins, with the actor and the details (name, address)
     * cleared. `$dryRun` counts and writes nothing.
     *
     * @param  list<int>  $userIds
     * @return int how many accounts were (or would be) deleted
     */
    public function deleteUnadmittedUsers(array $userIds, CarbonInterface $cutoff, bool $dryRun): int;
}
