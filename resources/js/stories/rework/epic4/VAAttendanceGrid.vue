<script setup>
import { computed } from 'vue';
import { PhArrowsClockwise, PhCaretDown, PhCaretRight, PhDownloadSimple, PhEnvelopeSimple, PhMagnifyingGlass, PhArrowSquareOut, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { panel, table } from '../foundation/foundation.js';
import CellLegend from './CellLegend.vue';
import StatusPill from './StatusPill.vue';
import WeekCell from './WeekCell.vue';
import { focus, focusFacts, focusWeeks, kpis, loaReview, loaRuns, loaSync, monthTicks, rate, RUN_STATUS, section, sections, statusOf, weekly, weeks } from './data.js';

// Epic 4, variant A "Attendance grid": attendance is a view of the picked roster grid (Order of battle, Attendance,
// Strength), not a page of its own. One row per trooper with the status, RC and SP over 30 days pinned left and the
// 20 split week cells to the right; saved filters for At risk and On LOA; a trooper opens in the record flyout. At
// platoon scope the sections fold into aggregate rows. LOA sync health lives beside the roster sync in Administration.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['section', 'trooper', 'platoon', 'loa-stale', 'loa-never', 'loa-review'].includes(value) },
});

const rows = section.troopers;
const k = kpis(rows);
const last = weeks.length - 1;
// With the trooper flyout open the grid narrows to the last 8 weeks, so nothing scrolls sideways.
const span = computed(() => (props.screen === 'trooper' ? 8 : 20));
const from = computed(() => weeks.length - span.value);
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
    <!-- Administration: LOA sync beside the roster sync (4.2, 4.3) -->
    <AppShell v-if="screen === 'loa-review'" active="sync" :crumbs="['Administration', 'Roster sync']" title="Roster sync" description="The portal copies the Cav roster and the forum LOA threads. The forum stays the record; nothing is written back.">
        <template #actions><FButton variant="primary"><PhArrowsClockwise class="size-4" aria-hidden="true" />Sync LOAs now</FButton></template>

        <div class="mb-5 flex gap-1 border-b border-border">
            <button v-for="(tab, index) in ['Roster', 'LOA threads', 'Org import']" :key="tab" type="button" class="-mb-px h-9 border-b-2 px-3" :class="index === 1 ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">
                {{ tab }}<span v-if="index === 1" class="ml-1.5 text-warning tabular-nums">{{ loaReview.length }}</span>
            </button>
        </div>
        <dl class="mb-5 flex flex-wrap gap-x-10 gap-y-2">
            <div><dt class="text-[12px] text-muted-foreground">Last successful sync</dt><dd class="font-semibold tabular-nums">{{ loaSync.lastSuccess }}</dd></div>
            <div><dt class="text-[12px] text-muted-foreground">Runs</dt><dd class="font-semibold">{{ loaSync.every }}</dd></div>
            <div><dt class="text-[12px] text-muted-foreground">Active LOAs read</dt><dd class="font-semibold tabular-nums">46</dd></div>
            <div><dt class="text-[12px] text-muted-foreground">Need review</dt><dd class="font-semibold text-warning tabular-nums">{{ loaReview.length }}</dd></div>
        </dl>

        <h2 class="mb-1 text-[16px] font-semibold">Threads the portal could not read</h2>
        <p class="mb-3 text-muted-foreground">No dates are guessed. Until a thread is fixed on the forum, the trooper is never counted absent or at risk for those weeks.</p>
        <div :class="[table.wrap, 'mb-8']">
            <table :class="table.table">
                <thead><tr :class="table.headRow"><th :class="table.th">Trooper</th><th :class="table.th">Type</th><th :class="table.th">The thread says</th><th :class="table.th">Why it was not read</th><th :class="table.th">Since</th><th :class="table.th"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    <tr v-for="row in loaReview" :key="row.id" :class="table.row">
                        <td :class="table.td"><span class="font-medium">{{ row.trooper }}</span> <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ row.unit }}</span></td>
                        <td :class="table.td">{{ row.type }}</td>
                        <td :class="[table.td, 'font-mono text-[13px]']">{{ row.raw }}</td>
                        <td :class="[table.td, 'text-muted-foreground']">{{ row.why }}</td>
                        <td :class="[table.td, 'tabular-nums']">{{ row.since }}</td>
                        <td :class="[table.td, 'text-right']"><a href="#" class="inline-flex items-center gap-1 underline underline-offset-2">Open thread <PhArrowSquareOut class="size-3.5" aria-hidden="true" /></a></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h2 class="mb-3 text-[16px] font-semibold">Runs</h2>
        <div :class="table.wrap">
            <table :class="table.table">
                <thead><tr :class="table.headRow"><th :class="table.th">Started (Zulu)</th><th :class="table.th">Status</th><th :class="[table.th, 'text-right']">New</th><th :class="[table.th, 'text-right']">Updated</th><th :class="[table.th, 'text-right']">In review</th><th :class="table.th">Started by</th><th :class="table.th">Note</th></tr></thead>
                <tbody>
                    <tr v-for="run in loaRuns" :key="run.id" :class="table.row">
                        <td :class="[table.td, 'font-mono text-[13px] whitespace-nowrap']">{{ run.at.slice(4) }}</td>
                        <td :class="table.td"><FBadge :tone="RUN_STATUS[run.status].tone">{{ RUN_STATUS[run.status].label }}</FBadge></td>
                        <td :class="[table.td, 'text-right tabular-nums']">{{ run.created }}</td>
                        <td :class="[table.td, 'text-right tabular-nums']">{{ run.updated }}</td>
                        <td :class="[table.td, 'text-right tabular-nums']">{{ run.review }}</td>
                        <td :class="[table.td, 'text-muted-foreground']">{{ run.trigger }}</td>
                        <td :class="[table.td, 'text-muted-foreground']">{{ run.note ?? '' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppShell>

    <!-- Platoon scope: sections fold into aggregate rows -->
    <AppShell v-else-if="screen === 'platoon'" active="roster" :crumbs="['Roster', 'Alpha Company', '1st Platoon']" title="1st Platoon">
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
                                <button type="button" class="flex items-center gap-2" :aria-expanded="index === 1"><component :is="index === 1 ? PhCaretDown : PhCaretRight" class="size-3.5 text-muted-foreground" aria-hidden="true" /><span class="font-medium">{{ group.label }}</span><span class="font-mono text-[12px] text-muted-foreground">{{ group.designation }}</span></button>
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
                                <td :class="[table.td, 'pl-11']"><span class="mr-1 text-[12px] text-muted-foreground">{{ trooper.rank }}</span>{{ trooper.name }}</td>
                                <td :class="table.td" colspan="5"><StatusPill :trooper="trooper" quiet-clear /></td>
                                <td :class="table.td"><span class="flex gap-[3px]"><WeekCell v-for="(code, n) in trooper.sp" :key="n" :sp="code" :week="weeks[n]" :size="12" :current="n === last" /></span></td>
                            </tr>
                        </template>
                    </template>
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-[12px] text-muted-foreground">Green 90% and up, light green 75%, amber 60%, red below. Platoon HQ files a staff report instead of a roll call.</p>
    </AppShell>

    <!-- Section scope: the attendance view of the roster -->
    <AppShell v-else active="roster" :crumbs="['Roster', 'Alpha Company', '1st Platoon', section.label]" :title="section.label" :aside-width="screen === 'trooper' ? 440 : 0">
        <template #description>
            <span class="font-mono text-[13px]">{{ section.designation }}</span> · {{ section.leader }} · <span :class="screen === 'loa-stale' || screen === 'loa-never' ? 'font-semibold text-warning' : ''">{{ loaLine }}</span>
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
            <div><dt class="text-[12px] text-muted-foreground">Strength</dt><dd class="text-[18px] font-semibold tabular-nums">{{ k.strength }}</dd></div>
            <div><dt class="text-[12px] text-muted-foreground">RC 30d</dt><dd class="text-[18px] font-semibold tabular-nums">{{ k.rc }}%</dd></div>
            <div><dt class="text-[12px] text-muted-foreground">SP 30d</dt><dd class="text-[18px] font-semibold tabular-nums">{{ k.sp }}%</dd></div>
            <div><dt class="text-[12px] text-muted-foreground">On LOA</dt><dd class="text-[18px] font-semibold tabular-nums">{{ screen === 'loa-never' ? '–' : k.loa }}<span v-if="k.review && screen !== 'loa-never'" class="ml-1 text-[12px] font-normal text-warning">+{{ k.review }} in review</span></dd></div>
            <div><dt class="text-[12px] text-muted-foreground">At risk</dt><dd class="text-[18px] font-semibold text-destructive tabular-nums">{{ k.atRisk }}</dd></div>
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
                        <th v-if="span === 20" :class="[table.th, 'text-right']">RC 30d</th>
                        <th v-if="span === 20" :class="[table.th, 'text-right']">SP 30d</th>
                        <th :class="[table.th, 'pr-6']">
                            <span class="flex gap-[3px]" aria-hidden="true"><span v-for="n in span" :key="n" class="w-3.5 text-[11px] font-normal">{{ monthTicks[from + n - 1] ?? (n === 1 && span === 8 ? weeks[from].slice(2) : '') }}</span></span>
                            <span class="sr-only">Last {{ span }} Cav weeks</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="trooper in sorted" :key="trooper.id" :class="[table.row, statusOf(trooper).key === 'risk' ? 'bg-destructive/5' : '', screen === 'trooper' && trooper.id === focus.id ? 'bg-primary/10' : '']">
                        <td :class="[table.td, 'py-1.5 whitespace-nowrap']">
                            <span class="mr-1.5 inline-block w-9 text-[12px] text-muted-foreground">{{ trooper.rank }}</span><a href="#" class="font-medium hover:underline">{{ trooper.name }}</a>
                            <span class="block pl-[2.625rem] text-[12px] text-muted-foreground">{{ trooper.billet }}</span>
                        </td>
                        <td :class="table.td"><StatusPill v-if="!(screen === 'loa-never' && trooper.loa)" :trooper="trooper" quiet-clear /><span v-else class="text-[12px] text-muted-foreground">All clear</span></td>
                        <td v-if="span === 20" :class="[table.td, 'text-right tabular-nums']">{{ pct(rate(trooper, 'rc')) }}</td>
                        <td v-if="span === 20" :class="[table.td, 'text-right tabular-nums']">{{ pct(rate(trooper, 'sp')) }}</td>
                        <td :class="[table.td, 'pr-6']">
                            <span class="flex gap-[3px]"><WeekCell v-for="n in span" :key="n" :rc="trooper.rc[from + n - 1]" :sp="trooper.sp[from + n - 1]" :week="weeks[from + n - 1]" :current="from + n - 1 === last" :dim="from + n - 1 < 12" /></span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="mt-3"><CellLegend /></div>

        <!-- Trooper record flyout -->
        <template v-if="screen === 'trooper'" #aside>
            <div class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div>
                        <p class="text-[12px] text-muted-foreground">{{ focus.billet }} · {{ section.designation }}</p>
                        <h2 class="text-[18px] font-semibold">{{ focus.rank }} {{ focus.name }}</h2>
                        <div class="mt-1.5"><StatusPill :trooper="focus" /></div>
                    </div>
                    <button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <div class="flex gap-1 border-b border-border px-5">
                    <button v-for="(tab, index) in ['Attendance', 'Details', 'Transfers']" :key="tab" type="button" class="-mb-px h-9 border-b-2 px-2" :class="index === 0 ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground'">{{ tab }}</button>
                </div>
                <div class="flex-1 space-y-5 overflow-auto px-5 py-4">
                    <p class="text-muted-foreground">Missed 3 of the last 4 practices (07Nov, 14Nov, 28Nov). Requested a make-up on 28Nov26, not done yet.</p>
                    <div class="flex gap-2">
                        <FButton size="sm"><PhEnvelopeSimple class="size-3.5" aria-hidden="true" />Send make-up PM</FButton>
                        <FButton size="sm">Open roll call</FButton>
                    </div>
                    <div>
                        <p class="mb-1.5 text-[12px] font-semibold text-muted-foreground">Last 20 weeks</p>
                        <span class="flex gap-[3px]"><WeekCell v-for="(code, n) in focus.sp" :key="n" :rc="focus.rc[n]" :sp="code" :week="weeks[n]" :current="n === last" :size="15" /></span>
                    </div>
                    <table class="w-full text-left text-[13px]">
                        <caption class="mb-1.5 text-left text-[12px] font-semibold text-muted-foreground">Last 8 weeks, newest first</caption>
                        <thead><tr class="border-b border-border text-[12px] text-muted-foreground"><th class="py-1.5 font-semibold">Week</th><th class="font-semibold">Roll call</th><th class="font-semibold">SP</th><th class="font-semibold">Source</th></tr></thead>
                        <tbody>
                            <tr v-for="row in focusWeeks" :key="row.week" class="border-b border-border last:border-b-0">
                                <td class="py-1.5 font-mono text-[12px]">{{ row.week }}</td>
                                <td :class="row.rc === 'Unsigned' ? 'text-destructive' : ''">{{ row.rc }}</td>
                                <td :class="row.sp === 'Not attended' ? 'text-destructive' : row.sp === 'Not marked yet' ? 'text-muted-foreground' : ''">{{ row.sp }}</td>
                                <td class="text-[12px] text-muted-foreground">{{ row.source ?? '–' }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <dl class="grid grid-cols-2 gap-3 text-[13px]">
                        <div><dt class="text-[12px] text-muted-foreground">Milpac ID</dt><dd class="font-mono">{{ focusFacts.milpac }}</dd></div>
                        <div><dt class="text-[12px] text-muted-foreground">Joined 7Cav</dt><dd>{{ focusFacts.joined }}</dd></div>
                    </dl>
                    <a href="#" class="inline-flex items-center gap-1 underline underline-offset-2">Open milpac on 7cav.us <PhArrowSquareOut class="size-3.5" aria-hidden="true" /></a>
                </div>
            </div>
        </template>
    </AppShell>
</template>
