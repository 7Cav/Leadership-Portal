// Synthetic demo data for the Epic 3 (Weekly roll call and attendance) rework variants. Names are illustrative only.
// The vocabulary is the app's own (resources/js/lib/rollcall.js, app/Models/AttendanceStatus.php): a trooper signs the
// forum thread (Will attend, Will not attend, Make-up requested, Excused, Unsigned) and gets a practice mark (Attended,
// Not attended, Excused, Make-up complete); LOA is derived from the synced leave and never picked by hand (3.4).
// The week cycle is the app's (#703): create, post, sign and mark, close for review.

export const week = {
    label: 'Week of Sat 5 Dec',
    range: 'Sat 5 Dec – Fri 11 Dec 2026',
    forum: '05Dec26',
    closes: 'Fri 11 Dec 23:59Z',
    days: ['Sat 5', 'Sun 6', 'Mon 7', 'Tue 8', 'Wed 9', 'Thu 10', 'Fri 11'],
};

export const section = { label: '2nd Section', designation: '2/1/A/1-7', platoon: '1st Platoon', company: 'Alpha Company', leader: 'SGT J. Miller' };

export const practice = {
    day: 'Sun 6',
    date: 'Sun 6 Dec',
    time: '19:00Z',
    topic: 'Room clearing, two-man entries',
    topicFrom: 'Set by 1st Platoon for its sections',
    slot: 'Sundays 19:00Z',
    capture: 'CRCON',
    capturedAt: 'Sun 6 Dec 21:12Z',
};

export const thread = { title: '2/1/A/1-7 Roll call 05Dec26', postedAt: 'Sat 5 Dec 14:10Z', postedBy: 'SGT J. Miller', url: '7cav.us/threads/48213' };

// The resolved template (3.6): 2nd Section and 1st Platoon have none of their own, so Alpha Company's applies.
export const template = { name: 'Alpha Company roll call', version: 4, owner: 'Alpha Company', activatedAt: 'Tue 1 Dec 18:40Z', activatedBy: 'CPT R. Hale' };

// `signature` is the forum reply, `status` the practice mark (null: not marked), `source` auto (seen on the server) or
// manual (set by hand, wins over auto). `placement`: joined | moved_out. `history`: the last four weeks, oldest first.
export const troopers = [
    { id: 1, rank: 'SGT', name: 'J. Miller', role: 'SL', signature: 'will_attend', status: 'present', source: 'auto', history: ['present', 'present', 'present', 'present'] },
    { id: 2, rank: 'CPL', name: 'A. Novak', role: 'ASL', signature: 'will_attend', status: 'present', source: 'auto', history: ['present', 'missed', 'present', 'present'] },
    { id: 3, rank: 'SPC', name: 'R. Okafor', signature: 'will_attend', status: 'present', source: 'manual', note: 'Auto said Not attended; set to Attended by SGT J. Miller', history: ['present', 'present', 'makeup', 'present'] },
    { id: 4, rank: 'PFC', name: 'D. Castillo', signature: 'cannot_attend', status: 'missed', source: 'auto', history: ['present', 'present', 'missed', 'present'] },
    { id: 5, rank: 'PFC', name: 'L. Brandt', signature: 'makeup_requested', status: null, source: null, owesMakeup: true, history: ['present', 'present', 'present', 'missed'] },
    { id: 6, rank: 'PFC', name: 'M. Petrov', signature: 'excused', status: 'loa', source: null, loa: 'LOA · ends 20Dec26', history: ['present', 'loa', 'loa', 'loa'] },
    { id: 7, rank: 'PV2', name: 'S. Haines', signature: 'unsigned', status: 'present', source: 'auto', placement: 'joined', history: [null, null, null, 'present'] },
    { id: 8, rank: 'PV2', name: 'T. Kowalski', signature: 'will_attend', status: 'present', source: 'auto', placement: 'moved_out', history: ['present', 'present', 'present', 'present'] },
    { id: 9, rank: 'PVT', name: 'N. Ferreira', signature: 'unsigned', status: null, source: null, history: ['present', 'missed', 'missed', 'present'] },
];

// The same section with nothing pre-filled: no practice marks were recorded last week and the server saw nobody.
export const troopersNoPrior = troopers.map((trooper) => (trooper.status === 'loa' ? trooper : { ...trooper, status: null, source: null, note: undefined }));

// The same section ready to close: everyone marked; Brandt never did the make-up, Ferreira was marked by hand.
export const troopersClosing = troopers.map((trooper) =>
    trooper.id === 5 ? { ...trooper, status: 'missed', source: 'manual' } : trooper.id === 9 ? { ...trooper, status: 'present', source: 'manual', signature: 'unsigned' } : trooper,
);

// Who missed practice with no make-up: each is reported with a reason on close (mockup 703-4).
export const reasonsNeeded = [
    { id: 4, rank: 'PFC', name: 'D. Castillo', why: 'Signed Will not attend', reason: 'Work shift, told me in advance' },
    { id: 5, rank: 'PFC', name: 'L. Brandt', why: 'Requested a make-up, not done', reason: '' },
];

// Players the server saw who match nobody on the roster.
export const unmatched = [
    { player: 'Hawk_77', seen: '1 h 42 min', guess: 'PVT N. Ferreira' },
    { player: 'ghost.ru', seen: '12 min', guess: null },
];

export const MARKS = ['present', 'missed', 'excused', 'makeup'];

export const PRACTICE = {
    present: { label: 'Attended', short: 'Att', tone: 'good' },
    missed: { label: 'Not attended', short: 'Miss', tone: 'bad' },
    excused: { label: 'Excused', short: 'Exc', tone: 'neutral' },
    makeup: { label: 'Make-up complete', short: 'M-up', tone: 'info' },
    loa: { label: 'LOA', short: 'LOA', tone: 'neutral' },
};

export const SIGNATURE = {
    will_attend: { label: 'Will attend', tone: 'good' },
    cannot_attend: { label: 'Will not attend', tone: 'bad' },
    makeup_requested: { label: 'Make-up requested', tone: 'info' },
    excused: { label: 'Excused', tone: 'neutral' },
    unsigned: { label: 'Unsigned', tone: 'warn' },
};

export const SOURCE = {
    auto: { label: 'Auto', hint: `Seen on the server by ${practice.capture}` },
    manual: { label: 'Manual', hint: 'Set by hand; wins over auto' },
    makeup: { label: 'Make-up', hint: 'Practised at a make-up session' },
};

// The two required choices per trooper in the picked flow, with labels short enough to sit side by side.
export const SIGN_OPTIONS = [
    { value: 'will_attend', label: 'Will attend', tone: 'good' },
    { value: 'cannot_attend', label: 'Will not attend', tone: 'bad' },
    { value: 'makeup_requested', label: 'Make-up', tone: 'info', title: 'Make-up requested' },
    { value: 'excused', label: 'Excused', tone: 'neutral' },
];
export const SP_OPTIONS = [
    { value: 'present', label: 'Attended', tone: 'good' },
    { value: 'missed', label: 'Not attended', tone: 'bad' },
    { value: 'excused', label: 'Excused', tone: 'neutral' },
    { value: 'makeup', label: 'Make-up', tone: 'info', title: 'Make-up complete' },
];

// A reply in the thread the portal could not read as a signing: the leader chooses for the trooper.
export const UNREAD_REPLY = { 7: 'Replied "can probably make it, will confirm"; no answer recognised' };

// Both choices made: LOA rows count as settled, every other row needs a signing and an SP mark.
export const missingChoice = (trooper) => trooper.status !== 'loa' && (trooper.signature === 'unsigned' || trooper.status === null);

export const PLACEMENT = { joined: 'Joined this week', moved_out: 'Moved out this week' };

// What still needs the leader: unsigned, unmarked, owing a make-up.
export const needsLook = (rows) => rows.filter((trooper) => trooper.status !== 'loa' && (trooper.status === null || trooper.signature === 'unsigned' || trooper.owesMakeup));

export const counts = (rows) => {
    const counted = rows.filter((trooper) => trooper.status !== 'loa');

    return {
        total: rows.length,
        signed: rows.filter((trooper) => trooper.signature !== 'unsigned').length,
        marked: counted.filter((trooper) => trooper.status !== null).length,
        counted: counted.length,
        present: rows.filter((trooper) => trooper.status === 'present').length,
        missed: rows.filter((trooper) => trooper.status === 'missed').length,
        loa: rows.filter((trooper) => trooper.status === 'loa').length,
    };
};

// The BBCode Alpha Company's template v4 makes of the marks (3.10). Unmarked troopers post under "Not marked yet".
export function bbcode(rows, { marks = true } = {}) {
    const group = (title, list) => (list.length ? [`[b]${title} (${list.length})[/b]`, '[list]', ...list.map((trooper) => `[*]${trooper.rank} ${trooper.name}`), '[/list]', ''] : []);
    const head = [`[b]${section.designation} Roll call ${week.forum}[/b]`, `[i]${practice.topic}[/i] · ${practice.date} ${practice.time}`, ''];

    if (!rows.length) return [...head, '[i]No troopers placed in this section.[/i]'].join('\n');
    if (!marks) return [...head, 'Reply in this thread: will you attend this week?', '', ...group('Roster', rows)].join('\n').trimEnd();

    const by = (status) => rows.filter((trooper) => trooper.status === status);

    return [
        ...head,
        ...group('Attended', by('present')),
        ...group('Make-up complete', by('makeup')),
        ...group('Not attended', by('missed')),
        ...group('Excused', by('excused')),
        ...group('LOA', by('loa')),
        ...group('Not marked yet', by(null)),
    ]
        .join('\n')
        .trimEnd();
}

// Roll call stages, the app's cycle states.
export const STAGE = {
    not_created: { label: 'Not created', tone: 'warn' },
    created: { label: 'Created · not posted', tone: 'warn' },
    open: { label: 'Posted · open', tone: 'info' },
    ready: { label: 'Ready to close', tone: 'gold' },
    late: { label: 'Week ended · not closed', tone: 'bad' },
    closed: { label: 'Closed · sent', tone: 'neutral' },
};

// This week's roll calls in the viewer's scope (CPT R. Hale, Alpha Company).
export const thisWeek = [
    { id: 'a1hq', section: 'Platoon HQ', designation: '1/A/1-7 HQ', platoon: '1st Platoon', leader: '1LT S. Varga', stage: 'ready', practice: 'Sat 5 Dec 20:00Z', signed: [3, 3], marked: [3, 3] },
    { id: 'a11', section: '1st Section', designation: '1/1/A/1-7', platoon: '1st Platoon', leader: 'SSG B. Ruiz', stage: 'open', practice: 'Sun 6 Dec 18:00Z', signed: [5, 6], marked: [2, 6] },
    { id: 'a12', section: '2nd Section', designation: '2/1/A/1-7', platoon: '1st Platoon', leader: 'SGT J. Miller', stage: 'open', practice: 'Sun 6 Dec 19:00Z', signed: [7, 9], marked: [6, 8], focus: true },
    { id: 'a13', section: '3rd Section', designation: '3/1/A/1-7', platoon: '1st Platoon', leader: 'SSG E. Mbeki', stage: 'created', practice: 'Wed 9 Dec 01:00Z', signed: null, marked: null },
    { id: 'a21', section: '1st Section', designation: '1/2/A/1-7', platoon: '2nd Platoon', leader: 'SSG K. Adeyemi', stage: 'open', practice: 'Tue 8 Dec 23:00Z', signed: [4, 7], marked: null },
    { id: 'a22', section: '2nd Section', designation: '2/2/A/1-7', platoon: '2nd Platoon', leader: 'SGT P. Laine', stage: 'not_created', practice: 'Thu 10 Dec 20:00Z', signed: null, marked: null },
];

// Earlier weeks, newest first. `attended` is of the troopers counted (LOA left out).
export const earlier = [
    {
        week: 'Sat 28 Nov – Fri 4 Dec',
        forum: '28Nov26',
        rows: [
            { id: 'p1', section: 'Platoon HQ', designation: '1/A/1-7 HQ', stage: 'closed', attended: [3, 3], closed: 'Fri 4 Dec 21:40Z' },
            { id: 'p2', section: '1st Section', designation: '1/1/A/1-7', stage: 'closed', attended: [5, 6], closed: 'Fri 4 Dec 22:05Z' },
            { id: 'p3', section: '2nd Section', designation: '2/1/A/1-7', stage: 'closed', attended: [7, 8], closed: 'Thu 3 Dec 19:30Z' },
            { id: 'p4', section: '3rd Section', designation: '3/1/A/1-7', stage: 'late', attended: [2, 4], closed: null },
            { id: 'p5', section: '1st Section', designation: '1/2/A/1-7', stage: 'closed', attended: [6, 7], closed: 'Fri 4 Dec 18:12Z' },
            { id: 'p6', section: '2nd Section', designation: '2/2/A/1-7', stage: 'closed', attended: [4, 6], closed: 'Fri 4 Dec 23:51Z' },
        ],
    },
    {
        week: 'Sat 21 Nov – Fri 27 Nov',
        forum: '21Nov26',
        rows: [
            { id: 'q1', section: 'Platoon HQ', designation: '1/A/1-7 HQ', stage: 'closed', attended: [3, 3], closed: 'Fri 27 Nov 20:02Z' },
            { id: 'q2', section: '1st Section', designation: '1/1/A/1-7', stage: 'closed', attended: [6, 6], closed: 'Thu 26 Nov 22:40Z' },
            { id: 'q3', section: '2nd Section', designation: '2/1/A/1-7', stage: 'closed', attended: [6, 8], closed: 'Fri 27 Nov 19:15Z' },
            { id: 'q4', section: '3rd Section', designation: '3/1/A/1-7', stage: 'closed', attended: [3, 4], closed: 'Fri 27 Nov 21:30Z' },
            { id: 'q5', section: '1st Section', designation: '1/2/A/1-7', stage: 'closed', attended: [5, 7], closed: 'Fri 27 Nov 17:48Z' },
            { id: 'q6', section: '2nd Section', designation: '2/2/A/1-7', stage: 'closed', attended: [5, 6], closed: 'Fri 27 Nov 22:20Z' },
        ],
    },
    { week: 'Sat 14 Nov – Fri 20 Nov', forum: '14Nov26', rows: [], summary: '6 of 6 closed · 31 of 36 attended' },
    { week: 'Sat 7 Nov – Fri 13 Nov', forum: '07Nov26', rows: [], summary: '6 of 6 closed · 29 of 35 attended' },
];

export const sectionsInScope = thisWeek.map((row) => `${row.section} · ${row.designation}`);

// Admin template authoring (3.5) and resolution up the tree (3.6).
export const templateVersions = [
    { version: 4, active: true, at: 'Tue 1 Dec 18:40Z', by: 'CPT R. Hale', reason: 'Show the practice topic under the title' },
    { version: 3, at: 'Sat 14 Nov 10:02Z', by: 'CPT R. Hale', reason: 'List make-ups apart from attended' },
    { version: 2, at: 'Mon 2 Nov 21:15Z', by: '1LT S. Varga', reason: 'Use the forum date format' },
    { version: 1, at: 'Thu 15 Oct 19:00Z', by: 'CPT R. Hale', reason: 'First version, from the regiment default' },
];

export const templateBody = [
    '[b]{{designation}} Roll call {{week}}[/b]',
    '[i]{{topic}}[/i] · {{practice}}',
    '',
    '{{#present}}[b]Attended ({{count}})[/b]',
    '[list]{{#troopers}}[*]{{rank}} {{name}}{{/troopers}}[/list]{{/present}}',
    '{{#makeup}}[b]Make-up complete ({{count}})[/b]',
    '[list]{{#troopers}}[*]{{rank}} {{name}}{{/troopers}}[/list]{{/makeup}}',
    '{{#missed}}[b]Not attended ({{count}})[/b]',
    '[list]{{#troopers}}[*]{{rank}} {{name}}{{/troopers}}[/list]{{/missed}}',
    '{{#loa}}[b]LOA ({{count}})[/b]',
    '[list]{{#troopers}}[*]{{rank}} {{name}}{{/troopers}}[/list]{{/loa}}',
].join('\n');

export const templateCodes = [
    { code: '{{designation}}', means: 'The section, e.g. 2/1/A/1-7' },
    { code: '{{week}}', means: 'The week in forum format, e.g. 05Dec26' },
    { code: '{{topic}} · {{practice}}', means: 'The practice topic, and its day and time' },
    { code: '{{#present}} … {{/present}}', means: 'Shown when anyone has the mark; also #missed, #excused, #makeup, #loa' },
    { code: '{{#troopers}} … {{/troopers}}', means: 'Once per trooper inside a mark, with {{rank}} and {{name}}' },
];

// Which template each unit of Alpha Company renders with: none below the company has its own.
export const resolution = [
    { unit: 'Alpha Company', depth: 0, own: 'Alpha Company roll call v4', uses: 'Its own, version 4' },
    { unit: '1st Platoon', depth: 1, own: null, uses: 'Alpha Company roll call v4' },
    { unit: '2nd Section', depth: 2, own: null, uses: 'Alpha Company roll call v4' },
    { unit: '2nd Platoon', depth: 1, own: null, uses: 'Alpha Company roll call v4' },
];

// The company with no template yet, for the "no active template" state.
export const noTemplateCompany = 'Bravo Company';
