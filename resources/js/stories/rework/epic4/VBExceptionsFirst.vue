<script setup>
import { computed } from 'vue';
import { PhArrowSquareOut, PhArrowsClockwise, PhCaretDown, PhCaretRight, PhCheckCircle, PhEnvelopeSimple } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { panel } from '../foundation/foundation.js';
import CellLegend from './CellLegend.vue';
import StatusPill from './StatusPill.vue';
import WeekCell from './WeekCell.vue';
import { focus, focusFacts, focusWeeks, kpis, loaReview, loaRuns, loaSync, rate, RUN_STATUS, riskOf, section, sections, statusOf, weeks } from './data.js';

// Epic 4, variant B "Exceptions first": management by exception. The section opens on who needs the leader (at risk,
// with the reason in words and the next action), then who is away, and only then the whole section as a calm list with
// an 8-week strip. The 20-week history lives on the trooper's own page. A platoon is one card per section naming its
// exceptions; the LOA sync page leads with the threads it could not read.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['section', 'trooper', 'platoon', 'loa-stale', 'loa-never', 'loa-review'].includes(value) },
});

const rows = section.troopers;
const k = kpis(rows);
const last = weeks.length - 1;
const never = computed(() => props.screen === 'loa-never');
const atRisk = rows.filter((trooper) => statusOf(trooper).key === 'risk');
const away = computed(() => (never.value ? [] : rows.filter((trooper) => trooper.loa)));
const why = {
    24: 'Missed 2 of the last 4 practices, and signed Will not attend twice in a row.',
    25: 'Missed 3 of the last 4 practices. Requested a make-up on 28Nov26, not done yet.',
};
const pct = (value) => (value === null ? '–' : `${value}%`);
const failed = loaRuns.filter((run) => run.status === 'failed');
</script>

<template>
    <!-- Administration: LOA sync, problems first -->
    <AppShell v-if="screen === 'loa-review'" active="sync" :crumbs="['Administration', 'Roster sync', 'LOA threads']" title="LOA threads" :description="`Read from the forum ${loaSync.every}. Last good sync ${loaSync.lastSuccess}.`">
        <template #actions><FButton variant="primary"><PhArrowsClockwise class="size-4" aria-hidden="true" />Sync now</FButton></template>

        <div class="max-w-[880px]">
            <h2 class="text-[16px] font-semibold">{{ loaReview.length }} threads the portal could not read</h2>
            <p class="mt-1 mb-4 text-muted-foreground">Their troopers are never counted absent or at risk while the thread stays unreadable. Ask the trooper to fix the dates on the forum; the next sync picks it up.</p>
            <ul class="space-y-3">
                <li v-for="row in loaReview" :key="row.id" :class="[panel, 'px-5 py-4']">
                    <div class="flex items-baseline justify-between gap-3">
                        <p><span class="font-semibold">{{ row.trooper }}</span> <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ row.unit }}</span> <span class="ml-1 text-muted-foreground">· {{ row.type }} since {{ row.since }}</span></p>
                        <a href="#" class="inline-flex shrink-0 items-center gap-1 underline underline-offset-2">Open thread <PhArrowSquareOut class="size-3.5" aria-hidden="true" /></a>
                    </div>
                    <p class="mt-2"><span class="font-mono text-[13px]">{{ row.raw }}</span></p>
                    <p class="text-[12px] text-muted-foreground">{{ row.why }}</p>
                </li>
            </ul>

            <h2 class="mt-10 text-[16px] font-semibold">Runs that went wrong <span class="font-normal text-muted-foreground tabular-nums">{{ failed.length }}</span></h2>
            <ul :class="[panel, 'mt-3 divide-y divide-border']">
                <li v-for="run in failed" :key="run.id" class="flex items-center gap-4 px-5 py-3">
                    <FBadge :tone="RUN_STATUS[run.status].tone">{{ RUN_STATUS[run.status].label }}</FBadge>
                    <span class="font-mono text-[13px]">{{ run.at }}</span>
                    <span class="flex-1 text-muted-foreground">{{ run.note }}</span>
                </li>
            </ul>
            <p class="mt-2 text-[12px] text-muted-foreground">{{ loaRuns.length - failed.length }} other runs in the last day succeeded. <a href="#" class="underline underline-offset-2">All runs</a></p>
        </div>
    </AppShell>

    <!-- Platoon: one card per section, its exceptions named -->
    <AppShell v-else-if="screen === 'platoon'" active="roster" :crumbs="['Roster', 'Alpha Company', '1st Platoon']" title="1st Platoon" description="18 troopers in 3 sections · last 30 days">
        <template #actions><FButton>Alpha Company › 1st Platoon <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>
        <div class="grid max-w-[1040px] grid-cols-3 gap-4">
            <section v-for="group in sections" :key="group.id" :class="[panel, 'flex flex-col']" :aria-labelledby="`p-${group.id}`">
                <header class="border-b border-border px-5 py-3">
                    <h2 :id="`p-${group.id}`" class="font-semibold">{{ group.label }} <span class="ml-1 font-mono text-[12px] font-normal text-muted-foreground">{{ group.designation }}</span></h2>
                    <p class="text-[12px] text-muted-foreground">{{ group.leader }} · {{ kpis(group.troopers).strength }} troopers</p>
                </header>
                <dl class="grid grid-cols-2 gap-3 px-5 py-3">
                    <div><dt class="text-[12px] text-muted-foreground">RC 30d</dt><dd class="text-[18px] font-semibold tabular-nums">{{ pct(kpis(group.troopers).rc) }}</dd></div>
                    <div><dt class="text-[12px] text-muted-foreground">SP 30d</dt><dd class="text-[18px] font-semibold tabular-nums">{{ pct(kpis(group.troopers).sp) }}</dd></div>
                </dl>
                <div class="mt-auto border-t border-border px-5 py-3">
                    <template v-if="group.troopers.some((trooper) => statusOf(trooper).key !== 'clear' && statusOf(trooper).key !== 'makeup')">
                        <ul class="space-y-1.5">
                            <li v-for="trooper in group.troopers.filter((item) => ['risk', 'loa', 'review'].includes(statusOf(item).key))" :key="trooper.id" class="flex items-center justify-between gap-2">
                                <span class="truncate">{{ trooper.rank }} {{ trooper.name }}</span><StatusPill :trooper="trooper" />
                            </li>
                        </ul>
                    </template>
                    <p v-else class="flex items-center gap-2 text-muted-foreground"><PhCheckCircle class="size-4 text-success" weight="fill" aria-hidden="true" />Nobody at risk or away</p>
                </div>
                <a href="#" class="flex items-center justify-between border-t border-border px-5 py-2.5 text-[13px] hover:bg-muted/50">Open section <PhCaretRight class="size-3.5" aria-hidden="true" /></a>
            </section>
        </div>
    </AppShell>

    <!-- The trooper's own page -->
    <AppShell v-else-if="screen === 'trooper'" active="roster" :crumbs="['Roster', '1st Platoon', section.label, `${focus.rank} ${focus.name}`]" :title="`${focus.rank} ${focus.name}`">
        <template #description>{{ focus.billet }}, {{ focusFacts.unit }}</template>
        <template #actions>
            <FButton><PhEnvelopeSimple class="size-4" aria-hidden="true" />Send make-up PM</FButton>
            <FButton>Open milpac <PhArrowSquareOut class="size-4" aria-hidden="true" /></FButton>
        </template>
        <div class="max-w-[880px]">
            <FNotice tone="critical" title="At risk: missed 3 of the last 4 practices" class="mb-6">
                07Nov, 14Nov and 28Nov26. A make-up was requested on 28Nov26 and is not done yet. A make-up or an attended practice this week clears it.
            </FNotice>

            <h2 class="mb-2 text-[16px] font-semibold">Last 20 weeks</h2>
            <div :class="[panel, 'px-5 py-4']">
                <div class="w-fit">
                    <span class="flex gap-1"><WeekCell v-for="(code, n) in focus.sp" :key="n" :rc="focus.rc[n]" :sp="code" :week="weeks[n]" :current="n === last" :size="22" /></span>
                    <div class="mt-1 flex justify-between text-[12px] text-muted-foreground"><span>25Jul26</span><span>This week</span></div>
                </div>
                <div class="mt-3 border-t border-border pt-3"><CellLegend /></div>
            </div>

            <h2 class="mt-8 mb-2 text-[16px] font-semibold">Last 8 weeks</h2>
            <ul :class="[panel, 'divide-y divide-border']">
                <li v-for="row in focusWeeks" :key="row.week" class="grid grid-cols-[110px_160px_180px_minmax(0,1fr)] items-center px-5 py-2.5">
                    <span class="font-mono text-[13px]">{{ row.week }}</span>
                    <span :class="row.rc === 'Unsigned' ? 'text-destructive' : ''">{{ row.rc }}</span>
                    <span :class="row.sp === 'Not attended' ? 'font-semibold text-destructive' : row.sp === 'Not marked yet' ? 'text-muted-foreground' : ''">{{ row.sp }}</span>
                    <span class="text-[12px] text-muted-foreground">{{ row.source ?? '' }}</span>
                </li>
            </ul>

            <dl class="mt-8 grid grid-cols-4 gap-6">
                <div><dt class="text-[12px] text-muted-foreground">Milpac ID</dt><dd class="font-mono">{{ focusFacts.milpac }}</dd></div>
                <div><dt class="text-[12px] text-muted-foreground">Joined 7Cav</dt><dd>{{ focusFacts.joined }}</dd></div>
                <div><dt class="text-[12px] text-muted-foreground">Time in grade</dt><dd>{{ focusFacts.timeInGrade }}</dd></div>
                <div><dt class="text-[12px] text-muted-foreground">Source</dt><dd>Cav roster, synced 17:02Z</dd></div>
            </dl>
        </div>
    </AppShell>

    <!-- The section -->
    <AppShell v-else active="roster" :crumbs="['Roster', 'Alpha Company', '1st Platoon', section.label]" :title="section.label">
        <template #description><span class="font-mono text-[13px]">{{ section.designation }}</span> · {{ section.leader }} · {{ k.strength }} troopers · RC {{ k.rc }}% · SP {{ k.sp }}% over 30 days</template>
        <template #actions><FButton>{{ section.label }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="max-w-[960px]">
            <FNotice v-if="screen === 'loa-stale'" tone="warning" title="Leave shown as of 06Dec26 18:30Z" class="mb-6">
                The LOA sync has failed since {{ loaSync.failedSince }}. A leave posted after that is missing here.
                <template #action><FButton size="sm">See LOA sync</FButton></template>
            </FNotice>
            <FNotice v-if="never" tone="warning" title="Leave has never been read from the forum" class="mb-6">
                Nobody shows as away, and at-risk flags may include troopers who are on leave. An Admin can run the first LOA sync.
            </FNotice>

            <h2 class="text-[16px] font-semibold">Needs you <span class="font-normal text-muted-foreground tabular-nums">{{ atRisk.length }}</span></h2>
            <ul class="mt-3 space-y-2">
                <li v-for="trooper in atRisk" :key="trooper.id" :class="[panel, 'flex items-center gap-4 border-l-[3px] border-l-destructive px-5 py-3.5']">
                    <div class="min-w-0 flex-1">
                        <p class="flex items-center gap-2"><a href="#" class="font-semibold hover:underline">{{ trooper.rank }} {{ trooper.name }}</a><FBadge tone="bad">At risk · {{ riskOf(trooper).missed }} of 4 missed</FBadge></p>
                        <p class="mt-0.5 text-muted-foreground">{{ why[trooper.id] }}</p>
                    </div>
                    <span class="flex gap-[3px]"><WeekCell v-for="n in 4" :key="n" :rc="trooper.rc[last - 5 + n]" :sp="trooper.sp[last - 5 + n]" :week="weeks[last - 5 + n]" :size="14" /></span>
                    <FButton size="sm"><PhEnvelopeSimple class="size-3.5" aria-hidden="true" />Make-up PM</FButton>
                </li>
            </ul>

            <h2 class="mt-8 text-[16px] font-semibold">Away <span class="font-normal text-muted-foreground tabular-nums">{{ away.length }}</span></h2>
            <ul v-if="away.length" :class="[panel, 'mt-3 divide-y divide-border']">
                <li v-for="trooper in away" :key="trooper.id" class="flex items-center gap-4 px-5 py-2.5">
                    <span class="flex-1">{{ trooper.rank }} {{ trooper.name }}</span>
                    <span v-if="trooper.loa.status === 'needs_review'" class="text-[12px] text-muted-foreground">Thread says {{ trooper.loa.raw }}; not counted as absent</span>
                    <StatusPill :trooper="trooper" />
                </li>
            </ul>
            <p v-else class="mt-2 text-muted-foreground">{{ never ? 'Unknown until the first LOA sync.' : 'Nobody is on leave.' }}</p>
            <p v-if="away.length" class="mt-2 text-[12px] text-muted-foreground">From {{ loaSync.source }}, synced {{ screen === 'loa-stale' ? loaSync.staleSince : loaSync.lastSuccess }}.</p>

            <details class="mt-8" open>
                <summary class="flex cursor-pointer list-none items-center gap-2 text-[16px] font-semibold"><PhCaretDown class="size-4 text-muted-foreground" aria-hidden="true" />Everyone <span class="font-normal text-muted-foreground tabular-nums">{{ rows.length }}</span></summary>
                <ul :class="[panel, 'mt-3 divide-y divide-border']">
                    <li class="grid grid-cols-[minmax(0,1fr)_170px_64px_64px_150px] gap-4 bg-muted px-5 py-2 text-[12px] font-semibold text-muted-foreground"><span>Trooper</span><span>Last 8 weeks</span><span class="text-right">RC 30d</span><span class="text-right">SP 30d</span><span>Status</span></li>
                    <li v-for="trooper in rows" :key="trooper.id" class="grid grid-cols-[minmax(0,1fr)_170px_64px_64px_150px] items-center gap-4 px-5 py-2">
                        <span class="truncate"><span class="mr-1 text-[12px] text-muted-foreground">{{ trooper.rank }}</span><a href="#" class="hover:underline">{{ trooper.name }}</a> <span class="text-[12px] text-muted-foreground">{{ trooper.billet }}</span></span>
                        <span class="flex gap-[3px]"><WeekCell v-for="n in 8" :key="n" :rc="trooper.rc[last - 8 + n]" :sp="trooper.sp[last - 8 + n]" :week="weeks[last - 8 + n]" :size="12" :current="n === 8" /></span>
                        <span class="text-right tabular-nums">{{ pct(rate(trooper, 'rc')) }}</span>
                        <span class="text-right tabular-nums">{{ pct(rate(trooper, 'sp')) }}</span>
                        <span><StatusPill v-if="!(never && trooper.loa)" :trooper="trooper" quiet-clear /><span v-else class="text-[12px] text-muted-foreground">All clear</span></span>
                    </li>
                </ul>
                <div class="mt-3"><CellLegend /></div>
            </details>
        </div>
    </AppShell>
</template>
