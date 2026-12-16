<script setup>
import { computed, ref } from 'vue';
import { PhArrowSquareOut, PhChatText, PhClockCounterClockwise, PhLockSimple, PhSignature, PhWarning } from '@phosphor-icons/vue';
import AttendanceSourceIndicator from '@/components/attendance/AttendanceSourceIndicator.vue';
import MissingIdentityIcon from '@/components/MissingIdentityIcon.vue';
import RankAvatar from '@/components/RankAvatar.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import AttendanceStrip from '@/components/rollcall/AttendanceStrip.vue';
import ClassSeenHint from '@/components/rollcall/ClassSeenHint.vue';
import MakeupSourceLine from '@/components/rollcall/MakeupSourceLine.vue';
import { Badge } from '@/components/ui/badge';
import { forumDate } from '@/lib/forumDate';
import { loaStatus } from '@/lib/loaStatus';
import { cn } from '@/lib/utils';
import {
    excusedNote,
    fullName,
    initials,
    isLocked,
    lateNote,
    optionsFor,
    owesMakeup,
    placementNote,
    practiceLabel,
    practiceOf,
    replyNote,
    signatureLabel,
    signatureLine,
    signatureOf,
} from '@/lib/rollcall';

// One trooper on the guided week (mockups/v2/rollcall-r3.html `.rc-card`): who they are, how the
// current value came to be (the shared source indicator, 3.9), and big status buttons for the step's question — their rollcall
// signature (step 1) or their Section Practice mark (step 2).
// The name and buttons sit side by side only when the card itself is wide enough (a container query),
// since with the sidebar and the summary open a desktop card can be narrower than the buttons need.
// Signature and practice stack below @4xl, so the name keeps about 10rem beside four or five long buttons; on a phone the buttons wrap two or three to a row.
const props = defineProps({
    trooper: { type: Object, required: true },
    // 'signature' | 'practice'
    kind: { type: String, required: true },
    editable: { type: Boolean, default: false },
    // Shown as the buttons' title when they are disabled for a reason (e.g. a view-as preview).
    disabledReason: { type: String, default: null },
    // `LoaSyncState::toArray()`: the leave data's source and last sync, shown in the LOA label (AD-20).
    loaSync: { type: Object, default: null },
    // The trooper a milpac link jumped to (`?focus=`): outlined so the leader sees whose card they landed on.
    spotlight: { type: Boolean, default: false },
    // Its place in the wave that runs over the practice list when everyone not on LOA is marked Attended, or null.
    wave: { type: Number, default: null },
    // A Count this week / Excuse again for this trooper is on its way to the server.
    excusing: { type: Boolean, default: false },
});

// `set(value)` for a choice; `count(true)` for Count this week, `count(false)` for Excuse again (13DEC26).
const emit = defineEmits(['set', 'count', 'accept-class']);

const locked = computed(() => isLocked(props.trooper));
// The trooper's leave this week as the server sent it (covered, or needs review: then the row stays markable and
// only the label says someone must look). A cover learned from a refused save has no dates to show, so it only locks.
const cover = computed(() => (props.trooper.loa && !props.trooper.loa.fromSave ? props.trooper.loa : null));
// The LOA label's words and look (Story 4.5); null when the trooper has no leave that week.
const loa = computed(() => (cover.value ? loaStatus(cover.value, props.loaSync) : null));
// A leave starting next Cav week (`leaveFrom`, `Y-m-d`), so the leader planning the next practice sees it coming.
const leaveFrom = computed(() => (props.trooper.leaveFrom ? forumDate(`${props.trooper.leaveFrom}T00:00:00Z`) : null));
const options = computed(() => optionsFor(props.kind));

// Attended on a practice gets a short pop on the whole button (`.mark-pop`, app.css), restarted on every press.
function choose(value, event) {
    if (props.kind === 'practice' && value === 'present') {
        const button = event.currentTarget;
        button.classList.remove('mark-pop');
        void button.offsetWidth;
        button.classList.add('mark-pop');
        button.addEventListener('animationend', () => button.classList.remove('mark-pop'), { once: true });
    }
    emit('set', value);
}
// The value as it counts: an automatic Excused shows pressed until a leader picks something else.
const value = computed(() => (props.kind === 'signature' ? signatureOf(props.trooper) : practiceOf(props.trooper)));
// The first week after joining or a transfer, excused automatically on this half (2026-10-30), with why and since when,
// or counted like any other week by a leader (13DEC26).
const excusedLine = computed(() => excusedNote(props.trooper, props.kind));
const autoExcused = computed(() => (excusedLine.value && !excusedLine.value.counted ? excusedLine.value : null));
// Asked for a make-up on the roll call and none recorded yet.
const owes = computed(() => owesMakeup(props.trooper));
// An automatic make-up names the practice that earned it (#558): seen there on the game server, or added by its leader.
const makeupFrom = computed(() => {
    const from = props.trooper.makeupFrom;
    if (!from || props.kind !== 'practice' || value.value !== 'makeup' || props.trooper.status !== 'makeup' || props.trooper.source !== 'auto') return null;

    return `Make-up at ${from.section}, ${from.fromServer ? 'seen on the game server' : 'added by its leader'}`;
});
const valueLabel = computed(() => (props.kind === 'signature' ? signatureLabel(value.value) : practiceLabel(value.value)));
// The trooper's latest reply on the thread, on the signature step only: one the reader could not read, or one whose
// answer differs from the signature a leader set by hand.
const reply = computed(() => (props.kind === 'signature' ? replyNote(props.trooper) : null));
// A signature a reply gave after the week ended, on the signature step only: when it was given, in its popover.
const late = computed(() => (props.kind === 'signature' ? lateNote(props.trooper) : null));
const name = computed(() => fullName(props.trooper));
// On a week that has ended: moved out or departed since, or joined partway through it.
const note = computed(() => placementNote(props.trooper.placement));

// Last week's mark, offered while this week's is still open (3.7 pre-fill).
const suggestion = computed(() =>
    props.kind === 'practice' && props.trooper.status === null && props.trooper.priorStatus
        ? practiceLabel(props.trooper.priorStatus)
        : null,
);

// Swipe on touch (mockup `.rc-under`): right sets the first option (will attend / present), left
// the second (will not attend / not attended). Mouse pointers use the buttons; `touch-action: pan-y` keeps
// vertical scrolling native.
const SWIPE_COMMIT = 90;
const drag = ref(null);
const offset = ref(0);

function onPointerDown(event) {
    if (!props.editable || locked.value || event.pointerType === 'mouse' || event.target.closest('button')) return;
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
    emit('set', options.value[dx > 0 ? 0 : 1].value);
}

const TONE = {
    ok: 'aria-pressed:bg-success/10 aria-pressed:text-success aria-pressed:shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--success)_45%,transparent)]',
    bad: 'aria-pressed:bg-destructive/8 aria-pressed:text-destructive aria-pressed:shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--destructive)_40%,transparent)]',
    info: 'aria-pressed:bg-info/8 aria-pressed:text-info aria-pressed:shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--info)_40%,transparent)]',
    warn: 'aria-pressed:bg-warning/10 aria-pressed:text-warning aria-pressed:shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--warning)_45%,transparent)]',
    neutral: 'aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-[0_0_0_1px_var(--border)]',
};
</script>

<template>
    <div
        :class="cn('relative overflow-hidden rounded-lg border border-border bg-card', locked && 'bg-muted/55', spotlight && 'border-primary ring-2 ring-primary/40')"
        :data-trooper="trooper.id"
        :data-wave="wave === null ? undefined : wave"
        :style="wave === null ? undefined : { '--wave-delay': `${Math.min(wave, 20) * 45}ms` }"
        :data-spotlight="spotlight || undefined"
    >
        <div
            v-if="!locked && offset !== 0"
            class="absolute inset-0 flex items-center justify-between px-5 text-compact font-semibold"
            :class="offset > 0 ? 'bg-success/12 text-success' : 'bg-destructive/10 text-destructive'"
            aria-hidden="true"
        >
            <span :class="offset > 0 ? '' : 'invisible'">{{ options[0].label }}</span>
            <span :class="offset < 0 ? '' : 'invisible'">{{ options[1].label }}</span>
        </div>
        <div
            :class="
                cn(
                    '@container relative touch-pan-y bg-inherit p-3 outline-none focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
                    !drag?.on && 'transition-transform duration-200',
                )
            "
            :style="offset ? { transform: `translateX(${offset}px)`, backgroundColor: 'var(--card)' } : undefined"
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerUp"
            @pointercancel="onPointerUp"
            tabindex="0"
            data-card-face
            :aria-label="`${name}, ${kind === 'signature' ? 'roll call' : 'section practice'}: ${valueLabel}${locked ? ', locked' : ''}`"
        >
            <div class="flex flex-col gap-3 max-sm:gap-2 sm:@4xl:flex-row sm:@4xl:items-center">
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <!-- Decorative: the rank is part of the name beside it. -->
                    <RankAvatar :rank="trooper.rankShort ?? null" :initials="initials(trooper)" />
                    <div class="min-w-0 flex-1">
                        <p class="flex min-w-0 items-center gap-1.5 text-body leading-tight font-semibold">
                            <span class="truncate">{{ name }}</span>
                            <MissingIdentityIcon :game="trooper.missingGame ?? null" :automatic="trooper.missingGameAutomatic !== false" />
                        </p>
                        <div class="mt-1 flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-micro text-muted-foreground">
                            <AttendanceStrip v-if="trooper.history?.length" :weeks="trooper.history" :joined="trooper.joined" />
                            <Badge v-if="note" variant="neutral" :title="note.title" data-testid="placement-note">{{ note.label }}</Badge>
                            <StatusLabel
                                v-if="loa"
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
                            <Badge v-if="excusedLine" :variant="excusedLine.counted ? 'neutral' : 'warn'" :title="excusedLine.title" data-testid="auto-excused">{{ excusedLine.label }}</Badge>
                            <button
                                v-if="excusedLine && editable"
                                type="button"
                                class="rounded-sm text-foreground underline underline-offset-2 outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-60"
                                :disabled="excusing"
                                :aria-label="excusedLine.counted ? `Excuse ${name} again this week` : `Count this week for ${name}`"
                                data-testid="auto-excused-toggle"
                                @click="emit('count', !excusedLine.counted)"
                            >
                                {{ excusedLine.counted ? 'Excuse again' : 'Count this week' }}
                            </button>
                            <Badge v-if="makeupFrom" variant="neutral" data-testid="makeup-from">{{ makeupFrom }}</Badge>
                            <MakeupSourceLine v-if="kind === 'practice' && value === 'makeup' && trooper.makeupSource" :source="trooper.makeupSource" />
                            <ClassSeenHint
                                v-if="kind === 'practice' && trooper.classesSeen?.length && value !== 'makeup' && value !== 'present'"
                                :classes="trooper.classesSeen"
                                :editable="editable"
                                :name="name"
                                @accept="(eventId) => emit('accept-class', eventId)"
                            />
                            <Badge v-if="owes" variant="neutral" title="Make-up requested on the roll call, none recorded yet" data-testid="owes-makeup">Owes a make-up</Badge>
                            <Badge v-if="leaveFrom" variant="neutral" title="Leave starting next Cav week, from LOA records" data-testid="leave-from">Leave from {{ leaveFrom }}</Badge>
                            <template v-if="locked">
                                <AttendanceSourceIndicator v-if="!cover" status="loa" :source="trooper.source" />
                            </template>
                            <AttendanceSourceIndicator v-else-if="kind === 'practice' && !autoExcused" :status="trooper.status" :source="trooper.source" />
                            <span v-else-if="kind === 'signature' && !autoExcused" class="inline-flex items-center gap-1" data-testid="signature-line">
                                <PhSignature class="size-3.5" aria-hidden="true" />
                                {{ signatureLine(trooper, valueLabel) }}
                            </span>
                            <StatusLabel v-if="late" tone="warn" :hint="late.hint" :details="late.details" data-testid="late-badge" testid="late">{{ late.label }}</StatusLabel>
                            <component
                                :is="reply.url ? 'a' : 'span'"
                                v-if="reply"
                                :href="reply.url ?? undefined"
                                :target="reply.url ? '_blank' : undefined"
                                :rel="reply.url ? 'noopener noreferrer' : undefined"
                                :class="cn('inline-flex items-center gap-1', reply.kind === 'unrecognised' && 'text-warning', reply.url && 'underline-offset-2 hover:underline')"
                                :data-testid="`reply-${reply.kind}`"
                            >
                                <PhChatText class="size-3.5" aria-hidden="true" />{{ reply.label }}
                                <PhArrowSquareOut v-if="reply.url" class="size-3" aria-hidden="true" /><span v-if="reply.url" class="sr-only">(opens the reply on the forum)</span>
                            </component>
                            <span v-if="suggestion" class="inline-flex items-center gap-1" data-testid="prior-mark">
                                <PhClockCounterClockwise class="size-3.5" aria-hidden="true" />Last week: {{ suggestion }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- The LOA button is on every card on both tabs and never pressed by hand. On LOA (from the LOA data) it shows
                     pressed on its own and nothing else can be set; otherwise it sits unpressed after the other marks. -->
                <div
                    v-if="locked"
                    role="group"
                    :aria-label="`${kind === 'signature' ? 'Roll call signature' : 'Section practice'} for ${name}`"
                    :class="cn('flex items-center gap-2 rounded-md bg-muted p-[3px]', 'sm:@4xl:w-[22rem]')"
                >
                    <button
                        type="button"
                        disabled
                        aria-pressed="true"
                        title="Set automatically from the LOA thread. Nothing to mark this week."
                        data-testid="loa-button"
                        :class="cn('inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-sm px-2 text-compact font-medium disabled:cursor-not-allowed sm:min-h-[2.125rem]', TONE.warn)"
                    >
                        <PhLockSimple class="size-4" aria-hidden="true" />LOA
                    </button>
                    <span class="pr-2 text-caption text-muted-foreground">Nothing to mark</span>
                    <Badge variant="neutral" class="mr-1 ml-auto">Locked</Badge>
                </div>
                <div
                    v-else
                    role="group"
                    :aria-label="`${kind === 'signature' ? 'Roll call signature' : 'Section practice'} for ${name}`"
                    :class="
                        cn(
                            // Four or five long labels plus LOA: three to a row (two rows) on a phone, one row once the card is wide.
                            'grid grid-cols-3 gap-[3px] rounded-md bg-muted p-[3px] sm:@2xl:auto-cols-fr sm:@2xl:grid-flow-col sm:@2xl:grid-cols-none',
                            kind === 'practice' ? 'sm:@4xl:w-[34rem]' : 'sm:@4xl:w-[38rem]',
                        )
                    "
                >
                    <button
                        v-for="(option, index) in options"
                        :key="option.value"
                        type="button"
                        :aria-pressed="value === option.value"
                        :disabled="!editable"
                        :title="!editable && disabledReason ? disabledReason : undefined"
                        :data-value="option.value"
                        :class="
                            cn(
                                'inline-flex min-h-11 items-center justify-center gap-1.5 rounded-sm px-1.5 text-center text-compact leading-tight font-medium text-muted-foreground max-[25rem]:px-1 max-[25rem]:text-caption transition-colors enabled:hover:text-foreground disabled:cursor-not-allowed sm:min-h-[2.125rem] sm:px-2',
                                TONE[option.tone],
                            )
                        "
                        @click="(event) => choose(option.value, event)"
                    >
                        <component :is="option.icon" class="hidden size-4 sm:block" aria-hidden="true" />
                        {{ option.label }}<span class="sr-only">, key {{ index + 1 }}</span>
                    </button>
                    <button
                        type="button"
                        disabled
                        aria-pressed="false"
                        title="Set automatically from the LOA thread"
                        data-testid="loa-button"
                        class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-sm px-1.5 text-center text-compact leading-tight font-medium text-muted-foreground max-[25rem]:px-1 max-[25rem]:text-caption disabled:cursor-not-allowed sm:min-h-[2.125rem] sm:px-2"
                    >
                        <PhLockSimple class="hidden size-4 sm:block" aria-hidden="true" />LOA
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
