import { forumDate, zuluTime } from '@/lib/forumDate';

// Platoon FTXs (13DEC26): what the training plan page shows of them and sends when one is scheduled. The server checks
// the same rules again (`Commands\PlatoonFtxes\PlatoonFtxRules`); these only keep the leader from sending what it
// would refuse.

export const MIN_MINUTES = 30;
export const MAX_HOURS = 12;

const DAY_MS = 86_400_000;
const pad = (n) => String(n).padStart(2, '0');

// The Cav week (`YYYY-MM-DD`, its Saturday) a UTC date (`YYYY-MM-DD`) falls in.
export function weekOf(date) {
    const at = Date.parse(`${date}T00:00:00Z`);
    if (Number.isNaN(at)) return null;
    const saturday = at - ((new Date(at).getUTCDay() + 1) % 7) * DAY_MS;

    return new Date(saturday).toISOString().slice(0, 10);
}

// The form's day and Zulu times as instants: an end at or before the start runs into the next day (an FTX from 2300Z
// to 0100Z). Null for a missing or malformed field.
export function instants(form) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(form.date ?? '') || !/^\d{2}:\d{2}$/.test(form.start ?? '') || !/^\d{2}:\d{2}$/.test(form.end ?? '')) return null;
    const start = Date.parse(`${form.date}T${form.start}:00Z`);
    let end = Date.parse(`${form.date}T${form.end}:00Z`);
    if (Number.isNaN(start) || Number.isNaN(end)) return null;
    if (end <= start) end += DAY_MS;

    return { start: new Date(start).toISOString(), end: new Date(end).toISOString(), minutes: Math.round((end - start) / 60_000) };
}

// A blank form for a new FTX, on `date` (`YYYY-MM-DD`) when one is given.
export function emptyForm(defaultTitle = '', date = '') {
    return { id: null, title: defaultTitle, date, start: '19:00', end: '21:00', threadUrl: '', replaces: [] };
}

// The form for an FTX the page lists.
export function formOf(ftx) {
    const start = new Date(ftx.start);
    const end = new Date(ftx.end);

    return {
        id: ftx.id,
        title: ftx.title,
        date: start.toISOString().slice(0, 10),
        start: `${pad(start.getUTCHours())}:${pad(start.getUTCMinutes())}`,
        end: `${pad(end.getUTCHours())}:${pad(end.getUTCMinutes())}`,
        threadUrl: ftx.threadUrl ?? '',
        replaces: ftx.sections.filter((section) => section.replaced).map((section) => section.id),
    };
}

const isLink = (value) => /^https?:\/\/\S+$/i.test((value ?? '').trim());

// What is still missing before the form may be sent, or null when it is complete.
export function missing(form) {
    if (!(form.title ?? '').trim()) return 'Give the FTX a name.';
    const times = instants(form);
    if (!times) return 'Pick the day, start and end.';
    if (times.minutes < MIN_MINUTES) return `An FTX lasts at least ${MIN_MINUTES} minutes.`;
    if (times.minutes > MAX_HOURS * 60) return `An FTX lasts at most ${MAX_HOURS} hours.`;
    if ((form.threadUrl ?? '').trim() && !isLink(form.threadUrl)) return 'The forum thread link has to be a web address.';

    return null;
}

// The payload the server reads.
export function payload(form) {
    const times = instants(form);

    return {
        title: form.title.trim(),
        starts_at: times.start,
        ends_at: times.end,
        thread_url: (form.threadUrl ?? '').trim() || null,
        replaces: [...form.replaces],
    };
}

// `Sat 5 Dec, 19 00Z to 21 00Z`.
export function whenLine(ftx) {
    const weekday = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][new Date(ftx.start).getUTCDay()];

    return `${weekday} ${forumDate(ftx.start)}, ${zuluTime(ftx.start)} to ${zuluTime(ftx.end)}`;
}

// The sections whose practice it stands in for, in words.
export function replacesLine(sections = []) {
    const names = sections.filter((section) => section.replaced).map((section) => section.name);

    return names.length ? `In place of ${names.join(', ')}'s practice` : 'No practice replaced';
}

// Where its read of the game servers stands, as a status label.
export function readLabel(read) {
    if (read?.state === 'read') return { label: `Read, ${read.seen} seen`, tone: 'good' };
    if (read?.state === 'failed') return { label: 'Read failed, retrying', tone: 'warn' };

    return { label: 'Scheduled', tone: 'neutral' };
}
