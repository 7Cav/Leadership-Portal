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
 * - `Unreadable`: the link is not a thread on the forum, the thread is too long to read, or the forum refused it for
 *   good (detail: why).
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

    public function flagged(): bool
    {
        return $this !== self::Found;
    }
}
