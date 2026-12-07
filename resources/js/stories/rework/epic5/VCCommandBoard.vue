<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhCheck, PhCheckCircle, PhCircle, PhPencilSimple, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { input, panel } from '../foundation/foundation.js';
import Delta from './Delta.vue';
import ReportDoc from './ReportDoc.vue';
import ReportStatus from './ReportStatus.vue';
import Sparkline from './Sparkline.vue';
import { attention, ATTENTION, chain, companyPrior, delta, KPI, report, spark, week } from './data.js';

// Epic 5, variant C "Command board": dense and split. Home is one table of the whole chain, every level at once with
// heat on the rates and the send status, and a rail with the six figures and the worklist. A report is the figures
// and the document on the left with a rail on the right that holds the checks, the notes and the send; confirming
// happens in the rail. The roll-up is drawn as the chain itself: company, platoons, sections, left to right.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['home', 'home-new', 'report', 'report-empty', 'presend', 'sent', 'rollup'].includes(value) },
});

const fresh = computed(() => props.screen === 'home-new');
const sent = computed(() => props.screen === 'sent');
const empty = computed(() => props.screen === 'report-empty');
const presend = computed(() => props.screen === 'presend');
const flat = (node, depth = 0) => [{ ...node, depth }, ...(node.children ?? []).flatMap((child) => flat(child, depth + 1))];
const rows = flat(chain);
const heat = (value) => (value >= 90 ? 'bg-success/15' : value >= 75 ? 'bg-success/8' : value >= 60 ? 'bg-warning/15' : 'bg-destructive/15');
const BORDER = { sent: 'border-success/50', draft: 'border-info/50', holding: 'border-warning/60', not_started: 'border-border border-dashed' };
</script>

<template>
    <!-- Home: the chain in one table, a rail beside it -->
    <AppShell v-if="screen === 'home' || fresh" active="home" :crumbs="[]" :title="fresh ? 'Bravo Company' : 'Alpha Company'">
        <template #description>{{ week.range }} · reports due {{ week.due }}</template>
        <template #actions><FButton>{{ fresh ? 'Bravo Company' : 'Alpha Company' }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="grid grid-cols-[minmax(0,1fr)_320px] gap-5">
            <div :class="[panel, 'self-start overflow-hidden']">
                <div class="grid grid-cols-[minmax(0,1.6fr)_70px_70px_70px_70px_70px_130px] gap-2 border-b border-border bg-muted px-4 py-2.5 text-[12px] font-semibold text-muted-foreground">
                    <span>Unit</span><span class="text-right">Strength</span><span class="text-right">RC 30d</span><span class="text-right">SP 30d</span><span class="text-right">At risk</span><span class="text-right">On LOA</span><span>Report</span>
                </div>
                <div v-if="fresh" class="px-6 py-12 text-center">
                    <p class="font-semibold">No reports yet</p>
                    <p class="mt-1 text-muted-foreground">Bravo Company's units show here once their sections have marked a roll call.</p>
                </div>
                <a v-for="node in fresh ? [] : rows" v-else :key="node.id" href="#" class="grid grid-cols-[minmax(0,1.6fr)_70px_70px_70px_70px_70px_130px] items-center gap-2 border-b border-border px-4 py-2 last:border-b-0 hover:bg-muted/40">
                    <span class="min-w-0 truncate" :style="{ paddingLeft: `${node.depth * 18}px` }"><span :class="node.depth < 2 ? 'font-semibold' : ''">{{ node.unit }}</span> <span class="font-mono text-[12px] text-muted-foreground">{{ node.designation }}</span></span>
                    <span class="text-right tabular-nums">{{ node.kpi.strength }}</span>
                    <span class="rounded px-1 text-right tabular-nums" :class="heat(node.kpi.rc)">{{ node.kpi.rc }}%</span>
                    <span class="rounded px-1 text-right tabular-nums" :class="heat(node.kpi.sp)">{{ node.kpi.sp }}%</span>
                    <span class="text-right tabular-nums" :class="node.kpi.atRisk ? 'font-semibold text-destructive' : 'text-muted-foreground'">{{ node.kpi.atRisk }}</span>
                    <span class="text-right tabular-nums">{{ node.kpi.loa }}</span>
                    <span><ReportStatus :status="node.status" /></span>
                </a>
            </div>

            <aside class="space-y-4" aria-label="Figures and worklist">
                <dl :class="[panel, 'divide-y divide-border']">
                    <div v-for="kpi in KPI" :key="kpi.key" class="flex items-center justify-between gap-3 px-4 py-2">
                        <div>
                            <dt class="text-[12px] text-muted-foreground">{{ kpi.label }}</dt>
                            <dd class="flex items-baseline gap-1.5"><span class="font-semibold tabular-nums">{{ fresh ? (kpi.key === 'strength' ? 24 : kpi.key === 'rc' || kpi.key === 'sp' ? '–' : 0) : `${chain.kpi[kpi.key]}${kpi.unit}` }}</span><Delta v-if="!fresh" :value="delta(kpi.key, chain.kpi, companyPrior)" :unit="kpi.unit" :worse-up="!!kpi.worseUp" :neutral="!!kpi.neutral" /></dd>
                        </div>
                        <Sparkline :points="fresh ? [] : spark[kpi.key]" :label="kpi.label" :width="90" :height="24" />
                    </div>
                </dl>
                <section :class="panel" aria-labelledby="att">
                    <h2 id="att" class="border-b border-border px-4 py-2.5 font-semibold">Needs attention <span class="font-normal text-muted-foreground tabular-nums">{{ fresh ? 0 : attention.length }}</span></h2>
                    <p v-if="fresh" class="flex items-center gap-2 px-4 py-4 text-muted-foreground"><PhCheckCircle class="size-4 text-success" weight="fill" aria-hidden="true" />All clear</p>
                    <ul v-else class="divide-y divide-border">
                        <li v-for="item in attention" :key="item.label">
                            <a href="#" class="block px-4 py-2 hover:bg-muted/50">
                                <span class="block text-[12px] text-muted-foreground">{{ ATTENTION[item.kind] }}</span>
                                <span class="block text-[13px] font-medium">{{ item.label }}</span>
                            </a>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </AppShell>

    <!-- Roll-up drawn as the chain -->
    <AppShell v-else-if="screen === 'rollup'" active="reports" :crumbs="['Reports', 'Roll-up']" title="Command roll-up" :description="`${week.range} · from sent reports only`">
        <template #actions><FButton>{{ week.label }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>
        <div class="grid grid-cols-[220px_260px_minmax(0,1fr)] items-start gap-x-8">
            <div :class="[panel, 'border-2 px-4 py-3', BORDER[chain.status]]">
                <p class="font-semibold">{{ chain.unit }}</p>
                <p class="mb-2 font-mono text-[12px] text-muted-foreground">{{ chain.designation }}</p>
                <ReportStatus :status="chain.status" />
                <p class="mt-2 text-[12px] text-muted-foreground">Waiting on both platoons</p>
            </div>
            <div class="space-y-3">
                <div v-for="platoon in chain.children" :key="platoon.id" :class="[panel, 'border-2 px-4 py-3', BORDER[platoon.status]]">
                    <p class="font-semibold">{{ platoon.unit }}</p>
                    <p class="mb-2 text-[12px] text-muted-foreground tabular-nums">{{ platoon.kpi.strength }} · RC {{ platoon.kpi.rc }}% · SP {{ platoon.kpi.sp }}%</p>
                    <ReportStatus :status="platoon.status" />
                    <p class="mt-2 text-[12px] text-muted-foreground">{{ platoon.waiting }}</p>
                </div>
            </div>
            <div class="space-y-5">
                <div v-for="platoon in chain.children" :key="platoon.id">
                    <p class="mb-1.5 text-[12px] font-semibold text-muted-foreground">{{ platoon.unit }}</p>
                    <div class="grid grid-cols-2 gap-2">
                        <a v-for="child in platoon.children" :key="child.id" href="#" :class="[panel, 'border-2 px-3 py-2 hover:bg-muted/40', BORDER[child.status]]">
                            <span class="flex items-center justify-between gap-2"><span class="font-medium">{{ child.unit }}</span><ReportStatus :status="child.status" /></span>
                            <span class="block text-[12px] text-muted-foreground">{{ child.status === 'sent' ? `Sent ${child.sentAt}` : child.note ?? child.leader }}</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <p class="mt-6 text-[12px] text-muted-foreground">Border: green sent, blue draft, amber holding on the units below, dashed not started. A unit's figures come from sent reports below it only.</p>
    </AppShell>

    <!-- A section's report: figures and document left, the rail right -->
    <AppShell v-else active="reports" :crumbs="['Reports', week.forum, report.designation]" :title="`${report.designation} · weekly report`">
        <template #description><ReportStatus :status="sent ? 'sent' : 'draft'" /><span class="ml-2">{{ week.range }}</span></template>

        <div class="grid grid-cols-[minmax(0,1fr)_340px] gap-5">
            <div :class="[panel, 'px-7 py-5']"><ReportDoc :sent="sent" :empty="empty" :first="empty" :hide-notes="!sent" /></div>

            <aside class="space-y-4 self-start" aria-label="Send">
                <template v-if="sent">
                    <div :class="[panel, 'px-4 py-3']">
                        <p class="flex items-center gap-2 font-semibold"><PhCheckCircle class="size-4 text-success" weight="fill" aria-hidden="true" />Sent {{ report.sentAt }}</p>
                        <p class="mt-1 text-[12px] text-muted-foreground">Frozen. Editing reopens it as a draft; this version stays the record until you send again.</p>
                        <FButton size="sm" class="mt-3"><PhPencilSimple class="size-3.5" aria-hidden="true" />Edit report</FButton>
                    </div>
                </template>
                <template v-else-if="presend">
                    <div :class="[panel, 'border-2 border-primary px-4 py-4']" role="region" aria-labelledby="confirm">
                        <h2 id="confirm" class="font-semibold">Send and freeze?</h2>
                        <ul class="mt-2 space-y-1 text-[13px]">
                            <li v-for="kpi in KPI" :key="kpi.key" class="flex justify-between"><span class="text-muted-foreground">{{ kpi.label }}</span><span class="flex items-baseline gap-1.5"><span class="font-semibold tabular-nums">{{ report.now[kpi.key] }}{{ kpi.unit }}</span><Delta :value="delta(kpi.key)" :unit="kpi.unit" :worse-up="!!kpi.worseUp" :neutral="!!kpi.neutral" /></span></li>
                        </ul>
                        <p class="mt-2 text-[12px] text-muted-foreground">With your notes ({{ report.notes.length }} characters) and 2 reasons for missed practice.</p>
                        <label class="mt-3 flex items-start gap-2 text-[13px]"><input type="checkbox" class="mt-0.5 size-4" checked />I have read the preview and my notes as command will see them</label>
                        <div class="mt-4 flex gap-2"><FButton variant="primary" block><PhCheck class="size-4" aria-hidden="true" />Send report</FButton><FButton variant="ghost">Back</FButton></div>
                    </div>
                </template>
                <template v-else>
                    <section :class="panel" aria-labelledby="chk">
                        <h2 id="chk" class="border-b border-border px-4 py-2.5 font-semibold">Checks</h2>
                        <ul class="px-4 py-2">
                            <li v-for="(check, index) in report.checks" :key="check.label" class="flex items-center gap-2 py-1 text-[13px]">
                                <component :is="empty && index < 2 ? PhCircle : PhCheckCircle" class="size-4" :class="empty && index < 2 ? 'text-muted-foreground' : 'text-success'" :weight="empty && index < 2 ? 'regular' : 'fill'" aria-hidden="true" />{{ check.label }}
                            </li>
                        </ul>
                    </section>
                    <FNotice v-if="empty" tone="warning" title="No attendance marked yet">Close the roll call to fill the report. <template #action><FButton size="sm">Roll call</FButton></template></FNotice>
                    <label class="block"><span class="mb-1.5 block font-semibold">Notes for command</span><textarea :class="[input, 'h-36 py-2']" :value="empty ? '' : report.notes" placeholder="Anything command should know" /></label>
                    <FButton variant="primary" block :disabled="empty">Review and send</FButton>
                    <p class="text-[12px] text-muted-foreground">Draft saved 20:02Z. Up the chain, this report holds 1st Platoon and Alpha Company.</p>
                </template>
                <p v-if="empty" class="flex items-center gap-2 text-[12px] text-muted-foreground"><PhWarning class="size-3.5" aria-hidden="true" />First report for this section: no change since last week is shown.</p>
            </aside>
        </div>
    </AppShell>
</template>
