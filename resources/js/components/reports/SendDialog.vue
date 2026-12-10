<script setup>
import { computed, ref, watch } from 'vue';
import { PhCircleNotch, PhLockSimple, PhPaperPlaneTilt, PhWarning } from '@phosphor-icons/vue';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { KPIS, formatKpi, kpiChange, stamp, unitLabel } from '@/lib/report';
import Delta from '@/components/patterns/Delta.vue';

// The pre-send overview (5.5): exactly what will freeze — the six KPIs with their change, the
// training subject and the notes — plus anything still open or missing, and the reason the send
// is recorded with (AD-16). Freezing is internal to the portal; nothing is posted anywhere
// (AD-10). Cancelling changes nothing.
const props = defineProps({
    open: { type: Boolean, required: true },
    unit: { type: Object, required: true },
    kpis: { type: Object, default: null },
    delta: { type: Object, default: null },
    content: { type: Object, required: true },
    openChecks: { type: Array, default: () => [] },
    missingUnits: { type: Array, default: () => [] },
    // `[{ trooperId, name }]`: asked for a make-up on this week's roll call and none recorded. Each needs an answer.
    makeupOwed: { type: Array, default: () => [] },
    defaultReason: { type: String, required: true },
    // The report's deadline: until then a sent report can still be edited. `again` when this send replaces an edited one.
    due: { type: String, default: null },
    again: { type: Boolean, default: false },
    processing: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const emit = defineEmits(['update:open', 'confirm']);

const reason = ref(props.defaultReason);
// The leader's answer per owed trooper: true made it up, false did not. Asked fresh each time the dialog opens.
const answers = ref({});
watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            reason.value = props.defaultReason;
            answers.value = {};
        }
    },
);

const unanswered = computed(() => props.makeupOwed.filter((row) => typeof answers.value[row.trooperId] !== 'boolean').length);

function answer(trooperId, done) {
    answers.value = { ...answers.value, [trooperId]: done };
}

function confirm() {
    emit(
        'confirm',
        reason.value.trim(),
        props.makeupOwed.map((row) => ({ trooper_id: row.trooperId, done: answers.value[row.trooperId] })),
    );
}

const anyway = computed(() => props.openChecks.length > 0 || props.missingUnits.length > 0);
const destination = computed(() => (props.unit.parent ? unitLabel(props.unit.parent) : 'command'));
const blank = computed(() => !reason.value.trim());
</script>

<template>
    <AlertDialog :open="open" @update:open="emit('update:open', $event)">
        <AlertDialogContent class="gap-0 p-0 sm:max-w-lg" data-testid="send-dialog">
            <div class="max-h-[70dvh] overflow-y-auto p-5 pb-4">
                <div class="flex items-start gap-3">
                    <span class="grid size-9 flex-none place-items-center rounded-md border border-border text-lg" aria-hidden="true">
                        <PhLockSimple />
                    </span>
                    <div class="min-w-0">
                        <AlertDialogTitle class="text-base leading-snug font-semibold">
                            {{ anyway ? 'Send this report with items open?' : 'Freeze and send this report?' }}
                        </AlertDialogTitle>
                        <AlertDialogDescription class="mt-1 text-[13px] text-muted-foreground">
                            The draft becomes a fixed snapshot in the portal for {{ destination }}. Nothing is posted outside the
                            portal.<template v-if="due"> You can edit it until {{ stamp(due) }}.</template>
                        </AlertDialogDescription>
                    </div>
                </div>

                <div
                    v-if="anyway"
                    class="mt-4 flex items-start gap-2.5 rounded-md border border-warning/35 bg-warning/8 px-3 py-2.5 text-[13px]"
                    data-testid="send-warning"
                >
                    <PhWarning class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />
                    <div class="space-y-1">
                        <p v-if="openChecks.length">Still open: {{ openChecks.map((c) => c.title.toLowerCase()).join(', ') }}.</p>
                        <p v-if="missingUnits.length">
                            Waiting on {{ missingUnits.join(', ') }}. Their numbers stay out of this report.
                        </p>
                    </div>
                </div>

                <fieldset v-if="makeupOwed.length" class="mt-4 rounded-md border border-border px-3 py-2.5" data-testid="makeup-checks">
                    <legend class="px-1 text-[13px] font-semibold">Make-ups still owed</legend>
                    <p class="text-xs text-muted-foreground">
                        These troopers asked for a make-up this week and none is recorded. Did they make it up? A yes records
                        Make-up complete before the report freezes.
                    </p>
                    <ul class="mt-2 space-y-2">
                        <li
                            v-for="row in makeupOwed"
                            :key="row.trooperId"
                            class="flex flex-wrap items-center justify-between gap-2 text-[13px]"
                            :data-makeup-trooper="row.trooperId"
                        >
                            <span class="min-w-0 font-medium">{{ row.name }}</span>
                            <span role="group" :aria-label="`Did ${row.name} make it up?`" class="inline-flex gap-[3px] rounded-md bg-muted p-[3px]">
                                <button
                                    v-for="choice in [
                                        { done: true, label: 'Made it up' },
                                        { done: false, label: 'Did not' },
                                    ]"
                                    :key="String(choice.done)"
                                    type="button"
                                    :aria-pressed="answers[row.trooperId] === choice.done"
                                    :data-done="String(choice.done)"
                                    class="min-h-9 rounded-sm px-2.5 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-xs"
                                    @click="answer(row.trooperId, choice.done)"
                                >
                                    {{ choice.label }}
                                </button>
                            </span>
                        </li>
                    </ul>
                    <p v-if="unanswered" class="mt-2 text-xs text-muted-foreground" data-testid="makeup-unanswered">
                        Answer for {{ unanswered === 1 ? 'one more trooper' : `${unanswered} more troopers` }} to send.
                    </p>
                </fieldset>

                <dl v-if="kpis" class="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 text-[13px] sm:grid-cols-3" data-testid="send-kpis">
                    <div v-for="kpi in KPIS" :key="kpi.key">
                        <dt class="text-xs text-muted-foreground">{{ kpi.label }}</dt>
                        <dd class="flex items-baseline gap-1.5">
                            <span class="font-semibold tabular-nums">{{ formatKpi(kpis, kpi) }}</span>
                            <Delta :change="kpiChange(delta, kpi)" />
                        </dd>
                    </div>
                </dl>

                <dl class="mt-4 grid grid-cols-[7.5rem_minmax(0,1fr)] gap-y-2 text-[13px]">
                    <template v-if="unit.isLeaf">
                        <dt class="text-muted-foreground">Trained</dt>
                        <dd>{{ content.trainingSubject?.trim() || 'Not filled in' }}</dd>
                    </template>
                    <dt class="text-muted-foreground">Notes</dt>
                    <dd class="line-clamp-4 whitespace-pre-line wrap-anywhere">{{ content.notes?.trim() || 'None' }}</dd>
                    <dt class="text-muted-foreground">After sending</dt>
                    <dd>{{ again ? 'Replaces the version sent before, which the portal keeps.' : 'Read-only. Later roll call edits do not change it.' }}</dd>
                </dl>

                <div class="mt-4 space-y-1.5">
                    <Label for="send-reason" class="text-[13px]">Reason for the record</Label>
                    <Textarea
                        id="send-reason"
                        v-model="reason"
                        rows="2"
                        aria-describedby="send-reason-help"
                        :aria-invalid="blank || !!error"
                    />
                    <p id="send-reason-help" class="text-xs text-muted-foreground">Saved in the audit log with the snapshot.</p>
                    <p v-if="error" class="text-xs text-destructive" role="alert">{{ error }}</p>
                </div>
            </div>

            <AlertDialogFooter class="flex-row flex-wrap justify-end gap-2 border-t border-border px-5 py-4">
                <AlertDialogCancel :disabled="processing" class="mt-0">Keep editing</AlertDialogCancel>
                <Button variant="primary" :disabled="blank || processing || unanswered > 0" data-testid="send-confirm" @click="confirm">
                    <PhCircleNotch v-if="processing" class="animate-spin" aria-hidden="true" />
                    <PhPaperPlaneTilt v-else aria-hidden="true" />
                    {{ processing ? 'Freezing' : anyway ? 'Send anyway' : 'Freeze and send' }}
                </Button>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
