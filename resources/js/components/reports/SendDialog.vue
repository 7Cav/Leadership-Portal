<script setup>
import { computed, ref, watch } from 'vue';
import { PhCheck, PhCircleNotch, PhWarning, PhX } from '@phosphor-icons/vue';
import { AlertDialogCancel as CancelPrimitive } from 'reka-ui';
import {
    AlertDialog,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { KPIS, formatKpi, kpiChange, stamp, unitLabel } from '@/lib/report';
import Delta from '@/components/patterns/Delta.vue';
import MakeupSourceForm from '@/components/rollcall/MakeupSourceForm.vue';
import { emptyBasis, missing, payload } from '@/lib/makeups';

// The pre-send overview (Story 10.17, the picked Epic 5 variant A "Send the 2nd Section report?"; 5.5 before it): exactly
// what will freeze, the six KPIs with their change, the training subject and a notes excerpt, then the make-up answers,
// anything still open or missing, the "I have read the preview" tick (the page's own, mirrored here) and the reason the
// send is recorded with (AD-16). Freezing is internal to the portal; nothing is posted anywhere (AD-10). Keep as draft
// changes nothing. The rules are SendDialog's before it: the tick is a check on the page, never required here.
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
    // What a "Made it up" may stand for (#661, `MakeupSources::choices()`): each yes says what the make-up was.
    makeupChoices: { type: Object, default: null },
    defaultReason: { type: String, required: true },
    // The report's deadline: until then a sent report can still be edited. `again` when this send replaces an edited one.
    due: { type: String, default: null },
    again: { type: Boolean, default: false },
    // The page's "I have read the preview" tick, shown and changed here too (`v-model:reviewed`).
    reviewed: { type: Boolean, default: false },
    processing: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const emit = defineEmits(['update:open', 'update:reviewed', 'confirm']);

const reason = ref(props.defaultReason);
// The leader's answer per owed trooper: true made it up, false did not. Asked fresh each time the dialog opens.
const answers = ref({});
// What each "Made it up" stood for (#661), the form state per trooper.
const sources = ref({});
watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            reason.value = props.defaultReason;
            answers.value = {};
            sources.value = {};
        }
    },
);

const unanswered = computed(() => props.makeupOwed.filter((row) => typeof answers.value[row.trooperId] !== 'boolean').length);
// A yes whose make-up does not yet say what it was.
const unsourced = computed(() => props.makeupOwed.filter((row) => answers.value[row.trooperId] === true && missing(sources.value[row.trooperId])).length);

function answer(trooperId, done) {
    answers.value = { ...answers.value, [trooperId]: done };
    if (done && !sources.value[trooperId]) sources.value = { ...sources.value, [trooperId]: emptyBasis() };
}

function confirm() {
    emit(
        'confirm',
        reason.value.trim(),
        props.makeupOwed.map((row) => ({
            trooper_id: row.trooperId,
            done: answers.value[row.trooperId],
            ...(answers.value[row.trooperId] === true && sources.value[row.trooperId] && { makeup: payload(sources.value[row.trooperId]) }),
        })),
    );
}

const anyway = computed(() => props.openChecks.length > 0 || props.missingUnits.length > 0);
const destination = computed(() => (props.unit.parent ? unitLabel(props.unit.parent) : 'command'));
const blank = computed(() => !reason.value.trim());
const unitName = computed(() => props.unit.name || unitLabel(props.unit));
</script>

<template>
    <AlertDialog :open="open" @update:open="emit('update:open', $event)">
        <AlertDialogContent class="gap-0 p-0 sm:max-w-[560px]" data-testid="send-dialog">
            <div class="max-h-[70dvh] overflow-y-auto px-6 pt-5 pb-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <AlertDialogTitle class="text-heading leading-snug font-semibold">{{ again ? `Send the ${unitName} report again?` : `Send the ${unitName} report?` }}</AlertDialogTitle>
                        <AlertDialogDescription class="mt-1 text-muted-foreground">
                            These numbers and notes freeze as they are. {{ destination === 'command' ? 'Command' : destination }} sees exactly this.
                        </AlertDialogDescription>
                    </div>
                    <CancelPrimitive :disabled="processing" class="grid size-7 shrink-0 place-items-center rounded hover:bg-muted" aria-label="Cancel"><PhX class="size-4" aria-hidden="true" /></CancelPrimitive>
                </div>

                <dl v-if="kpis" class="mt-4 grid grid-cols-2 gap-3 rounded-md border border-border px-4 py-3 sm:grid-cols-3" data-testid="send-kpis">
                    <div v-for="kpi in KPIS" :key="kpi.key">
                        <dt class="text-caption text-muted-foreground">{{ kpi.label }}</dt>
                        <dd class="flex items-baseline gap-1.5">
                            <span class="font-semibold tabular-nums">{{ formatKpi(kpis, kpi) }}</span>
                            <Delta :change="kpiChange(delta, kpi)" />
                        </dd>
                    </div>
                </dl>

                <p v-if="unit.isLeaf" class="mt-3 text-muted-foreground">Trained: {{ content.trainingSubject?.trim() || 'Not filled in' }}</p>
                <p class="line-clamp-2 whitespace-pre-line text-muted-foreground wrap-anywhere" :class="unit.isLeaf ? 'mt-1' : 'mt-3'" data-testid="send-notes">Notes: {{ content.notes?.trim() || 'None' }}</p>
                <p class="mt-1 text-caption text-muted-foreground">
                    {{ again ? 'Replaces the version sent before, which the portal keeps.' : 'Read-only once sent. Later roll call edits do not change it.' }} It stays in the portal; nothing
                    is posted outside it.<template v-if="due"> You can edit it until {{ stamp(due) }}.</template>
                </p>

                <fieldset v-if="makeupOwed.length" class="mt-4 rounded-md border border-border px-3 py-2.5" data-testid="makeup-checks">
                    <legend class="px-1 text-compact font-semibold">Make-ups still owed</legend>
                    <p class="text-caption text-muted-foreground">
                        These troopers asked for a make-up this week and none is recorded. Did they make it up? A yes records Make-up complete before the report freezes.
                    </p>
                    <ul class="mt-2 space-y-2">
                        <li v-for="row in makeupOwed" :key="row.trooperId" class="flex flex-wrap items-center justify-between gap-2 text-compact" :data-makeup-trooper="row.trooperId">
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
                                    class="min-h-9 rounded-sm px-2.5 text-compact font-medium text-muted-foreground transition-colors hover:text-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-[0_0_0_1px_var(--border)]"
                                    @click="answer(row.trooperId, choice.done)"
                                >
                                    {{ choice.label }}
                                </button>
                            </span>
                            <MakeupSourceForm
                                v-if="answers[row.trooperId] === true && makeupChoices && sources[row.trooperId]"
                                v-model="sources[row.trooperId]"
                                class="mt-1 w-full rounded-md bg-muted/40 p-3"
                                :choices="makeupChoices"
                                :name="row.name"
                                :id-prefix="`send-makeup-${row.trooperId}`"
                            />
                        </li>
                    </ul>
                    <p v-if="unanswered" class="mt-2 text-caption text-muted-foreground" data-testid="makeup-unanswered">
                        Answer for {{ unanswered === 1 ? 'one more trooper' : `${unanswered} more troopers` }} to send.
                    </p>
                    <p v-else-if="unsourced" class="mt-2 text-caption text-muted-foreground" data-testid="makeup-unsourced">
                        Say what the make-up was for {{ unsourced === 1 ? 'one more trooper' : `${unsourced} more troopers` }} to send.
                    </p>
                </fieldset>

                <div v-if="anyway" class="mt-4 flex items-start gap-2.5 rounded-md border border-warning/35 bg-warning/8 px-3 py-2.5 text-compact" data-testid="send-warning">
                    <PhWarning class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />
                    <div class="space-y-1">
                        <p class="font-medium">Send this report with items open?</p>
                        <p v-if="openChecks.length">Still open: {{ openChecks.map((c) => c.title.toLowerCase()).join(', ') }}.</p>
                        <p v-if="missingUnits.length">Waiting on {{ missingUnits.join(', ') }}. Their numbers stay out of this report.</p>
                    </div>
                </div>

                <label class="mt-4 flex items-start gap-2" data-testid="send-reviewed">
                    <Checkbox :model-value="reviewed" class="mt-0.5" @update:model-value="emit('update:reviewed', $event === true)" />
                    <span>I have read the preview and my notes as command will see them</span>
                </label>

                <div class="mt-4 space-y-1.5">
                    <Label for="send-reason" class="text-compact">Reason for the record</Label>
                    <Textarea id="send-reason" v-model="reason" rows="2" aria-describedby="send-reason-help" :aria-invalid="blank || !!error" />
                    <p id="send-reason-help" class="text-caption text-muted-foreground">Saved in the audit log with the snapshot.</p>
                    <p v-if="error" class="text-caption text-destructive" role="alert">{{ error }}</p>
                </div>
            </div>

            <AlertDialogFooter class="mt-1 flex-row flex-wrap justify-end gap-2 border-t border-border px-6 py-3">
                <CancelPrimitive as-child :disabled="processing"><Button variant="ghost" :disabled="processing">Keep as draft</Button></CancelPrimitive>
                <Button variant="primary" :disabled="blank || processing || unanswered > 0 || unsourced > 0" data-testid="send-confirm" @click="confirm">
                    <PhCircleNotch v-if="processing" class="animate-spin" aria-hidden="true" />
                    <PhCheck v-else aria-hidden="true" />
                    {{ processing ? 'Freezing' : anyway ? 'Send anyway' : 'Send report' }}
                </Button>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
