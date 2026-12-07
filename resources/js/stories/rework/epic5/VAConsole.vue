<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhCaretRight, PhCheck, PhCheckCircle, PhCircle, PhPencilSimple, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { floating, input, panel, table } from '../foundation/foundation.js';
import Delta from './Delta.vue';
import ReportDoc from './ReportDoc.vue';
import ReportStatus from './ReportStatus.vue';
import Sparkline from './Sparkline.vue';
import { attention, ATTENTION, chain, companyPrior, delta, KPI, report, spark, week } from './data.js';

// Epic 5, variant A "Command console": the portal's console applied to reports. Home is six KPI tiles with their
// 30-day line, the Needs attention worklist and the units below in one table. A report is a record page: the checks
// and the notes on the left, the live document on the right, a dialog to confirm the send. The roll-up is a tree grid
// of the chain with the selected unit's report docked beside it, as today.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['home', 'home-new', 'report', 'report-empty', 'presend', 'sent', 'rollup'].includes(value) },
});

const fresh = computed(() => props.screen === 'home-new');
const reportScreen = computed(() => ['report', 'report-empty', 'presend', 'sent'].includes(props.screen));
const sent = computed(() => props.screen === 'sent');
const empty = computed(() => props.screen === 'report-empty');
const groups = computed(() => (fresh.value ? [] : Object.keys(ATTENTION).map((kind) => ({ kind, label: ATTENTION[kind], items: attention.filter((item) => item.kind === kind) }))));
// Bravo Company is new to the portal: its platoons exist, with no attendance or reports yet.
const units = computed(() =>
    fresh.value
        ? ['1st Platoon', '2nd Platoon'].map((unit, index) => ({ id: `b${index}`, unit, designation: `${index + 1}/B/1-7`, status: 'not_started', kpi: { strength: 12, rc: null, sp: null, atRisk: 0, loa: 0 } }))
        : chain.children,
);
const pct = (value) => (value === null ? '–' : `${value}%`);
const flat = (node, depth = 0) => [{ ...node, depth }, ...(node.children ?? []).flatMap((child) => flat(child, depth + 1))];
const rows = flat(chain);
const kpiCell = (node, key) => `${node.kpi[key]}${key === 'rc' || key === 'sp' ? '%' : ''}`;
</script>

<template>
    <!-- Home: the dashboard (5.9 to 5.11) -->
    <AppShell v-if="screen === 'home' || fresh" active="home" :crumbs="[]" :title="fresh ? 'Bravo Company' : 'Alpha Company'">
        <template #description>{{ week.range }} · reports due {{ week.due }}, in {{ week.dueIn }}</template>
        <template #actions><FButton>{{ fresh ? 'Bravo Company' : 'Alpha Company' }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="mb-6 grid grid-cols-6 gap-3">
            <div v-for="kpi in KPI" :key="kpi.key" :class="[panel, 'px-4 py-3']">
                <p class="text-[12px] text-muted-foreground">{{ kpi.label }}</p>
                <p class="mt-0.5 flex items-baseline gap-2">
                    <span class="text-[22px] font-semibold tabular-nums" :class="kpi.key === 'atRisk' && !fresh ? 'text-destructive' : ''">{{ fresh ? (kpi.key === 'strength' ? 24 : kpi.key === 'rc' || kpi.key === 'sp' ? '–' : 0) : `${chain.kpi[kpi.key]}${kpi.unit}` }}</span>
                    <Delta v-if="!fresh" :value="delta(kpi.key, chain.kpi, companyPrior)" :unit="kpi.unit" :worse-up="!!kpi.worseUp" :neutral="!!kpi.neutral" />
                </p>
                <div class="mt-2 h-7"><Sparkline :points="fresh ? [] : spark[kpi.key]" :label="kpi.label" :width="140" /></div>
            </div>
        </div>
        <p v-if="fresh" class="-mt-4 mb-6 text-[12px] text-muted-foreground">Bravo Company has no sent reports yet. Rates show once a week has been marked, and the lines once there are a few weeks of history.</p>

        <div class="grid grid-cols-[minmax(0,1fr)_400px] gap-5">
            <section aria-labelledby="units">
                <h2 id="units" class="mb-3 text-[16px] font-semibold">Platoons</h2>
                <div :class="table.wrap">
                    <table :class="table.table">
                        <thead>
                            <tr :class="table.headRow">
                                <th :class="table.th">Unit</th>
                                <th :class="[table.th, 'text-right']">Strength</th>
                                <th :class="[table.th, 'text-right']">RC 30d</th>
                                <th :class="[table.th, 'text-right']">SP 30d</th>
                                <th :class="[table.th, 'text-right']">At risk</th>
                                <th :class="[table.th, 'text-right']">On LOA</th>
                                <th :class="table.th">This week's report</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="unit in units" :key="unit.id" :class="table.row">
                                <td :class="table.td"><a href="#" class="font-medium hover:underline">{{ unit.unit }}</a> <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ unit.designation }}</span></td>
                                <td :class="[table.td, 'text-right tabular-nums']">{{ unit.kpi.strength }}</td>
                                <td :class="[table.td, 'text-right tabular-nums']">{{ pct(unit.kpi.rc) }}</td>
                                <td :class="[table.td, 'text-right tabular-nums']">{{ pct(unit.kpi.sp) }}</td>
                                <td :class="[table.td, 'text-right tabular-nums', unit.kpi.atRisk ? 'font-semibold text-destructive' : 'text-muted-foreground']">{{ unit.kpi.atRisk }}</td>
                                <td :class="[table.td, 'text-right tabular-nums']">{{ unit.kpi.loa }}</td>
                                <td :class="[table.td, 'py-2']"><ReportStatus :status="unit.status" /> <span v-if="unit.waiting" class="mt-0.5 block text-[12px] text-muted-foreground">{{ unit.waiting }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-[12px] text-muted-foreground">Figures of unsent reports are live from attendance. <a href="#" class="underline underline-offset-2">Open the roll-up</a></p>
            </section>

            <section aria-labelledby="attention" :class="[panel, 'self-start']">
                <header class="flex items-baseline justify-between border-b border-border px-4 py-3">
                    <h2 id="attention" class="font-semibold">Needs attention</h2>
                    <span class="text-[12px] text-muted-foreground tabular-nums">{{ fresh ? 0 : attention.length }}</span>
                </header>
                <div v-if="fresh" class="px-4 py-8 text-center">
                    <PhCheckCircle class="mx-auto size-6 text-success" weight="fill" aria-hidden="true" />
                    <p class="mt-2 font-semibold">All clear</p>
                    <p class="mt-1 text-muted-foreground">No reports holding the chain, nobody at risk and no LOAs ending soon.</p>
                </div>
                <div v-for="group in groups" v-else :key="group.kind" class="border-b border-border last:border-b-0">
                    <p class="px-4 pt-3 pb-1 text-[12px] font-semibold text-muted-foreground">{{ group.label }} · {{ group.items.length }}</p>
                    <ul>
                        <li v-for="item in group.items" :key="item.label">
                            <a href="#" class="flex items-start justify-between gap-3 px-4 py-2 hover:bg-muted/50">
                                <span class="min-w-0"><span class="block font-medium">{{ item.label }}</span><span class="block text-[12px] text-muted-foreground">{{ item.detail }}</span></span>
                                <PhCaretRight class="mt-1 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            </a>
                        </li>
                    </ul>
                </div>
            </section>
        </div>
    </AppShell>

    <!-- Command roll-up (5.7, 5.8) -->
    <AppShell v-else-if="screen === 'rollup'" active="reports" :crumbs="['Reports', 'Roll-up']" title="Command roll-up" :description="`${week.range} · rolls up from sent reports only`">
        <template #actions><FButton>{{ week.label }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>
        <div class="grid grid-cols-[minmax(0,1fr)_420px] gap-5">
            <div :class="table.wrap">
                <table :class="table.table" role="treegrid" aria-label="The chain under Alpha Company">
                    <thead>
                        <tr :class="table.headRow">
                            <th :class="table.th">Unit</th>
                            <th :class="[table.th, 'text-right']">Strength</th>
                            <th :class="[table.th, 'text-right']">RC</th>
                            <th :class="[table.th, 'text-right']">SP</th>
                            <th :class="[table.th, 'text-right']">At risk</th>
                            <th :class="table.th">Report</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="node in rows" :key="node.id" :class="[table.row, node.id === 'a1' ? 'bg-primary/10' : '']" :aria-level="node.depth + 1" :aria-selected="node.id === 'a1'">
                            <td :class="table.td">
                                <span class="flex items-center gap-1.5" :style="{ paddingLeft: `${node.depth * 20}px` }">
                                    <component :is="node.children ? PhCaretDown : 'span'" class="size-3.5 text-muted-foreground" :class="node.children ? '' : 'inline-block w-3.5'" aria-hidden="true" />
                                    <span :class="node.depth < 2 ? 'font-semibold' : ''">{{ node.unit }}</span>
                                    <span class="font-mono text-[12px] text-muted-foreground">{{ node.designation }}</span>
                                </span>
                            </td>
                            <td v-for="key in ['strength', 'rc', 'sp', 'atRisk']" :key="key" :class="[table.td, 'text-right tabular-nums', node.live ? 'text-muted-foreground' : '']">{{ kpiCell(node, key) }}</td>
                            <td :class="table.td"><ReportStatus :status="node.status" /></td>
                        </tr>
                    </tbody>
                </table>
                <p class="border-t border-border px-4 py-2 text-[12px] text-muted-foreground">Gray figures are live from attendance, not yet sent.</p>
            </div>

            <aside :class="[panel, 'self-start']" aria-labelledby="sel">
                <header class="border-b border-border px-5 py-3">
                    <p class="text-[12px] text-muted-foreground">Selected</p>
                    <h2 id="sel" class="flex items-center gap-2 text-[16px] font-semibold">1st Platoon <ReportStatus status="holding" /></h2>
                </header>
                <div class="space-y-4 px-5 py-4">
                    <FNotice tone="warning" title="Waiting on 3 sections">1st Platoon rolls up from its sections' sent reports only. Their live drafts are never used in its place.</FNotice>
                    <ul class="divide-y divide-border rounded-md border border-border">
                        <li v-for="child in chain.children[0].children" :key="child.id" class="flex items-center justify-between gap-3 px-3 py-2">
                            <span><span class="font-medium">{{ child.unit }}</span><span class="block text-[12px] text-muted-foreground">{{ child.status === 'sent' ? `Sent ${child.sentAt}` : child.note ?? child.leader }}</span></span>
                            <ReportStatus :status="child.status" />
                        </li>
                    </ul>
                    <div class="flex gap-2"><FButton size="sm">Open 1st Platoon report</FButton><FButton size="sm" variant="ghost">Message the leaders</FButton></div>
                </div>
            </aside>
        </div>
    </AppShell>

    <!-- A section's report (5.3 to 5.6) -->
    <AppShell v-else-if="reportScreen" active="reports" :crumbs="['Reports', week.forum, report.designation]" :title="`${report.unit} weekly report`">
        <template #description>
            <ReportStatus :status="sent ? 'sent' : 'draft'" />
            <span class="ml-2">{{ week.range }} · {{ sent ? `sent ${report.sentAt}` : `due ${week.due}` }}</span>
        </template>
        <template #actions>
            <FButton v-if="sent"><PhPencilSimple class="size-4" aria-hidden="true" />Edit report</FButton>
            <FButton v-else variant="primary" :disabled="empty">Review and send</FButton>
        </template>

        <FNotice v-if="sent" tone="success" title="Sent and frozen" class="mb-5">This is the report as command received it. Editing reopens it as a draft; the sent version stays the record until you send again.</FNotice>

        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] gap-6">
            <div v-if="!sent" class="space-y-5">
                <section :class="panel" aria-labelledby="checks">
                    <h2 id="checks" class="border-b border-border px-5 py-3 font-semibold">Before you send</h2>
                    <ul class="divide-y divide-border">
                        <li v-for="(check, index) in report.checks" :key="check.label" class="flex items-center gap-3 px-5 py-2.5">
                            <component :is="empty && index < 2 ? PhCircle : PhCheckCircle" class="size-4" :class="empty && index < 2 ? 'text-muted-foreground' : 'text-success'" :weight="empty && index < 2 ? 'regular' : 'fill'" aria-hidden="true" />
                            <span class="flex-1">{{ check.label }}<span v-if="check.optional" class="text-muted-foreground"> (optional)</span></span>
                            <a v-if="empty && index === 0" href="#" class="text-[12px] underline underline-offset-2">Open roll call</a>
                        </li>
                    </ul>
                </section>
                <label class="block">
                    <span class="mb-1.5 block font-semibold">Training subject</span>
                    <input :class="input" :value="report.training" />
                    <span class="mt-1 block text-[12px] text-muted-foreground">{{ report.trainingFrom }}</span>
                </label>
                <label class="block">
                    <span class="mb-1.5 block font-semibold">Notes for command</span>
                    <textarea :class="[input, 'h-32 py-2']" :value="empty ? '' : report.notes" placeholder="Anything command should know about this week" />
                    <span class="mt-1 block text-[12px] text-muted-foreground">Draft saved 20:02Z · frozen with the report when you send</span>
                </label>
            </div>
            <section :class="[panel, 'px-6 py-5', sent ? 'col-span-2 max-w-[760px]' : '']" aria-label="Preview, as command will see it">
                <p v-if="!sent" class="mb-3 text-[12px] font-semibold text-muted-foreground">Preview, as command will see it</p>
                <ReportDoc :sent="sent" :empty="empty" :first="empty" :notes="empty ? '' : null" />
            </section>
        </div>

        <!-- Pre-send overview (5.5) -->
        <div v-if="screen === 'presend'" class="fixed inset-0 z-30 grid place-items-center bg-foreground/20 p-6">
            <div :class="[floating, 'w-full max-w-[560px]']" role="dialog" aria-modal="true" aria-labelledby="ps">
                <div class="flex items-start justify-between gap-3 px-6 pt-5">
                    <div>
                        <h2 id="ps" class="text-[18px] font-semibold">Send the 2nd Section report?</h2>
                        <p class="mt-1 text-muted-foreground">These numbers and notes freeze as they are. Command sees exactly this.</p>
                    </div>
                    <button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" aria-label="Cancel"><PhX class="size-4" aria-hidden="true" /></button>
                </div>
                <dl class="mx-6 mt-4 grid grid-cols-3 gap-3 rounded-md border border-border px-4 py-3">
                    <div v-for="kpi in KPI" :key="kpi.key">
                        <dt class="text-[12px] text-muted-foreground">{{ kpi.label }}</dt>
                        <dd class="flex items-baseline gap-1.5"><span class="font-semibold tabular-nums">{{ report.now[kpi.key] }}{{ kpi.unit }}</span><Delta :value="delta(kpi.key)" :unit="kpi.unit" :worse-up="!!kpi.worseUp" :neutral="!!kpi.neutral" /></dd>
                    </div>
                </dl>
                <p class="mx-6 mt-3 line-clamp-2 text-muted-foreground">Notes: {{ report.notes }}</p>
                <label class="mx-6 mt-4 flex items-start gap-2"><input type="checkbox" class="mt-0.5 size-4" checked /><span>I have read the preview and my notes as command will see them</span></label>
                <div class="mt-5 flex justify-end gap-2 border-t border-border px-6 py-3">
                    <FButton variant="ghost">Keep as draft</FButton>
                    <FButton variant="primary"><PhCheck class="size-4" aria-hidden="true" />Send report</FButton>
                </div>
            </div>
        </div>
    </AppShell>
</template>
