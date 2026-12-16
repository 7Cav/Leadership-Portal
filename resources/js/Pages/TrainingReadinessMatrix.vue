<script setup>
import { shownCallsign } from '@/lib/callsign';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhArrowLeft, PhCaretDown, PhCheck, PhDownloadSimple, PhFunnel, PhUsersThree } from '@phosphor-icons/vue';
import EmptyState from '@/components/EmptyState.vue';
import ReadinessMark from '@/components/milpac/ReadinessMark.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { NativeSelect } from '@/components/ui/native-select';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { usePageTrail } from '@/composables/usePageTrail';
import { compareBillet } from '@/lib/roster';
import { vStickyHead } from '@/lib/stickyHead';

// The training-readiness matrix (Story 6.9; rebuilt in 10.11 as the picked Epic 6 variant A matrix): troopers down the
// side grouped by the section they sit in, the course catalog across the top, one mark per cell, and the coverage under
// each course. The server (`Milpac\ReadinessMatrix`) shapes the rows, each trooper's `role` and section included, and
// the controller has already gated the unit; this page groups, orders and filters them. The Section filter and "Only
// troopers with a gap" live in the URL and change nothing on the server. Coverage is a plain ratio over the rows shown,
// not a canonical KPI (AD-21).
const props = defineProps({
    unit: { type: Object, required: true },
    courses: { type: Array, required: true },
    troopers: { type: Array, required: true },
    sections: { type: Array, default: () => [] },
    unitOptions: { type: Array, default: () => [] },
    coverage: { type: Array, default: () => [] },
});

const unitLabel = computed(() => (props.unit.callsign ? `${props.unit.callsign} ${props.unit.name}` : props.unit.name));

// One breadcrumb (Story 10.11 review): the shell reads "Roster › 1st Platoon › Training", the unit linking back to its
// roster. "Back to roster" stays in the header as well, as the story asks.
usePageTrail(computed(() => [
    { label: props.unit.name, href: `/roster/${props.unit.id}` },
    { label: 'Training', href: null },
]));

// The filters, read from and kept in the URL without a visit.
const page = usePage();
const params = () => new URLSearchParams((page.url ?? '').includes('?') ? page.url.slice(page.url.indexOf('?')) : '');
const ALL = 'all';
const section = ref(params().get('section') ?? ALL);
const gapsOnly = ref(params().get('gaps') === '1');
if (section.value !== ALL && !props.sections.some((s) => String(s.id) === section.value)) section.value = ALL;
watch([section, gapsOnly], () => {
    const url = new URL(page.url ?? '/', 'http://localhost');
    section.value === ALL ? url.searchParams.delete('section') : url.searchParams.set('section', section.value);
    gapsOnly.value ? url.searchParams.set('gaps', '1') : url.searchParams.delete('gaps');
    router.replace({ url: `${url.pathname}${url.search}`, preserveState: true, preserveScroll: true });
});

// A gap: a course the trooper is required to hold and does not, or is still working on.
const hasGap = (trooper) => props.courses.some((course) => ['required', 'in_progress'].includes(trooper.statuses[course.id]));

// The leader, then the assistant leader, then everyone by rank and name, with the roster's own comparison: the server
// decides who leads (`role`), so a billet such as "Training Leader" never sorts ahead of the real one.
// The row's name as the story draws it: the rank dim and inline, the name bold. `displayName` is "rank username".
const rankOf = (trooper) => (trooper.rankShort && trooper.displayName.startsWith(`${trooper.rankShort} `) ? trooper.rankShort : null);
const nameOf = (trooper) => (rankOf(trooper) ? trooper.displayName.slice(trooper.rankShort.length + 1) : trooper.displayName);
const ordered = (list) => list.map((trooper) => ({ ...trooper, rank: trooper.rankShort, name: trooper.displayName })).sort(compareBillet);
const shown = computed(() => props.troopers.filter((t) => (section.value === ALL || String(t.sectionId) === section.value) && (!gapsOnly.value || hasGap(t))));
// One group per section, in tree order; a trooper whose unit the server did not list goes in a last group with no heading,
// so nobody drops out of the matrix.
const groups = computed(() => {
    const known = new Set(props.sections.map((s) => s.id));
    const rest = shown.value.filter((t) => !known.has(t.sectionId));

    return [
        ...props.sections.map((s) => ({ ...s, rows: ordered(shown.value.filter((t) => t.sectionId === s.id)) })),
        { id: 'other', name: null, callsign: null, rows: ordered(rest) },
    ].filter((group) => group.rows.length);
});
const rowCount = computed(() => shown.value.length);

// Coverage over the rows shown: qualified over every trooper shown, null with nobody shown (never 0 of 0).
const coverageOf = (course) => {
    if (!rowCount.value) return null;
    const qualified = shown.value.filter((t) => t.statuses[course.id] === 'qualified').length;

    return Math.round((qualified * 100) / rowCount.value);
};

const LEGEND = [
    { status: 'qualified', label: 'Qualified' },
    { status: 'in_progress', label: 'In progress' },
    { status: 'required', label: 'Required, not held' },
    { status: 'none', label: 'Not held' },
];
const filtering = computed(() => section.value !== ALL || gapsOnly.value);
function clearFilters() {
    section.value = ALL;
    gapsOnly.value = false;
}
</script>

<template>
    <Head :title="`Training readiness · ${unitLabel} · 7Cav Leadership Portal`" />

    <PageHeader :title="`Training readiness, ${unit.name}`">
        <template #meta>
            <span data-testid="matrix-meta"><span v-if="unit.callsign" class="font-mono">{{ shownCallsign(unit.callsign) }} · </span>{{ troopers.length }} trooper{{ troopers.length === 1 ? '' : 's' }} · {{ courses.length }} course{{ courses.length === 1 ? '' : 's' }}</span>
        </template>
        <template #actions>
            <!-- Kept (AC), but quiet: a plain muted link, not a button. -->
            <Link :href="`/roster/${unit.id}`" class="inline-flex items-center gap-1 text-compact text-muted-foreground hover:text-foreground hover:underline" data-testid="back-to-roster">
                <PhArrowLeft class="size-3.5" aria-hidden="true" />Back to roster
            </Link>
            <Button v-if="troopers.length" variant="ghost" as-child>
                <a :href="`/readiness/${unit.id}/export`" download data-testid="matrix-export"><PhDownloadSimple aria-hidden="true" />Download CSV</a>
            </Button>
            <DropdownMenu v-if="unitOptions.length > 1">
                <DropdownMenuTrigger as-child>
                    <Button variant="ghost" data-testid="matrix-unit" :aria-label="`Unit: ${unit.name}. Change unit`">
                        <span class="max-w-40 truncate max-sm:max-w-[calc(100vw-12.5rem)]">{{ unit.name }}</span><PhCaretDown class="size-3.5" aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="max-h-[min(28rem,calc(100dvh-6rem))] w-72 overflow-y-auto">
                    <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Show training readiness for</DropdownMenuLabel>
                    <DropdownMenuItem v-for="option in unitOptions" :key="option.id" as-child>
                        <Link
                            :href="`/readiness/${option.id}`"
                            class="gap-2"
                            :style="{ paddingLeft: `${0.5 + Math.min(option.depth - unitOptions[0].depth, 4) * 0.75}rem` }"
                            :aria-current="option.id === unit.id ? 'true' : undefined"
                            :class="option.id === unit.id && 'bg-accent'"
                            :data-testid="`unit-option-${option.id}`"
                        >
                            <span class="font-medium">{{ option.callsign ?? option.name }}</span>
                            <span v-if="option.callsign" class="truncate text-muted-foreground">{{ option.name }}</span>
                            <PhCheck v-if="option.id === unit.id" class="ml-auto" aria-label="Current unit" />
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </template>
    </PageHeader>

    <div class="flex flex-col gap-3">
        <div v-if="courses.length" class="flex flex-wrap items-center gap-2" data-testid="matrix-toolbar">
            <!-- The select fills its wrapper, so the width sits here to keep the chevron inside the box. -->
            <div v-if="sections.length > 1" class="w-[180px]">
                <NativeSelect v-model="section" class="h-8" aria-label="Section" data-testid="filter-section">
                    <option :value="ALL">All sections</option>
                    <option v-for="s in sections" :key="s.id" :value="String(s.id)">{{ s.name }}</option>
                </NativeSelect>
            </div>
            <Button v-if="troopers.length" size="sm" :variant="gapsOnly ? 'primary' : 'secondary'" :aria-pressed="gapsOnly" data-testid="filter-gaps" @click="gapsOnly = !gapsOnly">
                <PhFunnel aria-hidden="true" />Only troopers with a gap
            </Button>
            <ul class="ml-auto flex flex-wrap items-center gap-x-4 gap-y-1 text-caption text-muted-foreground" data-testid="legend">
                <li v-for="item in LEGEND" :key="item.status" class="flex items-center gap-1.5"><ReadinessMark :status="item.status" size="sm" decorative />{{ item.label }}</li>
            </ul>
        </div>

        <section class="overflow-hidden rounded-md border border-border bg-card" data-testid="matrix" data-print-wide>
            <EmptyState v-if="!courses.length" :icon="PhUsersThree" title="No courses in the catalog yet" class="py-14" data-testid="matrix-no-courses">
                Courses appear as columns once developed by S6.
            </EmptyState>

            <TooltipProvider v-else :delay-duration="200">
                <!-- Capped in height so a long unit scrolls inside the card with the course header in view; focusable so the keyboard can scroll it. -->
                <div v-sticky-head="'box'" class="relative overflow-auto" style="--sticky-box-gap: 11rem" role="region" aria-labelledby="matrix-caption" tabindex="0">
                    <table class="w-full border-separate border-spacing-0 text-body" aria-label="Training readiness matrix">
                        <caption id="matrix-caption" class="sr-only">Training readiness of {{ unitLabel }}</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="sticky top-0 left-0 z-20 h-10 w-[260px] min-w-[200px] border-r border-b border-border bg-muted px-4 text-left text-caption font-semibold whitespace-nowrap text-muted-foreground">Trooper</th>
                                <th v-for="course in courses" :key="course.id" scope="col" class="sticky top-0 z-10 h-10 border-b border-border bg-muted px-2 text-center text-caption font-semibold whitespace-nowrap text-muted-foreground" data-testid="course-column">
                                    <!-- Focusable, so the full name is reachable by keyboard and touch; the name is also in the DOM for screen readers. -->
                                    <Tooltip>
                                        <TooltipTrigger as-child>
                                            <span tabindex="0" class="cursor-help rounded-sm whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                                {{ course.code }}<span class="sr-only"> ({{ course.name }})</span>
                                            </span>
                                        </TooltipTrigger>
                                        <TooltipContent>{{ course.name }}</TooltipContent>
                                    </Tooltip>
                                </th>
                            </tr>
                        </thead>

                        <tbody v-for="group in groups" :key="group.id" :data-testid="`section-${group.id}`">
                            <tr v-if="group.name">
                                <th scope="rowgroup" :colspan="courses.length + 1" class="sticky left-0 h-8 border-b border-border bg-muted/40 px-4 text-left text-caption font-semibold">
                                    {{ group.name }}<span v-if="group.callsign" class="ml-1 font-mono font-normal text-muted-foreground">{{ shownCallsign(group.callsign) }}</span>
                                </th>
                            </tr>
                            <tr v-for="row in group.rows" :key="row.id" class="hover:bg-muted/50" data-testid="trooper-row">
                                <th scope="row" class="sticky left-0 z-10 max-w-[260px] border-r border-b border-border bg-card px-4 py-1.5 text-left font-normal">
                                    <Link :href="`/troopers/${row.id}`" class="block truncate hover:underline" data-testid="trooper-link">
                                        <template v-if="rankOf(row)"><span class="text-muted-foreground" data-testid="trooper-rank">{{ rankOf(row) }}</span>{{ ' ' }}</template><span class="font-semibold">{{ nameOf(row) }}</span>
                                    </Link>
                                    <span class="block truncate text-caption leading-4 text-muted-foreground" :title="row.billet ?? undefined">{{ row.billet ?? 'No billet on record' }}</span>
                                </th>
                                <td v-for="course in courses" :key="course.id" class="border-b border-border px-2 text-center" data-testid="cell">
                                    <ReadinessMark :status="row.statuses[course.id] ?? 'none'" />
                                </td>
                            </tr>
                        </tbody>

                        <tfoot v-if="rowCount">
                            <tr data-testid="coverage-row">
                                <th scope="row" class="sticky left-0 z-10 border-r border-border bg-muted px-4 py-2.5 text-left text-compact font-semibold">Coverage</th>
                                <td v-for="course in courses" :key="course.id" class="bg-muted/40 px-2 py-2.5 text-center" data-testid="coverage">
                                    <span class="block font-mono text-caption tabular-nums" :class="coverageOf(course) < 30 && 'font-semibold text-destructive'">{{ coverageOf(course) }}%</span>
                                    <span class="mx-auto mt-1 block h-1 w-10 overflow-hidden rounded-full bg-border" aria-hidden="true">
                                        <span class="block h-full bg-foreground/60" :style="{ width: `${coverageOf(course)}%` }" />
                                    </span>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <EmptyState v-if="!troopers.length" :icon="PhUsersThree" :title="`No troopers in ${unit.name} yet`" class="border-t border-border py-12" data-testid="matrix-empty">
                    Rows appear once the Cav roster places troopers in its sections. The courses stay as columns so nothing drops out of sight.
                </EmptyState>
                <EmptyState v-else-if="!rowCount" :icon="PhFunnel" title="No troopers match these filters" class="border-t border-border py-12" data-testid="matrix-filtered-empty">
                    <template #action><Button variant="secondary" size="sm" @click="clearFilters">Clear filters</Button></template>
                </EmptyState>
            </TooltipProvider>
        </section>

        <p class="text-caption text-muted-foreground" data-testid="coverage-note">
            Coverage is the share of the troopers shown who hold each course. A plain ratio for spotting bottlenecks, not a reported figure.
        </p>
        <span v-if="filtering" class="sr-only" aria-live="polite">{{ rowCount }} troopers shown</span>
    </div>
</template>
