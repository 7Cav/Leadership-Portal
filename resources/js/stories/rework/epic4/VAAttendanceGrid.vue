<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhCaretRight, PhDownloadSimple, PhMagnifyingGlass } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { table } from '../foundation/foundation.js';
import CellLegend from './CellLegend.vue';
import StatusPill from './StatusPill.vue';
import WeekCell from './WeekCell.vue';
import { kpis, loaSync, monthTicks, rate, section, sections, statusOf, weekly, weeks } from './data.js';

// Epic 4, variant A "Attendance grid": attendance is a view of the picked roster grid (Order of battle, Attendance,
// Strength), not a page of its own. One row per trooper with the status, RC and SP over 30 days pinned left and the
// 20 split week cells to the right; saved filters for At risk and On LOA. At platoon scope the sections fold into
// aggregate rows. Only these screens were picked: the trooper page and the LOA sync page come from elsewhere.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['section', 'platoon', 'loa-stale', 'loa-never'].includes(value) },
});

const rows = section.troopers;
const k = kpis(rows);
const last = weeks.length - 1;
const span = 20;
const from = weeks.length - span;
const sorted = [...rows].sort((a, b) => order(a) - order(b));
function order(trooper) {
    return { risk: 0, review: 1, loa: 2, new: 3, makeup: 4, clear: 5 }[statusOf(trooper).key] * 100 + (trooper.leader ? 0 : 1);
}
const chips = [
    { label: 'All', count: rows.length, on: true },
    { label: 'At risk', count: k.atRisk, tone: 'text-destructive' },
    { label: 'On LOA', count: k.loa + k.review },
    { label: 'Joined recently', count: 1 },
    { label: 'Departed', count: 1 },
];
const pct = (value) => (value === null ? '–' : `${value}%`);
const heat = (value) => (value === null ? 'bg-muted' : value >= 90 ? 'bg-success/80' : value >= 75 ? 'bg-success/55' : value >= 60 ? 'bg-warning/55' : 'bg-destructive/60');
const loaLine = computed(() =>
    props.screen === 'loa-never' ? 'LOA: never synced' : props.screen === 'loa-stale' ? `LOA: last good sync ${loaSync.staleSince}` : `LOA from ${loaSync.source}, synced ${loaSync.lastSuccess}`,
);
</script>

<template>
    <!-- Platoon scope: sections fold into aggregate rows -->
    <AppShell v-if="screen === 'platoon'" active="roster" :crumbs="['Roster', 'Alpha Company', '1st Platoon']" title="1st Platoon">
        <template #description>18 troopers · {{ loaLine }}</template>
        <template #actions>
            <FButton>Alpha Company › 1st Platoon <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
            <FButton><PhDownloadSimple class="size-4" aria-hidden="true" />Export</FButton>
        </template>
        <div class="mb-4 flex gap-1 border-b border-border">
            <button v-for="(tab, index) in ['Order of battle', 'Attendance', 'Strength']" :key="tab" type="button" class="-mb-px h-9 border-b-2 px-3" :class="index === 1 ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">{{ tab }}</button>
        </div>
        <div :class="table.wrap">
            <table :class="table.table">
                <thead>
                    <tr :class="table.headRow">
                        <th :class="table.th">Section</th>
                        <th :class="[table.th, 'text-right']">Strength</th>
                        <th :class="[table.th, 'text-right']">RC 30d</th>
                        <th :class="[table.th, 'text-right']">SP 30d</th>
                        <th :class="[table.th, 'text-right']">On LOA</th>
                        <th :class="[table.th, 'text-right']">At risk</th>
                        <th :class="table.th">SP attended, last 20 weeks</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="(group, index) in sections" :key="group.id">
                        <tr :class="table.row">
                            <td :class="table.td">
                                <button type="button" class="flex items-center gap-2" :aria-expanded="index === 1"><component :is="index === 1 ? PhCaretDown : PhCaretRight" class="size-3.5 text-muted-foreground" aria-hidden="true" /><span class="font-medium">{{ group.label }}</span><span class="font-mono text-caption text-muted-foreground">{{ group.designation }}</span></button>
                            </td>
                            <td :class="[table.td, 'text-right tabular-nums']">{{ kpis(group.troopers).strength }}</td>
                            <td :class="[table.td, 'text-right tabular-nums']">{{ pct(kpis(group.troopers).rc) }}</td>
                            <td :class="[table.td, 'text-right tabular-nums']">{{ pct(kpis(group.troopers).sp) }}</td>
                            <td :class="[table.td, 'text-right tabular-nums']">{{ kpis(group.troopers).loa + kpis(group.troopers).review }}</td>
                            <td :class="[table.td, 'text-right tabular-nums', kpis(group.troopers).atRisk ? 'font-semibold text-destructive' : 'text-muted-foreground']">{{ kpis(group.troopers).atRisk }}</td>
                            <td :class="table.td">
                                <span class="flex gap-[3px]" role="img" :aria-label="`${group.label}, SP attended per week`">
                                    <span v-for="(value, n) in weekly(group.troopers)" :key="n" class="h-4 w-3 rounded-[2px]" :class="[heat(value), n === last ? 'outline-2 outline-offset-1 outline-primary' : '']" :title="`${weeks[n]}: ${value === null ? 'this week, still running' : `${value}% attended`}`" />
                                </span>
                            </td>
                        </tr>
                        <template v-if="index === 1">
                            <tr v-for="trooper in sorted" :key="trooper.id" class="h-10 border-b border-border bg-muted/25 last:border-b-0">
                                <td :class="[table.td, 'pl-11']"><span class="mr-1 text-caption text-muted-foreground">{{ trooper.rank }}</span>{{ trooper.name }}</td>
                                <td :class="table.td" colspan="5"><StatusPill :trooper="trooper" quiet-clear /></td>
                                <td :class="table.td"><span class="flex gap-[3px]"><WeekCell v-for="(code, n) in trooper.sp" :key="n" :sp="code" :week="weeks[n]" :size="12" :current="n === last" /></span></td>
                            </tr>
                        </template>
                    </template>
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-caption text-muted-foreground">Green 90% and up, light green 75%, amber 60%, red below. Platoon HQ files a staff report instead of a roll call.</p>
    </AppShell>

    <!-- Section scope: the attendance view of the roster -->
    <AppShell v-else active="roster" :crumbs="['Roster', 'Alpha Company', '1st Platoon', section.label]" :title="section.label">
        <template #description>
            <span class="font-mono text-compact">{{ section.designation }}</span> · {{ section.leader }} · <span :class="screen === 'loa-stale' || screen === 'loa-never' ? 'font-semibold text-warning' : ''">{{ loaLine }}</span>
        </template>
        <template #actions>
            <FButton>{{ section.label }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
            <FButton><PhDownloadSimple class="size-4" aria-hidden="true" />Export</FButton>
        </template>

        <FNotice v-if="screen === 'loa-stale'" tone="warning" title="LOAs shown as of 06Dec26 18:30Z" class="mb-4">
            The last two LOA syncs failed: {{ loaSync.failure }} A leave posted since then is not shown yet.
            <template #action><FButton size="sm">See LOA sync</FButton></template>
        </FNotice>
        <FNotice v-else-if="screen === 'loa-never'" tone="warning" title="LOAs have never been read from the forum" class="mb-4">
            Nobody shows as on leave, and nobody is flagged at risk for a week a leave might cover. An Admin can run the first LOA sync.
        </FNotice>

        <div class="mb-4 flex gap-1 border-b border-border">
            <button v-for="(tab, index) in ['Order of battle', 'Attendance', 'Strength']" :key="tab" type="button" class="-mb-px h-9 border-b-2 px-3" :class="index === 1 ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">{{ tab }}</button>
        </div>

        <dl class="mb-4 flex flex-wrap gap-x-10 gap-y-2">
            <div><dt class="text-caption text-muted-foreground">Strength</dt><dd class="text-heading font-semibold tabular-nums">{{ k.strength }}</dd></div>
            <div><dt class="text-caption text-muted-foreground">RC 30d</dt><dd class="text-heading font-semibold tabular-nums">{{ k.rc }}%</dd></div>
            <div><dt class="text-caption text-muted-foreground">SP 30d</dt><dd class="text-heading font-semibold tabular-nums">{{ k.sp }}%</dd></div>
            <div><dt class="text-caption text-muted-foreground">On LOA</dt><dd class="text-heading font-semibold tabular-nums">{{ screen === 'loa-never' ? '–' : k.loa }}<span v-if="k.review && screen !== 'loa-never'" class="ml-1 text-caption font-normal text-warning">+{{ k.review }} in review</span></dd></div>
            <div><dt class="text-caption text-muted-foreground">At risk</dt><dd class="text-heading font-semibold text-destructive tabular-nums">{{ k.atRisk }}</dd></div>
        </dl>

        <div class="mb-3 flex flex-wrap items-center gap-2">
            <label class="flex h-8 w-[240px] items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground">
                <PhMagnifyingGlass class="size-4" aria-hidden="true" /><span class="sr-only">Filter troopers</span>
                <input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="Filter by name, rank or billet" />
            </label>
            <div class="flex gap-1" role="group" aria-label="Show">
                <button v-for="chip in chips" :key="chip.label" type="button" class="h-8 rounded-md border px-2.5" :class="chip.on ? 'border-foreground bg-muted font-semibold' : 'border-input text-muted-foreground hover:text-foreground'" :aria-pressed="!!chip.on">
                    {{ chip.label }} <span class="tabular-nums" :class="chip.tone">{{ chip.count }}</span>
                </button>
            </div>
            <div class="ml-auto flex gap-1 rounded-md bg-muted p-0.5" role="group" aria-label="Weeks shown">
                <button v-for="count in [8, 20]" :key="count" type="button" class="h-7 rounded px-2.5" :class="span === count ? 'bg-card font-medium shadow-[0_0_0_1px_var(--border)]' : 'text-muted-foreground'" :aria-pressed="span === count">{{ count }} weeks</button>
            </div>
        </div>

        <div :class="[table.wrap, 'overflow-x-auto']">
            <table :class="table.table">
                <thead>
                    <tr :class="table.headRow">
                        <th :class="table.th">Trooper</th>
                        <th :class="table.th">Status</th>
                        <th :class="[table.th, 'text-right']">RC 30d</th>
                        <th :class="[table.th, 'text-right']">SP 30d</th>
                        <th :class="[table.th, 'pr-6']">
                            <span class="flex gap-[3px]" aria-hidden="true"><span v-for="n in span" :key="n" class="w-3.5 text-micro font-normal">{{ monthTicks[from + n - 1] ?? '' }}</span></span>
                            <span class="sr-only">Last {{ span }} Cav weeks</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="trooper in sorted" :key="trooper.id" :class="[table.row, statusOf(trooper).key === 'risk' ? 'bg-destructive/5' : '']">
                        <td :class="[table.td, 'py-1.5 whitespace-nowrap']">
                            <span class="mr-1.5 inline-block w-9 text-caption text-muted-foreground">{{ trooper.rank }}</span><a href="#" class="font-medium hover:underline">{{ trooper.name }}</a>
                            <span class="block pl-[2.625rem] text-caption text-muted-foreground">{{ trooper.billet }}</span>
                        </td>
                        <td :class="table.td"><StatusPill v-if="!(screen === 'loa-never' && trooper.loa)" :trooper="trooper" quiet-clear /><span v-else class="text-caption text-muted-foreground">All clear</span></td>
                        <td :class="[table.td, 'text-right tabular-nums']">{{ pct(rate(trooper, 'rc')) }}</td>
                        <td :class="[table.td, 'text-right tabular-nums']">{{ pct(rate(trooper, 'sp')) }}</td>
                        <td :class="[table.td, 'pr-6']">
                            <span class="flex gap-[3px]"><WeekCell v-for="n in span" :key="n" :rc="trooper.rc[from + n - 1]" :sp="trooper.sp[from + n - 1]" :week="weeks[from + n - 1]" :current="from + n - 1 === last" :dim="from + n - 1 < 12" /></span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="mt-3"><CellLegend /></div>

    </AppShell>
</template>
