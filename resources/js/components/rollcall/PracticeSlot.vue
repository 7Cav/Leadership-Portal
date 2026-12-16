<script setup>
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import { PhArrowSquareOut, PhPencilSimple } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import ZuluTimeInput from '@/components/ZuluTimeInput.vue';
import { NativeSelect } from '@/components/ui/native-select';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { postJson } from '@/lib/postJson';
import { forumDate, weekLabel, zuluTime } from '@/lib/forumDate';
import { localLabel, minuteToTime, nextStart, slotLabel, startInWeek, startLabel, timeToMinute, WEEKDAY_NAMES } from '@/lib/practiceSlot';

// The section's weekly practice slot on its roll call (#392): "Practice Thu 02 00Z" with the viewer's local time as a
// hint, and for those who may write here an editor for the slot and for this week's practice (move it or cancel it,
// that week only). `slot` is the `practiceSlot` prop (`PracticeSchedule::props()`), null when the section has none.
const props = defineProps({
    sectionId: { type: Number, required: true },
    // The roll call's week, `YYYY-MM-DD` (its Saturday).
    week: { type: String, required: true },
    slot: { type: Object, default: null },
    // Why the slot cannot be changed here (a preview or a section the viewer only reads), or null. A sent week does not
    // stop the slot: a change starts with `changesFrom`.
    disabledReason: { type: String, default: null },
    // Why this week's practice cannot be moved or cancelled (its report was sent), or null.
    weekLockedReason: { type: String, default: null },
    // The Cav week (`YYYY-MM-DD`) a slot change made now starts with: the current week, or the next when it is held.
    changesFrom: { type: String, default: null },
    // The running Cav week (`YYYY-MM-DD`), to tell a past week's roll call from the current one.
    currentWeek: { type: String, default: null },
    canEdit: { type: Boolean, default: false },
});

const emit = defineEmits(['updated']);
// The roll call's no-slot warning opens the editor from its own button.
defineExpose({ startEditing });

const open = ref(false);
const saving = ref(false);
const weekday = ref('4');
const time = ref('02:00');
const moveDay = ref('4');
const moveTime = ref('02:00');

const thisWeek = computed(() => props.slot?.week ?? null);
// A section with no slot still gets `slot` for a week a platoon FTX stands in for (13DEC26), with no weekday.
const hasSlot = computed(() => Boolean(props.slot) && props.slot.weekday !== null && props.slot.weekday !== undefined);
const label = computed(() => (hasSlot.value ? slotLabel(props.slot) : null));
// The platoon FTX standing in for this week's practice: "Platoon FTX in place of SP: Night raid, Sat 19 00Z to 21 00Z".
const ftxNote = computed(() => {
    const ftx = thisWeek.value?.ftx;

    return ftx ? `Platoon FTX in place of SP: ${ftx.title}, ${startLabel(ftx.start)} to ${zuluTime(ftx.end)}` : null;
});
// A slot that starts in a later week than this roll call's: "from 07NOV26", and "Starts next week" when it is the next.
const startsFrom = computed(() => props.slot?.effectiveFrom ?? null);
const startsNextWeek = computed(() => {
    if (!startsFrom.value) return false;

    return Date.parse(startsFrom.value) - Date.parse(props.week) === 7 * 86_400_000;
});
// The dialog's notice of the first week a change affects (#630), wherever it was opened from.
const changeNotice = computed(() => {
    if (!props.changesFrom) return null;
    const from = `week ${weekLabel(props.changesFrom)}`;
    if (props.currentWeek && props.week < props.currentWeek) return `This is a past week, so it keeps what it had. Changes the weekly slot from ${from} on.`;
    if (props.changesFrom > props.week) return `This week's report is sent or its practice is captured, so it keeps what it had. Takes effect from ${from}.`;

    return `Takes effect from ${from}.`;
});
const localHint = computed(() => (hasSlot.value ? localLabel(nextStart(props.slot)) : null));
// This week's practice when it differs from the slot: moved, or cancelled.
const weekNote = computed(() => {
    if (!thisWeek.value || thisWeek.value.ftx) return null;
    if (thisWeek.value.cancelled) return 'Cancelled this week';
    if ((thisWeek.value.moved || startsFrom.value) && thisWeek.value.start) return `This week ${startLabel(thisWeek.value.start)}`;

    return null;
});
// Only a week that has a practice to move: not captured, not sent, and not before a slot that starts later.
const weekEditable = computed(
    () =>
        hasSlot.value &&
        !thisWeek.value?.ftx &&
        !thisWeek.value?.captured &&
        !props.weekLockedReason &&
        Boolean(thisWeek.value?.start || thisWeek.value?.cancelled),
);

function startEditing() {
    weekday.value = String(props.slot?.weekday ?? 4);
    time.value = minuteToTime(props.slot?.startMinute ?? 120);
    const start = thisWeek.value?.start ? new Date(thisWeek.value.start) : null;
    moveDay.value = String(start ? start.getUTCDay() : (props.slot?.weekday ?? 4));
    moveTime.value = start ? minuteToTime(start.getUTCHours() * 60 + start.getUTCMinutes()) : time.value;
    open.value = true;
}

async function send(url, body, success) {
    saving.value = true;
    try {
        const result = await postJson(url, body).catch(unreachable);
        if (result.ok && result.data && 'practiceSlot' in result.data) {
            emit('updated', result.data.practiceSlot);
            toast.success(success);
            open.value = false;
        } else {
            toast.error('Could not change the practice slot', { description: messageFor(result) });
        }
    } finally {
        saving.value = false;
    }
}

function saveSlot() {
    const minute = timeToMinute(time.value);
    if (minute === null) {
        toast.error('Could not change the practice slot', { description: 'Enter a start time in Zulu, 0000 to 2359.' });

        return;
    }
    send(`/rollcall/${props.sectionId}/slot`, { weekday: Number(weekday.value), start_minute: minute, week: props.week }, 'Practice slot saved');
}

function clearSlot() {
    send(`/rollcall/${props.sectionId}/slot`, { weekday: null, start_minute: null, week: props.week }, 'Practice slot removed');
}

function moveWeek() {
    const minute = timeToMinute(moveTime.value);
    if (minute === null) {
        toast.error('Could not move the practice', { description: 'Enter a start time in Zulu, 0000 to 2359.' });

        return;
    }
    const movedTo = startInWeek(props.week, Number(moveDay.value), minute).toISOString();
    send(`/rollcall/${props.sectionId}/slot/week`, { week: props.week, cancelled: false, moved_to: movedTo }, 'Practice moved for this week');
}

function cancelWeek() {
    send(`/rollcall/${props.sectionId}/slot/week`, { week: props.week, cancelled: true, moved_to: null }, 'Practice cancelled for this week');
}

function restoreWeek() {
    send(`/rollcall/${props.sectionId}/slot/week`, { week: props.week, cancelled: false, moved_to: null }, 'Practice back on its usual time');
}
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-x-1.5" data-testid="practice-slot">
        <template v-if="hasSlot">
            <span>Practice {{ label }}<template v-if="startsFrom"> from {{ forumDate(startsFrom) }}</template></span>
            <span v-if="startsNextWeek" class="text-muted-foreground" data-testid="practice-slot-starts">Starts next week</span>
            <span class="text-muted-foreground/80" data-testid="practice-slot-local">({{ localHint }} your time)</span>
            <span v-if="weekNote" class="text-warning" data-testid="practice-slot-week">{{ weekNote }}</span>
        </template>
        <span v-else-if="!ftxNote" data-testid="practice-slot-none">No practice slot</span>
        <span v-if="ftxNote" class="inline-flex items-center gap-1 font-medium text-foreground" data-testid="practice-slot-ftx">
            {{ ftxNote }}
            <a
                v-if="thisWeek.ftx.threadUrl"
                :href="thisWeek.ftx.threadUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="text-muted-foreground hover:text-foreground"
                :aria-label="`Open ${thisWeek.ftx.title} on the forum`"
                ><PhArrowSquareOut class="size-3.5" aria-hidden="true"
            /></a>
        </span>
        <Button
            v-if="canEdit"
            variant="ghost"
            size="icon-sm"
            class="size-6"
            :disabled="Boolean(disabledReason)"
            :title="disabledReason ?? 'Change the practice slot'"
            aria-label="Change the practice slot"
            data-testid="practice-slot-edit"
            @click="startEditing"
        >
            <PhPencilSimple class="size-3.5" />
        </Button>
    </span>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Practice slot</DialogTitle>
                <DialogDescription>A section practice lasts one hour. Times are in Zulu.</DialogDescription>
            </DialogHeader>

            <p v-if="changeNotice" class="text-body text-muted-foreground" data-testid="practice-slot-changes-from">{{ changeNotice }}</p>

            <form class="grid gap-3" data-testid="practice-slot-form" @submit.prevent="saveSlot">
                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-1.5">
                        <Label for="practice-weekday">Weekday</Label>
                        <NativeSelect id="practice-weekday" v-model="weekday" data-testid="practice-slot-weekday">
                            <option v-for="(name, i) in WEEKDAY_NAMES" :key="i" :value="String(i)">{{ name }}</option>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="practice-time">Start (Zulu)</Label>
                        <ZuluTimeInput id="practice-time" v-model="time" data-testid="practice-slot-time" />
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button variant="primary" type="submit" size="sm" :disabled="saving" data-testid="practice-slot-save">Save slot</Button>
                    <Button v-if="slot" type="button" variant="secondary" size="sm" :disabled="saving" data-testid="practice-slot-clear" @click="clearSlot">Remove slot</Button>
                </div>
            </form>

            <div v-if="weekEditable" class="mt-2 grid gap-3 border-t pt-4" data-testid="practice-week">
                <p class="text-body font-medium">This week only</p>
                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-1.5">
                        <Label for="practice-move-day">Weekday</Label>
                        <NativeSelect id="practice-move-day" v-model="moveDay" data-testid="practice-week-weekday">
                            <option v-for="(name, i) in WEEKDAY_NAMES" :key="i" :value="String(i)">{{ name }}</option>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="practice-move-time">Start (Zulu)</Label>
                        <ZuluTimeInput id="practice-move-time" v-model="moveTime" data-testid="practice-week-time" />
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button type="button" size="sm" variant="secondary" :disabled="saving" data-testid="practice-week-move" @click="moveWeek">Move this week</Button>
                    <Button v-if="!thisWeek?.cancelled" type="button" size="sm" variant="secondary" :disabled="saving" data-testid="practice-week-cancel" @click="cancelWeek">
                        Cancel this week
                    </Button>
                    <Button
                        v-if="thisWeek?.cancelled || thisWeek?.moved"
                        type="button"
                        size="sm"
                        variant="ghost"
                        :disabled="saving"
                        data-testid="practice-week-restore"
                        @click="restoreWeek"
                    >
                        Back to the usual time
                    </Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
