<script setup>
import { computed } from 'vue';
import { PhArrowSquareOut, PhArrowsClockwise, PhCaretDown, PhEnvelopeSimple, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { panel } from '../foundation/foundation.js';
import CellLegend from './CellLegend.vue';
import StatusPill from './StatusPill.vue';
import WeekCell from './WeekCell.vue';
import { focus, focusFacts, focusWeeks, kpis, loaReview, loaRuns, loaSync, monthTicks, RUN_STATUS, section, sections, statusOf, weekly, weeks } from './data.js';

// Epic 4, variant C "Heat map workspace": the 20-week picture is the page. Large split cells, rows grouped by what
// they need (at risk, away, the rest), the KPIs as filter tiles on top, and a pane on the right that keeps the
// selected trooper (or the section's week-by-week line) in view while the grid stays put. The platoon is the same
// grid one level up, a heat row per section. The LOA sync page is runs on the left, the selected run on the right.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['section', 'trooper', 'platoon', 'loa-stale', 'loa-never', 'loa-review'].includes(value) },
});

const rows = section.troopers;
const k = kpis(rows);
const last = weeks.length - 1;
const never = computed(() => props.screen === 'loa-never');
const groups = [
    { label: 'At risk', rows: rows.filter((trooper) => statusOf(trooper).key === 'risk') },
    { label: 'Away', rows: rows.filter((trooper) => ['loa', 'review'].includes(statusOf(trooper).key)) },
    { label: 'Everyone else', rows: rows.filter((trooper) => !['risk', 'loa', 'review'].includes(statusOf(trooper).key)) },
];
const tiles = computed(() => [
    { label: 'At risk', value: k.atRisk, tone: 'text-destructive', on: false },
    { label: 'On LOA', value: never.value ? '–' : k.loa, sub: never.value ? 'never synced' : `+${k.review} in review`, tone: '' },
    { label: 'RC 30d', value: `${k.rc}%`, tone: '' },
    { label: 'SP 30d', value: `${k.sp}%`, tone: '' },
    { label: 'Strength', value: k.strength, tone: '' },
]);
const line = weekly(rows);
const heat = (value) => (value === null ? 'bg-muted' : value >= 90 ? 'bg-success/80' : value >= 75 ? 'bg-success/55' : value >= 60 ? 'bg-warning/55' : 'bg-destructive/60');
const pct = (value) => (value === null ? '–' : `${value}%`);
</script>

<template>
    <!-- Administration: LOA sync as runs and the selected run -->
    <AppShell v-if="screen === 'loa-review'" active="sync" :crumbs="['Administration', 'Roster sync', 'LOA']" title="LOA sync" :description="`${loaSync.source}, ${loaSync.every} · last good ${loaSync.lastSuccess}`">
        <template #actions><FButton variant="primary"><PhArrowsClockwise class="size-4" aria-hidden="true" />Sync now</FButton></template>
        <div class="grid grid-cols-[320px_minmax(0,1fr)] gap-5">
            <ul :class="[panel, 'self-start py-1']" aria-label="Runs">
                <li v-for="(run, index) in loaRuns" :key="run.id">
                    <a href="#" class="relative flex items-center justify-between gap-2 px-4 py-2.5 hover:bg-muted/60" :class="index === 0 ? 'bg-muted before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-r before:bg-primary' : ''" :aria-current="index === 0 ? 'true' : undefined">
                        <span><span class="block font-mono text-[13px]">{{ run.at.slice(4) }}</span><span class="block text-[12px] text-muted-foreground">{{ run.trigger }}</span></span>
                        <FBadge :tone="RUN_STATUS[run.status].tone">{{ RUN_STATUS[run.status].label }}</FBadge>
                    </a>
                </li>
            </ul>
            <section :class="panel" aria-labelledby="run">
                <header class="flex flex-wrap items-baseline justify-between gap-3 border-b border-border px-5 py-3">
                    <h2 id="run" class="font-semibold">Run {{ loaRuns[0].at }}</h2>
                    <p class="text-[12px] text-muted-foreground tabular-nums">{{ loaRuns[0].created }} new · {{ loaRuns[0].updated }} updated · {{ loaRuns[0].review }} in review · took {{ loaRuns[0].duration }}</p>
                </header>
                <div class="px-5 py-4">
                    <h3 class="flex items-center gap-2 font-semibold"><PhWarning class="size-4 text-warning" weight="fill" aria-hidden="true" />Not read, kept for review</h3>
                    <p class="mt-0.5 mb-3 text-[12px] text-muted-foreground">Never guessed, never counted as absence. Fixed on the forum, they are read on the next run.</p>
                    <div class="divide-y divide-border rounded-md border border-border">
                        <div v-for="row in loaReview" :key="row.id" class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_auto] items-center gap-4 px-4 py-2.5">
                            <span><span class="font-medium">{{ row.trooper }}</span><span class="block font-mono text-[12px] text-muted-foreground">{{ row.unit }} · {{ row.type }}</span></span>
                            <span><span class="font-mono text-[13px]">{{ row.raw }}</span><span class="block text-[12px] text-muted-foreground">{{ row.why }}</span></span>
                            <a href="#" class="inline-flex items-center gap-1 text-[13px] underline underline-offset-2">Thread <PhArrowSquareOut class="size-3.5" aria-hidden="true" /></a>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </AppShell>

    <!-- Platoon: a heat row per section -->
    <AppShell v-else-if="screen === 'platoon'" active="roster" :crumbs="['Roster', 'Alpha Company', '1st Platoon']" title="1st Platoon" description="SP attended per Cav week, by section">
        <template #actions><FButton>Alpha Company › 1st Platoon <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>
        <div :class="[panel, 'px-5 py-4']">
            <div class="grid grid-cols-[200px_minmax(0,1fr)_70px_70px_80px] items-end gap-4 pb-2 text-[12px] font-semibold text-muted-foreground">
                <span>Section</span>
                <span class="flex gap-1" aria-hidden="true"><span v-for="(_, n) in weeks" :key="n" class="w-6 font-normal">{{ monthTicks[n] ?? '' }}</span></span>
                <span class="text-right">RC 30d</span><span class="text-right">SP 30d</span><span class="text-right">At risk</span>
            </div>
            <a v-for="group in sections" :key="group.id" href="#" class="grid grid-cols-[200px_minmax(0,1fr)_70px_70px_80px] items-center gap-4 border-t border-border py-3 hover:bg-muted/40">
                <span><span class="font-medium">{{ group.label }}</span><span class="block font-mono text-[12px] text-muted-foreground">{{ group.designation }}</span></span>
                <span class="flex gap-1" role="img" :aria-label="`${group.label}, SP attended per week`">
                    <span v-for="(value, n) in weekly(group.troopers)" :key="n" class="h-7 w-6 rounded-[3px]" :class="[heat(value), n === last ? 'outline-2 outline-offset-1 outline-primary' : '']" :title="`${weeks[n]}: ${value === null ? 'this week, still running' : `${value}%`}`" />
                </span>
                <span class="text-right tabular-nums">{{ pct(kpis(group.troopers).rc) }}</span>
                <span class="text-right tabular-nums">{{ pct(kpis(group.troopers).sp) }}</span>
                <span class="text-right tabular-nums" :class="kpis(group.troopers).atRisk ? 'font-semibold text-destructive' : 'text-muted-foreground'">{{ kpis(group.troopers).atRisk }}</span>
            </a>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-4 text-[12px] text-muted-foreground">
            <span class="flex items-center gap-1.5"><span class="size-3 rounded-[2px] bg-success/80" />90% and up</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded-[2px] bg-success/55" />75–89%</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded-[2px] bg-warning/55" />60–74%</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded-[2px] bg-destructive/60" />Below 60%</span>
            <span>Platoon HQ files a staff report instead.</span>
        </div>
    </AppShell>

    <!-- The section: the heat map and the pane -->
    <AppShell v-else active="roster" :crumbs="['Roster', 'Alpha Company', '1st Platoon', section.label]" :title="`${section.designation} · ${section.label}`">
        <template #description>
            {{ section.leader }} ·
            <span v-if="screen === 'loa-stale'" class="font-semibold text-warning">LOA sync failing since {{ loaSync.failedSince }}, showing {{ loaSync.staleSince }} · <a href="#" class="underline underline-offset-2">details</a></span>
            <span v-else-if="never" class="font-semibold text-warning">LOA never synced: nobody shows as away</span>
            <span v-else>LOA synced {{ loaSync.lastSuccess }}</span>
        </template>
        <template #actions><FButton>{{ section.label }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="mb-4 grid grid-cols-5 gap-3">
            <button v-for="tile in tiles" :key="tile.label" type="button" :class="[panel, 'px-4 py-2.5 text-left hover:border-foreground/40']">
                <span class="block text-[12px] text-muted-foreground">{{ tile.label }}</span>
                <span class="block text-[20px] font-semibold tabular-nums" :class="tile.tone">{{ tile.value }}</span>
                <span v-if="tile.sub" class="block text-[12px] text-warning">{{ tile.sub }}</span>
            </button>
        </div>

        <div class="grid grid-cols-[minmax(0,1fr)_340px] gap-5">
            <div :class="[panel, 'min-w-0 px-4 py-3']">
                <div class="grid grid-cols-[170px_minmax(0,1fr)] gap-3 pb-1 text-[12px] text-muted-foreground">
                    <span />
                    <span class="flex gap-1" aria-hidden="true"><span v-for="(_, n) in weeks" :key="n" class="w-[18px]">{{ monthTicks[n] ?? '' }}</span></span>
                </div>
                <template v-for="group in groups" :key="group.label">
                    <p v-if="group.rows.length" class="mt-3 mb-1 text-[12px] font-semibold text-muted-foreground">{{ group.label }} · {{ group.rows.length }}</p>
                    <a
                        v-for="trooper in group.rows"
                        :key="trooper.id"
                        href="#"
                        class="grid grid-cols-[170px_minmax(0,1fr)] items-center gap-3 rounded-md px-1 py-1 hover:bg-muted/60"
                        :class="screen === 'trooper' && trooper.id === focus.id ? 'bg-primary/10 shadow-[inset_3px_0_0_var(--primary)]' : ''"
                    >
                        <span class="min-w-0">
                            <span class="block truncate"><span class="mr-1 text-[12px] text-muted-foreground">{{ trooper.rank }}</span><span class="font-medium">{{ trooper.name }}</span></span>
                            <span v-if="!(never && trooper.loa)" class="block"><StatusPill :trooper="trooper" quiet-clear /></span>
                        </span>
                        <span class="flex gap-1"><WeekCell v-for="(code, n) in trooper.sp" :key="n" :rc="trooper.rc[n]" :sp="code" :week="weeks[n]" :current="n === last" :size="18" :dim="n < 12" /></span>
                    </a>
                </template>
                <div class="mt-4 border-t border-border pt-3"><CellLegend /></div>
            </div>

            <!-- The pane -->
            <aside :class="[panel, 'sticky top-4 self-start']" :aria-label="screen === 'trooper' ? 'Selected trooper' : 'Section by week'">
                <template v-if="screen === 'trooper'">
                    <header class="border-b border-border px-4 py-3">
                        <p class="text-[12px] text-muted-foreground">{{ focus.billet }}</p>
                        <h2 class="text-[16px] font-semibold">{{ focus.rank }} {{ focus.name }}</h2>
                        <div class="mt-1"><StatusPill :trooper="focus" /></div>
                    </header>
                    <div class="space-y-4 px-4 py-3">
                        <p class="text-muted-foreground">Missed 07Nov, 14Nov and 28Nov. Make-up requested 28Nov26, not done.</p>
                        <div class="flex gap-2"><FButton size="sm"><PhEnvelopeSimple class="size-3.5" aria-hidden="true" />Make-up PM</FButton><FButton size="sm">Roll call</FButton></div>
                        <table class="w-full text-left text-[13px]">
                            <caption class="mb-1 text-left text-[12px] font-semibold text-muted-foreground">Last 8 weeks</caption>
                            <tbody>
                                <tr v-for="row in focusWeeks" :key="row.week" class="border-t border-border">
                                    <td class="py-1.5 font-mono text-[12px]">{{ row.week }}</td>
                                    <td :class="row.rc === 'Unsigned' ? 'text-destructive' : 'text-muted-foreground'">{{ row.rc }}</td>
                                    <td :class="row.sp === 'Not attended' ? 'text-destructive' : ''">{{ row.sp }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <p class="text-[12px] text-muted-foreground">Milpac {{ focusFacts.milpac }} · joined {{ focusFacts.joined }} · <a href="#" class="underline underline-offset-2">Open milpac</a></p>
                    </div>
                </template>
                <template v-else>
                    <header class="border-b border-border px-4 py-3">
                        <h2 class="font-semibold">SP attended, by week</h2>
                        <p class="text-[12px] text-muted-foreground">The section, last 20 Cav weeks</p>
                    </header>
                    <div class="px-4 py-4">
                        <div class="flex h-28 items-end gap-[3px]" role="img" :aria-label="`SP attended per week: ${line.filter((value) => value !== null).join(', ')} percent`">
                            <span v-for="(value, n) in line" :key="n" class="flex-1 rounded-t-[2px]" :class="value === null ? 'border border-dashed border-border' : value < 75 ? 'bg-destructive/60' : 'bg-foreground/35'" :style="{ height: `${value ?? 100}%` }" :title="`${weeks[n]}: ${value === null ? 'still running' : `${value}%`}`" />
                        </div>
                        <div class="mt-1 flex justify-between text-[12px] text-muted-foreground"><span>25Jul</span><span>This week</span></div>
                        <p class="mt-4 text-muted-foreground">Two of the last four weeks fell below 75%. Select a trooper to see their weeks here.</p>
                    </div>
                </template>
            </aside>
        </div>
    </AppShell>
</template>
