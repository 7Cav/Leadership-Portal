<script setup>
import { computed, ref } from 'vue';
import { PhArrowSquareOut, PhClockCounterClockwise, PhWarning } from '@phosphor-icons/vue';
import MissingIdentityIcon from '@/components/MissingIdentityIcon.vue';
import Choice from '@/components/patterns/Choice.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import AttendanceStrip from '@/components/rollcall/AttendanceStrip.vue';
import ClassSeenHint from '@/components/rollcall/ClassSeenHint.vue';
import MakeupSourceLine from '@/components/rollcall/MakeupSourceLine.vue';
import { forumDate } from '@/lib/forumDate';
import { loaStatus } from '@/lib/loaStatus';
import { cn } from '@/lib/utils';
import {
    choiceNote,
    choiceSubline,
    excusedNote,
    fullName,
    isLocked,
    lateNote,
    PRACTICE,
    practiceLabel,
    practiceOf,
    SIGN_CHOICES,
    signatureOf,
} from '@/lib/rollcall';

// One trooper on the Sign and mark step (Story 10.12, the picked Epic 3 flow): the name and what to know about them,
// then two required choices, the roll call signing and the attendance at SP. A pre-filled value (a reply read from the
// thread, a mark from the game server) shows chosen and can be changed. A trooper on leave is locked: both are set from
// the LOA thread. The row sits in its list's subgrid, so the two controls line up down the list.
//
// Swipe on touch sets the SP mark: right for Attended, left for Not attended. Each control is a keyboard stop for the
// page's J / K and number keys.
const props = defineProps({
    trooper: { type: Object, required: true },
    editable: { type: Boolean, default: false },
    disabledReason: { type: String, default: null },
    // `LoaSyncState::toArray()`, for the LOA label's details (AD-20).
    loaSync: { type: Object, default: null },
    // The trooper a milpac link jumped to (`?focus=`).
    spotlight: { type: Boolean, default: false },
    // Its place in the wave that runs when everyone not on leave is marked Attended, or null: its Attended glints in turn.
    wave: { type: Number, default: null },
    // In the collapsed "Both chosen" list: one line, no note row. An automatic Excused still shows its reason line, so
    // the week can be counted from there.
    compact: { type: Boolean, default: false },
    // The recent weeks' strip and last week's mark under the name. The story's row has neither, so the page shows them
    // only when asked, from the step's More menu (Story 10.12 story match).
    history: { type: Boolean, default: false },
    // A Count this week / Excuse again for this row is on its way to the server.
    excusing: { type: Boolean, default: false },
});

// `set(kind, value)` for a choice; `count(true)` for Count this week, `count(false)` for Excuse again (13DEC26).
const emit = defineEmits(['set', 'count', 'accept-class']);

// The two make-up options read "Make-up" in the controls, with the full label as their tooltip, so both controls fit
// the step's column as the story draws them (Story 10.12 review findings).
const shortMakeup = (options) => options.map((option) => (option.value === 'makeup_requested' || option.value === 'makeup' ? { ...option, label: 'Make-up', title: option.label } : option));
const SIGN_SHORT = shortMakeup(SIGN_CHOICES);
const PRACTICE_SHORT = shortMakeup(PRACTICE);
// Marking Attended pops the button (motion system, Mark A "Confirm pop", picked 11DEC26).
const CONFIRM = { present: 'animate-motion-pop' };

const name = computed(() => fullName(props.trooper));
const locked = computed(() => isLocked(props.trooper));
// The leave as the server sent it; a cover learned from a refused save has no dates, so it only locks.
const cover = computed(() => (props.trooper.loa && !props.trooper.loa.fromSave ? props.trooper.loa : null));
const loa = computed(() => (cover.value ? loaStatus(cover.value, props.loaSync) : null));
const lockedText = computed(() => `${loa.value?.label ?? 'LOA'} · signing and SP set from the leave`);
const signing = computed(() => {
    const value = signatureOf(props.trooper);

    return value && value !== 'unsigned' ? value : null;
});
const practice = computed(() => practiceOf(props.trooper));
const subline = computed(() => choiceSubline(props.trooper));
const note = computed(() => (props.compact ? null : choiceNote(props.trooper)));
// A signature a reply gave after the week ended: when it was given, in its popover.
const late = computed(() => (props.compact ? null : lateNote(props.trooper)));
const leaveFrom = computed(() => (props.trooper.leaveFrom ? forumDate(`${props.trooper.leaveFrom}T00:00:00Z`) : null));
// The first week after joining or a transfer, excused automatically on either half (2026-10-30), with why and since
// when, or counted like any other week by a leader (13DEC26).
const autoExcused = computed(() => excusedNote(props.trooper));
// An automatic make-up names the practice that earned it (#558).
const makeupFrom = computed(() => {
    const from = props.trooper.makeupFrom;
    if (!from || props.trooper.status !== 'makeup' || props.trooper.source !== 'auto') return null;

    return `Make-up at ${from.section}, ${from.fromServer ? 'seen on the game server' : 'added by its leader'}`;
});
// Last week's mark, offered while this week's is still open (3.7 pre-fill).
const suggestion = computed(() => (props.history && props.trooper.status === null && props.trooper.priorStatus && !locked.value ? practiceLabel(props.trooper.priorStatus) : null));

const SWIPE_COMMIT = 90;
const drag = ref(null);
const offset = ref(0);

function onPointerDown(event) {
    if (!props.editable || locked.value || event.pointerType === 'mouse' || event.target.closest('button,a')) return;
    drag.value = { x: event.clientX, y: event.clientY, on: false, id: event.pointerId };
}
function onPointerMove(event) {
    const d = drag.value;
    if (!d || d.id !== event.pointerId) return;
    const dx = event.clientX - d.x;
    const dy = event.clientY - d.y;
    if (!d.on) {
        if (Math.abs(dy) > 10 && Math.abs(dy) > Math.abs(dx)) return (drag.value = null);
        if (Math.abs(dx) < 8) return;
        d.on = true;
    }
    offset.value = Math.max(-140, Math.min(140, dx));
}
function onPointerUp() {
    const d = drag.value;
    drag.value = null;
    const dx = offset.value;
    offset.value = 0;
    if (!d?.on || Math.abs(dx) <= SWIPE_COMMIT) return;
    navigator.vibrate?.(8);
    emit('set', 'practice', dx > 0 ? 'present' : 'missed');
}
</script>

<template>
    <li
        :class="cn('relative col-span-full grid touch-pan-y grid-cols-1 gap-y-1.5 overflow-hidden bg-card px-4 py-3 lg:grid-cols-subgrid lg:items-center lg:px-5', compact && 'py-2.5', locked && 'bg-muted/40', spotlight && 'ring-2 ring-primary/40 ring-inset')"
        :data-trooper="trooper.id"
        data-slot="sign-mark-row"
        :data-wave="wave === null ? undefined : wave"
        :style="wave === null ? undefined : { '--wave-delay': `${Math.min(wave, 20) * 45}ms` }"
        :data-spotlight="spotlight || undefined"
        @pointerdown="onPointerDown"
        @pointermove="onPointerMove"
        @pointerup="onPointerUp"
        @pointercancel="onPointerUp"
    >
        <div
            v-if="offset !== 0"
            class="absolute inset-0 flex items-center justify-between px-5 text-compact font-semibold"
            :class="offset > 0 ? 'bg-success/12 text-success' : 'bg-destructive/10 text-destructive'"
            aria-hidden="true"
        >
            <span :class="offset > 0 ? '' : 'invisible'">Attended</span>
            <span :class="offset < 0 ? '' : 'invisible'">Not attended</span>
        </div>

        <div class="relative min-w-0" :style="offset ? { transform: `translateX(${offset}px)` } : undefined">
            <p class="flex min-w-0 items-center gap-1.5" :class="compact ? '' : 'font-semibold'">
                <span class="truncate" data-testid="choice-name">{{ name }}</span>
                <slot name="after-name" :trooper="trooper">
                    <MissingIdentityIcon :game="trooper.missingGame ?? null" :automatic="trooper.missingGameAutomatic !== false" />
                </slot>
            </p>
            <div v-if="!compact || (history && trooper.history?.length) || autoExcused" class="mt-0.5 flex min-w-0 flex-wrap items-center gap-x-2.5 gap-y-1 text-caption text-muted-foreground">
                <span v-if="subline" data-testid="choice-subline">{{ subline }}</span>
                <StatusLabel v-if="late" tone="warn" :hint="late.hint" :details="late.details" data-testid="late-badge" testid="late">{{ late.label }}</StatusLabel>
                <AttendanceStrip v-if="history && trooper.history?.length" :weeks="trooper.history" :joined="trooper.joined" />
                <StatusLabel
                    v-if="loa && !locked"
                    :tone="loa.tone"
                    :dashed="loa.dashed"
                    :icon="loa.needsAction ? PhWarning : null"
                    :hint="loa.hint"
                    :details="loa.details"
                    :data-state-kind="loa.state"
                    data-testid="loa-badge"
                    testid="loa"
                >
                    {{ loa.label }}
                </StatusLabel>
                <span v-if="autoExcused" class="inline-flex items-center gap-1.5" data-testid="auto-excused">
                    <span :title="autoExcused.title" data-testid="auto-excused-reason">{{ autoExcused.label }}</span>
                    <button
                        v-if="editable"
                        type="button"
                        class="rounded-sm text-foreground underline underline-offset-2 outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-60"
                        :disabled="excusing"
                        :aria-label="autoExcused.counted ? `Excuse ${name} again this week` : `Count this week for ${name}`"
                        data-testid="auto-excused-toggle"
                        @click="emit('count', !autoExcused.counted)"
                    >
                        {{ autoExcused.counted ? 'Excuse again' : 'Count this week' }}
                    </button>
                </span>
                <span v-if="makeupFrom" data-testid="makeup-from">{{ makeupFrom }}</span>
                <MakeupSourceLine v-if="practice === 'makeup' && trooper.makeupSource" :source="trooper.makeupSource" />
                <ClassSeenHint v-if="trooper.classesSeen?.length && practice !== 'makeup' && practice !== 'present'" :classes="trooper.classesSeen" :editable="editable" :name="name" @accept="(eventId) => emit('accept-class', eventId)" />
                <span v-if="leaveFrom" title="Leave starting next Cav week, from LOA records" data-testid="leave-from">Leave from {{ leaveFrom }}</span>
                <span v-if="suggestion" class="inline-flex items-center gap-1" data-testid="prior-mark">
                    <PhClockCounterClockwise class="size-3.5" aria-hidden="true" />Last week: {{ suggestion }}
                </span>
            </div>
        </div>

        <template v-if="locked">
            <span class="relative lg:col-span-2">
                <Choice :options="PRACTICE" :label="`Roll call signing and SP for ${name}`" :locked="lockedText" kind="loa" data-testid="loa-locked" />
                <StatusLabel
                    v-if="loa?.details"
                    class="ml-2"
                    :tone="loa.tone"
                    :dashed="loa.dashed"
                    :hint="loa.hint"
                    :details="loa.details"
                    :data-state-kind="loa.state"
                    data-testid="loa-badge"
                    testid="loa"
                >
                    {{ loa.label }}
                </StatusLabel>
            </span>
        </template>
        <template v-else>
            <Choice
                class="relative"
                :options="SIGN_SHORT"
                :value="signing"
                :label="`Roll call signing for ${name}`"
                :disabled="!editable"
                :disabled-reason="disabledReason"
                kind="signature"
                face
                data-testid="choice-signature"
                @set="(value) => emit('set', 'signature', value)"
            />
            <Choice
                class="relative"
                :options="PRACTICE_SHORT"
                :value="practice"
                :label="`Attendance at SP for ${name}`"
                :disabled="!editable"
                :disabled-reason="disabledReason"
                kind="practice"
                face
                :confirm="CONFIRM"
                data-testid="choice-practice"
                @set="(value) => emit('set', 'practice', value)"
            />
        </template>

        <p v-if="note" class="relative text-caption text-muted-foreground lg:col-span-3" :data-testid="`choice-note-${note.kind}`">
            <span :class="note.kind === 'unrecognised' && 'text-warning'">{{ note.text }}</span>
            <template v-if="note.url">
                ·
                <a :href="note.url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-foreground underline underline-offset-2">
                    Read the reply<PhArrowSquareOut class="size-3" aria-hidden="true" /><span class="sr-only">(opens the reply on the forum)</span>
                </a>
            </template>
        </p>
    </li>
</template>
