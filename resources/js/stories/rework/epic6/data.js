// Synthetic demo data for the Epic 6 (Trooper records and training readiness) rework variants. Names are illustrative.
// The vocabulary is the app's own (pages/TrooperDetail.vue, TrainingReadinessMatrix.vue, components/milpac/*): a
// course status is qualified, in progress, required (and not held) or none; coverage is a plain ratio of the troopers
// shown who hold the course, not a reported KPI (AD-21). Synced values name their source and last sync (AD-20), and
// awards are read-only history from the Cav roster (AD-5, FR17: no medal recommendations).
import { focus, focusFacts, focusWeeks, section, sections } from '../epic4/data.js';

export { focus, focusWeeks, section, sections };

// The course catalog, in its sort order: the matrix columns and the order inside every milpac group.
export const courses = [
    { id: 1, code: 'BCT', name: 'Basic Combat Training' },
    { id: 2, code: 'CLS', name: 'Combat Lifesaver' },
    { id: 3, code: 'RTO', name: 'Radio Telephone Operator' },
    { id: 4, code: 'MKS', name: 'Marksmanship' },
    { id: 5, code: 'AT', name: 'Anti-Tank' },
    { id: 6, code: 'JLC', name: 'Junior Leadership Course' },
    { id: 7, code: 'NCOA', name: 'NCO Academy' },
    { id: 8, code: 'AAS', name: 'Air Assault' },
];

export const STATUS = {
    qualified: { label: 'Qualified', short: 'Qualified', tone: 'good' },
    in_progress: { label: 'In progress', short: 'In progress', tone: 'info' },
    required: { label: 'Required, not held', short: 'Still needs', tone: 'bad' },
    none: { label: 'Not held', short: 'Not held', tone: 'neutral' },
};

// One letter per course, in catalog order: Q qualified, I in progress, R required, - none.
const CODE = { Q: 'qualified', I: 'in_progress', R: 'required', '-': 'none' };
const holdings = {
    11: 'QQQQQQQ-', 12: 'QQQQ-QI-', 13: 'QQ-Q-QR-', 14: 'QR-Q----', 15: 'QQ-QQ---',
    21: 'QQQQ-QR-', 22: 'QQQQ-IR-', 23: 'QQ-QQ---', 24: 'Q--Q----', 25: 'QIRQQ---', 26: 'QQ------', 27: 'QQ-Q----', 28: 'QR------', 29: 'I-------',
    31: 'QQQQ-QQ-', 32: 'QQQ--QR-', 33: 'Q-QQQ---', 34: 'QQ-QQ---',
};
const statusesOf = (id) => Object.fromEntries(courses.map((course, index) => [course.id, CODE[(holdings[id] ?? '--------')[index]]]));

// The 1st Platoon matrix: every trooper of its three sections, with their course statuses.
export const platoon = {
    label: '1st Platoon',
    designation: '1/A/1-7',
    sections: sections.map((group) => ({
        ...group,
        troopers: group.troopers.map((trooper) => ({ ...trooper, statuses: statusesOf(trooper.id) })),
    })),
};
export const platoonTroopers = platoon.sections.flatMap((group) => group.troopers);

// Coverage per course: qualified ÷ troopers shown. A course nobody holds stays a column at 0% (6.9).
export function coverageOf(rows) {
    return Object.fromEntries(
        courses.map((course) => {
            const count = (status) => rows.filter((trooper) => trooper.statuses[course.id] === status).length;
            const qualified = count('qualified');

            return [course.id, { qualified, inProgress: count('in_progress'), required: count('required'), total: rows.length, percent: rows.length ? Math.round((qualified / rows.length) * 100) : 0 }];
        }),
    );
}
export const coverage = coverageOf(platoonTroopers);

// Who still needs each course, by name: the bottleneck list.
export const holdersOf = (courseId, status, rows = platoonTroopers) => rows.filter((trooper) => trooper.statuses[courseId] === status);

// The focused trooper's milpac: PFC L. Brandt (the at-risk trooper of Epic 4).
export const milpac = {
    ...focus,
    displayName: 'PFC L. Brandt',
    rankFull: 'Private First Class',
    mos: '11B Infantryman',
    milpacId: focusFacts.milpac,
    joined: focusFacts.joined,
    tis: '1y 9m',
    tig: '7m',
    promoted: '07May26',
    unit: focusFacts.unit,
    unitShort: '2nd Section, 1st Platoon',
    status: { label: 'Active', tone: 'good' },
    initials: 'LB',
    statuses: statusesOf(25),
};
export const sync = { source: 'Cav roster', at: '07Dec26 17:02Z', ago: '1 h ago' };

// Courses grouped the way the milpac shows them (6.4), empty groups dropped, catalog order inside each.
const awarded = { 1: '21Mar25', 4: '02Jun25', 5: '18Oct25' };
export const courseGroups = ['qualified', 'in_progress', 'required']
    .map((status) => ({ status, label: STATUS[status].label, courses: courses.filter((course) => milpac.statuses[course.id] === status).map((course) => ({ ...course, awardedAt: awarded[course.id] ?? null })) }))
    .filter((group) => group.courses.length);
export const courseCount = { qualified: courseGroups.find((group) => group.status === 'qualified').courses.length, total: courseGroups.reduce((sum, group) => sum + group.courses.length, 0) };

// Earned awards, newest first: read-only, from the Cav roster.
export const awards = [
    { name: 'Good Conduct Medal', awardedAt: '14Mar26', citation: null },
    { name: 'Army Achievement Medal', awardedAt: '12Sep25', citation: 'For running the 2nd Section marksmanship refresher over four weeks' },
    { name: 'Army Service Ribbon', awardedAt: '21Mar25', citation: null },
];

// The service record (6.6), newest first. Two events on one date keep a fixed order: promotion, award, course.
export const EVENT = {
    promotion: { label: 'Rank', dot: 'bg-primary' },
    award: { label: 'Award', dot: 'bg-success' },
    course: { label: 'Course', dot: 'bg-info' },
    transfer: { label: 'Transfer', dot: 'bg-muted-foreground' },
};
export const timeline = [
    { type: 'transfer', date: '01Aug26', title: 'Moved to 2nd Section, 1st Platoon', detail: 'From 3rd Section, 1st Platoon' },
    { type: 'promotion', date: '07May26', title: 'Promoted to Private First Class', detail: null },
    { type: 'award', date: '14Mar26', title: 'Good Conduct Medal', detail: null },
    { type: 'course', date: '18Oct25', title: 'Anti-Tank', detail: 'AT' },
    { type: 'award', date: '12Sep25', title: 'Army Achievement Medal', detail: 'For running the 2nd Section marksmanship refresher over four weeks' },
    { type: 'promotion', date: '21Jun25', title: 'Promoted to Private', detail: null },
    { type: 'course', date: '02Jun25', title: 'Marksmanship', detail: 'MKS' },
    { type: 'award', date: '21Mar25', title: 'Army Service Ribbon', detail: null },
    { type: 'course', date: '21Mar25', title: 'Basic Combat Training', detail: 'BCT' },
    { type: 'promotion', date: '14Mar25', title: 'Enlisted as Recruit', detail: null },
];

// Quick actions (6.7), already limited by the server to this viewer's scope. Hiding one is cosmetic (AD-6).
export const actions = [
    { key: 'rollcall', label: 'Open in roll call' },
    { key: 'matrix', label: 'Platoon training' },
];

// A recruit the roster has not placed in a unit yet (6.3 unmapped): no courses, no awards, one event.
export const recruit = {
    displayName: 'RCT K. Ostrowski',
    rank: 'RCT',
    rankFull: 'Recruit',
    initials: 'KO',
    billet: null,
    mos: null,
    milpacId: '19514',
    joined: '05Dec26',
    tis: 'Under a month',
    tig: 'Under a month',
    unit: null,
    status: { label: 'Active', tone: 'good' },
};

// A trooper who has left: the last-known record, read-only, while the roster sync is failing (6.3, AD-20).
export const departed = {
    displayName: 'SPC T. Wallace',
    rank: 'SPC',
    rankFull: 'Specialist',
    initials: 'TW',
    billet: 'Grenadier (last held)',
    mos: '11B Infantryman',
    milpacId: '16402',
    joined: '02Feb24',
    left: '20Nov26',
    tis: '2y 9m',
    tig: '1y 2m',
    unit: '3rd Section, 1st Platoon (last held)',
    unitShort: '3rd Section, 1st Platoon',
    status: { label: 'Discharged 20Nov26', tone: 'neutral' },
};
export const staleSync = { at: '06Dec26 17:02Z', failedAt: '07Dec26 02:30Z', note: 'The latest Cav roster sync failed on 07Dec26 02:30Z. This is the record from the last successful sync, 06Dec26 17:02Z.' };

// The platoon whose matrix is empty: created in the org tree, nobody placed in it yet.
export const emptyPlatoon = { label: '3rd Platoon', designation: '3/A/1-7' };

// Each trooper screen as one record, so every variant draws the same three cases: the at-risk trooper in scope, the
// recruit not placed yet, and the trooper who has left while the roster sync is failing.
const course = (id, awardedAt) => ({ ...courses.find((item) => item.id === id), awardedAt });
export const records = {
    milpac: {
        person: milpac,
        groups: courseGroups,
        count: courseCount,
        awards,
        timeline,
        rc: focus.rc,
        sp: focus.sp,
        to: 'This week',
        weeks: focusWeeks,
        actions,
        makeup: true,
        notice: { tone: 'critical', title: 'At risk: missed 3 of the last 4 practices', body: '07Nov, 14Nov and 28Nov26. A make-up was requested on 28Nov26 and is not done yet. A make-up or an attended practice this week clears it.' },
        sync,
    },
    'milpac-new': {
        person: recruit,
        groups: [],
        count: { qualified: 0, total: 0 },
        awards: [],
        timeline: [{ type: 'promotion', date: '05Dec26', title: 'Enlisted as Recruit', detail: null }],
        rc: null,
        sp: null,
        weeks: [],
        actions: [],
        makeup: false,
        notice: { tone: 'info', title: 'Not placed in a unit yet', body: 'Attendance and roll calls start once the Cav roster places Ostrowski in a section. Nothing here needs you yet.' },
        sync,
    },
    'milpac-departed': {
        person: departed,
        groups: [{ status: 'qualified', label: STATUS.qualified.label, courses: [course(1, '09Feb24'), course(2, '30Apr24'), course(3, '11Sep24'), course(4, '19Jun24'), course(5, '05Mar25')] }],
        count: { qualified: 5, total: 5 },
        awards: [
            { name: 'Good Conduct Medal', awardedAt: '02Feb26', citation: null },
            { name: 'Army Service Ribbon', awardedAt: '09Feb24', citation: null },
        ],
        timeline: [
            { type: 'transfer', date: '20Nov26', title: 'Discharged, honourable', detail: 'Left 3rd Section, 1st Platoon' },
            { type: 'award', date: '02Feb26', title: 'Good Conduct Medal', detail: null },
            { type: 'promotion', date: '18Sep25', title: 'Promoted to Specialist', detail: null },
            { type: 'course', date: '05Mar25', title: 'Anti-Tank', detail: 'AT' },
            { type: 'course', date: '09Feb24', title: 'Basic Combat Training', detail: 'BCT' },
            { type: 'promotion', date: '02Feb24', title: 'Enlisted as Recruit', detail: null },
        ],
        rc: 'SSSSSSSSSSSSSSSSS...',
        sp: 'PPPPPKPPPPPPPPMPP...',
        to: 'Left 20Nov26',
        weeks: [
            { week: '14Nov26', rc: 'Signed', sp: 'Attended', source: 'Auto · CRCON' },
            { week: '07Nov26', rc: 'Signed', sp: 'Attended', source: 'Auto · CRCON' },
            { week: '31Oct26', rc: 'Signed', sp: 'Not attended', source: 'Manual' },
            { week: '24Oct26', rc: 'Signed', sp: 'Attended', source: 'Auto · CRCON' },
        ],
        actions: [],
        makeup: false,
        notice: { tone: 'warning', title: 'This record may be out of date', body: staleSync.note },
        sync: { source: 'Cav roster', at: staleSync.at, ago: 'over a day ago', stale: true },
    },
};
