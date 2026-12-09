// Synthetic demo data for the Epic 5 (Weekly reports and command roll-up) rework variants. Names are illustrative.
// The vocabulary is the app's own (pages/Reports/*, Home.vue): a report is Not started, Draft, Holding (waiting on the
// chain below it) or Sent; a sent report is a frozen snapshot, never recomputed (AD-12); a unit above a section rolls
// up from its children's sent reports only, never their live drafts (5.7). The six KPIs come from one service (5.1).

export const week = { label: 'Week of Sat 5 Dec', range: 'Sat 5 Dec – Fri 11 Dec 2026', forum: '05Dec26', due: 'Fri 11 Dec 23:59Z', dueIn: '4 days' };

export const KPI = [
    { key: 'strength', label: 'Strength', unit: '' },
    { key: 'rc', label: 'RC % · 30d', unit: '%' },
    { key: 'sp', label: 'SP % · 30d', unit: '%' },
    { key: 'atRisk', label: 'At risk', unit: '', worseUp: true },
    { key: 'loa', label: 'On LOA', unit: '', neutral: true },
    { key: 'makeups', label: 'Make-ups', unit: '', neutral: true },
];

export const STATUS = {
    sent: { label: 'Sent', tone: 'good' },
    draft: { label: 'Draft', tone: 'info' },
    holding: { label: 'Holding', tone: 'warn' },
    not_started: { label: 'Not started', tone: 'neutral' },
};

// The 2nd Section report this week: live draft numbers, and last week's sent snapshot for the deltas (5.4).
export const report = {
    unit: '2nd Section',
    designation: '2/1/A/1-7',
    leader: 'SGT J. Miller',
    training: 'Room clearing, two-man entries',
    trainingFrom: 'From the 1st Platoon training plan for December',
    practice: 'Sun 6 Dec 19:00Z',
    attended: '5 of 7 who had to attend',
    template: 'Alpha Company report, version 2',
    now: { strength: 9, rc: 73, sp: 73, atRisk: 2, loa: 2, makeups: 1 },
    prior: { strength: 8, rc: 79, sp: 77, atRisk: 1, loa: 1, makeups: 1 },
    reviewLoa: 1,
    notes: 'Castillo is on night shifts until the 20th and told me in advance. Brandt has a make-up booked with CPL Novak on Wed 9 Dec. Haines joined Thursday and attended his first practice.',
    reasons: [
        { name: 'PFC D. Castillo', why: 'Signed Will not attend', reason: 'Night shifts until 20 Dec, told me in advance' },
        { name: 'PFC L. Brandt', why: 'Requested a make-up, not done yet', reason: 'Make-up booked Wed 9 Dec with CPL Novak' },
    ],
    // What still stands between the leader and sending (the app's "Compose and check" list).
    checks: [
        { label: 'Roll call closed for review', done: true },
        { label: 'A reason for everyone who missed practice', done: true },
        { label: 'Training subject', done: true },
        { label: 'Notes for command', done: true, optional: true },
    ],
    sentAt: 'Mon 7 Dec 20:14Z',
    sentBy: 'SGT J. Miller',
    digest: '8f3a·c21e',
};

export const delta = (key, now = report.now, prior = report.prior) => (prior && now[key] !== null && prior[key] !== null ? now[key] - prior[key] : null);

// The chain under Alpha Company this week. `kpi` are the sent snapshot for sent reports, live for the rest (labelled so).
export const chain = {
    id: 'a',
    unit: 'Alpha Company',
    designation: 'A/1-7',
    leader: 'CPT R. Hale',
    status: 'holding',
    kpi: { strength: 31, rc: 84, sp: 82, atRisk: 3, loa: 3, makeups: 2 },
    children: [
        {
            id: 'a1',
            unit: '1st Platoon',
            designation: '1/A/1-7',
            leader: '1LT S. Varga',
            status: 'holding',
            kpi: { strength: 21, rc: 80, sp: 79, atRisk: 3, loa: 2, makeups: 2 },
            waiting: '3 sections not sent',
            children: [
                { id: 'a1hq', unit: 'Platoon HQ', designation: '1/A/1-7 HQ', leader: '1LT S. Varga', status: 'sent', sentAt: 'Mon 7 Dec 09:12Z', kpi: { strength: 3, rc: 100, sp: 100, atRisk: 0, loa: 0, makeups: 0 } },
                { id: 'a11', unit: '1st Section', designation: '1/1/A/1-7', leader: 'SSG B. Ruiz', status: 'draft', live: true, note: '4 troopers left to mark', kpi: { strength: 5, rc: 90, sp: 85, atRisk: 1, loa: 0, makeups: 1 } },
                { id: 'a12', unit: '2nd Section', designation: '2/1/A/1-7', leader: 'SGT J. Miller', status: 'draft', kpi: { strength: 9, rc: 73, sp: 73, atRisk: 2, loa: 2, makeups: 1 }, live: true, mine: true },
                { id: 'a13', unit: '3rd Section', designation: '3/1/A/1-7', leader: 'SSG E. Mbeki', status: 'not_started', kpi: { strength: 4, rc: 100, sp: 100, atRisk: 0, loa: 0, makeups: 0 }, live: true, note: 'Roll call not posted yet' },
            ],
        },
        {
            id: 'a2',
            unit: '2nd Platoon',
            designation: '2/A/1-7',
            leader: '2LT M. Okeke',
            status: 'holding',
            kpi: { strength: 10, rc: 92, sp: 88, atRisk: 0, loa: 1, makeups: 0 },
            waiting: '2 sections not sent',
            children: [
                { id: 'a21', unit: '1st Section', designation: '1/2/A/1-7', leader: 'SSG K. Adeyemi', status: 'draft', live: true, note: 'Practice is Tue 8 Dec', kpi: { strength: 6, rc: 92, sp: 88, atRisk: 0, loa: 1, makeups: 0 } },
                { id: 'a22', unit: '2nd Section', designation: '2/2/A/1-7', leader: 'SGT P. Laine', status: 'not_started', live: true, note: 'Roll call not created yet', kpi: { strength: 4, rc: 92, sp: 88, atRisk: 0, loa: 0, makeups: 0 } },
            ],
        },
    ],
};

// The six KPIs over the last 30 days for Alpha Company, one point a day, oldest first (5.9 sparklines).
const wave = (start, end, wobble, length = 30) => Array.from({ length }, (_, index) => Math.round(start + ((end - start) * index) / (length - 1) + Math.sin(index * 1.3) * wobble));
// Counts move in steps, not waves: [value, days] runs.
const steps = (...runs) => runs.flatMap(([value, days]) => Array(days).fill(value));
export const spark = {
    strength: steps([29, 10], [30, 12], [31, 8]),
    rc: wave(88, 84, 1.5),
    sp: wave(86, 82, 1.8),
    atRisk: steps([1, 14], [2, 8], [3, 8]),
    loa: steps([2, 18], [3, 12]),
    makeups: steps([1, 10], [2, 8], [1, 5], [2, 7]),
};
export const companyPrior = { strength: 30, rc: 86, sp: 84, atRisk: 2, loa: 2, makeups: 2 };

// The Needs attention worklist (5.10), worst first.
export const attention = [
    { kind: 'report', label: '3rd Section report not started', detail: 'Its roll call is not posted yet; 1st Platoon cannot send until it is', unit: '3/1/A/1-7', action: 'Open roll call' },
    { kind: 'report', label: '2nd Section, 2nd Platoon has no roll call', detail: 'Practice is Thu 10 Dec; the roll call is not created yet', unit: '2/2/A/1-7', action: 'Open roll call' },
    { kind: 'report', label: '2nd Section report is a draft', detail: 'Ready to send; holding 1st Platoon and Alpha Company', unit: '2/1/A/1-7', action: 'Open report' },
    { kind: 'risk', label: 'PFC L. Brandt is at risk', detail: 'Missed 3 of the last 4 practices', unit: '2/1/A/1-7', action: 'Open trooper' },
    { kind: 'risk', label: 'PFC D. Castillo is at risk', detail: 'Missed 2 of the last 4 practices', unit: '2/1/A/1-7', action: 'Open trooper' },
    { kind: 'risk', label: 'PFC O. Milne is at risk', detail: 'Missed 3 of the last 4 practices', unit: '1/1/A/1-7', action: 'Open trooper' },
    { kind: 'loa', label: 'CPL F. Rossi returns Thu 10 Dec', detail: 'LOA ends this week', unit: '3/1/A/1-7', action: 'Open trooper' },
    { kind: 'loa', label: 'PFC M. Petrov returns Sun 20 Dec', detail: 'LOA ends next week', unit: '2/1/A/1-7', action: 'Open trooper' },
];
export const ATTENTION = { report: 'Reports holding the chain', risk: 'At risk', loa: 'LOAs ending soon' };

// Who can see what: the dashboard is CPT R. Hale's, scope Alpha Company.
export const scope = { label: 'Alpha Company', units: 2 };
