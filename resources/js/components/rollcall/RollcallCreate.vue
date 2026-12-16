<script setup>
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { PhLockSimple } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ZuluTimeInput from '@/components/ZuluTimeInput.vue';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { forumDate } from '@/lib/forumDate';
import { postJson } from '@/lib/postJson';
import { localLabel, minuteToTime, slotLabel, startInWeek, timeToMinute, WEEKDAYS } from '@/lib/practiceSlot';

// Step 1 of a week on the new flow (#703; Story 10.12, the picked Epic 3 Create): create this week's roll call with its training date
// and topic. The date is this week's practice, prefilled from the section's slot; a different one moves this week's
// practice only. The topic is the weekly report's training subject as it stands (the section's own, else the
// platoon's), locked when the platoon enforces it or the viewer may not change it. "Practice will not take place"
// cancels this week's practice and creates the roll call. A week with no practice to move (no slot, or one that only
// starts later) is created without a date. A weekly class keeps its topic from week to week: the topic of the section's
// last week that had one is offered under the field, and fills it only when the leader picks it.
const props = defineProps({
    sectionId: { type: Number, required: true },
    // The roll call's week, `YYYY-MM-DD` (its Saturday).
    week: { type: String, required: true },
    // The `practiceSlot` prop as it now stands, or null with no slot.
    slot: { type: Object, default: null },
    // The `training` prop: `{ subject, enforced, platoon, canEdit }`.
    training: { type: Object, required: true },
    // The `lastTopic` prop: `{ subject, week }`, the topic of the section's last week that had one, or null.
    lastTopic: { type: Object, default: null },
    editable: { type: Boolean, default: false },
    // Why nothing here can be changed, or null.
    disabledReason: { type: String, default: null },
});

const emit = defineEmits(['created', 'set-slot', 'locked']);

const DAY_MS = 86_400_000;
// The seven days of the Cav week, Saturday to Friday, each with its date: the practice moves within the week only.
const days = computed(() => {
    const saturday = Date.parse(`${props.week}T00:00:00Z`);

    return Array.from({ length: 7 }, (_, i) => {
        const date = new Date(saturday + i * DAY_MS);

        return { weekday: date.getUTCDay(), label: `${WEEKDAYS[date.getUTCDay()]} ${forumDate(date)}` };
    });
});

const start = computed(() => (props.slot?.week?.cancelled ? null : (props.slot?.week?.start ?? null)));
const cancelled = computed(() => Boolean(props.slot?.week?.cancelled));
const day = ref('3');
const time = ref('23:00');
const topic = ref(props.training.subject ?? '');
function prefillDate() {
    const at = start.value ? new Date(start.value) : null;
    day.value = String(at ? at.getUTCDay() : (props.slot?.weekday ?? 3));
    time.value = at ? minuteToTime(at.getUTCHours() * 60 + at.getUTCMinutes()) : minuteToTime(props.slot?.startMinute ?? 1380);
}
prefillDate();
// Setting the practice slot reloads the slot only: the date follows it, and a topic the leader typed stays.
watch(() => props.slot, prefillDate);

const slotHint = computed(() => (props.slot ? `${slotLabel(props.slot)}, ${localLabel(start.value ?? Date.now())} your time` : null));
const topicLocked = computed(() => props.training.enforced || !props.training.canEdit);
// A new topic from the server (one the platoon set or enforces) replaces the field, unless the leader typed their own:
// a reload that brings the same subject back leaves what they typed alone. A locked topic always shows the server's.
watch(
    () => [props.training.subject ?? '', topicLocked.value],
    ([subject, locked], [before]) => {
        if (locked || topic.value.trim() === before.trim()) topic.value = subject;
    },
);
// Last week's topic is offered while the field is editable and does not already hold it, worded like the weekly report's
// "Last week" suggestion; "Use it again" replaces what is in the field. An older week (a week off in between) is named
// by its date.
const offerLastTopic = computed(() => Boolean(props.lastTopic?.subject) && !topicLocked.value && topic.value.trim() !== props.lastTopic.subject);
const lastTopicLabel = computed(() =>
    Date.parse(`${props.week}T00:00:00Z`) - Date.parse(`${props.lastTopic?.week}T00:00:00Z`) === 7 * DAY_MS
        ? 'Last week'
        : `Week of ${forumDate(`${props.lastTopic?.week}T00:00:00Z`)}`,
);
const creating = ref(false);
const disabled = computed(() => !props.editable || creating.value);

async function create(notHeld = false) {
    let movedTo = null;
    if (start.value && !notHeld) {
        const minute = timeToMinute(time.value);
        if (minute === null) {
            toast.error('Could not create the roll call', { description: 'Enter a start time in Zulu, 0000 to 2359.' });

            return;
        }
        movedTo = startInWeek(props.week, Number(day.value), minute).toISOString();
    }

    creating.value = true;
    try {
        const result = await postJson(`/rollcall/${props.sectionId}/create`, {
            week: props.week,
            moved_to: movedTo,
            cancelled: notHeld,
            // A locked topic is left as it is, so none is sent; an empty one clears the section's own.
            ...(topicLocked.value ? {} : { subject: topic.value.trim() }),
        }).catch(unreachable);
        if (result.ok && result.data?.flow) {
            emit('created', result.data);
            toast.success(notHeld ? 'Roll call created, practice cancelled this week' : 'Roll call created', { description: 'Next: copy the post to the forum.' });
        } else {
            toast.error('Could not create the roll call', { description: messageFor(result) });
            // The report was sent since the page loaded: the page shows the week as the server now has it.
            if (result.status === 409 && result.data?.locked) emit('locked');
        }
    } finally {
        creating.value = false;
    }
}
</script>

<template>
    <section aria-labelledby="step-1-title" class="max-w-[760px]" data-testid="rollcall-create">
        <h2 id="step-1-title" tabindex="-1" class="text-heading font-semibold outline-none">Create this week's roll call</h2>
        <p class="mt-1 text-muted-foreground">Pick the practice and its topic. Nothing goes to the forum yet.</p>

        <form class="mt-6" @submit.prevent="create(false)">
            <fieldset v-if="start" data-testid="create-day">
                <legend class="mb-2 font-semibold">Practice day</legend>
                <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                    <label
                        v-for="d in days"
                        :key="d.weekday"
                        class="flex h-16 cursor-pointer flex-col items-center justify-center rounded-md border border-input bg-card has-[:checked]:border-foreground has-[:checked]:bg-primary/15 has-[:checked]:font-semibold has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring/50"
                        :data-day="d.weekday"
                    >
                        <input v-model="day" type="radio" name="create-day" class="sr-only" :value="String(d.weekday)" :disabled="disabled" />
                        <span class="text-caption text-muted-foreground">{{ d.label.split(' ')[0] }}</span>
                        <span class="text-section tabular-nums">{{ d.label.split(' ')[1].slice(0, 5) }}</span>
                    </label>
                </div>
                <p class="mt-1.5 text-caption text-muted-foreground">From your section's practice slot ({{ slotHint }}). Another day or time moves this week only.</p>
            </fieldset>
            <p v-else-if="cancelled" class="text-compact" data-testid="create-cancelled">Practice is cancelled this week.</p>
            <p v-else-if="slot" class="text-compact text-muted-foreground" data-testid="create-slot-later">No practice this week: the section's slot starts in a later week.</p>
            <div v-else class="flex flex-wrap items-center gap-2 text-compact" data-testid="create-no-slot">
                <span class="text-muted-foreground">This section has no practice slot, so the post has no date.</span>
                <Button type="button" variant="secondary" size="sm" :disabled="disabled" @click="emit('set-slot')">Set the practice slot</Button>
            </div>

            <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-[140px_minmax(0,1fr)]">
                <div v-if="start" class="grid content-start gap-1.5">
                    <Label for="create-time">Time (Zulu)</Label>
                    <ZuluTimeInput id="create-time" v-model="time" aria-label="Start (Zulu)" :disabled="disabled" data-testid="create-time" />
                </div>
                <div :class="['grid content-start gap-1.5', !start && 'sm:col-span-2']">
                    <Label for="create-topic">Topic</Label>
                    <div class="relative">
                        <PhLockSimple v-if="topicLocked" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <Input
                            id="create-topic"
                            v-model="topic"
                            maxlength="255"
                            :readonly="topicLocked"
                            :disabled="disabled"
                            :class="topicLocked && 'pl-9'"
                            :placeholder="topicLocked ? '' : 'Type this week\'s training topic'"
                            data-testid="create-topic"
                        />
                    </div>
                    <p v-if="training.enforced" class="text-caption text-muted-foreground" data-testid="create-topic-source">Set by {{ training.platoon }}, which enforces it, so it can't be changed here.</p>
                    <p v-else-if="training.platoon" class="text-caption text-muted-foreground">From {{ training.platoon }}. You can change it for your section.</p>
                    <p v-else class="text-caption text-muted-foreground" data-testid="create-no-topic">No topic from the platoon yet. Type your own; Platoon Staff see it in the report.</p>
                    <p v-if="offerLastTopic" class="text-caption text-muted-foreground" data-testid="create-last-topic">
                        {{ lastTopicLabel }}: {{ lastTopic.subject }}.
                        <button type="button" class="font-medium text-foreground underline underline-offset-2 disabled:cursor-not-allowed disabled:opacity-60" :disabled="disabled" @click="topic = lastTopic.subject">Use it again</button>
                    </p>
                </div>
            </div>

            <div class="mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                <button
                    v-if="start"
                    type="button"
                    class="text-muted-foreground underline underline-offset-2 hover:text-foreground disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="disabled"
                    :title="disabledReason ?? undefined"
                    data-testid="create-not-held"
                    @click="create(true)"
                >
                    Practice will not take place this week
                </button>
                <Button variant="primary" size="lg" type="submit" class="ml-auto" :disabled="disabled" :title="disabledReason ?? undefined" data-testid="create-rollcall">Create roll call</Button>
            </div>
        </form>
    </section>
</template>
