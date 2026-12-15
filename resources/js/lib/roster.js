// Display helpers for the roster screen (Stories 2.8, 4.6, 4.7, 4.9). Pure functions over the
// props RosterController sends; no KPI is derived here — RC 30d, SP 30d and at-risk arrive
// computed by the shared KPI service (AD-21). What lives here is presentation: how a week's raw
// marks render as a cell, how rows sort, and how a search matches.

import { forumDate, zuluTime } from './forumDate';
import { percent as ratioPercent } from './report';

// Junior to senior; anything unknown sorts below the known ranks.
export const RANK_ORDER = [
    'RCT', 'PVT', 'PFC', 'SPC', 'CPL', 'SGT', 'SSG', 'SFC', 'MSG', '1SG', 'SGM', 'CSM',
    'WO1', 'CW2', 'CW3', 'CW4', 'CW5', '2LT', '1LT', 'CPT', 'MAJ', 'LTC', 'COL', 'BG', 'MG', 'LTG', 'GEN', 'GOA',
];

export const RANK_NAMES = {
    RCT: 'Recruit', PVT: 'Private', PFC: 'Private First Class', SPC: 'Specialist', CPL: 'Corporal',
    SGT: 'Sergeant', SSG: 'Staff Sergeant', SFC: 'Sergeant First Class', MSG: 'Master Sergeant',
    '1SG': 'First Sergeant', SGM: 'Sergeant Major', CSM: 'Command Sergeant Major',
    WO1: 'Warrant Officer 1', CW2: 'Chief Warrant Officer 2', CW3: 'Chief Warrant Officer 3',
    CW4: 'Chief Warrant Officer 4', CW5: 'Chief Warrant Officer 5', '2LT': 'Second Lieutenant',
    '1LT': 'First Lieutenant', CPT: 'Captain', MAJ: 'Major', LTC: 'Lieutenant Colonel', COL: 'Colonel',
    BG: 'Brigadier General', MG: 'Major General', LTG: 'Lieutenant General', GEN: 'General',
    GOA: 'General of the Army',
};

export function rankIndex(rank) {
    const index = RANK_ORDER.indexOf(rank);

    return index === -1 ? -1 : index;
}

/** `officer`, `warrant`, `nco` or `enlisted` — the tier `rankStatus` maps to a tone. */
export function rankTier(rank) {
    const index = rankIndex(rank);
    if (index >= RANK_ORDER.indexOf('2LT')) return 'officer';
    if (index >= RANK_ORDER.indexOf('WO1')) return 'warrant';
    if (index >= RANK_ORDER.indexOf('CPL')) return 'nco';

    return 'enlisted';
}

// A rank as a StatusLabel (Story 10.4, was RankBadge): commissioned officers solid, warrant officers and NCOs outlined
// strong, enlisted muted, so seniority reads at a glance down a column. The hover names the rank in full.
const RANK_TONES = { officer: 'solid', warrant: 'strong', nco: 'strong', enlisted: 'neutral' };

export function rankStatus(rank, title = null) {
    return { tone: RANK_TONES[rankTier(rank)] ?? 'neutral', hint: title || RANK_NAMES[rank] || rank || 'Rank unknown' };
}

// The command team in chain-of-command order (#444): the commanding billet, then the second in command, then the
// senior NCO. A unit lists only its own team (a company its CO, XO and 1SG; a platoon its PL and PSG; a section its SL
// and ASL), so the echelons can share the three places. CommandRole::seniority() is the same order on the server, where
// act as reads it: keep the two in step.
const ROLE_ORDER = { CO: 0, PL: 0, SL: 0, XO: 1, PSG: 1, ASL: 1, '1SG': 2, SGM: 2, CSM: 2 };

// A billet title's command role, for a lead the billet tags do not map (an ASL, for one): the leadership of every
// echelon is pinned at the top of its unit even without a tag. Most specific first ("Assistant Section Leader" before
// "Section Leader", "Command Sergeant Major" before "Sergeant Major").
const TITLE_ROLES = [
    [/assistant section leader/i, 'ASL'],
    [/section leader/i, 'SL'],
    [/platoon leader/i, 'PL'],
    [/platoon sergeant/i, 'PSG'],
    [/executive officer/i, 'XO'],
    [/commanding officer|commander/i, 'CO'],
    [/first sergeant/i, '1SG'],
    [/command sergeant major/i, 'CSM'],
    [/sergeant major/i, 'SGM'],
];
function roleOfTitle(billet) {
    // A staff billet that only names a lead ("Assistant to the Commander", "Staff NCO") is not one.
    if (!billet || /\b(assistant to|staff|NCO|clerk)\b/i.test(billet)) return null;

    return TITLE_ROLES.find(([pattern]) => pattern.test(billet))?.[1] ?? null;
}

// A unit path token in a billet title: "1/1/A/1-7", "A/1-7", "1-7" or "2/B/ACD". The roster groups rows by unit, so the
// path repeats what the group header already says.
const UNIT_TOKEN = /^(?:[0-9A-Z]+\/)+[0-9A-Za-z-]+$|^\d+-\d+$/;
// The command billets the roster shows by their short name (10DEC26): SL, ASL, PL, PSG, CO, XO, 1SG. Staff billets
// ("Regimental Chief of Staff") stay as written.
const SHORT_BILLETS = {
    'section leader': 'SL',
    'assistant section leader': 'ASL',
    'platoon leader': 'PL',
    'platoon sergeant': 'PSG',
    'commanding officer': 'CO',
    'executive officer': 'XO',
    'first sergeant': '1SG',
};

/**
 * A billet as a roster row shows it: the unit path dropped (the row sits under its unit), a command billet by its short
 * name. "Trooper 1/1/A/1-7" reads "Trooper", "Section Leader 1/1/A/1-7" reads "SL", "1-7 Commanding Officer" reads "CO".
 * The full title stays on the hover.
 */
export function billetLabel(billet) {
    if (!billet) return billet;
    const words = billet.trim().split(/\s+/);
    while (words.length > 1 && UNIT_TOKEN.test(words[words.length - 1])) words.pop();
    while (words.length > 1 && UNIT_TOKEN.test(words[0])) words.shift();
    const title = words.join(' ');

    return SHORT_BILLETS[title.toLowerCase()] ?? title;
}

// A trooper's place by their billet tag (#443), or else by their billet's title: an acting lead stands where the billet
// they act for does, and everyone else comes after the command team.
function roleRank(role, billet = null) {
    const own = role ? role.replace(/^Acting /, '') : roleOfTitle(billet);
    if (!own) return 3;

    return ROLE_ORDER[own] ?? 3;
}

/**
 * Billet order, the roster's default: the command team pinned first (CO, XO, then 1SG, SGM or CSM; PL then PSG; SL then
 * ASL), by billet tag or, without one, by billet title, then
 * everyone by rank (senior first), then name. A column sort replaces it and only falls back to it for ties.
 */
export function compareBillet(a, b) {
    return (
        roleRank(a.role, a.billet) - roleRank(b.role, b.billet) ||
        rankIndex(b.rank) - rankIndex(a.rank) ||
        (a.name ?? '').localeCompare(b.name ?? '')
    );
}

/**
 * A KPI ratio `[numerator, denominator]` as a whole percentage, or null when nothing was eligible. Rounded as the report
 * rounds it.
 */
export function percent(ratio) {
    return ratio ? ratioPercent({ numerator: ratio[0], denominator: ratio[1] }) : null;
}

export function percentLabel(ratio) {
    const value = percent(ratio);

    return value === null ? 'n/a' : `${value}%`;
}

/** Tone for a percentage: below 60 bad, below 75 warning (mockup thresholds). */
export function percentTone(ratio) {
    const value = percent(ratio);
    if (value === null) return 'muted';
    if (value < 60) return 'bad';
    if (value < 75) return 'warn';

    return 'ok';
}

export const RC_STATES = {
    ok: 'Will attend',
    cn: 'Will not attend',
    mr: 'Make-up requested',
    ex: 'Excused',
    bad: 'Unsigned',
    open: 'Unsigned (roll call open)',
    nil: 'No roll call posted',
    loa: 'On LOA',
    out: 'Not in the unit yet',
    none: 'No section that week',
    left: 'Left the Cav',
};

export const SP_STATES = {
    ok: 'Attended',
    mk: 'Make-up complete',
    ex: 'Excused',
    bad: 'Not attended',
    open: 'Not marked yet',
    pending: 'Not held yet',
    nil: 'No SP held',
    loa: 'On LOA',
    out: 'Not in the unit yet',
    none: 'No section that week',
    left: 'Left the Cav',
};

const SP_BY_STATUS = { present: 'ok', makeup: 'mk', excused: 'ex', missed: 'bad', loa: 'loa' };
const RC_BY_SIGNATURE = { will_attend: 'ok', cannot_attend: 'cn', makeup_requested: 'mr', excused: 'ex' };

/**
 * How one trooper-week renders: the rollcall half and the SP half, each a state key into
 * RC_STATES / SP_STATES. `mark` is the controller's week entry (null when the section had no
 * practice row that week); `joined` the trooper's Cav join date. `excused` (or the mark's own `excused`) is why the
 * week is excused automatically (`recruit` or `transfer`, 2026-10-30): it shows on each half nobody recorded, an
 * unsigned signature and an empty or automatic, unattended practice mark, as the KPIs read it.
 *
 * A departed trooper (#623) shows `left` from the week of `departedAt` (`Y-m-d`) on; in that week itself only when
 * nothing was recorded, so a signature or practice mark from before they left still shows. Without a recorded date,
 * `departed` marks the current week only. `inSection` false is a week they were in no section (HQ staff, a group):
 * `none`, unless a mark says otherwise.
 *
 * `loa` is true for a week the trooper's leave covers (`LoaCoverage`, the one LOA definition): the week reads On LOA on
 * both halves whatever the marks say, as on the milpac page, and stays out of RC and SP as the KPIs leave it out.
 */
export function weekCell(mark, weekStart, { current = false, joined = null, excused = null, departedAt = null, departed = false, inSection = true, loa = false } = {}) {
    const auto = excused ?? mark?.excused ?? null;
    if (joined && endOfWeek(weekStart) < joined) return { rc: 'out', sp: 'out' };
    if (hasLeft(mark, weekStart, { current, departedAt, departed })) return { rc: 'left', sp: 'left' };
    if (loa || mark?.status === 'loa') return { rc: 'loa', sp: 'loa' };
    if (!mark && inSection === false) return { rc: 'none', sp: 'none' };
    if (!mark) return auto ? { rc: 'ex', sp: 'ex' } : { rc: current ? 'open' : 'nil', sp: current ? 'pending' : 'nil' };

    const rc = RC_BY_SIGNATURE[mark.rollcall] ?? (auto ? 'ex' : current ? 'open' : 'bad');
    const autoPractice = auto && (!mark.status || (mark.source === 'auto' && mark.status !== 'present' && mark.status !== 'makeup'));
    let sp = autoPractice ? 'ex' : SP_BY_STATUS[mark.status];
    if (!sp && SP_BY_STATUS[mark.pending]) return { rc, sp: SP_BY_STATUS[mark.pending], pending: pendingTitle(mark.pendingUntil) };
    if (!sp) sp = mark.held ? 'open' : current ? 'pending' : 'nil';

    return { rc, sp };
}

/**
 * {@link weekCell} for one roster trooper row (`RosterController::trooperRow`) and history week. Every roster view (the
 * matrix, the order of battle, the Sheet and the section rows) reads a trooper's week through here, so they agree.
 */
export function trooperWeekCell(trooper, index, weekStart, currentWeek) {
    return weekCell(trooper.weeks?.[index] ?? null, weekStart, {
        current: weekStart === currentWeek,
        joined: trooper.joined,
        departedAt: trooper.departedAt,
        departed: trooper.departed,
        inSection: trooper.inSection?.[index],
        excused: trooper.excusedWeeks?.[weekStart] ?? null,
        loa: !!trooper.loaWeeks?.includes(weekStart),
    });
}

/**
 * Why a roster week is excused automatically, as the cell's hover row (13DEC26): `['Excused', 'Joined the Cav 05OCT26',
 * hint]`, or `['Counted', ...]` once a leader chose Count this week on the roll call. Read from the row's `autoExcused`
 * (`RosterController::trooperRow`, `Y-m-d` => { reason, on, counted, countedBy }). An excused week shows only while the
 * cell `c` reads Excused on a half; null when there is nothing to say.
 */
export function excusedWeekRow(trooper, weekStart, c) {
    const detail = trooper.autoExcused?.[weekStart];
    if (!detail || (!detail.counted && c?.rc !== 'ex' && c?.sp !== 'ex')) return null;
    const event = `${detail.reason === 'recruit' ? 'Joined the Cav' : 'Transferred in'}${detail.on ? ` ${forumDate(`${detail.on}T00:00:00Z`)}` : ''}`;

    return detail.counted
        ? ['Counted', event, `Counts like any other week${detail.countedBy ? `, set by ${detail.countedBy}` : ''}`]
        : ['Excused', event, 'First week, excused automatically. Count this week on the roll call'];
}

/** Why a recorded SP mark shows dimmed (#634): it counts only once its practice is over. */
export function pendingTitle(until) {
    return until ? `Counts once the practice ends at ${zuluTime(until)}` : 'Counts once the practice ends';
}

function hasLeft(mark, weekStart, { current, departedAt, departed }) {
    if (!departedAt) return !!departed && current;
    const day = departedAt.slice(0, 10);
    if (endOfWeek(weekStart) < day) return false;
    if (weekStart > day) return true;

    return !(mark && (RC_BY_SIGNATURE[mark.rollcall] || SP_BY_STATUS[mark.status]));
}

function endOfWeek(weekStart) {
    const end = new Date(`${weekStart}T00:00:00Z`);
    end.setUTCDate(end.getUTCDate() + 6);

    return end.toISOString().slice(0, 10);
}

/**
 * The name half of a row whose rank sits in its own badge: the username, or the milpac id when Cav
 * links no forum account. Anywhere rank and name read as one, use the server's `displayName`
 * (`Trooper::display_name`, 2.10) instead.
 */
export function displayName(trooper) {
    return trooper?.name || (trooper?.cavId ? `#${trooper.cavId}` : 'Unknown');
}

/** Where a week's SP mark came from, for tooltips and the Sheet. */
export function sourceLabel(mark) {
    if (!mark) return null;
    if (mark.status === 'loa') return 'LOA';
    if (mark.source === 'auto') return 'Auto, game server capture';
    if (mark.source === 'manual') return 'Manual, section leader';

    return null;
}

export { weekEndTick, weekLabel, weekTick, weekTitle } from './forumDate';

/**
 * One move from the placement history (`Milpac\PlacementHistory`, 2026-10-27), as the milpac and the Sheet word it:
 * "Moved from 2/1/A/1-7 to 1/2/A/1-7, 12OCT26". `from` is null for a first placement, `to` when they were left
 * unplaced.
 */
export function transferLabel(move) {
    const date = forumDate(move.at);
    if (move.from && move.to) return `Moved from ${move.from} to ${move.to}, ${date}`;
    if (move.to) return `Placed in ${move.to}, ${date}`;

    return `Left ${move.from}, ${date}`;
}

/**
 * The note under a move that was undone in a later week (`reversedAt`), or that undid one (`reverses`): out and straight
 * back is most likely a milpac correction, not two transfers. Null for any other move.
 */
export function transferNote(move) {
    if (move.reversedAt) return `Moved back ${forumDate(move.reversedAt)}. Likely a milpac correction`;
    if (move.reverses) return 'Undoes the move before. Likely a milpac correction';

    return null;
}

/**
 * How one milpac attendance week (`Kpi\AttendanceHistory`) renders, as the same RC and SP states as a roster week. A
 * week before `joined` is `out`, "Not in the unit yet"; a week from `departedAt` on is `left`, as on the roster (#623).
 * Any other week in no section (on HQ staff, in a group, or before the placement history began) is `none`, "No
 * section that week": not `out`, which says they were not in the unit yet, wrong for a company commander. A week
 * leave covers is `loa` whatever the marks say.
 */
export function historyCell(week, { current = false, joined = null, departedAt = null } = {}) {
    const mark = week.rollcall === null ? null : week;
    if (joined && endOfWeek(week.week) < joined) return { rc: 'out', sp: 'out' };
    if (hasLeft(mark, week.week, { current, departedAt, departed: false })) return { rc: 'left', sp: 'left' };
    if (week.loa) return { rc: 'loa', sp: 'loa' };
    if (!week.section) return { rc: 'none', sp: 'none' };

    // No practice row at that section that week: nothing was posted or held, unless the week is excused automatically.
    return weekCell(mark, week.week, { current, excused: week.excused ?? null });
}

/** The trooper joined within the last 8 Cav weeks (the order-of-battle strip's window). */
export function isNewRecruit(trooper, currentWeek) {
    if (!trooper.joined) return false;
    const since = new Date(`${currentWeek}T00:00:00Z`);
    since.setUTCDate(since.getUTCDate() - 7 * 7);

    return new Date(`${trooper.joined}T00:00:00Z`) >= since;
}

export const FILTERS = {
    all: (t) => !t.departed,
    risk: (t) => !!t.kpis?.atRisk,
    loa: (t) => !!t.kpis?.onLoa,
    new: (t, currentWeek) => !t.departed && isNewRecruit(t, currentWeek),
    departed: (t) => t.departed,
};

/** Case-insensitive match on rank, rank title, name (or milpac id) and billet. */
export function matchesQuery(trooper, query) {
    const q = query.trim().toLowerCase();
    if (!q) return true;

    return [trooper.rank, RANK_NAMES[trooper.rank], trooper.rankFull, displayName(trooper), trooper.billet]
        .filter(Boolean)
        .some((field) => field.toLowerCase().includes(q));
}

/** Splits `text` around case-insensitive hits of `query`, for <mark> highlighting. */
export function highlightParts(text, query) {
    const value = text ?? '';
    const q = query.trim().toLowerCase();
    if (!q) return [{ text: value, hit: false }];

    const parts = [];
    const lower = value.toLowerCase();
    let from = 0;
    let at;
    while ((at = lower.indexOf(q, from)) !== -1) {
        if (at > from) parts.push({ text: value.slice(from, at), hit: false });
        parts.push({ text: value.slice(at, at + q.length), hit: true });
        from = at + q.length;
    }
    if (from < value.length) parts.push({ text: value.slice(from), hit: false });

    return parts;
}

export const SORTS = {
    billet: { label: 'Billet order', compare: compareBillet },
    risk: {
        label: 'At-risk first',
        compare: (a, b) =>
            Number(!!b.kpis?.atRisk) - Number(!!a.kpis?.atRisk) ||
            (b.kpis?.missed ?? 0) - (a.kpis?.missed ?? 0) ||
            compareBillet(a, b),
    },
    rc: { label: 'RC 30d, low to high', compare: (a, b) => (percent(a.kpis?.rc) ?? 101) - (percent(b.kpis?.rc) ?? 101) || compareBillet(a, b) },
    sp: { label: 'SP 30d, low to high', compare: (a, b) => (percent(a.kpis?.sp) ?? 101) - (percent(b.kpis?.sp) ?? 101) || compareBillet(a, b) },
    name: { label: 'Name, A to Z', compare: (a, b) => (a.name ?? '').localeCompare(b.name ?? '') },
};

// The order of battle's sortable columns. `value` reads what the column sorts by (null when unknown, which sorts last
// whichever way the column runs), `first` is the direction a first click picks: the most senior, A to Z, the longest
// served and the weakest attendance on top. Equal values keep the default billet order, so a sort never shuffles ties.
const longAgo = (date) => (date ? -Date.parse(`${date}T00:00:00Z`) : null);

export const ORBAT_SORTS = {
    rank: { label: 'Rank', first: 'desc', value: (t) => (rankIndex(t.rank) === -1 ? null : rankIndex(t.rank)) },
    name: { label: 'Name', first: 'asc', value: (t) => displayName(t).toLowerCase() },
    // Time in service and in grade, as "how long ago": a departed trooper has stopped counting either.
    tis: { label: 'Time in service', first: 'desc', value: (t) => (t.departed ? null : longAgo(t.joined)) },
    tig: { label: 'Time in grade', first: 'desc', value: (t) => (t.departed ? null : longAgo(t.tig)) },
    rc: { label: 'RC 30d', first: 'asc', value: (t) => percent(t.kpis?.rc) },
    sp: { label: 'SP 30d', first: 'asc', value: (t) => percent(t.kpis?.sp) },
};

/** The comparator for an order-of-battle sort `{ key, dir }`, or the default billet order for none. */
export function compareOrbat(sort) {
    const column = sort && Object.hasOwn(ORBAT_SORTS, sort.key) ? ORBAT_SORTS[sort.key] : null;
    if (!column) return compareBillet;
    const sign = sort.dir === 'desc' ? -1 : 1;

    return (a, b) => {
        const x = column.value(a);
        const y = column.value(b);
        if (x === null || y === null) return (x === null) - (y === null) || compareBillet(a, b);

        return sign * (typeof x === 'string' ? x.localeCompare(y) : x - y) || compareBillet(a, b);
    };
}

/** The sort a header click leads to: a new column starts its natural way, the same one reverses, then back to none. */
export function nextOrbatSort(current, key) {
    const first = ORBAT_SORTS[key].first;
    if (current?.key !== key) return { key, dir: first };
    if (current.dir === first) return { key, dir: first === 'asc' ? 'desc' : 'asc' };

    return null;
}

export const ORBAT_SORT_STORAGE_KEY = 'roster.orbat.sort';

/** The sort this browser last chose, or null (the default order) when none is stored or storage is unavailable. */
export function readOrbatSort(storage = globalThis.localStorage) {
    try {
        const stored = JSON.parse(storage?.getItem(ORBAT_SORT_STORAGE_KEY) ?? 'null');

        // `hasOwn`, so a stored key like `constructor` is not taken for a column.
        return stored && Object.hasOwn(ORBAT_SORTS, stored.key) && ['asc', 'desc'].includes(stored.dir) ? { key: stored.key, dir: stored.dir } : null;
    } catch {
        return null;
    }
}

/** Remembers the sort for this browser; the default order clears it. Storage failing only means it is not remembered. */
export function writeOrbatSort(sort, storage = globalThis.localStorage) {
    try {
        if (sort) storage?.setItem(ORBAT_SORT_STORAGE_KEY, JSON.stringify({ key: sort.key, dir: sort.dir }));
        else storage?.removeItem(ORBAT_SORT_STORAGE_KEY);
    } catch {
        // Private mode or blocked storage: the sort still applies, it just is not remembered.
    }
}

/** Whole months from `date` to `today` (both `YYYY-MM-DD`), or null when unknown or in the future. */
export function monthsSince(date, today) {
    if (!date || !today || date > today) return null;
    const [y1, m1, d1] = date.split('-').map(Number);
    const [y2, m2, d2] = today.split('-').map(Number);

    return (y2 - y1) * 12 + (m2 - m1) - (d2 < d1 ? 1 : 0);
}

/** "2y 3m", "7m", "<1m" or "—": a time in service or grade, short enough for a table column. */
export function shortDuration(months) {
    if (months === null || months === undefined) return '—';
    if (months < 1) return '<1m';
    const years = Math.floor(months / 12);
    const rest = months % 12;

    return [years ? `${years}y` : null, rest ? `${rest}m` : null].filter(Boolean).join(' ');
}

/**
 * A section's week, summed over its members' raw marks for the matrix's aggregate row: signed
 * rollcalls of those due, attended practices of those eligible — every member of a held practice,
 * marked or not, as the KPI service counts them. Counts and a heat level for one cell only; the
 * RC/SP percentages beside it come from the KPI service.
 *
 * Due is everyone in the week's roll call who is not on LOA or excused, as Home counts it: an unsigned member is due
 * while the roll call is still open too, and so is a member with no row on a roll call the others are on. A week
 * nobody has a row for has no roll call to count.
 */
export function aggregateWeek(members, index, weekStart, current) {
    const currentWeek = current ? weekStart : null;
    const anyRow = members.some((member) => member.weeks?.[index]);
    let signed = 0;
    let due = 0;
    let attended = 0;
    let marked = 0;
    let loa = 0;
    let anyMark = false;
    let pending = false;

    for (const member of members) {
        const mark = member.weeks?.[index];
        const cell = trooperWeekCell(member, index, weekStart, currentWeek);
        if (cell.rc === 'out') continue;
        if (mark) anyMark = true;
        if (cell.rc === 'loa') loa++;
        // Excused (`ex`) is neither due nor eligible, like LOA: it counts on neither side.
        if (cell.rc === 'ok' || cell.rc === 'cn' || cell.rc === 'mr') {
            signed++;
            due++;
        } else if (cell.rc === 'bad' || (anyRow && (cell.rc === 'open' || cell.rc === 'nil'))) {
            due++;
        }
        if (['ok', 'mk'].includes(cell.sp)) {
            attended++;
            marked++;
        } else if (cell.sp === 'bad') {
            marked++;
        } else if (cell.sp === 'open') {
            // Held, but this member is not marked yet: eligible, not attended.
            marked++;
            pending = true;
        } else if (cell.sp === 'pending') {
            pending = true;
        }
    }

    const level = (num, den) => {
        if (!den) return null;
        const pct = (num / den) * 100;

        return pct >= 85 ? 'g4' : pct >= 70 ? 'g3' : pct >= 55 ? 'g2' : 'g1';
    };

    return {
        signed,
        due,
        attended,
        marked,
        loa,
        rc: level(signed, due) ?? (anyMark ? (current ? 'open' : loa ? 'loa' : 'nil') : current ? 'open' : 'nil'),
        sp: level(attended, marked) ?? (pending ? 'open' : loa && anyMark ? 'loa' : 'nil'),
    };
}

// How a trooper's roster status reads everywhere a person is shown (the order of battle, the milpac): one label
// and one badge variant per status. Leaving the unit is not an error, so a departed trooper is outlined, not red.
export const TROOPER_STATUS = {
    combat: { label: 'Active', variant: 'good' },
    reserve: { label: 'Reserve', variant: 'info' },
    eloa: { label: 'ELOA', variant: 'warn' },
    inactive: { label: 'Departed', variant: 'neutral' },
};

export function trooperStatusOf(status) {
    return TROOPER_STATUS[status] ?? { label: status, variant: 'neutral' };
}

/**
 * The one status of an attendance grid row (Story 10.9, the Epic 4 mockup's StatusPill), worst first: at risk, a leave
 * that needs review, on leave, joined recently, a make-up logged in the last five weeks, all clear. A departed trooper
 * reads Departed. `trooper.loa` is this week's leave (`LoaCover::toArray()`), `order` the default sort position.
 * The at-risk rule is the server's (`kpis.atRisk`); this only names it.
 */
export const STATUS_ORDER = { risk: 0, review: 1, loa: 2, new: 3, makeup: 4, clear: 5, departed: 6 };

export function attendanceStatus(trooper, weeks, currentWeek) {
    if (trooper.departed) return { key: 'departed', label: 'Departed', tone: 'neutral' };
    if (trooper.kpis?.atRisk) return { key: 'risk', label: `At risk · ${trooper.kpis.missed} missed`, tone: 'bad' };
    if (trooper.loa?.state === 'needs_review') return { key: 'review', label: trooper.loa.wrongForum ? 'LOA · wrong forum' : 'LOA · needs review', tone: 'warn', dashed: true };
    if (trooper.loa?.state === 'covered') {
        const { typeLabel, endsAt, ended } = trooper.loa;
        const end = endsAt ? `${ended ? 'ended' : 'ends'} ${forumDate(`${endsAt}T00:00:00Z`)}` : 'ongoing';

        return { key: 'loa', label: `${typeLabel ?? 'LOA'} · ${end}`, tone: 'warn' };
    }
    if (isNewRecruit(trooper, currentWeek)) return { key: 'new', label: `Joined ${forumDate(`${trooper.joined}T00:00:00Z`)}`, tone: 'info' };
    const recent = weeks.length > 5 ? weeks.length - 5 : 0;
    for (let index = recent; index < weeks.length; index++) {
        if (trooperWeekCell(trooper, index, weeks[index], currentWeek).sp === 'mk') return { key: 'makeup', label: 'Make-up logged', tone: 'info' };
    }

    return { key: 'clear', label: 'All clear', tone: 'good' };
}
