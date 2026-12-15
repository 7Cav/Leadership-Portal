// What a make-up stands for (#661): the shape the roll call and the report send post with a make-up marked by hand
// (`marks.*.makeup`, `makeup_checks.*.makeup`), and how the roll call names one and its evidence. The server checks the
// same rules again (`MakeupBasis`, `MakeupSources`); these only keep the leader from sending what it would refuse.

export const CONFIRMED_S7 = 's7';
export const CONFIRMED_GRADUATION_POST = 'graduation_post';

// The calendar kind an event needs for each make-up kind; `event` takes any of the game's events.
const CALENDAR_KIND = { operation: 'operation', class: 'class', ftx: 'ftx' };

export function emptyBasis(kind = null) {
    return { kind, section_id: null, event_id: null, note: '', confirmed: null, link: '' };
}

// The platoon FTX id a picked `ftx:{id}` names, or null for a calendar event.
export function ftxIdOf(eventId) {
    const match = /^ftx:(\d+)$/.exec(String(eventId ?? ''));

    return match ? Number(match[1]) : null;
}

// The week's calendar events (and, for an FTX, the platoon FTXs) a kind may pick from.
export function eventsFor(kind, events = []) {
    if (kind === 'event') return events;
    const wanted = CALENDAR_KIND[kind];

    return wanted ? events.filter((event) => event.kind === wanted) : [];
}

// Whether a kind may name its event in a note instead (not on the calendar).
export const takesNote = (kind) => kind === 'class' || kind === 'event' || kind === 'server_hour';

const isLink = (value) => /^https?:\/\/\S+$/i.test((value ?? '').trim());

// What is still missing before the form may be sent, or null when it is complete.
export function missing(basis) {
    if (!basis?.kind) return 'Pick what the make-up was.';
    const note = (basis.note ?? '').trim();
    if (basis.kind === 'sp' && !basis.section_id) return "Pick which section's practice.";
    if ((basis.kind === 'operation' || basis.kind === 'ftx') && !basis.event_id) return `Pick the ${basis.kind === 'ftx' ? 'FTX' : 'operation'}.`;
    if ((basis.kind === 'class' || basis.kind === 'event') && !basis.event_id && !note) return basis.kind === 'class' ? 'Pick the class, or name it.' : 'Pick the event, or name it.';
    if (basis.kind === 'server_hour' && !note) return 'Say which server and which leader was present.';
    if (basis.kind === 'class') {
        if (![CONFIRMED_S7, CONFIRMED_GRADUATION_POST].includes(basis.confirmed)) return 'Confirm the class with S7, or check the graduation post.';
        if (basis.confirmed === CONFIRMED_GRADUATION_POST && !isLink(basis.link)) return 'Paste the link to the graduation post.';
    }
    if (note.length > 500) return 'Keep the note under 500 characters.';

    return null;
}

// The payload the server reads: only the fields the kind uses.
export function payload(basis) {
    const note = (basis.note ?? '').trim();
    const out = { kind: basis.kind };
    if (basis.kind === 'sp') out.section_id = Number(basis.section_id);
    // A platoon FTX (13DEC26) is picked by `ftx:{id}`, and sent as `ftx_id`.
    const ftx = ftxIdOf(basis.event_id);
    if (basis.kind === 'ftx' && ftx) out.ftx_id = ftx;
    else if (['operation', 'ftx', 'class', 'event'].includes(basis.kind) && basis.event_id) out.event_id = Number(basis.event_id);
    if (takesNote(basis.kind) && note && !(basis.event_id && basis.kind !== 'server_hour')) out.note = note;
    if (basis.kind === 'class') {
        out.confirmed = basis.confirmed;
        if (basis.confirmed === CONFIRMED_GRADUATION_POST) out.link = basis.link.trim();
    }

    return out;
}

// The roll call row's `makeupSource` as one line, before its evidence.
export function sourceLine(source) {
    if (!source) return null;
    if (!source.kind) return 'Make-up: no source recorded';

    return `Make-up: ${source.label}`;
}

// The evidence beside it (13DEC26: visible to the leader, so a make-up the servers did not show reads as such).
export const EVIDENCE = {
    seen: { label: 'Seen on the game server', tone: 'good' },
    listed: { label: 'Listed by its leader', tone: 'neutral' },
    not_seen: { label: 'Not seen on the game server', tone: 'warn' },
    unknown: null,
};

export function evidenceOf(source) {
    return source?.evidence ? (EVIDENCE[source.evidence] ?? null) : null;
}

// How a class was confirmed, for its line.
export function confirmedLine(source) {
    if (source?.kind !== 'class') return null;
    if (source.confirmed === CONFIRMED_S7) return 'Confirmed with S7';
    if (source.confirmed === CONFIRMED_GRADUATION_POST) return 'Graduation post';

    return null;
}
