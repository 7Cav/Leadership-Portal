<script setup>
import { slotLabel } from '@/lib/practiceSlot';
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhCaretDown, PhCaretRight, PhCaretUp, PhCheck, PhCircleDashed, PhHourglassMedium, PhPencilSimple, PhUsersThree } from '@phosphor-icons/vue';
import { percent } from '@/lib/report';
import EmptyState from '@/components/EmptyState.vue';
import Guidon from '@/components/Guidon.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';

// The units under the viewer's scope on Home (Story 5.11; the picked Epic 5 briefing since Story 10.15): one row per
// direct subordinate with its guidon, its KPIs in words and its report status, each row drilling through to the unit's
// report. Sortable by the same keys the table had. Values and the sent/draft/holding semantics come from the server (the
// shared KPI pieces and the roll-up, AD-13, AD-21); nothing is derived here beyond turning a ratio into a percent.
const props = defineProps({
    units: { type: Array, required: true },
});

const SORTS = [
    { key: 'designation', label: 'Unit' },
    { key: 'strength', label: 'Strength' },
    { key: 'rc', label: 'RC %' },
    { key: 'sp', label: 'SP %' },
    { key: 'atRisk', label: 'At risk' },
    { key: 'onLoa', label: 'On LOA' },
    { key: 'status', label: 'Report' },
];

// What the status label says: a unit still waiting on its children is "Holding" however its own report stands, matching
// the roll-up navigator.
function statusOf(unit) {
    if (unit.holding) return { key: 'holding', label: 'Holding', tone: 'warn', icon: PhHourglassMedium, rank: 0 };
    if (unit.status === 'draft') return { key: 'draft', label: 'Draft', tone: 'info', icon: PhPencilSimple, rank: 1 };
    if (unit.status === 'not_started') return { key: 'not_started', label: 'Not started', tone: 'neutral', icon: PhCircleDashed, rank: 2, dashed: true };

    return { key: 'sent', label: 'Sent', tone: 'good', icon: PhCheck, rank: 3 };
}

const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;

// The KPIs as one line of words: "21 troopers · RC 80% · SP 79% · 3 at risk", and on LOA when anyone is.
function kpiWords(kpis, rc, sp) {
    return [plural(kpis.strength, 'trooper'), rc === null ? 'no RC yet' : `RC ${rc}%`, sp === null ? 'no SP yet' : `SP ${sp}%`, `${kpis.atRisk} at risk`, kpis.onLoa ? `${kpis.onLoa} on LOA` : null]
        .filter(Boolean)
        .join(' · ');
}

const rows = computed(() =>
    props.units.map((unit) => {
        const rc = percent(unit.kpis?.rc);
        const sp = percent(unit.kpis?.sp);

        return { unit, rc, sp, status: statusOf(unit), words: unit.kpis ? kpiWords(unit.kpis, rc, sp) : null };
    }),
);

const sort = ref({ key: null, dir: 1 });

function value(row, key) {
    if (key === 'designation') return row.unit.designation;
    if (key === 'rc' || key === 'sp') return row[key];
    if (key === 'status') return row.status.rank;

    return row.unit.kpis?.[key] ?? null;
}

// A rate with nothing eligible has no value and sorts last either way, never as 0%.
const sorted = computed(() => {
    const { key, dir } = sort.value;
    if (!key) return rows.value;

    return [...rows.value].sort((a, b) => {
        const [x, y] = [value(a, key), value(b, key)];
        if (x === null || y === null) return (x === null) - (y === null);

        return (typeof x === 'string' ? x.localeCompare(y, undefined, { numeric: true }) : x - y) * dir;
    });
});

function sortBy(key) {
    sort.value = { key, dir: sort.value.key === key ? -sort.value.dir : 1 };
}

const sortState = (key) => (sort.value.key === key ? (sort.value.dir > 0 ? 'ascending' : 'descending') : 'none');

// A single section is the viewer's own: there is nothing subordinate to compare.
const own = computed(() => props.units.length === 1 && props.units[0].type === 'section');

// "Platoons", "Sections": the heading names what the rows are when they are all one kind.
const TITLES = { battalion: 'Battalions', company: 'Companies', platoon: 'Platoons', section: 'Sections', group: 'Groups' };
const title = computed(() => {
    if (own.value) return 'Your section';
    const types = new Set(props.units.map((unit) => unit.type));

    return types.size === 1 ? (TITLES[[...types][0]] ?? 'Units') : 'Units';
});
</script>

<template>
    <section aria-labelledby="units-title" data-testid="subordinate-units">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2">
            <h2 id="units-title" class="text-[16px] font-semibold">{{ title }}</h2>
            <div v-if="units.length > 1" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px] text-muted-foreground" role="group" aria-label="Sort units by">
                <span aria-hidden="true">Sort</span>
                <button
                    v-for="option in SORTS"
                    :key="option.key"
                    type="button"
                    class="inline-flex items-center gap-0.5 rounded-sm hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    :class="{ 'font-medium text-foreground': sort.key === option.key }"
                    :aria-pressed="sort.key === option.key ? 'true' : 'false'"
                    :data-sort="option.key"
                    :data-sort-state="sortState(option.key)"
                    @click="sortBy(option.key)"
                >
                    {{ option.label }}
                    <component :is="sort.dir > 0 ? PhCaretUp : PhCaretDown" v-if="sort.key === option.key" class="size-3" aria-hidden="true" />
                    <span v-if="sort.key === option.key" class="sr-only">, {{ sortState(option.key) }}</span>
                </button>
            </div>
        </div>

        <EmptyState v-if="!units.length" :icon="PhUsersThree" title="No units in your scope yet" class="rounded-md border border-border bg-card py-10" data-testid="no-units">
            The units under your command, with their KPIs and report status, are compared here once one is assigned to you.
        </EmptyState>

        <template v-else>
            <ul class="divide-y divide-border border-y border-border">
                <li v-for="row in sorted" :key="row.unit.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 hover:bg-muted/40" :data-unit="row.unit.id">
                    <span class="flex min-w-0 items-center gap-3 sm:w-[220px]">
                        <Guidon v-if="row.unit.guidon" :design="row.unit.guidon" :height="18" class="shrink-0" />
                        <span class="min-w-0">
                            <Link
                                :href="row.unit.href"
                                class="font-medium underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                :aria-label="`${row.unit.name}, ${row.unit.designation}`"
                            >
                                {{ row.unit.name }}
                            </Link>
                            <span class="ml-1.5 font-mono text-[12px] text-muted-foreground">{{ row.unit.designation }}</span>
                            <span v-if="row.unit.practiceSlot" class="block text-xs text-muted-foreground" :data-testid="`practice-slot-${row.unit.id}`">
                                Practice {{ slotLabel(row.unit.practiceSlot) }}
                            </span>
                        </span>
                    </span>
                    <!-- A sent snapshot that cannot be read: no numbers, never a plausible zero. -->
                    <span v-if="!row.unit.kpis" class="min-w-0 flex-1 text-warning" data-testid="kpis-unavailable">Unavailable: the sent snapshot cannot be read</span>
                    <span v-else class="min-w-0 flex-1 text-muted-foreground tabular-nums" :data-testid="`unit-kpis-${row.unit.id}`">{{ row.words }}</span>
                    <Link
                        :href="`/roster/${row.unit.id}?view=strength`"
                        class="text-xs text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
                        :data-testid="`strength-link-${row.unit.id}`"
                        :aria-label="`${row.unit.designation} strength trends`"
                    >
                        Strength trends
                    </Link>
                    <span class="inline-flex items-center gap-2 whitespace-nowrap">
                        <span v-if="row.unit.coverage" class="text-xs text-muted-foreground tabular-nums">{{ row.unit.coverage.sent }} of {{ row.unit.coverage.of }} sent</span>
                        <StatusLabel :tone="row.status.tone" :icon="row.status.icon" :dashed="!!row.status.dashed" :data-status="row.status.key">{{ row.status.label }}</StatusLabel>
                    </span>
                    <Link :href="row.unit.href" class="text-muted-foreground hover:text-foreground" :aria-label="`Open the ${row.unit.designation} report`">
                        <PhCaretRight class="size-3.5" aria-hidden="true" />
                    </Link>
                </li>
            </ul>
            <p class="mt-2 text-xs text-muted-foreground">Sent reports show their frozen figures; the rest are live. Select a unit to open its report.</p>
        </template>
    </section>
</template>
