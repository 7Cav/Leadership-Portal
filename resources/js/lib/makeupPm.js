import { forumDate, weekLabel, zuluTime } from '@/lib/forumDate';

// The makeup PM (Command Brief principle 2: "send a makeup PM directly from the row you are looking at").
// The portal never writes to the forum, so this is only a link to the forum's own "Start conversation" form
// (XenForo 2 `conversations/add`), with the recipient and the title filled in. The leader reads it, writes
// the message and sends it from the forum themselves. XenForo reads `to` and `title` from the query string.

const WEEK = /^\d{4}-\d{2}-\d{2}$/;

// "Section practice makeup: week 03OCT26 to 09OCT26", or "weeks 26SEP26 to 02OCT26, 03OCT26 to 09OCT26" for more than one, oldest
// first, each week named by both its dates in the forum's date convention. Just "Section practice makeup" when no week is known.
// With the practice the leader picked in the make-up finder (`{ designation, start }`), it is named at the end:
// "..., at 2/1/A/1-7 Thu 17DEC26 0200Z".
export function makeupPmTitle(missedWeeks = [], practice = null) {
    const weeks = [...new Set(missedWeeks.filter((week) => WEEK.test(String(week))))].sort();
    const at = practice?.designation && practice?.start ? `, at ${practice.designation} ${practiceWhen(practice.start, { plain: true })}` : '';
    if (!weeks.length) return `Section practice makeup${at}`;

    const labels = weeks.map(weekLabel);

    return `Section practice makeup: ${labels.length === 1 ? 'week' : 'weeks'} ${labels.join(', ')}${at}`;
}

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

// When a practice starts, as the week list writes it: "Thu 17DEC26 02 00Z" on screen, "Thu 17DEC26 0200Z" with
// `{ plain: true }` for text that leaves the portal.
export function practiceWhen(start, options = {}) {
    return `${WEEKDAYS[new Date(start).getUTCDay()]} ${forumDate(start)} ${zuluTime(start, options)}`;
}

// The forum URL that opens a new conversation to `username` titled for the missed weeks (and the picked practice, if
// any), or null when there is nobody to address (no forum username) or no usable forum address, so the caller draws no link.
export function makeupPmUrl(baseUrl, username, missedWeeks = [], practice = null) {
    const base = String(baseUrl ?? '').trim().replace(/\/+$/, '');
    const to = String(username ?? '').trim();
    if (!to || !/^https?:\/\/[^/\s]+/i.test(base)) return null;

    return `${base}/conversations/add?to=${encodeURIComponent(to)}&title=${encodeURIComponent(makeupPmTitle(missedWeeks, practice))}`;
}
