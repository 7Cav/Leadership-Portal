import { forumDateTime } from '@/lib/forumDate';

// What the reply reader last found about the roll call post in its thread (`posted.check` from the server,
// `App\Models\RollcallPostCheck`), worded for the posted stamp. The reader checks it on each read of the thread, hourly
// or on "Read replies now": the thread's opening post must be there and written by a leader of the section or of a unit
// above it, or by whoever marked it posted.
//
// Returns null with no thread link (nothing is read), else `{ state, text, checked }`: `state` is `pending` before the
// first read, `found`, or `flagged`; `text` the line to show (the reason, for a flag); `checked` when it was read.

const REASONS = {
    missing: () => 'The thread has no opening post. Check the link points at the thread you started.',
    hidden: (detail) => (detail === 'moderated' ? 'Your post in the thread is awaiting moderation.' : 'The opening post of the thread is deleted.'),
    not_leader: (detail) => `The thread was started by ${detail ?? 'someone else'}, who leads neither this section nor a unit above it.`,
    shared: (detail) => `This thread is also linked as ${detail ?? 'another roll call'}. Each roll call needs its own thread.`,
    unreadable: (detail) => `The portal could not read the thread: ${detail ?? 'the forum would not send it'}.`,
    not_a_thread: () =>
        "The link goes to a forum page, not a thread, so no replies are read from it. Paste the link to this week's thread on the Post step and choose Save link.",
    gone: () =>
        "The thread is gone from the forum, so no replies are read from it. Paste the link to this week's thread on the Post step and choose Save link, or empty the box and choose Remove link.",
};

export function postCheck(check) {
    if (!check) return null;
    if (!check.status) return { state: 'pending', text: 'Not checked yet', checked: null };

    const checked = check.at ? `${forumDateTime(check.at)}Z` : null;
    if (check.status === 'found') return { state: 'found', text: `Post found in the thread${checked ? `, checked ${checked}` : ''}`, checked };

    const reason = REASONS[check.status] ?? (() => 'Something about the post in the thread needs a look.');

    return { state: 'flagged', text: reason(check.detail), checked };
}
