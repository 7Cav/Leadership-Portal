<script setup>
import { ref } from 'vue';
import { PhPlay } from '@phosphor-icons/vue';
import MotionCheck from '@/components/motion/MotionCheck.vue';
import MotionSparks from '@/components/motion/MotionSparks.vue';
import { replay } from '@/composables/useMotion';

// Foundations / Motion: the motion system's tokens and every `animate-motion-*` utility, each with a Play button.
// The source is resources/css/motion.css and resources/js/composables/useMotion.js.
const DURATIONS = [
    ['--motion-instant', '100ms', 'Hover and focus feedback'],
    ['--motion-short', '200ms', 'Fades, small state changes'],
    ['--motion-medium', '360ms', 'A bar or panel arriving, a check drawing'],
    ['--motion-long', '600ms', 'A ring drawing round'],
    ['--motion-celebrate', '900ms', 'Glows and bursts that fade'],
    ['--motion-stagger', '45ms', 'Between items of a wave, at most 20 steps'],
];
const EASINGS = [
    ['ease-out-soft', 'cubic-bezier(0.2, 0.8, 0.2, 1)', 'Things arriving'],
    ['ease-in-out-soft', 'cubic-bezier(0.4, 0, 0.2, 1)', 'Things moving across'],
    ['ease-spring', 'cubic-bezier(0.2, 0.9, 0.3, 1.35)', 'Pops and badges: overshoots a little'],
    ['ease-stamp', 'cubic-bezier(0.5, 0, 0.6, 1.2)', 'A stamp landing'],
];
const UTILITIES = [
    { group: 'Confirm', name: 'pop', note: 'A press took: the button pops with a ring.', demo: 'button' },
    { group: 'Confirm', name: 'fill', note: 'The tone fills the button from the left.', demo: 'button' },
    { group: 'Confirm', name: 'glow', note: 'A row glows in the tone and fades back.', demo: 'row' },
    { group: 'Celebrate', name: 'badge', note: 'A badge pops in with a ring burst.', demo: 'badge' },
    { group: 'Celebrate', name: 'draw', note: 'An SVG stroke draws itself (MotionCheck).', demo: 'check' },
    { group: 'Celebrate', name: 'flash', note: 'A row flashes the tone; staggered, it is a wave.', demo: 'wave' },
    { group: 'Celebrate', name: 'glint', note: 'A chosen control brightens for a beat.', demo: 'button' },
    { group: 'Celebrate', name: 'stamp', note: 'A stamp lands with a small overshoot.', demo: 'stamp' },
    { group: 'Celebrate', name: 'spark', note: 'Sparks fly off (MotionSparks).', demo: 'sparks' },
    { group: 'Attention', name: 'pulse', note: 'A ring pulses out twice.', demo: 'button' },
    { group: 'Attention', name: 'edge', note: 'A glow runs round the screen edge once.', demo: 'edge' },
    { group: 'Place', name: 'rise', note: 'Fades in from a few pixels below.', demo: 'text' },
    { group: 'Place', name: 'slide-down', note: 'Opens from nothing, pushing what is below.', demo: 'bar' },
    { group: 'Place', name: 'wipe', note: 'Wipes in from the left.', demo: 'bar' },
    { group: 'Place', name: 'fade', note: 'Fades in.', demo: 'text' },
];
const playing = ref({});

function play(name, event) {
    const card = event.currentTarget.closest('[data-motion-card]');
    playing.value = { ...playing.value, [name]: false };
    window.requestAnimationFrame(() => {
        playing.value = { ...playing.value, [name]: true };
        window.setTimeout(() => (playing.value = { ...playing.value, [name]: false }), 1600);
    });
    if (['badge', 'draw', 'spark', 'edge', 'flash'].includes(name)) return;
    for (const target of card.querySelectorAll('[data-target]')) replay(target, `animate-motion-${name}`);
}
</script>

<template>
    <div class="mx-auto max-w-[960px] px-6 py-8 text-[14px]">
        <h1 class="text-[22px] font-semibold">Motion</h1>
        <p class="mt-1 max-w-[640px] text-muted-foreground">
            Motion says one of four things: a press took (confirm), a job is done (celebrate), the mode changed (attention), or something came or went (place).
            Nothing loops, nothing plays on page load by itself, and with motion reduced every animation shows its end state.
        </p>

        <h2 class="mt-8 font-semibold">Durations</h2>
        <table class="mt-2 w-full text-left text-[13px]">
            <tr v-for="[token, value, use] in DURATIONS" :key="token" class="border-b border-border">
                <td class="py-1.5 font-mono">{{ token }}</td><td class="tabular-nums">{{ value }}</td><td class="text-muted-foreground">{{ use }}</td>
            </tr>
        </table>

        <h2 class="mt-8 font-semibold">Easings</h2>
        <table class="mt-2 w-full text-left text-[13px]">
            <tr v-for="[token, value, use] in EASINGS" :key="token" class="border-b border-border">
                <td class="py-1.5 font-mono">{{ token }}</td><td class="font-mono text-[12px]">{{ value }}</td><td class="text-muted-foreground">{{ use }}</td>
            </tr>
        </table>

        <h2 class="mt-8 font-semibold">Animations</h2>
        <p class="mt-1 text-muted-foreground">Utility <code class="font-mono text-[12px]">animate-motion-&lt;name&gt;</code>; the colour is <code class="font-mono text-[12px]">--motion-tone</code> (success unless set).</p>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div v-for="u in UTILITIES" :key="u.name" class="flex flex-col gap-3 rounded-md border border-border bg-card p-4" data-motion-card>
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-[12px] text-muted-foreground">{{ u.group }}</p>
                        <p class="font-mono text-[13px] font-semibold">{{ u.name }}</p>
                    </div>
                    <button type="button" class="inline-flex h-7 items-center gap-1 rounded-md border border-input px-2 text-[12px] hover:bg-muted" :data-testid="`play-${u.name}`" @click="play(u.name, $event)">
                        <PhPlay class="size-3.5" weight="fill" aria-hidden="true" />Play
                    </button>
                </div>
                <div class="relative grid h-16 place-items-center overflow-visible">
                    <button v-if="u.demo === 'button'" type="button" data-target class="relative h-7 rounded-md border border-success/50 bg-success/12 px-2.5 text-[12px] font-semibold text-success">Attended</button>
                    <div v-else-if="u.demo === 'row'" data-target class="w-full rounded-md border border-border bg-card px-3 py-2">SGT J. Miller</div>
                    <span v-else-if="u.demo === 'badge'" class="grid size-8 place-items-center rounded-full bg-success text-white" :class="playing[u.name] && 'animate-motion-badge'"><MotionCheck class="size-5" /></span>
                    <MotionCheck v-else-if="u.demo === 'check'" ring class="size-12 text-success" :play="playing[u.name]" />
                    <div v-else-if="u.demo === 'wave'" class="w-full divide-y divide-border overflow-hidden rounded-md border border-border">
                        <div v-for="i in 3" :key="i" class="bg-card px-3 py-0.5 text-[12px]" :class="playing[u.name] && 'animate-motion-flash'" :style="{ '--motion-i': i * 2 }">Row {{ i }}</div>
                    </div>
                    <span v-else-if="u.demo === 'stamp'" data-target class="inline-flex rotate-[-8deg] rounded border-2 border-success px-2 py-0.5 font-bold tracking-widest text-success uppercase">Closed</span>
                    <span v-else-if="u.demo === 'sparks'" class="relative grid size-8 place-items-center rounded-full bg-success text-white"><MotionCheck class="size-5" /><MotionSparks :play="playing[u.name]" /></span>
                    <div v-else-if="u.demo === 'edge'" class="relative h-full w-full rounded-md border border-border bg-background" :style="{ '--motion-tone': 'var(--destructive)' }">
                        <div v-if="playing[u.name]" class="absolute inset-0 rounded-md animate-motion-edge" />
                    </div>
                    <div v-else-if="u.demo === 'bar'" class="w-full self-start overflow-hidden rounded-md border border-border">
                        <div data-target class="flex h-7 items-center justify-center bg-primary text-[12px] text-primary-foreground" style="--motion-height: 1.75rem">Viewing as SGT J. Miller</div>
                        <div class="h-6 bg-card" />
                    </div>
                    <p v-else data-target class="font-semibold">All 6 attended at SP</p>
                </div>
                <p class="text-[12px] text-muted-foreground">{{ u.note }}</p>
            </div>
        </div>

        <h2 class="mt-8 font-semibold">In code</h2>
        <pre class="mt-2 overflow-x-auto rounded-md border border-border bg-muted p-3 font-mono text-[12px]">import { useMotion } from '@/composables/useMotion';
const { reduced, replay, stagger, moment, onTurnsTrue } = useMotion();

replay(button, 'animate-motion-pop');            // a press, again from the start on every press
const { playing, play } = moment(1600);          // true for 1.6s after play(): bind a class to it
onTurnsTrue(allAttended, play);                  // only when it becomes true while open, never on load
:style="stagger(i)"                              // item i of a wave waits i x --motion-stagger</pre>
    </div>
</template>
