<script setup>
import { computed } from 'vue';
import { PhCheck, PhCheckCircle, PhCircle, PhPencilSimple, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { floating, input, panel } from '../foundation/foundation.js';
import Delta from './Delta.vue';
import ReportDoc from './ReportDoc.vue';
import ReportStatus from './ReportStatus.vue';
import { delta, KPI, report, week } from './data.js';

// Epic 5, the picked report from variant A "Command console": a record page with the checks and the notes on the
// left, the live document on the right and a dialog to confirm the send. Home and the roll-up are variant B's.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['report', 'report-empty', 'presend', 'sent'].includes(value) },
});

const sent = computed(() => props.screen === 'sent');
const empty = computed(() => props.screen === 'report-empty');
</script>

<template>
    <!-- A section's report (5.3 to 5.6) -->
    <AppShell active="reports" :crumbs="['Reports', week.forum, report.designation]" :title="`${report.unit} weekly report`">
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
                            <a v-if="empty && index === 0" href="#" class="text-caption underline underline-offset-2">Open roll call</a>
                        </li>
                    </ul>
                </section>
                <label class="block">
                    <span class="mb-1.5 block font-semibold">Training subject</span>
                    <input :class="input" :value="report.training" />
                    <span class="mt-1 block text-caption text-muted-foreground">{{ report.trainingFrom }}</span>
                </label>
                <label class="block">
                    <span class="mb-1.5 block font-semibold">Notes for command</span>
                    <textarea :class="[input, 'h-32 py-2']" :value="empty ? '' : report.notes" placeholder="Anything command should know about this week" />
                    <span class="mt-1 block text-caption text-muted-foreground">Draft saved 20:02Z · frozen with the report when you send</span>
                </label>
            </div>
            <section :class="[panel, 'px-6 py-5', sent ? 'col-span-2 max-w-[760px]' : '']" aria-label="Preview, as command will see it">
                <p v-if="!sent" class="mb-3 text-caption font-semibold text-muted-foreground">Preview, as command will see it</p>
                <ReportDoc :sent="sent" :empty="empty" :first="empty" :notes="empty ? '' : null" />
            </section>
        </div>

        <!-- Pre-send overview (5.5) -->
        <div v-if="screen === 'presend'" class="fixed inset-0 z-30 grid place-items-center bg-foreground/20 p-6">
            <div :class="[floating, 'w-full max-w-[560px]']" role="dialog" aria-modal="true" aria-labelledby="ps">
                <div class="flex items-start justify-between gap-3 px-6 pt-5">
                    <div>
                        <h2 id="ps" class="text-heading font-semibold">Send the 2nd Section report?</h2>
                        <p class="mt-1 text-muted-foreground">These numbers and notes freeze as they are. Command sees exactly this.</p>
                    </div>
                    <button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" aria-label="Cancel"><PhX class="size-4" aria-hidden="true" /></button>
                </div>
                <dl class="mx-6 mt-4 grid grid-cols-3 gap-3 rounded-md border border-border px-4 py-3">
                    <div v-for="kpi in KPI" :key="kpi.key">
                        <dt class="text-caption text-muted-foreground">{{ kpi.label }}</dt>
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
