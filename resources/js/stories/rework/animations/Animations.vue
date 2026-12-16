<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { PhArrowClockwise, PhArrowRight, PhCheck, PhCheckCircle } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import SignMarkList from '@/components/rollcall/SignMarkList.vue';
import MotionCheck from '@/components/motion/MotionCheck.vue';
import MotionSparks from '@/components/motion/MotionSparks.vue';
import { replay as replayClass, useMotion } from '@/composables/useMotion';
import { isLocked, needsChoice, practiceOf } from '@/lib/rollcall';
import './animations.css';

// UI rework, animation variants for the roll call (asked for 11 December 2026), to pick one per moment before any of
// them goes live. Each story is one moment in one variant, on the real Sign and mark list (SignMarkList, SignMarkRow and
// the Choice control), so what plays here is what the page would play. Press the buttons yourself, or Replay.
//
// Moments: `mark` (one trooper marked Attended), `all` (the last trooper not on leave marked Attended), `done` (every
// trooper has a signing and an SP mark, Next opens) and `close` (Close and send report pressed).
// Every variant stops under prefers-reduced-motion and keeps only its colour change.
const props = defineProps({
    moment: { type: String, required: true },
    variant: { type: String, required: true },
});

const ROSTER = [
    { id: 1, displayName: 'SGT J. Miller', rollcall: 'will_attend', status: 'present' },
    { id: 2, displayName: 'CPL A. Novak', rollcall: 'will_attend', status: 'present' },
    { id: 3, displayName: 'SPC R. Okafor', rollcall: 'will_attend', status: null },
    { id: 4, displayName: 'PFC D. Castillo', rollcall: 'will_attend', status: null },
    { id: 5, displayName: 'PFC M. Petrov', rollcall: 'excused', status: 'loa', loa: { state: 'covered', fromSave: true } },
    { id: 6, displayName: 'PV2 S. Haines', rollcall: 'will_attend', status: null },
    { id: 7, displayName: 'PVT N. Ferreira', rollcall: 'unsigned', status: 'present' },
];

// Where each moment starts: one step short of it, so a single press plays it.
function start() {
    const rows = ROSTER.map((t) => ({ ...t, loa: t.loa ? { ...t.loa } : null }));
    if (props.moment === 'all' || props.moment === 'done') {
        for (const t of rows) if (!isLocked(t)) t.status = 'present';
        rows.find((t) => t.id === 6).status = null;
        rows.find((t) => t.id === 7).rollcall = 'will_attend';
    }

    return rows;
}

const { reduced } = useMotion();
const troopers = ref(start());
const listKey = ref(0);
const closed = ref(false);
const playing = ref(false);
let timer = null;
onBeforeUnmount(() => window.clearTimeout(timer));

function play(ms = 1800) {
    playing.value = false;
    window.clearTimeout(timer);
    nextTick(() => {
        playing.value = true;
        timer = window.setTimeout(() => (playing.value = false), ms);
    });
}

function set(trooper, kind, value) {
    const row = troopers.value.find((t) => t.id === trooper.id);
    if (kind === 'practice') row.status = value;
    else row.rollcall = value;
}

// One Attended press: the button that was pressed, and its row. The class goes on after the press has re-rendered
// the control: Vue rewrites the button's class list when it turns chosen, which would wipe a class added before.
function onClick(event) {
    if (props.moment !== 'mark') return;
    const button = event.target.closest('[data-kind="practice"] button[data-value="present"]');
    if (!button || button.getAttribute('aria-checked') === 'true') return;
    const id = button.closest('[data-trooper]')?.dataset.trooper;
    nextTick(() => {
        const row = document.querySelector(`[data-trooper="${id}"]`);
        const pressed = row?.querySelector('[data-kind="practice"] button[data-value="present"]');
        if (props.variant === 'a') replayClass(pressed, 'animate-motion-pop');
        if (props.variant === 'b') replayClass(pressed, 'animate-motion-fill');
        if (props.variant === 'c') replayClass(row, 'animate-motion-glow');
    });
}

const open = computed(() => troopers.value.filter((t) => !isLocked(t)));
const attended = computed(() => open.value.filter((t) => practiceOf(t) === 'present').length);
const allAttended = computed(() => open.value.length > 0 && attended.value === open.value.length);
const left = computed(() => troopers.value.filter(needsChoice).length);
// C and E open the "Both chosen" fold first, so the rows the server pre-filled take part (the fold hides them).
watch(allAttended, (now) => {
    if (props.moment !== 'all' || !now) return;
    if (['c', 'e'].includes(props.variant)) {
        const fold = document.querySelector('[data-testid="settled"][aria-expanded="false"]');
        fold?.click();
    }
    play(2400);
});
watch(left, (now, before) => props.moment === 'done' && now === 0 && before > 0 && play(2400));

// The wave's order, as the page gives it (Rollcall.vue `waveOrder`): only while it plays.
const waveOrder = computed(() => (props.moment === 'all' && playing.value ? new Map(open.value.map((t, i) => [t.id, i])) : new Map()));

const riseHeading = computed(() => (props.moment === 'all' && props.variant !== 'a') || (props.moment === 'done' && props.variant === 'b'));
const heading = computed(() => {
    if (props.moment === 'all' && allAttended.value) return `All ${open.value.length} attended at SP`;
    if (left.value) return `${left.value} ${left.value === 1 ? 'trooper still needs' : 'troopers still need'} a choice`;

    return 'Everyone has a signing and an SP mark';
});

function closeReport() {
    closed.value = true;
    play(2600);
}

function replay() {
    window.clearTimeout(timer);
    playing.value = false;
    closed.value = false;
    troopers.value = start();
    listKey.value += 1;
    // The moment plays by itself a beat after reset, as if the last press was made.
    window.setTimeout(() => {
        if (props.moment === 'mark') {
            document.querySelector('[data-trooper="3"] [data-kind="practice"] button[data-value="present"]')?.click();
        } else if (props.moment === 'all' || props.moment === 'done') {
            document.querySelector('[data-trooper="6"] [data-kind="practice"] button[data-value="present"]')?.click();
        } else {
            closeReport();
        }
    }, 450);
}

const counts = computed(() => ({ present: 5, missed: 1, loa: 1 }));
const tick = ref(counts.value);
watch(playing, (now) => {
    if (!now || props.moment !== 'close' || props.variant !== 'b' || reduced.value) return;
    const goal = counts.value;
    let frame = 0;
    const step = () => {
        frame += 1;
        const k = Math.min(1, frame / 24);
        tick.value = { present: Math.round(goal.present * k), missed: Math.round(goal.missed * k), loa: Math.round(goal.loa * k) };
        if (k < 1) window.requestAnimationFrame(step);
    };
    step();
});
</script>

<template>
    <div class="mx-auto max-w-[880px] px-6 py-8 text-body" :class="[`anim-${moment}-${variant}`, playing && 'anim-playing']" @click.capture="onClick">
        <div class="mb-6 flex items-center justify-between gap-4 rounded-md border border-dashed border-border px-4 py-2.5 text-caption text-muted-foreground">
            <span><slot name="hint" /></span>
            <Button size="sm" variant="secondary" data-testid="replay" @click="replay"><PhArrowClockwise class="size-4" aria-hidden="true" />Replay</Button>
        </div>

        <!-- Sign and mark: one press, everyone attended, every choice made -->
        <template v-if="moment !== 'close'">
            <div class="relative flex items-start justify-between gap-4">
                <div class="relative">
                    <h2 class="anim-heading flex items-center gap-2 text-heading font-semibold" data-testid="heading">
                        <span
                            v-if="(moment === 'all' && allAttended) || (moment === 'done' && !left)"
                            class="anim-badge relative grid size-6 place-items-center rounded-full bg-success text-white"
                            :class="playing && (moment === 'all' && ['c', 'd'].includes(variant) ? 'animate-motion-burst' : 'animate-motion-badge')"
                        >
                            <MotionCheck class="size-4" :play="playing" />
                            <MotionSparks v-if="moment === 'all' && ['c', 'd'].includes(variant)" :play="playing" :reach="56" :delay="216" />
                        </span>
                        <span :key="heading" class="anim-heading-text" :class="playing && riseHeading && 'animate-motion-rise'">{{ heading }}</span>
                    </h2>
                    <p class="mt-1 text-muted-foreground">Signings come from the thread and SP from the server. Change any that are wrong.</p>
                </div>
            </div>

            <div class="anim-list relative">
                <SignMarkList :key="listKey" :troopers="troopers" editable :wave-order="waveOrder" @set="set" />
                <span class="anim-sweep pointer-events-none" aria-hidden="true" />
            </div>

            <div class="mt-10 flex items-center justify-between gap-4 border-t border-border pt-4">
                <Button variant="ghost">Post to the forum</Button>
                <div class="flex items-center gap-3">
                    <span v-if="left" class="text-caption text-muted-foreground">Choose a signing and an SP mark for {{ left }} more first</span>
                    <span v-else-if="moment === 'done'" class="anim-ready text-caption font-semibold text-success" :class="['a', 'b'].includes(variant) && playing && 'animate-motion-rise'">Ready to close</span>
                    <span class="anim-next relative inline-flex rounded-md [--motion-tone:var(--primary)]" :class="variant === 'a' && playing && 'animate-motion-pulse'">
                        <Button variant="primary" :disabled="left > 0">Next: close for review<PhArrowRight class="size-4" aria-hidden="true" /></Button>
                    </span>
                </div>
            </div>
        </template>

        <!-- Close for review, then closed -->
        <template v-else>
            <div class="anim-close-card relative overflow-hidden rounded-md border border-border bg-card px-6 py-6">
                <template v-if="!closed">
                    <h2 class="text-heading font-semibold">Close for review</h2>
                    <p class="mt-1 text-muted-foreground tabular-nums">5 attended · 1 not attended · 1 on LOA. Both steps are done.</p>
                    <div class="mt-8 flex justify-end">
                        <Button variant="primary" size="lg" data-testid="close" @click="closeReport">Close and send report</Button>
                    </div>
                </template>
                <template v-else>
                    <div class="flex items-start gap-4">
                        <MotionCheck v-if="variant === 'b'" ring class="size-12 shrink-0 text-success" :play="playing" />
                        <PhCheckCircle v-else-if="variant !== 'a'" class="size-10 shrink-0 text-success" :class="variant === 'c' && playing && 'animate-motion-badge'" weight="fill" aria-hidden="true" />
                        <div>
                            <h2 class="text-heading font-semibold">Closed · sent for review</h2>
                            <p class="mt-1 text-muted-foreground tabular-nums">
                                <template v-if="variant === 'b'">{{ tick.present }} attended · {{ tick.missed }} not attended · {{ tick.loa }} on LOA.</template>
                                <template v-else>5 attended · 1 not attended · 1 on LOA.</template>
                                The weekly report has the marks.
                            </p>
                        </div>
                    </div>
                    <span v-if="variant === 'a'" class="anim-stamp" :class="playing && 'animate-motion-stamp'" aria-hidden="true"><PhCheck class="size-4" weight="bold" />Closed</span>
                    <div class="mt-6 flex justify-end gap-2">
                        <Button variant="secondary">Open the report</Button>
                    </div>
                </template>
            </div>
            <ol v-if="variant === 'c'" class="mt-4 flex items-center gap-2 text-caption text-muted-foreground" aria-label="Steps">
                <li v-for="(s, i) in ['Create', 'Post', 'Sign and mark', 'Close']" :key="s" class="flex items-center gap-2">
                    <span
                        class="grid size-5 place-items-center rounded-full border text-micro font-semibold"
                        :class="[i < 3 || closed ? 'border-success bg-success text-white' : 'border-border', i === 3 && closed && playing && 'animate-motion-badge']"
                    >
                        <PhCheck v-if="i < 3 || closed" class="size-3" weight="bold" aria-hidden="true" /><template v-else>{{ i + 1 }}</template>
                    </span>
                    {{ s }}<span v-if="i < 3" class="mx-1 h-px w-6 bg-border" />
                </li>
            </ol>
        </template>
    </div>
</template>
