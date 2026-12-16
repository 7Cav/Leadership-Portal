<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhCaretRight, PhCheckCircle } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import { panel } from '../foundation/foundation.js';
import Delta from './Delta.vue';
import ReportStatus from './ReportStatus.vue';
import Sparkline from './Sparkline.vue';
import { attention, chain, companyPrior, delta, KPI, report, spark, STATUS, week } from './data.js';

// Epic 5, variant B "Briefing": calm and document-first. Home reads like a brief: one sentence on where the week
// stands, the few things that need the leader as a numbered list, the 30-day figures in one quiet band, the platoons
// last. The roll-up is an outline of the chain that says in words what each unit is waiting on. Only home and the
// roll-up were picked from B; the report is variant A's.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['home', 'home-new', 'rollup'].includes(value) },
});

const fresh = computed(() => props.screen === 'home-new');
const top = attention.slice(0, 4);
const waitingOn = (node) => (node.children ?? []).filter((child) => child.status !== 'sent');
</script>

<template>
    <!-- Home -->
    <AppShell v-if="screen === 'home' || fresh" active="home" :crumbs="[]" title="This week">
        <template #description>{{ week.range }}</template>
        <template #actions><FButton variant="ghost">{{ fresh ? 'Bravo Company' : 'Alpha Company' }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="max-w-[820px]">
            <p v-if="fresh" class="text-heading leading-7">Bravo Company is new to the portal. Nothing is due yet: reports start once your sections have a roll call marked.</p>
            <p v-else class="text-heading leading-7">
                Alpha Company's report is <strong class="font-semibold">holding</strong>: 5 of 6 section reports are still open. They are due {{ week.due }}, in {{ week.dueIn }}.
            </p>

            <h2 class="mt-8 mb-3 text-section font-semibold">Needs you</h2>
            <div v-if="fresh" class="flex items-center gap-3 text-muted-foreground"><PhCheckCircle class="size-5 text-success" weight="fill" aria-hidden="true" />All clear. Nothing is holding the chain, nobody is at risk and no LOA ends soon.</div>
            <template v-else>
                <ol :class="[panel, 'divide-y divide-border']">
                    <li v-for="(item, index) in top" :key="item.label">
                        <a href="#" class="flex items-center gap-4 px-5 py-3 hover:bg-muted/50">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full border border-border text-caption font-semibold tabular-nums">{{ index + 1 }}</span>
                            <span class="min-w-0 flex-1"><span class="block font-medium">{{ item.label }}</span><span class="block text-caption text-muted-foreground">{{ item.detail }}</span></span>
                            <span class="text-compact text-muted-foreground">{{ item.action }}</span>
                            <PhCaretRight class="size-3.5 text-muted-foreground" aria-hidden="true" />
                        </a>
                    </li>
                </ol>
                <a href="#" class="mt-2 inline-block text-compact underline underline-offset-2">{{ attention.length - top.length }} more</a>
            </template>

            <h2 class="mt-10 mb-3 text-section font-semibold">Last 30 days</h2>
            <dl :class="[panel, 'grid grid-cols-6 divide-x divide-border']">
                <div v-for="kpi in KPI" :key="kpi.key" class="px-4 py-3">
                    <dt class="text-caption text-muted-foreground">{{ kpi.label }}</dt>
                    <dd class="mt-0.5">
                        <span class="text-heading font-semibold tabular-nums">{{ fresh ? (kpi.key === 'strength' ? 24 : kpi.key === 'rc' || kpi.key === 'sp' ? '–' : 0) : `${chain.kpi[kpi.key]}${kpi.unit}` }}</span>
                        <span v-if="!fresh" class="ml-1.5"><Delta :value="delta(kpi.key, chain.kpi, companyPrior)" :unit="kpi.unit" :worse-up="!!kpi.worseUp" :neutral="!!kpi.neutral" /></span>
                        <span class="mt-1.5 block h-6"><Sparkline :points="fresh ? [] : spark[kpi.key]" :label="kpi.label" :width="96" :height="22" /></span>
                    </dd>
                </div>
            </dl>

            <h2 class="mt-10 mb-3 text-section font-semibold">Platoons</h2>
            <ul class="divide-y divide-border border-y border-border">
                <li v-for="unit in fresh ? [{ id: 'b1', unit: '1st Platoon', designation: '1/B/1-7', status: 'not_started' }, { id: 'b2', unit: '2nd Platoon', designation: '2/B/1-7', status: 'not_started' }] : chain.children" :key="unit.id">
                    <a href="#" class="flex items-center gap-4 py-3 hover:bg-muted/40">
                        <span class="w-[220px]"><span class="font-medium">{{ unit.unit }}</span> <span class="ml-1 font-mono text-caption text-muted-foreground">{{ unit.designation }}</span></span>
                        <span class="flex-1 text-muted-foreground tabular-nums">{{ unit.kpi ? `${unit.kpi.strength} troopers · RC ${unit.kpi.rc}% · SP ${unit.kpi.sp}% · ${unit.kpi.atRisk} at risk` : '12 troopers · no attendance yet' }}</span>
                        <ReportStatus :status="unit.status" />
                        <PhCaretRight class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    </a>
                </li>
            </ul>
        </div>
    </AppShell>

    <!-- Roll-up: an outline of the chain -->
    <AppShell v-else active="reports" :crumbs="['Reports', 'Roll-up']" title="Command roll-up" :description="`${week.range} · a unit reports once everything under it has sent`">
        <template #actions><FButton variant="ghost">{{ week.label }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>
        <div class="max-w-[880px]">
            <section :class="panel" aria-labelledby="co">
                <header class="flex items-center justify-between gap-3 px-5 py-4">
                    <div>
                        <h2 id="co" class="text-section font-semibold">{{ chain.unit }} <span class="ml-1 font-mono text-caption font-normal text-muted-foreground">{{ chain.designation }}</span></h2>
                        <p class="text-muted-foreground">Waiting on both platoons.</p>
                    </div>
                    <ReportStatus :status="chain.status" />
                </header>
                <div v-for="(platoon, index) in chain.children" :key="platoon.id" class="border-t border-border">
                    <button type="button" class="flex w-full items-center gap-3 px-5 py-3 text-left hover:bg-muted/40" :aria-expanded="index === 0">
                        <component :is="index === 0 ? PhCaretDown : PhCaretRight" class="size-4 text-muted-foreground" aria-hidden="true" />
                        <span class="min-w-0 flex-1">
                            <span class="font-semibold">{{ platoon.unit }}</span>
                            <span class="block text-caption text-muted-foreground">Waiting on {{ waitingOn(platoon).map((child) => `${child.unit} (${STATUS[child.status].label.toLowerCase()})`).join(', ') }}</span>
                        </span>
                        <ReportStatus :status="platoon.status" />
                    </button>
                    <ul v-if="index === 0" class="pb-2">
                        <li v-for="child in platoon.children" :key="child.id" class="flex items-center gap-3 py-2 pr-5 pl-12" :class="child.mine ? 'bg-primary/8' : ''">
                            <span class="min-w-0 flex-1">
                                <a href="#" class="font-medium hover:underline">{{ child.unit }}</a> <span class="ml-1 font-mono text-caption text-muted-foreground">{{ child.designation }}</span>
                                <span class="block text-caption text-muted-foreground">{{ child.status === 'sent' ? `Sent ${child.sentAt} · ${child.kpi.strength} troopers · RC ${child.kpi.rc}% · SP ${child.kpi.sp}%` : `${child.leader} · ${child.note ?? 'not sent yet'}` }}</span>
                            </span>
                            <ReportStatus :status="child.status" />
                        </li>
                    </ul>
                </div>
            </section>
            <p class="mt-3 text-caption text-muted-foreground">A unit's figures come from the sent reports below it only. Live drafts never stand in for them.</p>
        </div>
    </AppShell>
</template>
