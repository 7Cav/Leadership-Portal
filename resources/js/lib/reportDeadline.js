// When a week's report deadline is close enough to call out on the rollcall and report screens: in
// the last 24 hours before it, and after it while the report is still unsent and the week is recent
// (until `overdueUntil`, when the week leaves the 4-week KPI window). Both times are the server's
// (`WeekOf::reportDue`, 2359Z on the Saturday after the week); this only words them.

export const DEADLINE_WINDOW_MS = 24 * 60 * 60 * 1000;

// A rough span: minutes under an hour, hours under two days, then days. Never "0 min".
export function spanLabel(ms) {
    const minutes = Math.max(1, Math.floor(ms / 60_000));
    if (minutes < 60) return `${minutes} min`;

    const hours = Math.floor(minutes / 60);

    return hours < 48 ? `${hours} h` : `${Math.floor(hours / 24)} d`;
}

// `{ overdue, text }` for an unsent report due at `due` (ISO-8601), or null when there is nothing
// to say: more than 24 hours left, the report is sent, or it is overdue for a week older than
// `overdueUntil` allows.
export function reportDeadline(due, now, sent = false, overdueUntil = null) {
    if (sent || !due) return null;

    const left = new Date(due).getTime() - now;
    if (left > DEADLINE_WINDOW_MS) return null;
    if (left <= 0 && overdueUntil && now >= new Date(overdueUntil).getTime()) return null;

    return left > 0 ? { overdue: false, text: `Report due in ${spanLabel(left)}` } : { overdue: true, text: `Report overdue by ${spanLabel(-left)}` };
}

export const COUNTDOWN_WINDOW_MS = 7 * 24 * 60 * 60 * 1000;

// The short note after a "Due <stamp>" line: `in 2d` from 48 hours out, `in 6h` from an hour, else
// `in 40m`; `overdue` once it has passed. Null a week or more out, or with no due time.
export function dueCountdown(due, now) {
    if (!due) return null;

    const left = new Date(due).getTime() - now;
    if (left <= 0) return 'overdue';
    if (left >= COUNTDOWN_WINDOW_MS) return null;

    const minutes = Math.floor(left / 60_000);
    if (minutes >= 48 * 60) return `in ${Math.floor(minutes / (24 * 60))}d`;
    if (minutes >= 60) return `in ${Math.floor(minutes / 60)}h`;

    return `in ${Math.max(1, minutes)}m`;
}

// `dueCountdown()`'s note in words, for a page head that reads as a sentence: `in 4 days`, `in 1 hour`, `in 40 min`;
// anything else (`overdue`, null) as it came.
export function countdownWords(note) {
    const match = note?.match(/^in (\d+)([dhm])$/);
    if (!match) return note ?? null;

    const n = Number(match[1]);
    const unit = { d: n === 1 ? 'day' : 'days', h: n === 1 ? 'hour' : 'hours', m: 'min' }[match[2]];

    return `in ${n} ${unit}`;
}
