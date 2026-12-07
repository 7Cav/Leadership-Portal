// Synthetic demo data for the Epic 4 (Section overview and at-risk detection) rework variants. Names are illustrative.
// The vocabulary is the app's own (components/roster/CellLegend.vue, WeekCell.vue, TrooperSheet.vue): one split cell per
// Cav week, the top half the roll call signing, the bottom half the section practice (SP). At risk: missed 2 or more of
// the last 4 counting SPs, weeks covered by an LOA (or an LOA needing review) left out of both counts (AD-21, 4.8).

// The trailing 20 Cav weeks, oldest first; the last is the current week (Sat 5 Dec).
export const weeks = ['25Jul', '01Aug', '08Aug', '15Aug', '22Aug', '29Aug', '05Sep', '12Sep', '19Sep', '26Sep', '03Oct', '10Oct', '17Oct', '24Oct', '31Oct', '07Nov', '14Nov', '21Nov', '28Nov', '05Dec'];
export const monthTicks = { 1: 'Aug', 6: 'Sep', 10: 'Oct', 14: 'Nov', 19: 'Dec' };

// Per-week codes. Roll call: S signed (will attend), N will not attend, U unsigned, E excused, L LOA, ? LOA in review,
// . not in the section. SP: P attended, M not attended, K make-up complete, E excused, L LOA, ? LOA in review,
// . not in the section, - this week, not marked yet.
export const RC = {
    S: { label: 'Signed', tone: 'good' },
    N: { label: 'Will not attend', tone: 'bad' },
    U: { label: 'Unsigned', tone: 'bad' },
    E: { label: 'Excused', tone: 'excused' },
    L: { label: 'LOA', tone: 'loa' },
    '?': { label: 'LOA, needs review', tone: 'review' },
    '.': { label: 'Not in the section', tone: 'none' },
};
export const SP = {
    P: { label: 'Attended', tone: 'good' },
    M: { label: 'Not attended', tone: 'bad' },
    K: { label: 'Make-up complete', tone: 'makeup' },
    E: { label: 'Excused', tone: 'excused' },
    L: { label: 'LOA', tone: 'loa' },
    '?': { label: 'LOA, needs review', tone: 'review' },
    '.': { label: 'Not in the section', tone: 'none' },
    '-': { label: 'This week, not marked yet', tone: 'pending' },
};

const S20 = 'SSSSSSSSSSSSSSSSSSSS';
const P20 = 'PPPPPPPPPPPPPPPPPPPS';

// 2nd Section, 1st Platoon. `loa`: { type, ends, status: ok | needs_review, raw }.
const second = [
    { id: 21, rank: 'SGT', name: 'J. Miller', billet: 'Section Leader', leader: true, rc: S20, sp: 'PPPPPPPPPPPPPPPPPPP-' },
    { id: 22, rank: 'CPL', name: 'A. Novak', billet: 'Assistant Section Leader', rc: 'SSSSSSNSSSSSSSSSSSSS', sp: 'PPPPPPMPPPPPPKPPPPP-' },
    { id: 23, rank: 'SPC', name: 'R. Okafor', billet: 'Rifleman', rc: S20, sp: 'PPPPKPPPPPPPPPPPKPP-' },
    { id: 24, rank: 'PFC', name: 'D. Castillo', billet: 'Rifleman', rc: 'SSSSSSSSSSSSSSSNSSNN', sp: 'PPPPPPPPPPPPPPPPMPM-', note: 'Signed Will not attend twice in a row' },
    { id: 25, rank: 'PFC', name: 'L. Brandt', billet: 'Automatic Rifleman', rc: 'SSSSSSSSSSSSSSSUUSUS', sp: 'PPPPPPPPPPPPPPPMMPM-', makeupOwed: true },
    { id: 26, rank: 'PFC', name: 'M. Petrov', billet: 'Rifleman', rc: 'SSSSSSSSSSSSSSSSLLLL', sp: 'PPPPPPPMPPPPPPPPLLLL', loa: { type: 'LOA', ends: '20Dec26', status: 'ok', from: '14Nov26' } },
    { id: 27, rank: 'PFC', name: 'E. Sato', billet: 'Grenadier', rc: 'SSSSSSSSSSSSSSLLLLLL', sp: 'PPPPPPPPMPPPPPLLLLLL', loa: { type: 'ELOA', ends: null, status: 'ok', from: '24Oct26' } },
    { id: 28, rank: 'PVT', name: 'N. Ferreira', billet: 'Rifleman', rc: 'SSSSSSSSSSSSSSSSUU??', sp: 'PPPPPPPPPPPPPPMPMM??', loa: { type: 'LOA', ends: null, status: 'needs_review', raw: '"back sometime after the holidays"' } },
    { id: 29, rank: 'PV2', name: 'S. Haines', billet: 'Rifleman', rc: '...................S', sp: '...................P', joined: 'Joined Thu 3 Dec' },
];

const first = [
    { id: 11, rank: 'SSG', name: 'B. Ruiz', billet: 'Section Leader', leader: true, rc: S20, sp: P20.replace(/S$/, '-') },
    { id: 12, rank: 'SGT', name: 'P. Lindgren', billet: 'Assistant Section Leader', rc: S20, sp: 'PPPPPPPPPPKPPPPPPPP-' },
    { id: 13, rank: 'CPL', name: 'Y. Tanaka', billet: 'Team Leader', rc: S20, sp: 'PPPPPPPPPPPPPPPPPMP-' },
    { id: 14, rank: 'PFC', name: 'O. Milne', billet: 'Rifleman', rc: 'SSSSSSSSSSSSSSSSUSUU', sp: 'PPPPPPPPPPPPPPPPMPMM', note: 'No roll call signing in 3 of the last 4 weeks' },
    { id: 15, rank: 'PFC', name: 'R. Iqbal', billet: 'Automatic Rifleman', rc: S20, sp: 'PPPPPPPPPPPPPPEPPPP-' },
];

const third = [
    { id: 31, rank: 'SSG', name: 'E. Mbeki', billet: 'Section Leader', leader: true, rc: S20, sp: 'PPPPPPPPPPPPPPPPPPP-' },
    { id: 32, rank: 'CPL', name: 'F. Rossi', billet: 'Team Leader', rc: S20, sp: 'PPPPPPPPPPPPPPPPPPP-' },
    { id: 33, rank: 'PFC', name: 'H. Nakamura', billet: 'Grenadier', rc: S20, sp: 'PPPPPPPMPPPPPPPPPKP-' },
    { id: 34, rank: 'PFC', name: 'M. Haddad', billet: 'Grenadier', rc: S20, sp: 'PPPPPPPPPPPPPPPPPPP-' },
];

// At risk (4.8): the last 4 counting SPs, skipping LOA, LOA in review, not-in-section and this week's unmarked mark.
export function riskOf(trooper) {
    const counting = [...trooper.sp].filter((code) => ['P', 'M', 'K', 'E'].includes(code)).slice(-4);
    const missed = counting.filter((code) => code === 'M').length;

    return { atRisk: missed >= 2, missed, of: counting.length };
}

// The one status a row shows, worst first: LOA in review never flags (fail-safe), LOA covers, else at risk or clear.
export function statusOf(trooper) {
    if (trooper.loa?.status === 'needs_review') return { key: 'review', label: 'LOA · needs review', tone: 'warn' };
    if (trooper.loa) return { key: 'loa', label: `${trooper.loa.type} · ${trooper.loa.ends ? `ends ${trooper.loa.ends}` : 'ongoing'}`, tone: 'warn' };
    const risk = riskOf(trooper);
    if (risk.atRisk) return { key: 'risk', label: `At risk · ${risk.missed} missed`, tone: 'bad' };
    if (trooper.joined) return { key: 'new', label: trooper.joined, tone: 'info' };
    if (trooper.sp.slice(-5).includes('K')) return { key: 'makeup', label: 'Make-up logged', tone: 'info' };

    return { key: 'clear', label: 'All clear', tone: 'good' };
}

// RC and SP over the last 30 days (the 4 completed weeks before this one), counting weeks the trooper had to attend.
export function rate(trooper, kind) {
    const codes = [...trooper[kind]].slice(-5, -1).filter((code) => !['L', '?', '.', '-'].includes(code));
    if (!codes.length) return null;
    const good = codes.filter((code) => (kind === 'rc' ? code === 'S' || code === 'E' : code === 'P' || code === 'K' || code === 'E')).length;

    return Math.round((good / codes.length) * 100);
}

export const sections = [
    { id: 's1', label: '1st Section', designation: '1/1/A/1-7', leader: 'SSG B. Ruiz', troopers: first },
    { id: 's2', label: '2nd Section', designation: '2/1/A/1-7', leader: 'SGT J. Miller', troopers: second },
    { id: 's3', label: '3rd Section', designation: '3/1/A/1-7', leader: 'SSG E. Mbeki', troopers: third },
];

export const section = sections[1];

export function kpis(rows) {
    const rates = (kind) => rows.map((trooper) => rate(trooper, kind)).filter((value) => value !== null);
    const avg = (list) => (list.length ? Math.round(list.reduce((sum, value) => sum + value, 0) / list.length) : null);

    return {
        strength: rows.length,
        rc: avg(rates('rc')),
        sp: avg(rates('sp')),
        loa: rows.filter((trooper) => trooper.loa?.status === 'ok').length,
        review: rows.filter((trooper) => trooper.loa?.status === 'needs_review').length,
        atRisk: rows.filter((trooper) => statusOf(trooper).key === 'risk').length,
    };
}

// A section's SP attendance per week, as a share of troopers who had to attend (the platoon view's aggregate rows).
export function weekly(rows) {
    return weeks.map((_, index) => {
        if (index === weeks.length - 1) return null; // this week is still running
        const codes = rows.map((trooper) => trooper.sp[index]).filter((code) => ['P', 'M', 'K', 'E'].includes(code));

        return codes.length ? Math.round((codes.filter((code) => code !== 'M').length / codes.length) * 100) : null;
    });
}

// Where the LOA data comes from and how fresh it is (4.3, AD-20). Forum date convention for times.
export const loaSync = {
    source: 'Forum LOA threads',
    lastSuccess: '07Dec26 16:30Z',
    lastSuccessAgo: '1 h ago',
    failedSince: '06Dec26 22:30Z',
    staleSince: '06Dec26 18:30Z',
    failure: 'The forum answered 503 on the LOA board three times in a row.',
    every: 'every 4 hours',
};

// The trooper the sheet opens on: PFC L. Brandt.
export const focus = second.find((trooper) => trooper.id === 25);

// The last 8 weeks of the focused trooper, newest first, with the source of each SP mark.
export const focusWeeks = [
    { week: '05Dec26', rc: 'Signed', sp: 'Not marked yet', source: null },
    { week: '28Nov26', rc: 'Unsigned', sp: 'Not attended', source: 'Manual' },
    { week: '21Nov26', rc: 'Signed', sp: 'Attended', source: 'Auto · CRCON' },
    { week: '14Nov26', rc: 'Unsigned', sp: 'Not attended', source: 'Auto · CRCON' },
    { week: '07Nov26', rc: 'Unsigned', sp: 'Not attended', source: 'Auto · CRCON' },
    { week: '31Oct26', rc: 'Signed', sp: 'Attended', source: 'Auto · CRCON' },
    { week: '24Oct26', rc: 'Signed', sp: 'Attended', source: 'Auto · CRCON' },
    { week: '17Oct26', rc: 'Signed', sp: 'Attended', source: 'Manual' },
];
export const focusFacts = { milpac: '18823', joined: '14Mar25', timeInGrade: '7 months', unit: '2nd Section, 1st Platoon, Alpha Company', forum: 'LBrandt' };

// LOA threads the sync could not read (4.2 needs_review): kept, never guessed, never counted as absence.
export const loaReview = [
    { id: 1, trooper: 'PVT N. Ferreira', unit: '2/1/A/1-7', type: 'LOA', raw: '"back sometime after the holidays"', why: 'No end date could be read', since: '28Nov26' },
    { id: 2, trooper: 'PFC T. Okonkwo', unit: '1/2/B/1-7', type: 'LOA', raw: '"12/01 – 05/01"', why: 'Day and month could be either way round', since: '01Dec26' },
    { id: 3, trooper: 'CPL D. Varela', unit: '3/1/C/1-7', type: 'ELOA', raw: '"from 20Jan26 until 10Jan26"', why: 'Ends before it starts', since: '04Dec26' },
];

// The LOA sync runs, newest first (sync_runs for the LOA source).
export const loaRuns = [
    { id: 88, at: 'Mon 7 Dec 16:30Z', status: 'success', created: 1, updated: 4, review: 3, duration: '12 s', trigger: 'Schedule' },
    { id: 87, at: 'Mon 7 Dec 12:30Z', status: 'success', created: 0, updated: 2, review: 3, duration: '11 s', trigger: 'Schedule' },
    { id: 86, at: 'Mon 7 Dec 08:30Z', status: 'success', created: 2, updated: 0, review: 2, duration: '14 s', trigger: 'CPT R. Hale' },
    { id: 85, at: 'Mon 7 Dec 02:30Z', status: 'failed', created: 0, updated: 0, review: 0, duration: '30 s', trigger: 'Schedule', note: 'The forum answered 503 on the LOA board' },
    { id: 84, at: 'Sun 6 Dec 22:30Z', status: 'failed', created: 0, updated: 0, review: 0, duration: '30 s', trigger: 'Schedule', note: 'The forum answered 503 on the LOA board' },
    { id: 83, at: 'Sun 6 Dec 18:30Z', status: 'success', created: 0, updated: 1, review: 2, duration: '10 s', trigger: 'Schedule' },
];
export const RUN_STATUS = { success: { label: 'Succeeded', tone: 'good' }, failed: { label: 'Failed', tone: 'bad' } };
