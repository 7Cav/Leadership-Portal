import { PhCheck, PhCircleDashed, PhHourglassMedium, PhPencilSimple } from '@phosphor-icons/vue';
import { shownCallsign } from './callsign';
import { forumDate, weekPhrase, zuluTime } from './forumDate';

// Pure helpers behind the report roll-up workspace (Story 5.8). The server sends the chain as a
// tree of nodes (ReportRollupController::present); everything here only reads it — no KPI is
// computed in the browser, only formatted.

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

// The status vocabulary, in the picked Epic 5 briefing's tones (Story 10.16, epic5/data.js): a draft is work in hand
// (info), holding waits on the chain below it (warn).
export const STATUS = {
    sent: { label: 'Sent', variant: 'good' },
    draft: { label: 'Draft', variant: 'info' },
    holding: { label: 'Holding', variant: 'warn' },
    not_started: { label: 'Not started', variant: 'neutral' },
};

// A report's send status as a StatusLabel (Story 10.4, was Reports/StatusPill; report-p2.html `.pill`): sent, draft,
// holding (waiting on the chain below it) or not started, with the briefing's icons (epic5/ReportStatus.vue). Text and
// icon both carry the state, never colour alone. The word is `STATUS[status].label`.
const STATUS_ICONS = { sent: PhCheck, draft: PhPencilSimple, holding: PhHourglassMedium, not_started: PhCircleDashed };

export function statusLabel(status) {
    return { tone: STATUS[status].variant, icon: STATUS_ICONS[status] };
}

export const TYPE_LABEL = {
    regiment: 'Regiment',
    battalion: 'Battalion',
    company: 'Company',
    platoon: 'Platoon',
    section: 'Section',
};

const PLURAL = { battalion: 'Battalions', company: 'Companies', platoon: 'Platoons', section: 'Sections' };

// What the status label says: a sent report is sent; an unsent unit still waiting on a child is holding
// (5.7 / AD-13 — never shown as complete); otherwise its own draft or not-started state.
export function displayStatus(node) {
    if (node.status === 'sent') return 'sent';
    if (node.holding) return 'holding';

    return node.status;
}

// A KPI ratio as a whole percentage, or null when nothing was eligible (rendered "n/a", never 0%).
export function percent(ratio) {
    return ratio && ratio.denominator > 0 ? Math.round((ratio.numerator / ratio.denominator) * 100) : null;
}

// Basis points to signed percentage points, one decimal only when it is not whole.
export function points(bp) {
    if (bp === null || bp === undefined) return null;
    const value = bp / 100;

    return Number.isInteger(value) ? value : Math.round(value * 10) / 10;
}

export function unitLabel(node) {
    return shownCallsign(node.callsign) || node.name;
}

// `Tue 06OCT26 22 14Z` (hair space), or `Tue 06OCT26 2214Z` with `{ plain: true }`, read in UTC like every portal
// timestamp (AD-11).
export function dayTime(value, options = {}) {
    const date = new Date(value);

    return `${WEEKDAYS[date.getUTCDay()]} ${forumDate(date)} ${zuluTime(date, options)}`;
}

// Every node by id, with its parent id and tree level (roots are level 1).
export function indexTree(roots) {
    const byId = new Map();
    const walk = (node, parentId, level) => {
        byId.set(node.id, { node, parentId, level });
        node.children.forEach((child) => walk(child, node.id, level + 1));
    };
    roots.forEach((root) => walk(root, null, 1));

    return byId;
}

// The ids expanded on first load: the top two levels, so a company opens on its sections and a
// battalion on its platoons — deeper echelons wait for the reader to open them.
export function defaultExpanded(roots) {
    const expanded = new Set();
    const walk = (node, level) => {
        if (node.children.length && level < 3) expanded.add(node.id);
        node.children.forEach((child) => walk(child, level + 1));
    };
    roots.forEach((root) => walk(root, 1));

    return expanded;
}

// The rows on screen, depth-first: children only under an expanded parent, and with the "not
// sent" filter only branches that still have an unsent report in them.
export function visibleRows(roots, { expanded, filter }) {
    const rows = [];
    const walk = (node, level, parentId) => {
        if (filter === 'open' && !node.open) return;
        rows.push({ node, level, parentId, hasChildren: node.children.length > 0, expanded: expanded.has(node.id) });
        if (expanded.has(node.id)) node.children.forEach((child) => walk(child, level + 1, node.id));
    };
    roots.forEach((root) => walk(root, 1, null));

    return rows;
}

export function countNodes(roots, predicate = () => true) {
    let count = 0;
    const walk = (node) => {
        if (predicate(node)) count += 1;
        node.children.forEach(walk);
    };
    roots.forEach(walk);

    return count;
}

// "Sections sent 5 of 8": the leaves under the scope, plus each echelon between the leaves and
// the top ("Platoons sent 0 of 2"), and where the top unit's own report stands.
export function progress(roots) {
    const leaves = [];
    const byType = new Map();
    const walk = (node, isRoot) => {
        if (!node.children.length) leaves.push(node);
        else if (!isRoot) {
            const tally = byType.get(node.type) ?? { sent: 0, total: 0 };
            tally.total += 1;
            if (node.status === 'sent') tally.sent += 1;
            byType.set(node.type, tally);
        }
        node.children.forEach((child) => walk(child, false));
    };
    roots.forEach((root) => walk(root, true));

    const count = (status) => leaves.filter((leaf) => displayStatus(leaf) === status).length;
    // Mixed leaves (an empty platoon beside sections) are counted as units, not mislabelled.
    const leafType = leaves.every((leaf) => leaf.type === leaves[0]?.type) ? (leaves[0]?.type ?? 'section') : null;

    return {
        label: `${PLURAL[leafType] ?? 'Units'} sent ${count('sent')} of ${leaves.length}`,
        sent: count('sent'),
        total: leaves.length,
        segments: ['sent', 'draft', 'not_started']
            .map((status) => ({ status, label: STATUS[status].label, count: count(status) })),
        echelons: [...byType.entries()].map(([type, tally]) => `${PLURAL[type] ?? type} sent ${tally.sent} of ${tally.total}`),
        rootStatus: roots.length === 1 ? STATUS[displayStatus(roots[0])].label.toLowerCase() : null,
    };
}

// A forum-ready reminder for a leader whose report is not in: the unit, the week and the
// deadline, and where to send it. There is no messaging integration, so it is copied, not sent.
export function reminderText(node, { weekStart, reportDue, origin, now = Date.now() }) {
    const due = dayTime(reportDue, { plain: true });
    const deadline = new Date(reportDue).getTime() > now ? `is due ${due}` : `was due ${due} and is overdue`;
    const unit = node.callsign ? `${node.name} (${node.callsign})` : node.name;

    return `Reminder: the ${unit} weekly report for the ${weekPhrase(weekStart)} ${deadline}. `
        + `Send it from the Leadership Portal: ${origin}${node.reportUrl}`;
}

// A unit's line in the roll-up outline (Story 10.16, the picked Epic 5 briefing): who a unit is still waiting on, or
// when it sent and its key figures in words. An unsent unit with nothing missing below it says its own state, its
// leader and its state. `byId` is `indexTree()`'s map. Null figures (a sent snapshot that cannot be read) are never words.
// With `{ summary: true }` (the outline's top unit) a unit waiting on every one of two or more children says so in a
// sentence, as the briefing's header does: "Waiting on both platoons.", "Waiting on all 3 sections.".
export function outlineLine(node, byId, { summary = false } = {}) {
    const missing = node.status === 'sent' ? [] : (node.coverage?.missing ?? []).map((id) => byId.get(id)?.node).filter(Boolean);
    const children = node.children ?? [];
    if (summary && missing.length > 1 && missing.length === children.length) {
        const types = new Set(missing.map((child) => child.type));
        const noun = types.size === 1 && PLURAL[missing[0].type] ? PLURAL[missing[0].type].toLowerCase() : 'units';

        return missing.length === 2 ? `Waiting on both ${noun}.` : `Waiting on all ${missing.length} ${noun}.`;
    }
    if (missing.length) {
        return `Waiting on ${missing.map((child) => `${shortName(child.name)} (${STATUS[displayStatus(child)].label.toLowerCase()})`).join(', ')}`;
    }

    if (node.status === 'sent') {
        const figures = node.kpis ? outlineFigures(node.kpis) : null;

        return [`Sent ${dayTime(node.sentAt)}`, figures].filter(Boolean).join(' · ');
    }

    // The briefing's unsent line: who leads it and where it stands ("SGT Miller.J · not sent yet"). Its live figures
    // stay in the report flyout, never standing in for a sent report's.
    return `${node.leader ?? 'Leader vacant'} · ${node.status === 'draft' ? 'not sent yet' : 'not started'}`;
}

// A company in a waiting list goes by its letter, so the line stays short: "Alpha Company" is "A Co",
// "Baker Company" is "B Co". Every other unit keeps its name ("1st Platoon").
export function shortName(name) {
    const company = /^(\p{L})\p{L}* Company$/u.exec(name ?? '');

    return company ? `${company[1].toUpperCase()} Co` : name;
}

function outlineFigures(kpis) {
    const rc = percent(kpis.rc);
    const sp = percent(kpis.sp);

    return [`${kpis.strength} ${kpis.strength === 1 ? 'trooper' : 'troopers'}`, `RC ${rc === null ? 'n/a' : `${rc}%`}`, `SP ${sp === null ? 'n/a' : `${sp}%`}`, `${kpis.atRisk} at risk`].join(' · ');
}
