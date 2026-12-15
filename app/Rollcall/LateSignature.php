<?php

namespace App\Rollcall;

use App\Models\Attendance;
use App\Models\RollcallReply;
use App\Models\RollcallSignature;
use App\Models\RollcallSource;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The one rule for a late roll call signature (0.9.0, "late = after cav week ends"): a signature given after the Cav week
 * of the roll call it signs had ended, so at or after the next week's Saturday 00:00Z ({@see WeekOf::hasEnded()}). A
 * late signature still counts as signed: the RC rate reads {@see RollcallSignature::isSigned()} and never this. It is a note for leadership only, shown on the roll call page and the section's report draft, and never in the
 * forum post, the result images or a template.
 *
 * What is judged: a signature the reply reader set (`rollcall_source` `reply`), by the post date of the trooper's latest
 * reply on the thread, which is the reply that signature follows (the reader's `ReadRollcallRepliesHandler`). A signature a leader set by hand is never late: the attendance row keeps no time of its own for the signature (its
 * `updated_at` also moves with the practice mark), so there is nothing reliable to judge it by. Excused and unsigned
 * are not signatures, so they are never late either.
 *
 * Pure: the caller passes the rows it already read. Change the rule here and nowhere else.
 */
final class LateSignature
{
    /**
     * When the signature was given, if it was late; null when it was in time, set by hand, or is no signature.
     */
    public static function at(?Attendance $mark, ?RollcallReply $reply, CarbonInterface $weekStart): ?CarbonImmutable
    {
        if ($mark === null || $reply === null || $reply->answer === null) {
            return null;
        }

        if (! $mark->rollcall->isSigned() || $mark->rollcall_source !== RollcallSource::Reply) {
            return null;
        }

        return WeekOf::hasEnded($weekStart, $reply->posted_at) ? $reply->posted_at->utc() : null;
    }

    /**
     * {@see at()} for every trooper of one practice: trooper id => when they signed (ISO 8601), only the late ones.
     *
     * @param  Collection<int, Attendance>  $marks  the practice's attendance rows, keyed by trooper id
     * @param  Collection<int, RollcallReply>  $replies  the practice's latest replies, keyed by trooper id
     * @return array<int, string>
     */
    public static function forPractice(Collection $marks, Collection $replies, CarbonInterface $weekStart): array
    {
        $late = [];

        foreach ($marks as $trooperId => $mark) {
            $at = self::at($mark, $replies->get($trooperId), $weekStart);

            if ($at !== null) {
                $late[$trooperId] = $at->toIso8601String();
            }
        }

        return $late;
    }
}
