<script setup>
import { shownCallsign } from '@/lib/callsign';
import { useMediaQuery } from '@vueuse/core';
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    PhArrowDown,
    PhArrowUp,
    PhCaretRight,
    PhCaretUpDown,
    PhLinkBreak,
    PhLockSimple,
    PhMagnifyingGlass,
    PhUserPlus,
    PhWarning,
} from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Skeleton } from '@/components/ui/skeleton';
import { forumDate } from '@/lib/forumDate';
import { mosLabel } from '@/lib/mos';
import { vStickyHead } from '@/lib/stickyHead';
import EmptyState from '@/components/EmptyState.vue';
import Guidon from '@/components/Guidon.vue';
import MissingIdentityIcon from '@/components/MissingIdentityIcon.vue';
import TrooperContactLinks from '@/components/TrooperContactLinks.vue';
import NoValue from '@/components/NoValue.vue';
import PracticeSlotMissingIcon from '@/components/PracticeSlotMissingIcon.vue';
import { useSlashClaim } from '@/composables/useSlashShortcut';
import {
    aggregateWeek,
    billetLabel,
    compareOrbat,
    displayName,
    excusedWeekRow,
    highlightParts,
    isNewRecruit,
    matchesQuery,
    monthsSince,
    nextOrbatSort,
    ORBAT_SORTS,
    percentLabel,
    percentTone,
    rankStatus,
    RC_STATES,
    readOrbatSort,
    shortDuration,
    sourceLabel,
    SP_STATES,
    trooperWeekCell,
    weekEndTick,
    weekLabel,
    weekTitle,
    writeOrbatSort,
} from '@/lib/roster';
import { staffReportsText, staffReportsTone, staffTipRows, withStaffWeek } from '@/lib/staffWeeks';
import CellLegend from '@/components/patterns/CellLegend.vue';
import GridToolbar from '@/components/patterns/GridToolbar.vue';
import RowMenu from '@/components/patterns/RowMenu.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import RankInsignia from '@/components/RankInsignia.vue';
import WeekCell from '@/components/patterns/WeekCell.vue';
import FloatingTip from '@/components/patterns/FloatingTip.vue';

// Order of battle as the picked data grid (Story 10.7, rework/epic2 Variant A "Data grid"): one table grouped by
// section, under the page's saved views and a toolbar (search, Section, MOS and Status filters, Columns). Companies and
// platoons are group rows; each section, and a unit's own HQ staff ("Platoon HQ"), is a collapsible group header with
// its count and callsign; the leaders (SL then ASL, PL then PSG, CO, XO, 1SG) are pinned on top in command order.
// Trooper, Billet, MOS and Status show by default; TIS, TIG, the 8-week strip, RC and SP 30d and Flags are in Columns.
// A trooper's name opens their page; "⋯" holds the rest. Searching highlights hits and opens every section that has
// one. Expand all and Collapse all are exposed for the page's More menu.
const props = defineProps({
    units: { type: Array, required: true },
    troopers: { type: Array, required: true },
    weeks: { type: Array, required: true },
    currentWeek: { type: String, required: true },
    loading: { type: Boolean, default: false },
    // The saved view picked above the grid: `all` (serving), `leaders` (tagged command billets) or `departed`.
    preset: { type: String, default: 'all' },
    // `{ trooper, rollcall }` link bases; the row appends the trooper's or the section's id.
    links: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['open']);
const query = defineModel('query', { type: String, default: '' });

const STRIP = 8;
const stripStart = computed(() => props.weeks.length - STRIP);
const stripWeeks = computed(() => props.weeks.slice(stripStart.value));

const root = computed(() => props.units[0]);
// A unit's nickname (`label`, such as Jaegers) shows on the rows of a company, platoon or section roster only, not
// across a battalion or the regiment.
const showNicknames = computed(() => ['company', 'platoon', 'section'].includes(props.units[0]?.type));
const childrenOf = computed(() => {
    const map = new Map();
    for (const unit of props.units) {
        if (!map.has(unit.parentId)) map.set(unit.parentId, []);
        map.get(unit.parentId).push(unit);
    }

    return map;
});
const depthOf = computed(() => {
    const depth = new Map([[root.value.id, 0]]);
    for (const unit of props.units.slice(1)) depth.set(unit.id, (depth.get(unit.parentId) ?? 0) + 1);

    return depth;
});
// Every unit a trooper can be placed in under `unit`, itself included: sections, and since 2026-10-24 the HQ nodes
// (a platoon's PL and PSG sit on the platoon) and groups.
function sectionsUnder(unit) {
    if (unit.type === 'section') return [unit.id];

    return [unit.id, ...(childrenOf.value.get(unit.id) ?? []).flatMap(sectionsUnder)];
}
const unitById = computed(() => new Map(props.units.map((u) => [u.id, u])));
const unitName = (unit) => unit.callsign ?? unit.name;

// ── Columns ─────────────────────────────────────────────────────────────────────────────────────────────────────
// The Columns menu hides any but Trooper. TIS, TIG, the strip, RC, SP and Flags start hidden; the toolbar remembers the
// reader's own choice per browser, which then wins.
const COLUMNS = [
    { key: 'billet', label: 'Billet' },
    { key: 'mos', label: 'MOS' },
    { key: 'status', label: 'Status' },
    { key: 'tis', label: 'Time in service' },
    { key: 'tig', label: 'Time in grade' },
    { key: 'weeks', label: 'Last 8 weeks' },
    { key: 'rc', label: 'RC 30d' },
    { key: 'sp', label: 'SP 30d' },
    { key: 'flags', label: 'Flags' },
];
const DEFAULT_HIDDEN = ['tis', 'tig', 'weeks', 'rc', 'sp', 'flags'];
// Read here as well as in the toolbar, so the first render already has the reader's columns and nothing flashes.
function storedHidden() {
    try {
        const stored = JSON.parse(globalThis.localStorage?.getItem('portal.columns.roster') ?? 'null');

        return Array.isArray(stored) ? stored.filter((key) => COLUMNS.some((column) => column.key === key)) : DEFAULT_HIDDEN;
    } catch {
        return DEFAULT_HIDDEN;
    }
}
const hidden = ref(storedHidden());
// On a phone the billet and MOS go on a line under the trooper's name instead of their own columns, so the name and
// billet read together without scrolling the grid sideways (the other columns still scroll).
const phone = useMediaQuery('(max-width: 639px)');
const PHONE_UNDER_NAME = ['billet', 'mos'];
const shows = (key) => !hidden.value.includes(key) && !(phone.value && PHONE_UNDER_NAME.includes(key));
const underName = (row) => (phone.value ? [!hidden.value.includes('billet') && `${billetText(row)}${row.lead && row.trooper.via ? ` via ${row.trooper.via}` : ''}`, !hidden.value.includes('mos') && row.trooper.mos && mosLabel(row.trooper.mos)].filter(Boolean).join(' · ') : '');
// The shown columns between Trooper and the strip, which a section header row leaves blank.
const middleSpan = computed(() => ['billet', 'mos', 'status', 'tis', 'tig'].filter(shows).length);
// Trooper and the "⋯" column, plus whatever is shown.
const span = computed(() => 2 + COLUMNS.filter((column) => shows(column.key)).length);

// ── Filters ─────────────────────────────────────────────────────────────────────────────────────────────────────
// Section, MOS and Status, as in the picked grid. At risk, On LOA and Joined recently are choices of the Status menu;
// "Show New Recruits" is in the page's More menu.
const values = ref({});
const STATUS = {
    active: { label: 'Active', test: (t) => t.status === 'combat' && !t.kpis?.onLoa },
    reserve: { label: 'Reserve', test: (t) => t.status === 'reserve' },
    eloa: { label: 'ELOA', test: (t) => t.status === 'eloa' },
    loa: { label: 'On LOA', test: (t) => !!t.kpis?.onLoa },
    risk: { label: 'At risk', test: (t) => !!t.kpis?.atRisk },
    fresh: { label: 'Joined recently', test: (t) => !t.departed && isNewRecruit(t, props.currentWeek) },
};
// A section by name. Where two share one ("1st Section" in each platoon of a company), every section below the page's
// unit carries its parent's name, so the list reads one way ("2nd Section, 2nd Platoon", never a bare "2nd Section").
function sectionLabel(unit, all) {
    const twins = all.some((one) => all.some((other) => other.id !== one.id && other.name === one.name));
    const parent = unitById.value.get(unit.parentId);
    const name = unit.name ?? unitName(unit);

    return twins && unit.type === 'section' && parent && parent.id !== root.value.id ? `${name}, ${parent.name ?? unitName(parent)}` : name;
}
const filters = computed(() => {
    const placedIn = new Set(props.troopers.map((t) => t.sectionId));
    const sections = props.units.filter((u) => u.id !== root.value.id && (u.type === 'section' || placedIn.has(u.id)));
    const mos = [...new Set(props.troopers.map((t) => t.mos).filter(Boolean))].sort();
    const list = [
        { key: 'section', label: 'Section', options: sections.map((u) => ({ value: u.id, label: sectionLabel(u, sections) })) },
        { key: 'mos', label: 'MOS', options: mos.map((value) => ({ value, label: mosLabel(value) })) },
        { key: 'status', label: 'Status', options: Object.entries(STATUS).map(([value, { label }]) => ({ value, label })) },
    ];

    return list.filter((filter) => filter.key !== 'section' || filter.options.length > 1).filter((filter) => filter.key !== 'mos' || filter.options.length);
});

const PRESETS = {
    all: (t) => !t.departed,
    leaders: (t) => !t.departed && !!t.role,
    departed: (t) => t.departed,
};
const sectionFilter = computed(() => {
    const id = values.value.section;
    if (id === null || id === undefined) return null;
    const unit = unitById.value.get(id);

    return unit ? new Set(sectionsUnder(unit)) : null;
});
function visible(t) {
    const v = values.value;
    if (!(PRESETS[props.preset] ?? PRESETS.all)(t)) return false;
    if (sectionFilter.value && !sectionFilter.value.has(t.sectionId)) return false;
    if (v.mos && t.mos !== v.mos) return false;
    if (v.status && !STATUS[v.status]?.test(t)) return false;

    return matchesQuery(t, query.value);
}
const filtering = computed(() => ['section', 'mos', 'status'].some((key) => values.value[key] !== null && values.value[key] !== undefined));
const searching = computed(() => query.value.trim() !== '' || filtering.value || props.preset !== 'all');

// ── Sort ────────────────────────────────────────────────────────────────────────────────────────────────────────
// A column sort orders the troopers inside each section; the sections themselves keep the order of battle. Null is
// the default billet order (the command team in chain-of-command order, then rank). The choice is remembered per
// browser.
const sort = ref(readOrbatSort());
function sortBy(key) {
    sort.value = nextOrbatSort(sort.value, key);
    writeOrbatSort(sort.value);
}
function resetSort() {
    sort.value = null;
    writeOrbatSort(null);
}
const ariaSort = (...keys) => (keys.includes(sort.value?.key) ? (sort.value.dir === 'asc' ? 'ascending' : 'descending') : undefined);
const sortIcon = (key) => (sort.value?.key !== key ? PhCaretUpDown : sort.value.dir === 'asc' ? PhArrowUp : PhArrowDown);

const membersBySection = computed(() => {
    const map = new Map();
    for (const trooper of props.troopers) {
        if (!map.has(trooper.sectionId)) map.set(trooper.sectionId, []);
        map.get(trooper.sectionId).push(trooper);
    }
    const compare = compareOrbat(sort.value);
    for (const list of map.values()) list.sort(compare);

    return map;
});

// Time in service and in grade, as of today. A departed trooper's stopped counting, as on the milpac.
const today = new Date().toISOString().slice(0, 10);
const tenure = (trooper, date) => (trooper.departed ? '—' : shortDuration(monthsSince(date, today)));

// A unit's own HQ staff (a platoon's PL, PSG and medic) fold under one header like a section: "Platoon HQ".
const HQ_LABELS = { regiment: 'Regiment HQ', battalion: 'Battalion HQ', company: 'Company HQ', platoon: 'Platoon HQ' };
const hqKey = (unit) => `hq-${unit.id}`;
// What folds: every section, and every unit above a section with troopers of its own.
const foldKeys = computed(() => [
    ...props.units.filter((u) => u.type === 'section').map((u) => u.id),
    ...props.units.filter((u) => u.type !== 'section' && (membersBySection.value.get(u.id)?.length || u.leaderRow)).map(hqKey),
]);
// A big subtree opens folded so its structure reads first; a company or smaller opens unfolded.
const collapsed = ref(new Set(props.units.filter((u) => u.type === 'section').length > 8 ? foldKeys.value : []));
function toggle(key) {
    if (searching.value) return;
    const next = new Set(collapsed.value);
    next.has(key) ? next.delete(key) : next.add(key);
    collapsed.value = next;
}
const expandAll = () => (collapsed.value = new Set());
const collapseAll = () => (collapsed.value = new Set(foldKeys.value));
// Folding is off while a search or filter opens every section with a hit, and while a unit loads.
const canFold = computed(() => !searching.value && !props.loading);
defineExpose({ expandAll, collapseAll, canFold });

function counts(list) {
    return {
        risk: list.filter((t) => t.kpis?.atRisk).length,
        loa: list.filter((t) => t.kpis?.onLoa).length,
        fresh: list.filter((t) => !t.departed && isNewRecruit(t, props.currentWeek)).length,
        // Troopers with no identity for their unit's game: a count on the header, not a warning on every row.
        noId: list.filter((t) => !t.departed && t.missingGame).length,
        noIdGames: [...new Set(list.filter((t) => !t.departed && t.missingGame).map((t) => t.missingGame))],
        noIdAutomatic: list.some((t) => !t.departed && t.missingGame && t.missingGameAutomatic !== false),
        // Whether any roll call was posted for these troopers in the history weeks: a 0% where none was is a unit not
        // using portal roll calls yet, not one whose troopers are failing to sign.
        posted: list.some((t) => (t.weeks ?? []).some((week) => week && week.rollcall)),
    };
}

// A unit's RC or SP figure tone: red or amber only when roll calls were posted, so the figure measures something.
function unitTone(ratio, rowCounts) {
    const tone = percentTone(ratio);

    return rowCounts && !rowCounts.posted && (tone === 'bad' || tone === 'warn') ? 'muted' : tone;
}
const quietTitle = (rowCounts) => (rowCounts && !rowCounts.posted ? 'No roll call posted for this unit in these weeks' : undefined);
const article = (word) => (/^[aeiou]/i.test(word) ? 'an' : 'a');
const noIdLabel = (rowCounts) => {
    const game = rowCounts.noIdGames.length === 1 ? rowCounts.noIdGames[0] : 'game';

    return `${rowCounts.noId} without ${article(game)} ${game} ID`;
};

// A unit's lead placed somewhere else, or nowhere (`leaderRow`), still heads its group: a pinned row before the rest,
// left out of the group's counts, which stay those of the troopers placed in it. An empty HQ filled from the HQ above
// (17DEC26) pins its acting lead and then the rest of the filled slots (`teamRows`: Acting XO, Acting 1SG).
function leadRows(unit, list) {
    const pinnedLeads = [unit.leaderRow, ...(unit.teamRows ?? [])].filter((lead) => lead && visible(lead));
    if (!pinnedLeads.length || sort.value) return list.map((trooper, index) => memberRow(trooper, list[index + 1]));

    return [
        ...pinnedLeads.map((lead, index) => ({ kind: 'member', trooper: lead, lead: true, unitId: unit.id, slot: index, pinned: true, pinnedLast: index === pinnedLeads.length - 1 && !list[0]?.role })),
        ...list.map((trooper, index) => memberRow(trooper, list[index + 1])),
    ];
}
const pinnedShown = (unit) => [unit.leaderRow, ...(unit.teamRows ?? [])].some((lead) => lead && visible(lead));
// Tagged leaders (#443) are pinned on top only in the default order; a column sort puts them where they fall.
function memberRow(trooper, next) {
    const pinned = !sort.value && !!trooper.role;

    return { kind: 'member', trooper, pinned, pinnedLast: pinned && !next?.role };
}

// The table as a flat row list: group headers (company, platoon), section headers, and trooper rows.
const rows = computed(() => {
    const out = [];
    for (const unit of props.units) {
        const sections = sectionsUnder(unit);
        const all = sections.flatMap((id) => membersBySection.value.get(id) ?? []);
        const shown = all.filter(visible);
        const leadShown = unit.type === 'section' && pinnedShown(unit);
        if (searching.value && !shown.length && !leadShown) continue;

        if (unit.type !== 'section') {
            if (unit.id !== root.value.id) out.push({ kind: 'group', unit, depth: depthOf.value.get(unit.id), counts: counts(all) });
            // HQ staff and group members sit on the unit itself: a group of their own, "Platoon HQ", first under it.
            const own = membersBySection.value.get(unit.id) ?? [];
            const ownShown = own.filter(visible);
            const leadShown = pinnedShown(unit);
            if ((!own.length && !unit.leaderRow) || (searching.value && !ownShown.length && !leadShown)) continue;
            const key = hqKey(unit);
            const open = searching.value || !collapsed.value.has(key);
            const label = HQ_LABELS[unit.type] ?? unit.name ?? unitName(unit);
            const callsign = unit.callsign ? `${shownCallsign(unit.callsign)}${HQ_LABELS[unit.type] ? ' HQ' : ''}` : null;
            out.push({ kind: 'section', key, hq: true, label, callsign, unit, open, total: own.filter((t) => !t.departed).length, shown: ownShown.length, members: own, counts: counts(own) });
            if (open) out.push(...leadRows(unit, ownShown));
            continue;
        }

        const open = searching.value || !collapsed.value.has(unit.id);
        if (unit.id !== root.value.id) {
            const callsign = unit.callsign && unit.callsign !== unit.name ? unit.callsign : null;
            out.push({ kind: 'section', key: unit.id, hq: false, label: unit.name ?? unitName(unit), callsign, unit, open, total: all.filter((t) => !t.departed).length, shown: shown.length, members: all, counts: counts(all) });
        }
        if (open || unit.id === root.value.id) out.push(...leadRows(unit, shown));
    }

    return out;
});

// A lead's row reads as the command they hold in this unit ("SL", "Acting PL"), whatever their own billet says. So does
// an acting lead's own row (18DEC26): the ASL of a section with no SL reads "Acting SL", the PSG of a platoon with no PL
// "Acting PL". Their own billet stays on the hover.
const billetText = (row) =>
    (row.lead || row.trooper.role?.startsWith('Acting ')) && row.trooper.role ? row.trooper.role : row.trooper.billet ? billetLabel(row.trooper.billet) : 'No billet on record';

const shownCount = computed(() => rows.value.filter((r) => r.kind === 'member' && !r.lead).length);
// Troopers in folded sections still match: Collapse all folds them away, it does not filter them out.
const foldedSections = computed(() => rows.value.filter((r) => r.kind === 'section' && !r.open));
const matchedCount = computed(() => shownCount.value + foldedSections.value.reduce((sum, r) => sum + r.shown, 0));
const scopedCount = computed(() => props.troopers.filter((PRESETS[props.preset] ?? PRESETS.all)).length);
const sectionsShown = computed(() => rows.value.filter((r) => r.kind === 'section').length);

// ── The 8-week strip ────────────────────────────────────────────────────────────────────────────────────────────
// A line HQ staff member's week reads their staff report instead of "No section that week".
function cellAt(trooper, index) {
    const week = props.weeks[index];

    return withStaffWeek(trooperWeekCell(trooper, index, week, props.currentWeek), trooper.staffWeeks?.[index]);
}
function cellsFor(trooper) {
    return stripWeeks.value.map((week, i) => {
        const index = stripStart.value + i;

        return { week, index, ...cellAt(trooper, index), auto: trooper.weeks[index]?.source === 'auto' };
    });
}
function aggregateCells(members) {
    const active = members.filter((t) => !t.departed);

    return stripWeeks.value.map((week, i) => ({ week, index: stripStart.value + i, ...aggregateWeek(active, stripStart.value + i, week, week === props.currentWeek) }));
}

function stripLabel(trooper) {
    const cells = cellsFor(trooper);
    const signed = cells.filter((c) => c.rc === 'ok' || c.rc === 'cn' || c.rc === 'mr').length;
    const attended = cells.filter((c) => ['ok', 'mk'].includes(c.sp)).length;
    const missed = cells.filter((c) => c.sp === 'bad').length;
    // LOA weeks are left out of the count, as the KPIs leave them out of RC and SP.
    const loa = cells.filter((c) => c.rc === 'loa').length;
    const staff = cells.filter((c) => c.staff && !['loa', 'before'].includes(c.staff.state));
    if (staff.length) {
        const sent = staff.filter((c) => c.staff.sent).length;
        const met = staff.filter((c) => c.staff.state === 'met').length;
        const shown = staff.filter((c) => c.staff.state !== 'open').length;

        return `Last 8 weeks: staff report sent ${sent} of ${shown} weeks, met the rule ${met}${signed || attended ? `, roll call signed ${signed}, section practice attended ${attended}` : ''}.`;
    }

    return `Last 8 weeks: roll call signed ${signed} of ${cells.length - loa} weeks${loa ? `, ${loa} on LOA` : ''}, section practice attended ${attended}${missed ? `, ${missed} missed` : ''}.`;
}

// Floating tip content, keyed `m:<trooperId>:<weekIndex>` or `s:<sectionId>:<weekIndex>`.
const byId = computed(() => new Map(props.troopers.map((t) => [t.id, t])));
function resolveTip(key) {
    const [kind, id, indexText] = key.split(':');
    const index = Number(indexText);
    const week = props.weeks[index];
    const current = week === props.currentWeek;
    const title = `${weekLabel(week)}${current ? ' (this week)' : ''}`;
    if (kind === 'm') {
        const trooper = byId.value.get(Number(id));
        const mark = trooper.weeks[index];
        const cell = cellAt(trooper, index);
        if (cell.staff) return { title, rows: staffTipRows(cell.staff) };

        return { title, rows: [['Roll call', RC_STATES[cell.rc]], ['SP', SP_STATES[cell.sp], sourceLabel(mark)], ...[excusedWeekRow(trooper, week, cell)].filter(Boolean)] };
    }
    const unit = unitById.value.get(Number(id));
    const agg = aggregateWeek((membersBySection.value.get(unit.id) ?? []).filter((t) => !t.departed), index, week, current);

    return {
        title: `${unitName(unit)}, ${title.toLowerCase()}`,
        rows: [
            ['Roll call', agg.due ? `${agg.signed} of ${agg.due} signed` : RC_STATES[agg.rc] ?? 'n/a'],
            ['SP', agg.marked ? `${agg.attended} of ${agg.marked} attended` : SP_STATES[agg.sp] ?? 'n/a'],
        ],
    };
}

const toneClass = { bad: 'text-destructive', warn: 'text-warning', ok: '', muted: 'text-muted-foreground' };
const STAFF_TONE = { ok: 'good', warn: 'warn', bad: 'bad', muted: 'neutral' };

// The trooper's standing in one word: departed (with the date), on LOA, ELOA, Reserve, or Active.
function statusOf(trooper) {
    if (trooper.departed) return { label: 'Departed', tone: 'neutral' };
    if (trooper.kpis?.onLoa) return { label: 'On LOA', tone: 'neutral', icon: PhLockSimple };
    if (trooper.status === 'eloa') return { label: 'ELOA', tone: 'neutral' };
    if (trooper.status === 'reserve') return { label: 'Reserve', tone: 'neutral' };

    return { label: 'Active', tone: 'good' };
}

// The roll call a row's "⋯" opens: the trooper's own section's, where they have one.
const rollcallHref = (trooper) => (props.links.rollcall && unitById.value.get(trooper.sectionId)?.type === 'section' ? `${props.links.rollcall}${trooper.sectionId}` : null);
const trooperHref = (trooper) => `${props.links.trooper ?? '/troopers/'}${trooper.id}`;

const table = ref(null);
const toolbar = ref(null);
// On the roster `/` goes to this grid's search, as it always has; the shell's trooper search takes the key back elsewhere.
useSlashClaim(() => toolbar.value?.focus());

function clearAll() {
    query.value = '';
    values.value = {};
}

// The key a row is drawn under: a section and its unit's HQ group never share one.
const rowKey = (row) => (row.kind === 'member' ? (row.lead ? `lead-${row.unitId}-${row.slot ?? 0}` : `member-${row.trooper.id}`) : row.kind === 'section' ? `section-${row.key}` : `group-${row.unit.id}`);
</script>

<template>
    <section class="overflow-clip rounded-md border border-border bg-card" aria-label="Order of battle" data-testid="roster-orbat">
        <GridToolbar
            ref="toolbar"
            v-model:search="query"
            v-model:values="values"
            v-model:hidden="hidden"
            :filters="filters"
            :columns="COLUMNS"
            :column-count="COLUMNS.length + 2"
            columns-key="roster"
            placeholder="Search troopers"
        >
            <Button v-if="sort" variant="ghost" size="sm" data-testid="sort-reset" @click="resetSort">Billet order</Button>
        </GridToolbar>

        <CellLegend v-if="shows('weeks')" class="border-b border-border" />

        <div ref="table" v-sticky-head class="overflow-x-auto">
            <table class="orbat w-full border-separate border-spacing-0 text-body" :class="span > 6 && 'min-w-[1000px]'" aria-describedby="orbat-showing" :aria-busy="loading || undefined">
                <!-- Fixed widths, so the columns stand where they are whether a section is folded or open. -->
                <colgroup>
                    <col />
                    <col v-if="shows('billet')" class="w-[13rem]" />
                    <col v-if="shows('mos')" class="w-[16rem]" />
                    <col v-if="shows('status')" class="w-[12rem]" />
                    <col v-if="shows('tis')" class="w-[5rem]" />
                    <col v-if="shows('tig')" class="w-[5rem]" />
                    <col v-if="shows('weeks')" class="w-[9rem]" />
                    <col v-if="shows('rc')" class="w-[5.5rem]" />
                    <col v-if="shows('sp')" class="w-[5.5rem]" />
                    <col v-if="shows('flags')" class="w-[12rem]" />
                    <col class="w-12" />
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="group/trooper sticky left-0 z-[4]" :aria-sort="ariaSort('rank', 'name')" data-testid="th-trooper">
                            <!-- One "Trooper" column, as in the picked grid: its label sorts by name. "Rank" beside it sorts
                                 by rank; it shows while it is the sort, or on hover and focus. -->
                            <span class="inline-flex items-center gap-2" :class="root?.type !== 'section' && 'pl-6'">
                                <button type="button" class="sort-btn" data-testid="sort-name" title="Sort by name" @click="sortBy('name')">
                                    Trooper<component :is="sortIcon('name')" class="size-3" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    class="sort-btn transition-opacity motion-reduce:transition-none"
                                    :class="sort?.key === 'rank' ? '' : 'opacity-0 group-hover/trooper:opacity-100 focus-visible:opacity-100'"
                                    data-testid="sort-rank"
                                    aria-label="Sort by rank, most senior first"
                                    title="Sort by rank, most senior first"
                                    @click="sortBy('rank')"
                                >
                                    Rank<component :is="sortIcon('rank')" class="size-3" aria-hidden="true" />
                                </button>
                            </span>
                        </th>
                        <th v-if="shows('billet')" scope="col">Billet</th>
                        <th v-if="shows('mos')" scope="col">MOS</th>
                        <th v-if="shows('status')" scope="col">Status</th>
                        <template v-for="key in ['tis', 'tig']" :key="key">
                            <th v-if="shows(key)" scope="col" class="text-right" :aria-sort="ariaSort(key)" :data-testid="`th-${key}`">
                                <button type="button" class="sort-btn ml-auto" :data-testid="`sort-${key}`" :title="`Sort by ${ORBAT_SORTS[key].label.toLowerCase()}`" @click="sortBy(key)">
                                    <abbr :title="ORBAT_SORTS[key].label" class="no-underline">{{ key.toUpperCase() }}</abbr><component :is="sortIcon(key)" class="size-3" aria-hidden="true" />
                                </button>
                            </th>
                        </template>
                        <th v-if="shows('weeks')" scope="col">
                            <span class="block">Last 8 weeks</span>
                            <!-- Week ending, as the matrix and the reports label weeks; the full ranges are in the titles. -->
                            <span class="mt-0.5 flex w-[104px] justify-between gap-2 text-micro font-normal tabular-nums" data-testid="strip-ends">
                                <span :title="weekTitle(stripWeeks[0])">{{ weekEndTick(stripWeeks[0]) }}</span
                                ><span :title="weekTitle(stripWeeks[STRIP - 1])">{{ weekEndTick(stripWeeks[STRIP - 1]) }}</span>
                            </span>
                        </th>
                        <template v-for="key in ['rc', 'sp']" :key="key">
                            <th v-if="shows(key)" scope="col" class="text-right" :aria-sort="ariaSort(key)" :data-testid="`th-${key}`">
                                <button type="button" class="sort-btn ml-auto" :data-testid="`sort-${key}`" :title="`Sort by ${ORBAT_SORTS[key].label}, lowest first`" @click="sortBy(key)">
                                    {{ ORBAT_SORTS[key].label }}<component :is="sortIcon(key)" class="size-3" aria-hidden="true" />
                                </button>
                            </th>
                        </template>
                        <th v-if="shows('flags')" scope="col">Flags</th>
                        <th scope="col" class="w-12"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>

                <tbody v-if="loading" aria-hidden="true">
                    <tr v-for="n in 9" :key="n">
                        <td class="sticky left-0"><div class="flex items-center gap-2.5" :class="n % 5 && 'pl-6'"><Skeleton class="h-[22px] w-12" /><Skeleton class="h-3.5 w-24" /></div></td>
                        <td v-for="c in span - 1" :key="c"><Skeleton class="h-3.5 w-16" /></td>
                    </tr>
                </tbody>

                <tbody v-else-if="!matchedCount">
                    <tr>
                        <td :colspan="span" class="py-14">
                            <EmptyState
                                :icon="PhMagnifyingGlass"
                                :title="query.trim() ? `No troopers match &quot;${query.trim()}&quot;` : preset === 'leaders' && !filtering ? 'No leaders tagged in this unit' : preset === 'departed' && !filtering ? 'Nobody has left this unit' : 'No troopers match this filter'"
                                class="sticky left-0 w-[min(100%,calc(100vw-3rem))]"
                            >
                                <template v-if="query.trim() || filtering">Check the spelling, or try a rank like SGT or a billet like medic.</template>
                                <template v-if="query.trim() || filtering" #action><Button variant="secondary" size="sm" @click="clearAll">Clear filter</Button></template>
                            </EmptyState>
                        </td>
                    </tr>
                </tbody>

                <tbody v-else>
                    <template v-for="row in rows" :key="rowKey(row)">
                        <!-- A company or platoon: its name, guidon and figures across the grid. -->
                        <tr v-if="row.kind === 'group'" class="group-row" :data-testid="`group-${row.unit.id}`">
                            <th :colspan="span" scope="colgroup">
                                <!-- On a phone the figures wrap under the name, inside the visible width: on one line they ran past the edge
                                     of the screen, cut off mid-word, behind the sideways scroll (13DEC26). -->
                                <div
                                    class="sticky left-2.5 inline-flex flex-nowrap items-center gap-7 max-sm:w-[calc(100vw-4rem)] max-sm:flex-wrap max-sm:gap-x-5 max-sm:gap-y-1.5"
                                    :style="{ paddingLeft: `${Math.max(row.depth - 1, 0) * 1.25}rem` }"
                                >
                                    <div class="flex min-w-[17rem] items-center gap-2.5 max-sm:min-w-0 max-sm:basis-full">
                                        <!-- The company's or platoon's guidon, or the nearest one above; the name beside it says whose. -->
                                        <Guidon v-if="['company', 'platoon'].includes(row.unit.type)" :design="row.unit.headerGuidon" :height="12" />
                                        <span class="text-body leading-tight font-semibold">
                                            {{ row.unit.name }} <span class="font-mono text-caption font-normal text-muted-foreground">{{ shownCallsign(row.unit.callsign) }}</span>
                                            <span v-if="showNicknames && row.unit.label" class="text-caption font-normal text-muted-foreground" :data-testid="`label-${row.unit.id}`">· {{ row.unit.label }}</span>
                                        </span>
                                    </div>
                                    <dl class="flex items-center gap-6 font-normal">
                                        <div title="Everyone serving in the unit and under it, HQ staff included. New Recruits, ELOA and Reservists count on their own group."><dt class="text-micro leading-tight text-muted-foreground">Headcount</dt><dd class="text-compact leading-tight font-semibold tabular-nums">{{ row.unit.kpis.strength }}</dd></div>
                                        <div><dt class="text-micro leading-tight text-muted-foreground">RC 30d</dt><dd class="text-compact leading-tight font-semibold tabular-nums" :class="toneClass[unitTone(row.unit.kpis.rc, row.counts)]" :title="quietTitle(row.counts)">{{ percentLabel(row.unit.kpis.rc) }}</dd></div>
                                        <div><dt class="text-micro leading-tight text-muted-foreground">SP 30d</dt><dd class="text-compact leading-tight font-semibold tabular-nums" :class="toneClass[unitTone(row.unit.kpis.sp, row.counts)]" :title="quietTitle(row.counts)">{{ percentLabel(row.unit.kpis.sp) }}</dd></div>
                                    </dl>
                                    <span class="inline-flex gap-1 font-normal">
                                        <StatusLabel v-if="row.counts.risk" tone="bad" class="tabular-nums">{{ row.counts.risk }} at-risk</StatusLabel>
                                        <StatusLabel v-if="row.counts.loa" :icon="PhLockSimple" class="tabular-nums">{{ row.counts.loa }} LOA</StatusLabel>
                                        <StatusLabel v-if="row.counts.fresh" tone="info" class="tabular-nums">{{ row.counts.fresh }} joined recently</StatusLabel>
                                        <StatusLabel v-if="row.counts.noId" :tone="row.counts.noIdAutomatic ? 'warn' : 'neutral'" :icon="PhLinkBreak" class="tabular-nums" :hint="row.counts.noIdAutomatic ? 'The game server cannot see them until an ID is linked' : 'Attendance on this game is marked by hand, so nothing is missed'" data-testid="group-no-id">{{ noIdLabel(row.counts) }}</StatusLabel>
                                    </span>
                                </div>
                            </th>
                        </tr>

                        <!-- A section, or a unit's HQ staff: a collapsible group header with its name, count and callsign. -->
                        <tr v-else-if="row.kind === 'section'" class="section-row" :data-testid="`section-${row.key}`">
                            <th scope="colgroup" class="sticky left-0">
                                <span class="inline-flex flex-nowrap items-center gap-3">
                                <button
                                    type="button"
                                    class="flex items-center gap-2 rounded-sm py-0.5 pr-1 text-left"
                                    :aria-expanded="row.open"
                                    :aria-disabled="searching || undefined"
                                    :title="searching ? 'Clear the filter to fold sections' : undefined"
                                    :data-testid="`toggle-${row.key}`"
                                    @click="toggle(row.key)"
                                >
                                    <PhCaretRight class="size-3.5 text-muted-foreground transition-transform motion-reduce:transition-none" :class="row.open && 'rotate-90'" aria-hidden="true" />
                                    <span>
                                        <span class="flex flex-wrap items-baseline gap-x-2 leading-tight font-semibold">
                                            <span><template v-for="(part, i) in highlightParts(row.label, query)" :key="i"><mark v-if="part.hit" class="hl">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></span>
                                            <span class="font-normal text-muted-foreground tabular-nums" data-testid="section-count">({{ searching ? `${row.shown} of ${row.total}` : row.total }})</span>
                                            <span v-if="row.callsign" class="font-mono text-caption font-normal text-muted-foreground" data-testid="section-callsign">{{ row.callsign }}</span>
                                            <template v-if="!row.hq">
                                                <span v-if="showNicknames && row.unit.label" class="text-caption font-normal text-muted-foreground" :data-testid="`label-${row.unit.id}`">· {{ row.unit.label }}</span>
                                                <PracticeSlotMissingIcon :missing="row.unit.practiceSlotMissing ?? false" class="self-center" />
                                            </template>
                                        </span>
                                    </span>
                                </button>
                                <!-- Inline beside the name, as the company and platoon rows show theirs. -->
                                <span v-if="row.counts.risk || row.counts.loa || row.counts.fresh || row.counts.noId" class="inline-flex gap-1 font-normal" data-testid="section-counts">
                                    <StatusLabel v-if="row.counts.risk" tone="bad" class="tabular-nums">{{ row.counts.risk }} at-risk</StatusLabel>
                                    <StatusLabel v-if="row.counts.loa" :icon="PhLockSimple" class="tabular-nums">{{ row.counts.loa }} LOA</StatusLabel>
                                    <StatusLabel v-if="row.counts.fresh" tone="info" class="tabular-nums">{{ row.counts.fresh }} joined recently</StatusLabel>
                                    <StatusLabel v-if="row.counts.noId" :tone="row.counts.noIdAutomatic ? 'warn' : 'neutral'" :icon="PhLinkBreak" class="tabular-nums" :hint="row.counts.noIdAutomatic ? 'The game server cannot see them until an ID is linked' : 'Attendance on this game is marked by hand, so nothing is missed'" data-testid="section-no-id">{{ noIdLabel(row.counts) }}</StatusLabel>
                                </span>
                                </span>
                            </th>
                            <td v-if="middleSpan" :colspan="middleSpan"></td>
                            <td v-if="shows('weeks')">
                                <span class="inline-flex gap-[3px] rounded-sm px-[3px] py-0.5" role="img" :aria-label="`${row.label}, last 8 weeks by section`">
                                    <span v-for="cell in aggregateCells(row.members)" :key="cell.week" :data-tip="`s:${row.unit.id}:${cell.index}`" :class="cell.week === currentWeek && 'is-now'" class="strip-wk">
                                        <WeekCell :rc="cell.rc" :sp="cell.sp" size="sm" />
                                    </span>
                                </span>
                            </td>
                            <!-- An HQ group has no figures of its own: the unit's RC and SP cover everyone under it. -->
                            <td v-if="shows('rc')" class="text-right font-semibold tabular-nums" :class="!row.hq && toneClass[unitTone(row.unit.kpis.rc, row.counts)]" :title="row.hq ? undefined : quietTitle(row.counts)"><template v-if="!row.hq">{{ percentLabel(row.unit.kpis.rc) }}</template></td>
                            <td v-if="shows('sp')" class="text-right font-semibold tabular-nums" :class="!row.hq && toneClass[unitTone(row.unit.kpis.sp, row.counts)]" :title="row.hq ? undefined : quietTitle(row.counts)"><template v-if="!row.hq">{{ percentLabel(row.unit.kpis.sp) }}</template></td>
                            <td v-if="shows('flags')"></td>
                            <td></td>
                        </tr>

                        <tr
                            v-else
                            class="member-row"
                            :class="[row.pinned && 'is-pin', row.pinnedLast && 'is-pin-last', (row.trooper.kpis?.onLoa || row.trooper.departed) && 'is-muted']"
                            data-member
                            :data-testid="row.lead ? (row.slot ? `lead-${row.unitId}-${row.slot}` : `lead-${row.unitId}`) : `trooper-${row.trooper.id}`"
                        >
                            <td class="sticky left-0">
                                <!-- "SSG Ruiz.B": the rank dim and inline, the name bold, one link to the trooper page. -->
                                <!-- The name's box is trimmed to its capitals, so the insignia and the link icon centre on the letters themselves
                                     rather than on the line, which each platform pads differently. -->
                                <div class="flex min-h-[1.5em] items-center gap-2" :class="root.type !== 'section' && 'pl-6'">
                                    <RankInsignia :rank="row.trooper.rank" />
                                    <Link :href="trooperHref(row.trooper)" class="nm cap-box font-semibold hover:underline" data-testid="trooper-link">
                                        <span class="font-normal text-muted-foreground" :title="rankStatus(row.trooper.rank, row.trooper.rankFull).hint" data-testid="trooper-rank"><template v-for="(part, i) in highlightParts(row.trooper.rank || '?', query)" :key="i"><mark v-if="part.hit" class="hl">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></span
                                        >{{ ' ' }}<template v-for="(part, i) in highlightParts(displayName(row.trooper), query)" :key="i"><mark v-if="part.hit" class="hl">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template>
                                    </Link>
                                    <MissingIdentityIcon :game="row.trooper.missingGame ?? null" :automatic="row.trooper.missingGameAutomatic !== false" quiet />
                                    <!-- Milpac, forum PM and Discord (#1228): muted, so the name stays the row's first read. -->
                                    <TrooperContactLinks :trooper="row.trooper" :name="row.trooper.name || row.trooper.displayName" />
                                </div>
                                <p v-if="underName(row)" class="mt-0.5 text-caption leading-snug text-muted-foreground" :class="root.type !== 'section' ? 'pl-[3.125rem]' : 'pl-[1.625rem]'" data-testid="under-name">{{ underName(row) }}</p>
                            </td>
                            <td v-if="shows('billet')">
                                <span class="inline-flex items-baseline gap-1.5">
                                    <span :title="row.trooper.billet && billetText(row) !== row.trooper.billet ? row.trooper.billet : undefined" data-testid="billet"><template v-for="(part, i) in highlightParts(billetText(row), query)" :key="i"><mark v-if="part.hit" class="hl">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template><template v-if="row.trooper.was || (row.lead && (row.trooper.placedIn || row.trooper.via))">,</template></span>
                                    <span v-if="row.trooper.was" class="font-mono text-caption text-muted-foreground" :data-testid="`was-${row.trooper.id}`">was: {{ row.trooper.was }}</span>
                                    <span v-if="row.lead && row.trooper.placedIn" class="font-mono text-caption text-muted-foreground" title="Placed in another unit on the roster, listed here as its lead" data-testid="lead-placed-in">placed in {{ row.trooper.placedIn }}</span>
                                    <span v-else-if="row.lead && row.trooper.via" class="font-mono text-caption text-muted-foreground" title="This HQ has nobody in it, so the HQ above fills its slots in chain-of-command order" data-testid="lead-via">via {{ row.trooper.via }}</span>
                                </span>
                            </td>
                            <td v-if="shows('mos')" class="text-muted-foreground" data-testid="mos"><template v-if="row.trooper.mos">{{ mosLabel(row.trooper.mos) }}</template><NoValue v-else /></td>
                            <td v-if="shows('status')">
                                <span class="inline-flex flex-wrap items-center gap-1.5" data-testid="status">
                                    <StatusLabel :tone="statusOf(row.trooper).tone" :icon="statusOf(row.trooper).icon ?? null">{{ statusOf(row.trooper).label }}</StatusLabel>
                                    <span v-if="row.trooper.departed && row.trooper.departedAt" class="text-caption" data-testid="departed-at">Left {{ forumDate(row.trooper.departedAt) }}</span>
                                    <StatusLabel v-if="!row.trooper.departed && row.trooper.placedByHand" tone="info" hint="An Admin placed this trooper by hand; the next sync that can place them takes over" data-testid="placed-by-hand">Placed by hand</StatusLabel>
                                    <StatusLabel v-if="row.trooper.kpis?.atRisk" tone="bad" :icon="PhWarning" data-testid="flag-at-risk">At risk, {{ row.trooper.kpis.missed }} missed</StatusLabel>
                                </span>
                            </td>
                            <td v-if="shows('tis')" class="text-right text-muted-foreground tabular-nums" :title="row.trooper.joined ? `Joined ${forumDate(row.trooper.joined)}` : undefined" data-testid="tis">{{ tenure(row.trooper, row.trooper.joined) }}</td>
                            <td v-if="shows('tig')" class="text-right text-muted-foreground tabular-nums" :title="row.trooper.tig ? `In grade since ${forumDate(row.trooper.tig)}` : undefined" data-testid="tig">{{ tenure(row.trooper, row.trooper.tig) }}</td>
                            <td v-if="shows('weeks')">
                                <span class="inline-flex gap-[3px] rounded-sm px-[3px] py-0.5" role="img" :aria-label="stripLabel(row.trooper)">
                                    <span v-for="cell in cellsFor(row.trooper)" :key="cell.week" :data-tip="`m:${row.trooper.id}:${cell.index}`" :class="cell.week === currentWeek && 'is-now'" class="strip-wk">
                                        <WeekCell :rc="cell.rc" :sp="cell.sp" :staff="cell.staff" size="sm" />
                                    </span>
                                </span>
                            </td>
                            <td v-if="shows('rc')" class="text-right tabular-nums" :class="toneClass[percentTone(row.trooper.kpis?.rc)]"><template v-if="row.trooper.kpis">{{ percentLabel(row.trooper.kpis.rc) }}</template><NoValue v-else /></td>
                            <td v-if="shows('sp')" class="text-right tabular-nums" :class="toneClass[percentTone(row.trooper.kpis?.sp)]"><template v-if="row.trooper.kpis">{{ percentLabel(row.trooper.kpis.sp) }}</template><NoValue v-else /></td>
                            <td v-if="shows('flags')">
                                <span class="inline-flex gap-1">
                                    <StatusLabel
                                        v-if="staffReportsText(row.trooper.staffReports)"
                                        :tone="STAFF_TONE[staffReportsTone(row.trooper.staffReports)]"
                                        :hint="`Staff reports for the last ${row.trooper.staffReports.weeks} finished Cav weeks, in place of RC and SP 30d`"
                                        data-testid="flag-staff-reports"
                                        >{{ staffReportsText(row.trooper.staffReports) }}</StatusLabel
                                    >
                                    <StatusLabel v-if="!row.trooper.departed && isNewRecruit(row.trooper, currentWeek)" tone="info" :icon="PhUserPlus" :hint="`Joined ${forumDate(row.trooper.joined)}`">Joined recently</StatusLabel>
                                </span>
                            </td>
                            <td class="text-right">
                                <RowMenu :label="`Actions for ${row.trooper.displayName}`">
                                    <DropdownMenuItem as-child><Link :href="trooperHref(row.trooper)" data-testid="row-open-page">Open trooper page</Link></DropdownMenuItem>
                                    <DropdownMenuItem v-if="rollcallHref(row.trooper)" as-child><Link :href="rollcallHref(row.trooper)" data-testid="row-open-rollcall">Open roll call</Link></DropdownMenuItem>
                                </RowMenu>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border px-4 py-2.5 text-caption text-muted-foreground">
            <span id="orbat-showing" class="tabular-nums" aria-live="polite">
                <template v-if="loading">Loading roster</template>
                <template v-else-if="searching">{{ shownCount }} of {{ scopedCount }} troopers<template v-if="query.trim() || filtering"> match</template><template v-if="sectionsShown"> in {{ sectionsShown }} section{{ sectionsShown === 1 ? '' : 's' }}</template></template>
                <template v-else-if="foldedSections.length">Showing {{ shownCount }} of {{ matchedCount }} troopers · {{ foldedSections.length }} section{{ foldedSections.length === 1 ? '' : 's' }} folded</template>
                <template v-else>Showing {{ shownCount }} trooper{{ shownCount === 1 ? '' : 's' }}</template>
            </span>
            <slot name="footer" />
        </div>

        <FloatingTip v-if="shows('weeks')" :container="table" :resolve="resolveTip" />
    </section>
</template>

<style scoped>
.orbat th,
.orbat thead th {
    padding: 0.5rem 0.75rem;
    border-bottom: 1px solid var(--border);
    background: var(--card);
    color: var(--muted-foreground);
    font-size: var(--text-caption);
    font-weight: 500;
    line-height: 1.25;
    text-align: left;
    vertical-align: bottom;
    white-space: nowrap;
}
.orbat .sort-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    border-radius: 0.25rem;
    font-weight: inherit;
    white-space: nowrap;
}
.orbat .sort-btn:hover {
    color: var(--foreground);
}
.orbat .sort-btn:focus-visible {
    outline: 2px solid var(--ring);
    outline-offset: 2px;
}
.orbat thead th[aria-sort] {
    color: var(--foreground);
}
.orbat td {
    padding: 0.5rem 0.75rem;
    border-bottom: 1px solid color-mix(in oklab, var(--border) 60%, transparent);
    background: var(--card);
    white-space: nowrap;
    vertical-align: middle;
}
.orbat .member-row:hover td {
    background: color-mix(in oklab, var(--muted) 60%, var(--card));
}
.orbat .member-row.is-pin td {
    background: color-mix(in oklab, var(--muted) 40%, var(--card));
}
.orbat .member-row.is-pin-last td {
    border-bottom-color: var(--border);
}
.orbat .member-row.is-muted .nm {
    color: var(--muted-foreground);
    font-weight: 500;
}
.orbat .group-row th {
    padding: 0.625rem 0.75rem;
    background: var(--muted);
    border-top: 1px solid var(--border);
    border-bottom: 1px solid var(--border);
    color: var(--foreground);
    font-size: var(--text-body);
    vertical-align: middle;
}
.orbat tbody tr:first-child.group-row th {
    border-top: 0;
}
.orbat .section-row th,
.orbat .section-row td {
    background: color-mix(in oklab, var(--muted) 60%, var(--card));
    border-bottom: 1px solid var(--border);
    color: var(--foreground);
    font-size: var(--text-body);
    vertical-align: middle;
}
.orbat .strip-wk {
    position: relative;
    display: inline-flex;
}
.orbat .strip-wk.is-now::before {
    content: '';
    position: absolute;
    inset: -3px -2px;
    border-radius: 3px;
    background: color-mix(in oklab, var(--primary) 16%, transparent);
    box-shadow: inset 0 0 0 1px color-mix(in oklab, var(--primary) 50%, transparent);
}
.orbat mark.hl,
:deep(mark.hl) {
    background: color-mix(in oklab, var(--primary) 38%, transparent);
    color: inherit;
    border-radius: 2px;
    padding: 0 1px;
    margin: 0 -1px;
}
</style>
