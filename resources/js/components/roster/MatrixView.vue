<script setup>
import { shownCallsign } from '@/lib/callsign';
import { slotLabel } from '@/lib/practiceSlot';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhArrowSquareIn, PhArrowsOutLineVertical, PhArrowsInLineVertical, PhCaretDown, PhCaretRight, PhCaretUpDown, PhDotsThree, PhLockSimple, PhMagnifyingGlass, PhSortAscending } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Skeleton } from '@/components/ui/skeleton';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import EmptyState from '@/components/EmptyState.vue';
import MissingIdentityIcon from '@/components/MissingIdentityIcon.vue';
import NoValue from '@/components/NoValue.vue';
import PracticeSlotMissingIcon from '@/components/PracticeSlotMissingIcon.vue';
import {
    aggregateWeek,
    attendanceStatus,
    displayName,
    excusedWeekRow,
    FILTERS,
    matchesQuery,
    percentLabel,
    RC_STATES,
    sourceLabel,
    SORTS,
    SP_STATES,
    STATUS_ORDER,
    trooperWeekCell,
    weekLabel,
    weekEndTick,
} from '@/lib/roster';
import { forumDateTime } from '@/lib/forumDate';
import { staffReportsText, staffReportsTone, staffTipRows, staffWeekText, withStaffWeek } from '@/lib/staffWeeks';
import { vStickyHead } from '@/lib/stickyHead';
import CellLegend from '@/components/patterns/CellLegend.vue';
import Figure from '@/components/patterns/Figure.vue';
import FiguresRow from '@/components/patterns/FiguresRow.vue';
import GridToolbar from '@/components/patterns/GridToolbar.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import FilterChips from './FilterChips.vue';
import FloatingTip from '@/components/patterns/FloatingTip.vue';
import WeekCell from '@/components/patterns/WeekCell.vue';

// The roster's Attendance tab (Story 10.9, the picked Epic 4 variant A "Attendance grid"). At section scope: the unit's
// figures, a toolbar (filter, chips with counts, 8 or 20 weeks, the sort), then one row per trooper with their one
// status, RC and SP over 30 days (in the 20-week view) and one split cell per Cav week (roll call on top, SP below), the
// current week outlined. At platoon scope and wider (the story's "Platoon · sections as rows"): no figures and no
// toolbar, one folded row per section with plain number columns (Strength, RC 30d, SP 30d, On LOA, At risk) and one small
// square per week, the share of the section that attended SP; an open section lists its troopers, its leader included,
// each with their status across the number columns and their SP week by week. The filter, the sort, the week window,
// Expand all and the full cell legend wait in the quiet More menu at the header's right, with whatever the page adds
// there (`#more`). Worst first by default. An ARIA grid: arrow keys move between cells, Home/End jump along a row, Enter
// opens the trooper.
const props = defineProps({
    // Every section open from the start instead of the folded overview (Story 10.9 review findings; the specs use it).
    expandAll: { type: Boolean, default: false },
    units: { type: Array, required: true },
    troopers: { type: Array, required: true },
    weeks: { type: Array, required: true },
    currentWeek: { type: String, required: true },
    loading: { type: Boolean, default: false },
    // `LoaSyncState::toArray()`: names the leave source on a leave status, and "–" on On LOA before any LOA sync.
    loaSync: { type: Object, default: null },
});
const emit = defineEmits(['open']);
const query = defineModel('query', { type: String, default: '' });
const filter = defineModel('filter', { type: String, default: 'all' });

// A unit's nickname (`label`, such as Jaegers) shows on the rows of a company, platoon or section roster only, not
// across a battalion or the regiment.
const showNicknames = computed(() => ['company', 'platoon', 'section'].includes(props.units[0]?.type));

const win = ref('20');
// A single-select group emits an empty value when the active button is pressed again; keep the
// current window rather than rendering zero (NaN) week columns.
function selectWindow(value) {
    if (value) win.value = value;
}
// Worst first by default (at risk, leave in review, on leave, joined recently, make-up logged, all clear); the sort
// control changes it.
const statusOf = (trooper) => attendanceStatus(trooper, props.weeks, props.currentWeek);
const statuses = computed(() => new Map(props.troopers.map((t) => [t.id, statusOf(t)])));
const SORT_OPTIONS = {
    status: {
        label: 'Worst first',
        compare: (a, b) => STATUS_ORDER[statuses.value.get(a.id).key] - STATUS_ORDER[statuses.value.get(b.id).key] || (b.kpis?.missed ?? 0) - (a.kpis?.missed ?? 0) || SORTS.billet.compare(a, b),
    },
    ...SORTS,
};
const sortKey = ref('status');
const range = computed(() => {
    const count = Number(win.value);

    return Array.from({ length: count }, (_, k) => props.weeks.length - count + k);
});

const root = computed(() => props.units[0]);
const grouped = computed(() => root.value.type !== 'section');
const filtering = computed(() => query.value.trim() !== '' || filter.value !== 'all');
const visible = (t) => FILTERS[filter.value](t, props.currentWeek) && matchesQuery(t, query.value);

const sections = computed(() => props.units.filter((u) => u.type === 'section'));
const unitById = computed(() => new Map(props.units.map((u) => [u.id, u])));
const membersOf = computed(() => {
    const map = new Map(sections.value.map((s) => [s.id, []]));
    for (const trooper of props.troopers) map.get(trooper.sectionId)?.push(trooper);

    return map;
});
const activeMembers = (sectionId) => (membersOf.value.get(sectionId) ?? []).filter((t) => !t.departed);

// A platoon or wider opens as an overview, one folded summary row per section (the picked story); a lone section opens.
const expanded = ref(new Set(props.expandAll || sections.value.length === 1 ? sections.value.map((s) => s.id) : []));
function toggle(id) {
    const next = new Set(expanded.value);
    next.has(id) ? next.delete(id) : next.add(id);
    expanded.value = next;
}
const allExpanded = computed(() => sections.value.every((s) => expanded.value.has(s.id)));
function toggleAll() {
    expanded.value = allExpanded.value ? new Set() : new Set(sections.value.map((s) => s.id));
}

// At platoon scope the toolbar folds away behind More › Filter troopers; it stays out while a filter is on, so a filter
// is never applied unseen. The full cell legend folds the same way under the one-line legend.
const filtersOpen = ref(false);
const showToolbar = computed(() => !grouped.value || filtersOpen.value || filtering.value);
const legendOpen = ref(false);

// The section's leader is one of its rows even when milpac places them elsewhere in the unit (an acting lead), so the
// SL is always in the table rather than only named on the section row.
function withLeader(section, members) {
    const lead = section.leader && byId.value.get(section.leader.id);
    if (!lead || members.some((t) => t.id === lead.id) || !visible(lead)) return members;

    return [lead, ...members];
}

function withAggregates(members) {
    return { members, agg: Object.fromEntries(range.value.map((i) => [i, aggregate(members, i)])) };
}

const sorted = (list) => [...list].sort(SORT_OPTIONS[sortKey.value].compare);

// Rows in order, each focusable element numbered for grid navigation.
const rows = computed(() => {
    const out = [];
    let r = 0;
    if (!grouped.value) {
        const members = sorted(props.troopers.filter(visible));
        members.forEach((trooper) => out.push({ kind: 'trooper', trooper, r: r++, nested: false }));
        if (members.length && !filtering.value) out.push({ kind: 'average', unit: root.value, ...withAggregates(activeMembers(root.value.id)), r: r++ });

        return out;
    }

    // Only "At-risk first" reorders the sections (and so drops the platoon labels). The default "Worst first" sorts the
    // troopers inside each section and keeps the sections in org order under their labels (review findings).
    let order = sections.value;
    if (sortKey.value === 'risk') order = [...order].sort((a, b) => b.kpis.atRisk - a.kpis.atRisk);
    const labelled = new Set();
    for (const section of order) {
        const members = sorted(withLeader(section, (membersOf.value.get(section.id) ?? []).filter(visible)));
        if (filtering.value && !members.length) continue;
        const parent = unitById.value.get(section.parentId);
        if (sortKey.value !== 'risk' && parent && parent.id !== root.value.id && !labelled.has(parent.id)) {
            labelled.add(parent.id);
            out.push({ kind: 'label', unit: parent });
        }
        const open = filtering.value || expanded.value.has(section.id);
        out.push({ kind: 'section', unit: section, ...withAggregates(activeMembers(section.id)), open, r: r++ });
        if (open) members.forEach((trooper) => out.push({ kind: 'trooper', trooper, r: r++, nested: true, sectionId: section.id }));
    }

    return out;
});
const anyRows = computed(() => rows.value.some((row) => row.kind === 'trooper' || row.kind === 'section'));

function cell(trooper, index) {
    const week = props.weeks[index];

    // A line HQ staff member's week reads their staff report instead of "No section that week".
    return withStaffWeek(trooperWeekCell(trooper, index, week, props.currentWeek), trooper.staffWeeks?.[index]);
}
function aggregate(members, index) {
    const week = props.weeks[index];

    return aggregateWeek(members, index, week, week === props.currentWeek);
}

// At platoon scope a trooper's week is their SP alone (the story's one row of small squares); the roll call stays in
// the cell's label and hover.
function cellProps(trooper, index) {
    const c = cell(trooper, index);

    return grouped.value ? { ...c, rc: null } : c;
}

// A section's week as the share of its eligible troopers who attended SP, in the bands the legend names: green 90% and
// up, light green 75%, amber 60%, red below. A week nobody was marked for yet (this week, still running) is empty.
function spShare(row, index) {
    const agg = row.agg[index];

    return agg.marked ? Math.round((agg.attended / agg.marked) * 100) : null;
}
function heatClass(value) {
    if (value === null) return 'bg-muted';

    return value >= 90 ? 'bg-success/80' : value >= 75 ? 'bg-success/55' : value >= 60 ? 'bg-warning/55' : 'bg-destructive/60';
}

function cellLabel(trooper, index) {
    const c = cell(trooper, index);
    if (c.staff) return `${weekLabel(props.weeks[index])}. ${staffWeekText(c.staff)}.`;

    return `${weekLabel(props.weeks[index])}. Roll call: ${RC_STATES[c.rc]}. SP: ${SP_STATES[c.sp]}${c.pending ? `, ${c.pending.toLowerCase()}` : ''}.`;
}

function aggregateLabel(row, i) {
    const agg = row.agg[i];
    const rc = agg.due ? `${agg.signed} of ${agg.due} signed` : RC_STATES[agg.rc] ?? 'no data';
    const sp = agg.marked ? `${agg.attended} of ${agg.marked} attended` : SP_STATES[agg.sp] ?? 'no data';

    return `${row.unit.callsign ?? row.unit.name}, week ${weekLabel(props.weeks[i])}. Roll call ${rc}. SP ${sp}.`;
}

const byId = computed(() => new Map(props.troopers.map((t) => [t.id, t])));
function resolveTip(key) {
    const [kind, id, indexText] = key.split(':');
    const index = Number(indexText);
    const week = props.weeks[index];
    const current = week === props.currentWeek;
    if (kind === 'm') {
        const trooper = byId.value.get(Number(id));
        const mark = trooper.weeks[index];
        const c = cell(trooper, index);
        if (c.staff) return { title: `${trooper.displayName}, week ${weekLabel(week)}${current ? ' (this week)' : ''}`, rows: staffTipRows(c.staff) };

        return {
            title: `${trooper.displayName}, week ${weekLabel(week)}${current ? ' (this week)' : ''}`,
            rows: [
                ['Roll call', RC_STATES[c.rc], c.rc === 'open' ? 'Roll call still open' : null],
                ['SP', SP_STATES[c.sp], c.pending ?? sourceLabel(mark)],
                // Why the week is excused automatically, or that a leader counted it (13DEC26).
                ...[excusedWeekRow(trooper, week, c)].filter(Boolean),
            ],
        };
    }
    const unit = unitById.value.get(Number(id));
    const agg = aggregate(activeMembers(unit.id), index);

    return {
        title: `${unit.callsign ?? unit.name}, week ${weekLabel(week)}${current ? ' (this week)' : ''}`,
        rows: [
            ['Roll call', agg.due ? `${agg.signed} of ${agg.due} signed` : RC_STATES[agg.rc] ?? 'n/a'],
            ['SP', agg.marked ? `${agg.attended} of ${agg.marked} attended` : SP_STATES[agg.sp] ?? 'n/a'],
            ...(agg.loa ? [['LOA', `${agg.loa} trooper${agg.loa === 1 ? '' : 's'}`]] : []),
        ],
    };
}

const toneClass = { bad: 'text-destructive', warn: 'text-warning', ok: 'text-success', muted: 'text-muted-foreground' };

// Roving tabindex: exactly one grid element is in the tab order at a time.
const wrap = ref(null);
const focusKey = ref('0:0');
function onGridKey(event) {
    const el = event.target.closest?.('[data-nav]');
    if (!el) return;
    let r = Number(el.dataset.r);
    let c = Number(el.dataset.c);
    const moves = { ArrowRight: [0, 1], ArrowLeft: [0, -1], ArrowDown: [1, 0], ArrowUp: [-1, 0] };
    if (moves[event.key]) {
        r += moves[event.key][0];
        c += moves[event.key][1];
    } else if (event.key === 'Home') c = 0;
    else if (event.key === 'End') c = range.value.length;
    else if ((event.key === 'Enter' || event.key === ' ') && el.dataset.open) {
        event.preventDefault();
        emit('open', Number(el.dataset.open));

        return;
    } else return;
    event.preventDefault();
    const next = wrap.value.querySelector(`[data-nav][data-r="${r}"][data-c="${c}"]`);
    if (!next) return;
    focusKey.value = `${r}:${c}`;
    next.focus();
    next.scrollIntoView({ block: 'nearest', inline: 'nearest' });
}
const tabFor = (r, c) => (focusKey.value === `${r}:${c}` ? 0 : -1);
watch(rows, () => (focusKey.value = '0:0'));

// Open on the current week: the newest columns sit at the right edge.
async function scrollToNow() {
    await nextTick();
    if (wrap.value) wrap.value.scrollLeft = wrap.value.scrollWidth;
}
onMounted(scrollToNow);
watch(win, scrollToNow);
// The rows can arrive after the first paint (a deferred load, or the skeleton while navigating): open on the current
// week again once they are in, since the table only gets its full width then.
watch(() => props.loading, (busy) => busy || scrollToNow());
watch(() => props.weeks.length, scrollToNow);

// The figures over the whole unit, from the server's KPIs (the same the order of battle reads). "+N in review" counts
// this week's leave posts the sync could not read; before any LOA sync On LOA shows an en dash.
const inReview = computed(() => props.troopers.filter((t) => !t.departed && t.loa?.state === 'needs_review').length);
const loaNever = computed(() => !!props.loaSync?.neverSynced);
const wide = computed(() => win.value === '20');
const columnCount = computed(() => range.value.length + (grouped.value ? 6 : wide.value ? 4 : 2) + 1);
// In the 20-week view the weeks before the last eight are dimmed, as in the picked grid, so the recent ones read first.
// The platoon view's squares are not (its story draws them all alike).
const dimmed = (k) => !grouped.value && wide.value && k < range.value.length - 8;

// The section row's hover keeps what its old second line said: the leader, the headcount and the practice slot.
function sectionTitle(unit, members) {
    return [
        showNicknames.value && unit.label ? `${unit.name} · ${unit.label}` : null,
        unit.leader ? `Led by ${unit.leader.displayName}` : null,
        `${members.length} troopers`,
        unit.practiceSlot ? `Practice ${slotLabel(unit.practiceSlot)}` : null,
    ]
        .filter(Boolean)
        .join('. ');
}

// Month ticks over the week columns: the month's name on its first week, nothing on the others (each still has its
// full week in the hover). The first column always says where it starts.
const endMonth = (week) => weekEndTick(week).slice(2);
function monthTick(i, k) {
    // The first week names its month only when the next month starts at least three weeks on, so two names never touch.
    if (k === 0) return [1, 2].some((n) => props.weeks[i + n] && endMonth(props.weeks[i + n]) !== endMonth(props.weeks[i])) ? '' : endMonth(props.weeks[i]);

    return endMonth(props.weeks[i]) !== endMonth(props.weeks[i - 1]) ? endMonth(props.weeks[i]) : '';
}

// The LOA status names where the leave comes from and when it was last read (AD-20).
function statusHint(trooper) {
    if (!trooper.loa) return null;
    const sync = props.loaSync;
    const from = sync ? `From ${sync.source}${sync.lastSyncedAt ? `, synced ${forumDateTime(sync.lastSyncedAt)}Z` : ', not synced yet'}` : null;
    const review = trooper.loa.state === 'needs_review' ? 'The post could not be read, so these weeks are never counted as absent or at risk until it is fixed' : null;

    return [from, review].filter(Boolean).join('. ') || null;
}

function clearAll() {
    query.value = '';
    filter.value = 'all';
}
</script>

<template>
    <div class="space-y-4">
        <FiguresRow v-if="!grouped" plain data-testid="matrix-figures">
            <Figure label="Strength" :value="root.kpis.strength" />
            <Figure label="RC 30d" :value="percentLabel(root.kpis.rc)" />
            <Figure label="SP 30d" :value="percentLabel(root.kpis.sp)" />
            <Figure label="On LOA" :value="loaNever ? null : root.kpis.onLoa" data-testid="figure-loa">
                <dd v-if="inReview && !loaNever" class="text-caption text-warning" data-testid="figure-loa-review">+{{ inReview }} in review</dd>
            </Figure>
            <Figure label="At risk" :value="root.kpis.atRisk" :warn="root.kpis.atRisk > 0" />
        </FiguresRow>

        <section class="min-w-0 overflow-hidden rounded-[10px] border border-border bg-card" aria-labelledby="matrix-title" data-testid="roster-matrix">
            <h2 id="matrix-title" class="sr-only">Attendance by Cav week</h2>
            <GridToolbar v-show="showToolbar" v-model:search="query" placeholder="Filter by name, rank or billet" data-testid="matrix-toolbar">
                <template #filters>
                    <!-- The page can put a control before the chips, such as the way back up to the unit above. -->
                    <slot name="before-filters" />
                    <FilterChips v-model="filter" :troopers="troopers" :current-week="currentWeek" />
                </template>
                <ToggleGroup v-if="!grouped" :model-value="win" type="single" variant="segment" aria-label="Weeks shown" @update:model-value="selectWindow">
                    <ToggleGroupItem value="8" data-testid="window-8">8 weeks</ToggleGroupItem>
                    <ToggleGroupItem value="20" data-testid="window-20">20 weeks</ToggleGroupItem>
                </ToggleGroup>
                <DropdownMenu v-if="!grouped">
                    <DropdownMenuTrigger as-child>
                        <Button variant="ghost" size="sm" data-testid="matrix-sort"><PhSortAscending />{{ SORT_OPTIONS[sortKey].label }}</Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Sort troopers</DropdownMenuLabel>
                        <DropdownMenuRadioGroup v-model="sortKey">
                            <DropdownMenuRadioItem v-for="(sort, key) in SORT_OPTIONS" :key="key" :value="key" :data-testid="`sort-${key}`">{{ sort.label }}</DropdownMenuRadioItem>
                        </DropdownMenuRadioGroup>
                    </DropdownMenuContent>
                </DropdownMenu>
                <!-- What the page adds to More (such as Admin) sits at the toolbar's end at section scope. -->
                <DropdownMenu v-if="!grouped && $slots.more">
                    <DropdownMenuTrigger as-child>
                        <Button variant="ghost" size="icon-sm" aria-label="More" title="More" data-testid="matrix-more"><PhDotsThree weight="bold" /></Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-64">
                        <slot name="more" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </GridToolbar>

            <div ref="wrap" v-sticky-head="'box'" class="overflow-auto overscroll-x-contain lg:[--sticky-box-gap:12.5rem]" @keydown="onGridKey">
                <table :class="grouped && 'is-grouped'" class="rm min-w-full border-separate border-spacing-0 text-compact" role="grid" aria-labelledby="matrix-title" :aria-describedby="grouped ? 'matrix-legend' : 'roster-legend'" :aria-busy="loading || undefined">
                    <!-- Platoon scope: the story's plain columns, the weeks under one heading with More at its right. -->
                    <thead v-if="grouped">
                        <tr>
                            <th class="sl" scope="col">Section</th>
                            <th class="num" scope="col">Strength</th>
                            <th class="num" scope="col">RC 30d</th>
                            <th class="num" scope="col">SP 30d</th>
                            <th class="num" scope="col">On LOA</th>
                            <th class="num" scope="col">At risk</th>
                            <th class="wkh" scope="colgroup" :colspan="range.length + 1" data-testid="matrix-weeks-head">
                                <span class="flex items-center gap-2">
                                    <span>SP attended, last {{ range.length }} weeks</span>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button variant="ghost" size="icon-sm" class="sticky right-2 ml-auto text-muted-foreground" aria-label="More" title="More" data-testid="matrix-more">
                                                <PhDotsThree weight="bold" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end" class="w-64">
                                            <DropdownMenuCheckboxItem :model-value="showToolbar" :disabled="filtering" data-testid="matrix-show-filters" @update:model-value="(on) => (filtersOpen = on)">
                                                Filter troopers
                                            </DropdownMenuCheckboxItem>
                                            <DropdownMenuItem :disabled="filtering" data-testid="matrix-expand-all" @select="toggleAll">
                                                <component :is="allExpanded ? PhArrowsInLineVertical : PhArrowsOutLineVertical" />{{ allExpanded ? 'Collapse all' : 'Expand all' }}
                                            </DropdownMenuItem>
                                            <DropdownMenuCheckboxItem v-model="legendOpen" data-testid="matrix-show-legend">Full cell legend</DropdownMenuCheckboxItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Sort troopers</DropdownMenuLabel>
                                            <DropdownMenuRadioGroup v-model="sortKey">
                                                <DropdownMenuRadioItem v-for="(sort, key) in SORT_OPTIONS" :key="key" :value="key" :data-testid="`sort-${key}`">{{ sort.label }}</DropdownMenuRadioItem>
                                            </DropdownMenuRadioGroup>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Weeks shown</DropdownMenuLabel>
                                            <DropdownMenuRadioGroup :model-value="win" @update:model-value="selectWindow">
                                                <DropdownMenuRadioItem value="8" data-testid="window-8">8 weeks</DropdownMenuRadioItem>
                                                <DropdownMenuRadioItem value="20" data-testid="window-20">20 weeks</DropdownMenuRadioItem>
                                            </DropdownMenuRadioGroup>
                                            <template v-if="$slots.more">
                                                <DropdownMenuSeparator />
                                                <slot name="more" />
                                            </template>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </span>
                            </th>
                        </tr>
                    </thead>
                    <thead v-else>
                        <tr>
                            <th class="sl" scope="col">Trooper</th>
                            <th class="st" scope="col" :aria-sort="sortKey === 'status' ? 'descending' : 'none'">
                                <button type="button" class="inline-flex items-center gap-1 hover:text-foreground" title="Sort worst first" data-testid="sort-status-header" @click="sortKey = 'status'">
                                    Status<component :is="sortKey === 'status' ? PhCaretDown : PhCaretUpDown" class="size-3" />
                                </button>
                            </th>
                            <template v-if="wide">
                                <th class="sum sum-rc" scope="col" :aria-sort="sortKey === 'rc' ? 'ascending' : 'none'">
                                    <button type="button" class="ml-auto inline-flex items-center gap-1 hover:text-foreground" title="Sort by RC 30d" @click="sortKey = 'rc'">
                                        RC 30d<component :is="sortKey === 'rc' ? PhCaretDown : PhCaretUpDown" class="size-3" />
                                    </button>
                                </th>
                                <th class="sum sum-sp" scope="col" :aria-sort="sortKey === 'sp' ? 'ascending' : 'none'">
                                    <button type="button" class="ml-auto inline-flex items-center gap-1 hover:text-foreground" title="Sort by SP 30d" @click="sortKey = 'sp'">
                                        SP 30d<component :is="sortKey === 'sp' ? PhCaretDown : PhCaretUpDown" class="size-3" />
                                    </button>
                                </th>
                            </template>
                            <th
                                v-for="(i, k) in range"
                                :key="weeks[i]"
                                scope="col"
                                class="wk"
                                :class="[weeks[i] === currentWeek && 'is-now', k === 0 && 'wk-first', monthTick(i, k) && 'has-tick']"
                                :title="`Week ending ${weekEndTick(weeks[i])} (${weekLabel(weeks[i])})${weeks[i] === currentWeek ? ', this week' : ''}`"
                            >
                                <span class="tick" aria-hidden="true">{{ monthTick(i, k) }}</span>
                                <span class="sr-only">Week ending {{ weekEndTick(weeks[i]) }}</span>
                            </th>
                            <th class="fill" aria-hidden="true" />
                        </tr>
                    </thead>

                    <tbody v-if="loading" aria-hidden="true">
                        <tr v-for="n in 7" :key="n">
                            <td class="sl"><Skeleton class="mb-1.5 h-3.5 w-28" /><Skeleton class="h-3 w-20" /></td>
                            <td class="st"><Skeleton class="h-5 w-20" /></td>
                            <template v-if="wide">
                                <td class="sum sum-rc"><Skeleton class="ml-auto h-3.5 w-8" /></td>
                                <td class="sum sum-sp"><Skeleton class="ml-auto h-3.5 w-8" /></td>
                            </template>
                            <td v-for="(i, k) in range" :key="i" class="wk" :class="k === 0 && 'wk-first'"><Skeleton class="mx-auto h-7 w-[0.8125rem]" /></td>
                            <td class="fill" />
                        </tr>
                    </tbody>

                    <tbody v-else-if="!anyRows">
                        <tr>
                            <td :colspan="columnCount" class="!py-12">
                                <div class="sticky left-0 flex w-[min(100%,calc(100vw-3rem))] flex-col items-center">
                                    <EmptyState :icon="PhMagnifyingGlass" title="No troopers match these filters">
                                        Clear the filters to see everyone in this unit.
                                        <template #action><Button variant="secondary" size="sm" @click="clearAll">Clear filters</Button></template>
                                    </EmptyState>
                                </div>
                            </td>
                        </tr>
                    </tbody>

                    <tbody v-else>
                        <template v-for="row in rows" :key="`${row.kind}-${row.unit?.id ?? row.trooper.id}`">
                            <tr v-if="row.kind === 'label'" class="tr-label">
                                <td class="sl">
                                    <span class="font-medium text-foreground">{{ row.unit.callsign ?? row.unit.name }}</span>
                                    <span v-if="showNicknames && row.unit.label" class="text-muted-foreground" :data-testid="`label-${row.unit.id}`">{{ ' ' }}· {{ row.unit.label }}</span>
                                    <span v-if="row.unit.leader" class="hidden sm:inline">{{ ' ' }}{{ row.unit.leader.displayName }}</span>
                                </td>
                                <td :colspan="columnCount - 1">Headcount {{ row.unit.kpis.strength }}</td>
                            </tr>

                            <tr v-else-if="row.kind === 'section' || row.kind === 'average'" class="group/agg" :class="row.kind === 'average' ? 'tr-avg' : 'tr-agg'" :data-testid="`agg-${row.unit.id}`">
                                <td class="sl" role="rowheader">
                                    <div class="flex items-center gap-1">
                                        <button
                                            v-if="row.kind === 'section'"
                                            type="button"
                                            class="nm-btn min-w-0 flex-1"
                                            data-nav
                                            :data-r="row.r"
                                            data-c="0"
                                            :tabindex="tabFor(row.r, 0)"
                                            :aria-expanded="row.open"
                                            :data-testid="`matrix-toggle-${row.unit.id}`"
                                            :title="grouped ? sectionTitle(row.unit, row.members) : null"
                                            @click="toggle(row.unit.id)"
                                        >
                                            <span class="flex items-center gap-1.5">
                                                <component :is="row.open ? PhCaretDown : PhCaretRight" class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                                <span class="font-medium">{{ row.unit.name }}</span>
                                                <span v-if="row.unit.callsign" class="font-mono text-caption text-muted-foreground">{{ shownCallsign(row.unit.callsign) }}</span>
                                                <span v-if="!grouped && showNicknames && row.unit.label" class="truncate text-caption text-muted-foreground" :data-testid="`label-${row.unit.id}`">· {{ row.unit.label }}</span>
                                                <PracticeSlotMissingIcon :missing="row.unit.practiceSlotMissing ?? false" />
                                            </span>
                                            <span v-if="!grouped" class="block truncate pl-5 text-caption text-muted-foreground">
                                                <template v-if="row.unit.leader">{{ row.unit.leader.displayName }}, </template>{{ row.members.length }} troopers
                                            </span>
                                            <span v-if="!grouped && row.unit.practiceSlot" class="block truncate pl-5 text-caption text-muted-foreground" :data-testid="`matrix-slot-${row.unit.id}`">
                                                Practice {{ slotLabel(row.unit.practiceSlot) }}
                                            </span>
                                        </button>
                                        <span v-else class="nm-btn" data-nav :data-r="row.r" data-c="0" :tabindex="tabFor(row.r, 0)">
                                            <span class="block font-medium">Section average</span>
                                            <span class="block text-caption text-muted-foreground">{{ row.members.length }} troopers</span>
                                        </span>
                                        <Button v-if="row.kind === 'section'" as-child variant="ghost" size="icon-sm" class="flex-none" :class="grouped && 'opacity-0 group-hover/agg:opacity-100 focus-visible:opacity-100'">
                                            <Link :href="`/roster/${row.unit.id}?view=matrix`" :aria-label="`Show ${row.unit.callsign ?? row.unit.name} only`" :title="`Show ${row.unit.callsign ?? row.unit.name} only`">
                                                <PhArrowSquareIn />
                                            </Link>
                                        </Button>
                                    </div>
                                </td>
                                <template v-if="grouped">
                                    <td class="num" :data-testid="`agg-strength-${row.unit.id}`">{{ row.unit.kpis.strength }}</td>
                                    <td class="num">{{ percentLabel(row.unit.kpis.rc) }}</td>
                                    <td class="num">{{ percentLabel(row.unit.kpis.sp) }}</td>
                                    <td class="num">{{ loaNever ? '–' : row.unit.kpis.onLoa }}</td>
                                    <td class="num" :class="row.unit.kpis.atRisk ? 'font-semibold text-destructive' : 'text-muted-foreground'" data-testid="agg-at-risk">{{ row.unit.kpis.atRisk }}</td>
                                    <td v-for="(i, k) in range" :key="i" class="wk sq" :class="k === 0 && 'wk-first'" role="gridcell">
                                        <span
                                            class="cc-focus"
                                            data-nav
                                            :data-r="row.r"
                                            :data-c="k + 1"
                                            :tabindex="tabFor(row.r, k + 1)"
                                            :data-tip="`s:${row.unit.id}:${i}`"
                                            :aria-label="aggregateLabel(row, i)"
                                        >
                                            <span
                                                class="block h-4 w-3 rounded-[2px]"
                                                :class="[heatClass(spShare(row, i)), weeks[i] === currentWeek && 'outline-2 outline-offset-1 outline-primary']"
                                                :data-share="spShare(row, i) ?? ''"
                                            />
                                        </span>
                                    </td>
                                    <td class="fill" />
                                </template>
                                <template v-else>
                                <td class="st text-caption text-muted-foreground" :data-testid="`agg-figures-${row.unit.id}`">
                                    <span class="block">Strength <span class="font-medium text-foreground tabular-nums">{{ row.unit.kpis.strength }}</span></span>
                                    <span class="block">
                                        On LOA <span class="font-medium text-foreground tabular-nums">{{ loaNever ? '–' : row.unit.kpis.onLoa }}</span> · At risk
                                        <span class="font-medium tabular-nums" :class="row.unit.kpis.atRisk ? 'text-destructive' : 'text-foreground'" data-testid="agg-at-risk">{{ row.unit.kpis.atRisk }}</span>
                                    </span>
                                </td>
                                <template v-if="wide">
                                    <td class="sum sum-rc font-medium">{{ percentLabel(row.unit.kpis.rc) }}</td>
                                    <td class="sum sum-sp font-medium">{{ percentLabel(row.unit.kpis.sp) }}</td>
                                </template>
                                <td v-for="(i, k) in range" :key="i" class="wk" :class="[weeks[i] === currentWeek && 'is-now', k === 0 && 'wk-first']" role="gridcell">
                                    <span
                                        class="cc-focus"
                                        data-nav
                                        :data-r="row.r"
                                        :data-c="k + 1"
                                        :tabindex="tabFor(row.r, k + 1)"
                                        :data-tip="`s:${row.unit.id}:${i}`"
                                        :aria-label="aggregateLabel(row, i)"
                                    >
                                        <WeekCell :rc="row.agg[i].rc" :sp="row.agg[i].sp" size="xs" :dim="dimmed(k)" />
                                    </span>
                                </td>
                                <td class="fill" />
                                </template>
                            </tr>

                            <tr
                                v-else
                                class="tr-trooper"
                                :class="[(row.trooper.kpis?.onLoa || row.trooper.departed) && 'is-muted', statuses.get(row.trooper.id).key === 'risk' && 'is-risk']"
                                :data-testid="`matrix-trooper-${row.trooper.id}`"
                                @click="emit('open', row.trooper.id)"
                            >
                                <td class="sl" role="rowheader">
                                    <button
                                        type="button"
                                        class="nm-btn"
                                        :class="row.nested && 'pl-5'"
                                        data-nav
                                        :data-r="row.r"
                                        data-c="0"
                                        :data-open="row.trooper.id"
                                        :tabindex="tabFor(row.r, 0)"
                                        @click.stop="emit('open', row.trooper.id)"
                                    >
                                        <span class="flex items-center gap-1">
                                            <span class="rank">{{ row.trooper.rank }}</span>
                                            <span class="nm-name truncate font-medium">{{ displayName(row.trooper) }}</span>
                                            <PhLockSimple v-if="row.trooper.kpis?.onLoa" class="text-muted-foreground" aria-label="On LOA" />
                                            <MissingIdentityIcon :game="row.trooper.missingGame ?? null" :automatic="row.trooper.missingGameAutomatic !== false" />
                                        </span>
                                        <span v-if="row.trooper.departed" class="block pl-[2.35rem] text-caption text-muted-foreground">Departed</span>
                                    </button>
                                </td>
                                <td class="st" :colspan="grouped ? 5 : 1" :data-status="statuses.get(row.trooper.id).key" data-testid="matrix-status">
                                    <span
                                        v-if="statuses.get(row.trooper.id).key === 'clear' && staffReportsText(row.trooper.staffReports)"
                                        class="block text-micro leading-tight font-medium"
                                        :class="toneClass[staffReportsTone(row.trooper.staffReports)]"
                                        :title="`Staff reports for the last ${row.trooper.staffReports.weeks} finished Cav weeks, in place of RC and SP 30d`"
                                        data-testid="matrix-staff-reports"
                                        >{{ staffReportsText(row.trooper.staffReports) }}</span
                                    >
                                    <span v-else-if="statuses.get(row.trooper.id).key === 'clear'" class="text-caption text-muted-foreground">All clear</span>
                                    <StatusLabel
                                        v-else
                                        :tone="statuses.get(row.trooper.id).tone"
                                        :dashed="statuses.get(row.trooper.id).dashed ?? false"
                                        :hint="statusHint(row.trooper) ?? (statuses.get(row.trooper.id).key === 'risk' ? `Missed ${row.trooper.kpis.missed} of the last 4 section practices` : null)"
                                        :data-testid="statuses.get(row.trooper.id).key === 'risk' ? 'matrix-at-risk' : `matrix-status-${statuses.get(row.trooper.id).key}`"
                                        >{{ statuses.get(row.trooper.id).label }}</StatusLabel
                                    >
                                </td>
                                <template v-if="wide && !grouped">
                                    <td class="sum sum-rc"><template v-if="row.trooper.kpis">{{ percentLabel(row.trooper.kpis.rc) }}</template><NoValue v-else /></td>
                                    <td class="sum sum-sp"><template v-if="row.trooper.kpis">{{ percentLabel(row.trooper.kpis.sp) }}</template><NoValue v-else /></td>
                                </template>
                                <td v-for="(i, k) in range" :key="i" class="wk" :class="[!grouped && weeks[i] === currentWeek && 'is-now', k === 0 && 'wk-first', grouped && 'sq']" role="gridcell">
                                    <span
                                        class="cc-focus"
                                        data-nav
                                        :data-r="row.r"
                                        :data-c="k + 1"
                                        :data-open="row.trooper.id"
                                        :tabindex="tabFor(row.r, k + 1)"
                                        :data-tip="`m:${row.trooper.id}:${i}`"
                                        :aria-label="cellLabel(row.trooper, i)"
                                    >
                                        <WeekCell v-bind="cellProps(row.trooper, i)" :auto="row.trooper.weeks[i]?.source === 'auto'" size="xs" :dim="dimmed(k)" />
                                    </span>
                                </td>
                                <td class="fill" />
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div v-if="!grouped" class="border-t border-border">
                <CellLegend aggregate compact />
            </div>
            <div v-else-if="legendOpen" class="border-t border-border" data-testid="matrix-full-legend">
                <CellLegend aggregate compact />
            </div>
            <FloatingTip :container="wrap" :resolve="resolveTip" />
        </section>
        <p v-if="grouped" id="matrix-legend" class="-mt-2 text-caption text-muted-foreground" data-testid="matrix-hq-note">
            Green 90% and up, light green 75%, amber 60%, red below. Platoon HQ files a staff report instead of a roll call.
        </p>
    </div>
</template>

<style scoped>
.rm th {
    position: sticky;
    top: 0;
    z-index: 3;
    padding: 0.5rem 0.25rem;
    border-bottom: 1px solid var(--border);
    background: var(--card);
    color: var(--muted-foreground);
    font-size: var(--text-micro);
    font-weight: 500;
    text-align: left;
    white-space: nowrap;
}
.rm td {
    padding: 0.3125rem 0.25rem;
    border-bottom: 1px solid color-mix(in oklab, var(--border) 60%, transparent);
    background-color: var(--card);
    white-space: nowrap;
    vertical-align: middle;
}
.rm .sl {
    position: sticky;
    left: 0;
    z-index: 2;
    min-width: 10.5rem;
    max-width: 15rem;
    padding-left: 1rem;
    padding-right: 0.75rem;
    overflow: hidden;
    text-overflow: ellipsis;
    box-shadow: 1px 0 0 var(--border);
}
@media (max-width: 639px) {
    .rm .sl {
        min-width: 8.75rem;
        max-width: 9.5rem;
        padding-left: 0.75rem;
        padding-right: 0.5rem;
    }
}
.rm th.sl {
    z-index: 5;
}
.rm .wk {
    width: 1.0625rem;
    min-width: 1.0625rem;
    padding-left: 0;
    padding-right: 0;
    text-align: center;
}
.rm th.wk {
    font-size: var(--text-micro);
    font-variant-numeric: tabular-nums;
    padding-left: 2px;
    padding-right: 2px;
}
.rm .is-now {
    background-image: linear-gradient(color-mix(in oklab, var(--primary) 9%, transparent), color-mix(in oklab, var(--primary) 9%, transparent));
    box-shadow:
        inset 1.5px 0 0 var(--primary),
        inset -1.5px 0 0 var(--primary);
}
.rm th.is-now {
    color: var(--foreground);
    font-weight: 600;
    box-shadow:
        inset 1.5px 0 0 var(--primary),
        inset -1.5px 0 0 var(--primary),
        inset 0 1.5px 0 var(--primary);
}
.rm tbody tr:last-child td.is-now {
    box-shadow:
        inset 1.5px 0 0 var(--primary),
        inset -1.5px 0 0 var(--primary),
        inset 0 -1.5px 0 var(--primary);
}
.rm .st {
    min-width: 9.5rem;
    padding-left: 0.5rem;
    padding-right: 0.75rem;
}
.rm .sum {
    box-sizing: border-box;
    width: 4.25rem;
    min-width: 4.25rem;
    padding-right: 0.625rem;
    text-align: right;
    font-variant-numeric: tabular-nums;
}
.rm .wk-first {
    padding-left: 0.5rem;
}
/* Platoon scope (the story's "sections as rows"): plain number columns, rows on the card, a trooper's status spanning
   the five numbers, one small square per week. Nothing pinned but the section name. */
.rm .num {
    padding-left: 0.75rem;
    padding-right: 0.75rem;
    text-align: right;
    font-variant-numeric: tabular-nums;
}
.rm.is-grouped th {
    font-size: var(--text-caption);
    font-weight: 600;
    padding-top: 0.625rem;
    padding-bottom: 0.625rem;
}
.rm.is-grouped td {
    padding-top: 0.5rem;
    padding-bottom: 0.5rem;
}
.rm.is-grouped .sl {
    padding-left: 0.75rem;
}
.rm.is-grouped .wkh {
    padding-left: 0.75rem;
    padding-right: 0.5rem;
}
.rm.is-grouped .wk.sq {
    padding-left: 1.5px;
    padding-right: 1.5px;
}
.rm.is-grouped .wk-first {
    padding-left: 0.75rem;
}
.rm.is-grouped .tr-agg td {
    background-color: var(--card);
}
.rm.is-grouped .tr-agg:hover td {
    background-color: var(--accent);
}
.rm.is-grouped .tr-trooper td {
    background-color: color-mix(in oklab, var(--muted) 25%, var(--card));
}
.rm.is-grouped .tr-trooper .nm-btn {
    padding-left: 2rem;
}
.rm.is-grouped .st {
    position: static;
    width: auto;
    min-width: 0;
    max-width: none;
    box-shadow: none;
}

/* From md the trooper, the status and RC and SP 30d stay pinned while the weeks scroll under them, so opening on this
   week (scrolled to the right) never hides who is at risk. Fixed widths, so each pinned column knows where it starts. */
@media (min-width: 768px) {
    .rm .sl {
        box-sizing: border-box;
        width: 13rem;
        min-width: 13rem;
        max-width: 13rem;
    }
    .rm .st,
    .rm .sum-rc,
    .rm .sum-sp {
        position: sticky;
        z-index: 2;
    }
    .rm th.st,
    .rm th.sum-rc,
    .rm th.sum-sp {
        z-index: 5;
    }
    .rm .st {
        box-sizing: border-box;
        left: 13rem;
        width: 10.5rem;
        min-width: 10.5rem;
        max-width: 10.5rem;
        box-shadow: 1px 0 0 var(--border);
    }
    .rm .sum-rc {
        left: 23.5rem;
    }
    .rm .sum-sp {
        left: 27.75rem;
        box-shadow: 1px 0 0 var(--border);
    }
}
.rm th.wk {
    text-align: left;
    overflow: visible;
}
/* A month name runs over the next weeks' headers rather than widening its own column, above them. */
.rm th.wk.has-tick {
    z-index: 4;
}
.rm th.wk .tick {
    position: absolute;
    left: 2px;
    top: 50%;
    transform: translateY(-50%);
}
/* Takes the width the weeks leave, so the cells stay their picked size rather than stretching across the card. */
.rm .fill {
    width: 100%;
    padding: 0;
}
.rm .is-risk td {
    background-color: color-mix(in oklab, var(--destructive) 8%, var(--card));
}
.rm .tr-trooper {
    cursor: pointer;
}
.rm .tr-trooper:hover td {
    background-color: var(--accent);
}
.rm .tr-agg td,
.rm .tr-avg td {
    background-color: var(--muted);
    border-bottom-color: var(--border);
}
.rm .tr-agg:hover td {
    background-color: var(--accent);
}
.rm .tr-label td {
    padding-top: 0.75rem;
    padding-bottom: 0.375rem;
    background-color: var(--background);
    color: var(--muted-foreground);
    font-size: var(--text-caption);
}
.rm .is-muted .nm-name {
    color: var(--muted-foreground);
}
.nm-btn {
    display: block;
    width: 100%;
    border-radius: 4px;
    text-align: left;
}
.rank {
    display: inline-block;
    min-width: 2.1rem;
    color: var(--muted-foreground);
    font-size: var(--text-micro);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}
.cc-focus {
    display: inline-flex;
    border-radius: 4px;
}
.cc-focus:focus-visible,
.nm-btn:focus-visible {
    outline: 2px solid var(--ring);
    outline-offset: 2px;
}
</style>
