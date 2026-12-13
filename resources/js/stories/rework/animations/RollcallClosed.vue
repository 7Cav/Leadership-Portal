<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { PhArrowClockwise, PhCheck } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import RollcallClose from '@/components/rollcall/RollcallClose.vue';
import { useMotion } from '@/composables/useMotion';
import './animations.css';

// The roll call's Closed moment (0.11.0), on the real close step (RollcallClose) beside the page's stepper, so what
// plays here is what the page would play. Close and send report opens the weekly report's send dialog on the page;
// here the send goes through at once. `variant` is RollcallClose's `closedMotion`; C's seal plays on the stepper, as
// the page would.
const props = defineProps({
    variant: { type: String, required: true },
});

const TROOPERS = [
    { id: 1, name: 'SGT J. Miller', rollcall: 'will_attend', status: 'present' },
    { id: 2, name: 'CPL A. Novak', rollcall: 'will_attend', status: 'present' },
    { id: 3, name: 'SPC R. Okafor', rollcall: 'will_attend', status: 'present' },
    { id: 4, name: 'PFC D. Castillo', rollcall: 'will_attend', status: 'present' },
    { id: 5, name: 'PFC M. Petrov', rollcall: 'excused', status: 'loa' },
    { id: 6, name: 'PV2 S. Haines', rollcall: 'will_attend', status: 'present' },
    { id: 7, name: 'PVT N. Ferreira', rollcall: 'will_attend', status: 'missed' },
];
const counts = { total: 7, unmarked: 0, present: 5, makeup: 0, missed: 1, unsigned: 0, loa: 1 };
const posted = { at: '2026-12-01T19:00:00Z', by: 'SGT J. Miller', threadUrl: null, canUndo: false };
const draft = ref({ notes: null, unaccounted: [{ trooper_id: 7, reason: 'no_show' }], reasons: [{ value: 'no_show', label: 'No show, no notice' }] });

const sent = ref(false);
const sending = ref(false);
const { reduced } = useMotion();
const sealing = ref(false);
let timers = [];
onBeforeUnmount(() => timers.forEach((t) => window.clearTimeout(t)));

function send() {
    sending.value = true;
    timers.push(
        window.setTimeout(() => {
            sending.value = false;
            sent.value = true;
            if (props.variant === 'c' && !reduced.value) {
                sealing.value = true;
                timers.push(window.setTimeout(() => (sealing.value = false), 1400));
            }
        }, 350),
    );
}

const key = ref(0);
function replay() {
    timers.forEach((t) => window.clearTimeout(t));
    timers = [];
    sent.value = false;
    sending.value = false;
    sealing.value = false;
    key.value += 1;
    timers.push(window.setTimeout(send, 500));
}

const STEPS = [
    { n: 1, title: 'Create', sub: 'Created 29NOV26' },
    { n: 2, title: 'Post', sub: 'Posted 01DEC26' },
    { n: 3, title: 'Sign and mark', sub: 'All 7 marked' },
    { n: 4, title: 'Close', sub: 'Ready to close' },
];
</script>

<template>
    <div class="mx-auto max-w-[1080px] px-6 py-8 text-body" :class="[`anim-closed-${variant}`, sealing && 'anim-playing']">
        <div class="mb-6 flex items-center justify-between gap-4 rounded-md border border-dashed border-border px-4 py-2.5 text-caption text-muted-foreground">
            <span><slot name="hint" /></span>
            <Button size="sm" variant="secondary" data-testid="replay" @click="replay"><PhArrowClockwise class="size-4" aria-hidden="true" />Replay</Button>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[200px_minmax(0,1fr)] lg:gap-8">
            <nav aria-label="Roll call steps" class="lg:self-start">
                <ol class="grid grid-cols-4 gap-1 lg:grid-cols-1">
                    <li v-for="s in STEPS" :key="s.n">
                        <span
                            class="flex w-full flex-col items-center gap-1 rounded-md px-1.5 py-2 text-center lg:flex-row lg:items-start lg:gap-3 lg:px-2 lg:text-left"
                            :class="s.n === 4 && 'bg-muted'"
                            :data-step="s.n"
                        >
                            <span
                                class="anim-step-dot relative grid size-6 shrink-0 place-items-center rounded-full border text-caption font-semibold tabular-nums lg:mt-0.5"
                                :class="
                                    s.n < 4 || (sent && variant === 'c')
                                        ? 'border-transparent bg-success/15 text-success'
                                        : 'border-transparent bg-primary text-primary-foreground'
                                "
                                aria-hidden="true"
                            >
                                <PhCheck v-if="s.n < 4 || (sent && variant === 'c')" weight="bold" class="size-3.5" :class="s.n === 4 && sealing && 'animate-motion-pop'" />
                                <template v-else>{{ s.n }}</template>
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate text-caption lg:text-body" :class="s.n === 4 && 'font-semibold'">{{ s.title }}</span>
                                <span class="hidden text-caption text-muted-foreground tabular-nums lg:block">{{ s.n === 4 && sent ? 'Closed · sent for review' : s.sub }}</span>
                            </span>
                        </span>
                    </li>
                </ol>
            </nav>

            <RollcallClose
                :key="key"
                :posted="posted"
                :copied="true"
                :post-ready="true"
                :counts="counts"
                :confirmed="true"
                training-start="2026-12-03T00:00:00Z"
                topic="Room clearing"
                platoon="1st Platoon"
                :report="{ sent, href: '#' }"
                :sending="sending"
                :troopers="TROOPERS"
                :draft="draft"
                :closed-motion="variant"
                @send="send"
                @update:draft="(value) => (draft = value)"
            />
        </div>
    </div>
</template>
