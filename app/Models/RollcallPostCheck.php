<?php

namespace App\Models;

/**
 * What the reply reader found about the roll call post itself (`section_practices.rollcall_post_check`), each time it
 * reads the linked thread. `Found` is the one that passes: the thread's opening post is visible and its author is a
 * leader of the section or of a unit above it, or the user who marked the roll call posted. Every other case is a flag
 * the roll call page shows, with `rollcall_post_check_detail` saying who or what:
 *
 * - `Missing`: the thread has no opening post the forum sent (no detail).
 * - `Hidden`: the opening post is deleted or awaiting moderation (detail: the forum's state, `deleted` or `moderated`).
 * - `NotLeader`: someone who leads neither the section nor a unit above it opened the thread (detail: their forum name).
 * - `Shared`: the same thread is also linked as another roll call, another section's or another week's (detail: which).
 * - `Unreadable`: the thread is too long to read, or the forum refused it for good (detail: why).
 * - `NotAThread`: the link goes to a forum page that is not a thread, such as a forum section (no detail).
 * - `Gone`: the forum says the thread does not exist, so it was deleted (no detail). A refusal for lack of permission
 *   stays `Unreadable`: the thread may still be there, and the forum may let the portal read it again.
 *
 * `NotAThread` and `Gone` are final for the link: no later read can change them, so the hourly reader stops reading the
 * week until the leader saves another link, which clears the check.
 *
 * Null before the first read. A string column, not a DB enum, so a new case needs no migration.
 */
enum RollcallPostCheck: string
{
    case Found = 'found';
    case Missing = 'missing';
    case Hidden = 'hidden';
    case NotLeader = 'not_leader';
    case Shared = 'shared';
    case Unreadable = 'unreadable';
    case NotAThread = 'not_a_thread';
    case Gone = 'gone';

    public function flagged(): bool
    {
        return $this !== self::Found;
    }

    /** Whether no later read of the same link can change it, so the hourly reader leaves the week alone. */
    public function isFinal(): bool
    {
        return $this === self::NotAThread || $this === self::Gone;
    }
}
