<script setup>
import { computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { NativeSelect } from '@/components/ui/native-select';
import Figure from '@/components/patterns/Figure.vue';
import FiguresRow from '@/components/patterns/FiguresRow.vue';
import Sparkline from '@/components/patterns/Sparkline.vue';
import { weekEnding, weekLabel } from '@/lib/forumDate';
import { percent } from '@/lib/report';

// How an HQ's unit stood in one Cav week, beside its staff reports: SP and roll call over the KPI window (the numbers
// Home and the roster show), headcount against how many are in roll call, at risk, and how many of the HQ's staff kept
// to the one practice rule, each with the last 8 weeks as a sparkline. The server computes all of it.
const props = defineProps({
    // `{ unit: { id, label }, week, sp, rc, headcount, inRollcall, atRisk, staff: { met, total },
    // trend: [{ week, sp, rc, headcount, inRollcall, atRisk }], hqs?: [{ id, label }] }`. `sp` and `rc` are
    // `{ numerator, denominator }`, rounded as the report rounds them; a trend week's `rc` is null when not known.
    health: { type: Object, required: true },
    // On the overview: the link to show another HQ's health, given its id. Absent on a single report.
    hqHref: { type: Function, default: null },
    // `section`: on a single report, read under it as a document (Story 10.18, variant B): the heading over the strip,
    // not in a card of its own.
    variant: { type: String, default: 'card', validator: (value) => ['card', 'section'].includes(value) },
});

// A long list of HQs (an Admin reads 40 and more) is a picker, not rows of chips (live review 11DEC26).
const MAX_CHIPS = 8;
const picker = computed(() => (props.health.hqs?.length ?? 0) > MAX_CHIPS);
const pickHq = (id) => router.visit(props.hqHref(Number(id)), { preserveScroll: true });

const trend = computed(() => props.health.trend ?? []);
// The weeks the sparklines cover, in the house date style: `Last 8 weeks, 12SEP26 to 13NOV26`.
const span = computed(() => {
    const weeks = trend.value;
    if (!weeks.length) return '';
    const from = weekLabel(weeks[0].week).split(' to ')[0];
    const to = weekEnding(weeks[weeks.length - 1].week);

    return `Figures for this week; lines over the ${weeks.length === 1 ? 'last week' : `last ${weeks.length} weeks`}, ${from} to ${to}`;
});

const withUnit = (value, unit) => (value === null || value === undefined ? null : `${value}${unit ?? ''}`);

const tiles = computed(() => [
    {
        key: 'sp',
        label: 'SP attendance',
        value: percent(props.health.sp),
        unit: '%',
        series: trend.value.map((p) => percent(p.sp)),
        domain: [0, 100],
        color: 'var(--muted-foreground)',
    },
    {
        key: 'rc',
        label: 'Roll call',
        value: percent(props.health.rc),
        unit: '%',
        series: trend.value.map((p) => percent(p.rc)),
        domain: [0, 100],
        color: 'var(--muted-foreground)',
    },
    {
        key: 'strength',
        label: 'In roll call',
        value: props.health.inRollcall,
        unit: props.health.headcount === null || props.health.headcount === undefined ? '' : ` of ${props.health.headcount}`,
        series: trend.value.map((p) => p.inRollcall),
        color: 'var(--muted-foreground)',
    },
    {
        key: 'atRisk',
        label: 'At risk',
        value: props.health.atRisk,
        unit: '',
        series: trend.value.map((p) => p.atRisk),
        color: 'var(--muted-foreground)',
        warn: props.health.atRisk > 0,
    },
]);

const staffMet = computed(() => props.health.staff ?? { met: 0, total: 0 });

function spoken(tile) {
    const known = tile.series.map((v, i) => (v === null || v === undefined ? null : `${weekLabel(trend.value[i].week)} ${v}${tile.unit === '%' ? '%' : ''}`));

    return `${tile.label} by week: ${known.map((v) => v ?? 'no data').join(', ')}`;
}
</script>

<template>
    <section
        class="@container text-body"
        :class="variant === 'card' ? 'overflow-hidden rounded-md border border-border bg-card' : ''"
        :aria-label="`${health.unit.label} this week`"
        data-testid="staff-hq-health"
    >
        <header class="flex flex-wrap items-center gap-x-3 gap-y-1" :class="variant === 'card' ? 'border-b border-border px-4 py-2.5' : 'mb-2'">
            <h2 class="font-semibold" :class="variant === 'card' ? 'text-body' : 'text-section'">{{ health.unit.label }}</h2>
            <p class="text-caption text-muted-foreground">{{ span }}</p>
            <label v-if="hqHref && picker" class="flex items-center gap-2 text-caption text-muted-foreground sm:ml-auto">
                Show
                <NativeSelect :model-value="String(health.unit.id)" class="h-8 w-56 text-compact" aria-label="Show the health of" data-testid="health-hq-picker" @update:model-value="pickHq">
                    <option v-for="hq in health.hqs" :key="hq.id" :value="String(hq.id)">{{ hq.label }}</option>
                </NativeSelect>
            </label>
            <nav v-else-if="hqHref && health.hqs?.length > 1" class="flex flex-wrap gap-1 sm:ml-auto" aria-label="Show the health of" data-testid="health-hqs">
                <Link
                    v-for="hq in health.hqs"
                    :key="hq.id"
                    :href="hqHref(hq.id)"
                    preserve-scroll
                    class="inline-flex h-7 items-center rounded-md px-2 text-compact outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="hq.id === health.unit.id ? 'bg-muted font-medium text-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
                    :aria-current="hq.id === health.unit.id ? 'true' : undefined"
                >
                    {{ hq.label }}
                </Link>
            </nav>
        </header>
        <!-- Columns by the strip's own width, not the screen's: five across as picked, two to a row when narrow. The value
        sits over its 8-week line so "10 of 17" never wraps. -->
        <FiguresRow flush class="@2xl:grid-cols-5" :class="variant === 'section' ? 'overflow-hidden rounded-md border border-border' : ''">
            <Figure
                v-for="tile in tiles"
                :key="tile.key"
                :label="tile.label"
                :value="withUnit(tile.value, tile.unit) ?? (tile.key === 'sp' ? 'No SP marked' : null)"
                :warn="tile.warn"
                compact
                :class="variant === 'section' ? '!px-3 [&_[data-slot=figure-value]]:!text-body' : '[&_[data-slot=figure-value]]:!text-heading'"
                :data-testid="`health-${tile.key}`"
            >
                <template v-if="tile.series.some((v) => v !== null && v !== undefined)" #trend>
                    <Sparkline :values="tile.series" :domain="tile.domain" :color="tile.color" :label="spoken(tile)" :width="variant === 'section' ? 104 : 120" :height="22" />
                </template>
            </Figure>
            <div class="col-span-2 flex flex-col gap-1 bg-card py-3 @2xl:col-span-1" :class="variant === 'section' ? 'px-3' : 'px-4'" data-testid="health-staff">
                <dt class="text-caption text-muted-foreground">Staff on 1 SP</dt>
                <dd class="font-semibold whitespace-nowrap tabular-nums" :class="variant === 'section' ? 'text-body' : 'text-heading'">{{ staffMet.met }} of {{ staffMet.total }}</dd>
            </div>
        </FiguresRow>
    </section>
</template>
