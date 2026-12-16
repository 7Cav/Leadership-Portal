<script setup>
import { shownCallsign } from '@/lib/callsign';
import { computed, nextTick, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { PhCaretDown, PhCaretRight, PhChecks, PhDownloadSimple, PhTreeStructure } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import EmptyState from '@/components/EmptyState.vue';
import Guidon from '@/components/Guidon.vue';
import { copyText } from '@/lib/clipboard';
import { weekLabel, weekPhrase } from '@/lib/forumDate';
import WeekHeading from '@/components/week/WeekHeading.vue';
import {
    defaultExpanded,
    displayStatus,
    indexTree,
    outlineLine,
    progress as progressOf,
    reminderText,
    STATUS,
    statusLabel,
    TYPE_LABEL,
    unitLabel,
    visibleRows,
} from '@/lib/reportRollup';
import RollupReport from './RollupReport.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import DemoHistoryNotice from '@/components/DemoHistoryNotice.vue';
import RecordFlyout from '@/components/patterns/RecordFlyout.vue';

// The command roll-up (Story 5.8; the picked Epic 5 briefing outline since Story 10.16): the chain of the viewer's scope
// as an outline that says in words what each unit is waiting on, or when it sent and its key figures, with its status
// label. It keeps the treegrid's keyboard model (arrows move, expand and collapse; Enter opens). Opening a unit shows its
// report in the record flyout. Read-only: every unit links to its own report screen (`reports.show`) for composing and
// sending.
const props = defineProps({
    // `{ start, reportDue, isCurrent, options: ['YYYY-MM-DD', ...] }`, newest first.
    week: { type: Object, required: true },
    // Demo history is held in the portal (#115): a notice says the figures include it (11DEC26).
    demoHistory: { type: Boolean, default: false },
    // The unit in the URL (`/reports/{unit}`), or null for the viewer's whole scope.
    scopeUnitId: { type: Number, default: null },
    // The guidon of the one unit the chain starts from (or the nearest one above it) and its designation; null for none.
    guidon: { type: Object, default: null },
    guidonUnit: { type: String, default: null },
    // The chain, one tree per top unit of the scope (ReportRollupController::present).
    roots: { type: Array, required: true },
});

const byId = computed(() => indexTree(props.roots));
const expanded = ref(defaultExpanded(props.roots));
// The briefing shows the whole chain, sent units included (Story 10.16 story match).
const filter = ref('all');
const selectedId = ref(props.roots[0]?.id ?? null);
const focusedId = ref(selectedId.value);
const flyoutOpen = ref(false);
const treeEl = ref(null);

const rows = computed(() => visibleRows(props.roots, { expanded: expanded.value, filter: filter.value }));
const selected = computed(() => byId.value.get(selectedId.value)?.node ?? null);
const progress = computed(() => progressOf(props.roots));

const scopeName = computed(() => (props.roots.length === 1 ? unitLabel(props.roots[0]) : null));
const weekKey = computed(() => props.week.start.slice(0, 10));

// A new visit (another week or unit) brings a new chain: reset the view onto it.
watch(
    () => props.roots,
    (roots) => {
        expanded.value = defaultExpanded(roots);
        filter.value = 'all';
        // Keep the selection only while its row is on screen under the reset filter.
        const kept = byId.value.get(selectedId.value)?.node;
        if (!kept || (filter.value === 'open' && !kept.open)) selectedId.value = roots[0]?.id ?? null;
        focusedId.value = selectedId.value;
    },
);

// Keep the roving tab stop on a row that is on screen.
watch(rows, (list) => {
    if (!list.some((row) => row.node.id === focusedId.value)) focusedId.value = list[0]?.node.id ?? null;
});

function goToWeek(date) {
    const path = props.scopeUnitId === null ? '/reports' : `/reports/${props.scopeUnitId}`;
    router.get(path, date === props.week.options[0] ? {} : { week: date }, { preserveScroll: true });
}

// ── Selection and the treegrid's keyboard model (WAI-ARIA treegrid, row focus) ──
function select(id) {
    selectedId.value = id;
    focusedId.value = id;
    revealAncestors(id);
    flyoutOpen.value = true;
}

function revealAncestors(id) {
    let parentId = byId.value.get(id)?.parentId ?? null;
    const next = new Set(expanded.value);
    while (parentId !== null) {
        next.add(parentId);
        parentId = byId.value.get(parentId)?.parentId ?? null;
    }
    expanded.value = next;
    if (filter.value === 'open' && !byId.value.get(id)?.node.open) filter.value = 'all';
}

function toggle(id, open = !expanded.value.has(id)) {
    const next = new Set(expanded.value);
    if (open) next.add(id);
    else next.delete(id);
    expanded.value = next;
}

async function focusRow(id) {
    focusedId.value = id;
    await nextTick();
    treeEl.value?.querySelector(`[data-row-id="${id}"]`)?.focus();
}

function onKeydown(event, row) {
    const list = rows.value;
    const index = list.findIndex((candidate) => candidate.node.id === row.node.id);
    const move = (target) => target && focusRow(target.node.id);

    switch (event.key) {
        case 'ArrowDown':
            move(list[index + 1]);
            break;
        case 'ArrowUp':
            move(list[index - 1]);
            break;
        case 'Home':
            move(list[0]);
            break;
        case 'End':
            move(list[list.length - 1]);
            break;
        case 'ArrowRight':
            if (!row.hasChildren) return;
            if (!row.expanded) toggle(row.node.id, true);
            else move(list[index + 1]?.parentId === row.node.id ? list[index + 1] : null);
            break;
        case 'ArrowLeft':
            if (row.hasChildren && row.expanded) toggle(row.node.id, false);
            else if (row.parentId !== null) focusRow(row.parentId);
            else return;
            break;
        case 'Enter':
        case ' ':
            select(row.node.id);
            break;
        default:
            return;
    }
    event.preventDefault();
}

// ── Copy reminder: there is no messaging integration, so the reviewer pastes it themselves ──
async function copyReminder(node) {
    const text = reminderText(node, { weekStart: props.week.start, reportDue: props.week.reportDue, origin: window.location.origin });

    await copyText(text, 'Reminder copied', {
        description: `${unitLabel(node)}, ${weekPhrase(props.week.start)}. Paste it to the leader.`,
        failed: 'Could not copy the reminder',
        fallback: 'Open the report and send the leader its link instead.',
    });
}

// The briefing's outline (epic5/VBBriefing.vue, the roll-up): the top unit is a header (px-5 py-4); each unit with units
// under it is a ruled row with a caret (py-3); a section sits under its parent's name (py-2, no rule), its group closing
// with a little air. One caret (size-4 and gap-3, 1.75rem) per level.
// On a phone a level steps in 1rem, not 1.75rem, so a section five levels down keeps room for its name (13DEC26): the
// steps go to CSS as a count and the row's padding (INDENT) turns them into a width per screen size.
function indent(row) {
    const offset = props.roots.length > 1 ? 1 : 0;
    return row.level === 1 ? 0 : offset + row.level - 2;
}
const INDENT = 'pl-[calc(1rem+var(--steps)*1rem)] sm:pl-[calc(1.25rem+var(--steps)*1.75rem)]';

function rowClass(row, next) {
    if (row.level === 1) return 'py-4 border-t border-border first:border-t-0';
    if (row.hasChildren || row.level === 2) return 'py-3 border-t border-border';
    // The last section of its group: the briefing's list closes with pb-2.
    return ['py-2', !next || next.level < row.level || next.hasChildren ? 'mb-2' : ''];
}
</script>

<template>
    <Head :title="`Reports · ${scopeName ?? '7Cav'} · 7Cav Leadership Portal`" />

    <div>
        <PageHeader title="Command roll-up">
            <template v-if="guidon" #title-suffix>
                <Guidon :design="guidon" :height="28" :alt="`Guidon of ${guidonUnit}`" class="ml-3 inline-block align-[-6px]" />
            </template>
            <template #meta><WeekHeading :week="week.start" /> · a unit reports once everything under it has sent</template>
            <template #actions>
                <!-- The briefing's plain week picker ("Week of Sat 5 Dec"): every week, this one first. -->
                <label for="week-select" class="sr-only">Week</label>
                <NativeSelect
                    id="week-select"
                    class="h-8 w-auto border-transparent bg-transparent text-compact font-medium shadow-none hover:bg-muted"
                    :model-value="weekKey"
                    data-testid="week-select"
                    @update:model-value="goToWeek"
                >
                    <NativeSelectOption v-for="(option, index) in week.options" :key="option" :value="option">
                        {{ index === 0 ? `This week, ${weekLabel(option)}` : weekLabel(option) }}
                    </NativeSelectOption>
                </NativeSelect>
                <Button v-if="roots.length === 1" variant="ghost" size="sm" as-child>
                    <a :href="`/reports/${roots[0].id}/export?week=${weekKey}`" download data-testid="rollup-export"><PhDownloadSimple aria-hidden="true" />Download CSV</a>
                </Button>
            </template>
            <template v-if="roots.length" #details>
                <!-- The briefing draws no summary bar: the outline is the state. Screen readers still get it in one line. -->
                <span id="progress-label" class="sr-only" data-testid="progress-label">{{ progress.label }}</span>
            </template>
            <template v-if="demoHistory" #notice><DemoHistoryNotice /></template>
        </PageHeader>

        <div class="max-w-[880px]">
            <EmptyState v-if="!roots.length" :icon="PhTreeStructure" title="No units in your scope yet" class="rounded-xl border border-border py-14">
                Reports show here for the units you lead or hold a staff grant over. If that should include a unit, ask an Admin to check your billet
                mapping or staff grants.
            </EmptyState>

            <template v-else>
                <section class="overflow-hidden rounded-md border border-border bg-card" aria-label="Command roll-up">
                    <EmptyState v-if="!rows.length" :icon="PhChecks" title="Every report in this chain is sent" class="py-12">
                        Nothing is waiting this week.
                        <Button variant="secondary" size="sm" class="mt-3" @click="filter = 'all'">Show all reports</Button>
                    </EmptyState>

                    <div v-else ref="treeEl" role="treegrid" :aria-label="`Report roll-up for ${scopeName ?? 'your scope'}`" aria-readonly="true">
                        <div
                            v-for="(row, index) in rows"
                            :key="row.node.id"
                            role="row"
                            class="ol-row group flex cursor-pointer items-center gap-3 pr-3 outline-none sm:pr-5 hover:bg-muted/40 focus-visible:shadow-[inset_0_0_0_2px_var(--ring)] aria-selected:bg-accent"
                            :class="[rowClass(row, rows[index + 1]), INDENT]"
                            :style="{ '--steps': indent(row) }"
                            :data-row-id="row.node.id"
                            :data-level="row.level"
                            :aria-level="row.level"
                            :aria-expanded="row.hasChildren ? row.expanded : undefined"
                            :aria-selected="selectedId === row.node.id && flyoutOpen"
                            :tabindex="focusedId === row.node.id ? 0 : -1"
                            @click="select(row.node.id)"
                            @focus="focusedId = row.node.id"
                            @keydown="onKeydown($event, row)"
                        >
                            <div role="gridcell" class="flex min-w-0 flex-1 items-center gap-3">
                                <!-- The top unit is the outline's header: no caret unless the scope has several. -->
                                <button
                                    v-if="row.hasChildren && (row.level > 1 || roots.length > 1)"
                                    type="button"
                                    tabindex="-1"
                                    class="grid size-4 flex-none place-items-center text-muted-foreground hover:text-foreground"
                                    :aria-label="`${row.expanded ? 'Collapse' : 'Expand'} ${unitLabel(row.node)}`"
                                    :aria-expanded="row.expanded"
                                    @click.stop="toggle(row.node.id)"
                                >
                                    <component :is="row.expanded ? PhCaretDown : PhCaretRight" class="size-4" aria-hidden="true" />
                                </button>
                                <span class="min-w-0 flex-1">
                                    <span :class="row.level === 1 ? 'text-section font-semibold' : row.hasChildren ? 'font-semibold' : 'font-medium group-hover:underline'">{{ row.node.name }}</span>
                                    <span v-if="row.node.callsign" class="ml-2 font-mono text-caption font-normal whitespace-nowrap text-muted-foreground" data-testid="outline-callsign">{{ shownCallsign(row.node.callsign) }}</span>
                                    <!-- A sent snapshot this row depends on cannot be read: no numbers, never a plausible zero. -->
                                    <span v-if="!row.node.kpis && !row.node.coverage?.missing?.length" class="block text-caption text-warning" data-testid="kpis-unavailable">
                                        Figures unavailable: a sent report below cannot be read
                                    </span>
                                    <span
                                        v-else
                                        class="block text-muted-foreground tabular-nums sm:truncate"
                                        :class="row.level === 1 ? 'text-body' : 'text-caption'"
                                        :title="outlineLine(row.node, byId, { summary: row.level === 1 })"
                                        data-testid="outline-line"
                                        >{{ outlineLine(row.node, byId, { summary: row.level === 1 }) }}</span
                                    >
                                </span>
                            </div>
                            <div role="gridcell" class="flex flex-none items-center gap-2">
                                <StatusLabel v-bind="statusLabel(displayStatus(row.node))" :data-status="displayStatus(row.node)">{{ STATUS[displayStatus(row.node)].label }}</StatusLabel>
                            </div>
                        </div>
                    </div>
                </section>

                <p class="mt-3 text-caption text-muted-foreground">
                    A unit's figures come from the sent reports below it only. Live drafts never stand in for them.
                </p>
            </template>
        </div>

        <RecordFlyout
            v-model:open="flyoutOpen"
            :title="selected ? unitLabel(selected) : 'Report'"
            :kind="selected ? `${TYPE_LABEL[selected.type] ?? 'Unit'} report, ${weekPhrase(week.start)}` : null"
        >
            <RollupReport v-if="selected" :node="selected" :by-id="byId" :week="week" @select="select" @copy-reminder="copyReminder" />
        </RecordFlyout>
    </div>
</template>
