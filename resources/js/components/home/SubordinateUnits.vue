<script setup>
import { slotLabel } from '@/lib/practiceSlot';
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhCaretRight, PhCheck, PhCircleDashed, PhHourglassMedium, PhPencilSimple, PhUsersThree } from '@phosphor-icons/vue';
import { percent } from '@/lib/report';
import EmptyState from '@/components/EmptyState.vue';
import Guidon from '@/components/Guidon.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';

// The units under the viewer's scope on Home (Story 5.11; the picked Epic 5 briefing since Story 10.15): one row per
// direct subordinate with its guidon, its KPIs in words and its report status, each row drilling through to the unit's
// report, and nothing more, as the story draws them: the strength trends are the roster's Strength tab, and how many
// children have sent is on the roll-up. Values and the sent/draft/holding semantics come from the server (the
// shared KPI pieces and the roll-up, AD-13, AD-21); nothing is derived here beyond turning a ratio into a percent.
const props = defineProps({
    units: { type: Array, required: true },
});

// What the status label says: a unit still waiting on its children is "Holding" however its own report stands, matching
// the roll-up navigator.
function statusOf(unit) {
    if (unit.holding) return { key: 'holding', label: 'Holding', tone: 'warn', icon: PhHourglassMedium };
    if (unit.status === 'draft') return { key: 'draft', label: 'Draft', tone: 'info', icon: PhPencilSimple };
    if (unit.status === 'not_started') return { key: 'not_started', label: 'Not started', tone: 'neutral', icon: PhCircleDashed, dashed: true };

    return { key: 'sent', label: 'Sent', tone: 'good', icon: PhCheck };
}

// The KPIs as one line of words: "21 in sections · RC 80% · SP 79% · 3 at risk", and on LOA when anyone is. The count is
// the measured strength, the troopers on a section's roll call, so it says so: the roster's figure counts HQ staff too
// and is larger (11DEC26).
function kpiWords(kpis, rc, sp) {
    return [`${kpis.strength} in sections`, rc === null ? 'no RC yet' : `RC ${rc}%`, sp === null ? 'no SP yet' : `SP ${sp}%`, `${kpis.atRisk} at risk`, kpis.onLoa ? `${kpis.onLoa} on LOA` : null]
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
        <h2 id="units-title" class="mb-3 text-section font-semibold">{{ title }}</h2>

        <EmptyState v-if="!units.length" :icon="PhUsersThree" title="No units in your scope yet" class="rounded-md border border-border bg-card py-10" data-testid="no-units">
            The units under your command, with their KPIs and report status, are compared here once one is assigned to you.
        </EmptyState>

        <ul v-else class="divide-y divide-border border-y border-border">
            <!-- On a phone the row stacks: the unit, its status and the caret on top, its KPIs on a full-width line below (the
                 words squeezed into a column a few words wide beside a long unit name, 13DEC26). From sm up, one line. -->
                <li
                    v-for="row in rows"
                    :key="row.unit.id"
                    class="grid grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-x-3 gap-y-1 py-3 hover:bg-muted/40 sm:flex sm:gap-x-4"
                    :data-unit="row.unit.id"
                >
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
                        <span class="ml-1.5 font-mono text-caption text-muted-foreground">{{ row.unit.designation }}</span>
                        <span v-if="row.unit.practiceSlot" class="block text-caption text-muted-foreground" :data-testid="`practice-slot-${row.unit.id}`">
                            Practice {{ slotLabel(row.unit.practiceSlot) }}
                        </span>
                    </span>
                </span>
                <!-- A sent snapshot that cannot be read: no numbers, never a plausible zero. -->
                <span v-if="!row.unit.kpis" class="order-last col-span-full min-w-0 flex-1 text-warning sm:order-none" data-testid="kpis-unavailable">Unavailable: the sent snapshot cannot be read</span>
                <span v-else class="order-last col-span-full min-w-0 flex-1 text-muted-foreground tabular-nums sm:order-none" :data-testid="`unit-kpis-${row.unit.id}`">{{ row.words }}</span>
                <StatusLabel :tone="row.status.tone" :icon="row.status.icon" :dashed="!!row.status.dashed" :data-status="row.status.key">{{ row.status.label }}</StatusLabel>
                <Link
                        :href="row.unit.href"
                        class="-my-3 -mr-2 inline-flex size-11 items-center justify-center text-muted-foreground hover:text-foreground sm:m-0 sm:size-auto"
                        :aria-label="`Open the ${row.unit.designation} report`"
                    >
                    <PhCaretRight class="size-3.5" aria-hidden="true" />
                </Link>
            </li>
        </ul>
    </section>
</template>
