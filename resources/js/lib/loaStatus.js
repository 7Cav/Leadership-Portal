import { forumDate, forumDateTime } from '@/lib/forumDate';

// The inline LOA label's words (Story 4.5, drawn by patterns/StatusLabel since Story 10.4). The roll call's trooper
// card uses it; any other screen that shows a leave should too, so none invents its own rules. It only words what it is given. `cover` is
// one trooper's `LoaCover::toArray()` for the week (Story 4.4) and `sync` is `LoaSyncState::toArray()` (Story 4.3); it
// decides nothing about who is on leave. A trooper with no leave that week gets null: nothing shows.
//
// A leave that needs review never shows a date or says the trooper is away: the parser could not establish either, so
// the label says only that someone must look (AD-4). The source and last-sync time (AD-20), the dates and the review
// reason are the `details`; the `hint` names the end date on hover.
//
// The three states differ by more than hue: a covered leave is the plain `warn` label, a leave that needs review is
// `neutral`, dashed and carries the warning icon (`needsAction`), and an overdue ELOA, the one a leader must chase, is
// `bad` with the icon.

// A leave about to end counts down ("ends in 2d", as the section overview mockup draws it); anything further off names
// its date. The server counts the days, on its UTC day.
const COUNTDOWN_DAYS = 7;

// A leave thread in another LOA forum than the one the trooper's primary billet belongs in (11DEC26), in words: where it
// is and where it belongs. The server decides (`LoaCover::wrongForum()`) and stores such a post as needing review, so it
// excuses nobody until it is reposted. Null when the thread is where it belongs.
export function loaWrongForumText(wrongForum) {
    if (!wrongForum) return null;
    return `Posted in ${wrongForum.posted}, but it belongs in ${wrongForum.expected}. Ask them to repost it there`;
}

export function loaStatus(cover, sync = null) {
    const covered = cover?.state === 'covered';
    const needsReview = cover?.state === 'needs_review';
    if (!covered && !needsReview) return null;

    const type = cover.typeLabel ?? 'LOA';
    // The day the label names: a leave's end, or for an ELOA still open, the return it expects. An ELOA is not ended
    // by that date (it can be extended, and ends when a return is posted), so it is only shown.
    const endDate = cover.endsAt ?? cover.expectedReturnAt ?? null;
    // An ELOA runs until a return is posted, so one still open after its expected return date is overdue, not over.
    // The server decides (on its UTC day, AD-11), not this device's clock.
    const overdue = covered && cover.overdue === true;
    const ended = cover.ended === true && cover.endsAt;
    const misfiled = loaWrongForumText(cover.wrongForum);

    let label;
    if (needsReview && misfiled) label = `${type} in wrong forum`;
    else if (needsReview) label = `${type} needs review`;
    else if (ended) label = `${type} ended ${forumDate(cover.endsAt)}`;
    else if (overdue) label = `${type} overdue ${forumDate(cover.expectedReturnAt)}`;
    else if (typeof cover.endsInDays === 'number' && cover.endsInDays <= COUNTDOWN_DAYS) label = cover.endsInDays === 0 ? `${type} ends today` : `${type} ends in ${cover.endsInDays}d`;
    else label = endDate ? `${type} ends ${forumDate(endDate)}` : `${type} ongoing`;

    // The hover text: the label's date spelled out, so "LOA ends in 2d" can be read as a day without opening the
    // details ("LOA until 20OCT26"). A tap still opens the full details.
    let hint;
    if (needsReview && misfiled) hint = `${type} posted in the wrong forum: it does not count as leave until it is reposted`;
    else if (needsReview) hint = `${type} needs review: the leave post could not be read, so no dates are shown`;
    else if (ended) hint = `${type} ended ${forumDate(cover.endsAt)}`;
    else if (overdue) hint = `${type} overdue, expected back ${forumDate(cover.expectedReturnAt)}, no return posted yet`;
    else if (cover.endsAt) hint = `${type} until ${forumDate(cover.endsAt)}`;
    else if (cover.expectedReturnAt) hint = `${type}, expected back ${forumDate(cover.expectedReturnAt)}`;
    else hint = `${type}, no return date yet`;

    // What the label cannot fit: the dates read from the post, or why it could not be read, then where the data comes
    // from and how current it is. A failed latest sync says the cache shown is the last good one.
    const details = [];
    if (covered) {
        const start = cover.startsAt ? `${type} from ${forumDate(cover.startsAt)}` : type;
        if (cover.endsAt) {
            details.push(`${start} to ${forumDate(cover.endsAt)}`);
        } else if (cover.expectedReturnAt) {
            details.push(`${start}, expected return ${forumDate(cover.expectedReturnAt)}`);
            details.push(overdue ? 'That date has passed and no return has been posted. It runs until one is.' : 'It runs until a return is posted, and can be extended.');
        } else {
            details.push(`${start}, no end date yet`);
        }
    } else if (misfiled) {
        details.push(`${misfiled}.`);
        details.push('Until then it does not count as leave, so no dates are shown.');
    } else {
        details.push('The leave post could not be read, so no dates are shown.');
        if (cover.reviewReason) details.push(cover.reviewReason);
    }
    if (sync) {
        details.push(`Source: ${sync.source}`);
        details.push(sync.lastSyncedAt ? `Last synced ${forumDateTime(sync.lastSyncedAt)}Z` : 'Never synced');
        if (sync.stale) details.push('The latest sync did not succeed, so this is the last good data.');
    }

    return {
        state: cover.state,
        tone: needsReview ? 'neutral' : overdue ? 'bad' : 'warn',
        dashed: needsReview,
        // An icon on the two states that need a person, so colour is not the only cue.
        needsAction: needsReview || overdue,
        label,
        hint,
        details,
    };
}

// The LoaSyncNote sentence (Story 4.3, AD-20): where the leave data comes from and when it last synced, for the screens
// whose figures move with leave. Also the Home figures' tooltip (Story 10.15), so both say the same thing. A failed,
// overdue or missing sync is said in words, so a stale on-LOA count is never read as current.
export function loaSyncText(sync) {
    const { source, lastSyncedAt } = sync;
    const at = lastSyncedAt ? `${forumDateTime(lastSyncedAt)}Z` : null;
    // The latest finished run was a failure or only partial: the stale state names that rather than "overdue".
    const failed = Boolean(sync.latestStatus) && sync.latestStatus !== 'success';

    // No sync yet does not mean no leave on the page (tutorial and demo leave, rows kept from before), and `sync` says
    // nothing about the rows, so the note never claims nobody is on LOA.
    let status;
    if (!at) {
        status = failed
            ? `Leave from ${source}: the sync failed and has never succeeded, so leave shown may be incomplete`
            : `Leave from ${source} has not synced yet, so leave shown may be incomplete`;
    } else if (!sync.stale) {
        status = `Leave from ${source}, synced ${at}`;
    } else {
        status = failed
            ? `Leave from ${source}: the latest sync did not succeed, so on LOA and at-risk use the last good sync, ${at}`
            : `Leave from ${source}, last synced ${at}, overdue. On LOA and at-risk may be out of date`;
    }

    // While the sync's first read of the year is still going back through older posts (a few pages each run), say how far
    // back it has got. Recent leave is read first, so this is a note, not a warning: only older weeks can miss leave.
    if (!sync.backfilling) return status;

    return `${status}. ${sync.backfilledTo ? `Older leave is still being read, back to ${forumDate(sync.backfilledTo)} so far` : 'Older leave is still being read'}`;
}
