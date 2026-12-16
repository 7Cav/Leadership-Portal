<script setup>
import { ref } from 'vue';
import { PhPlay } from '@phosphor-icons/vue';
import MotionCheck from '@/components/motion/MotionCheck.vue';
import MotionSparks from '@/components/motion/MotionSparks.vue';
import { countTo, replay, ripple } from '@/composables/useMotion';
import MotionGraph from './MotionGraph.vue';

// Foundations / Motion: the motion system's tokens and every `animate-motion-*` utility, each with a Play button and
// its graph, which is read from the CSS itself (MotionGraph), so the curve shown is the curve that plays. The source
// is resources/css/motion.css and resources/js/composables/useMotion.js.
const DURATIONS = [
    ['--motion-instant', '100ms', 'Hover and focus feedback'],
    ['--motion-short', '200ms', 'Fades, small state changes'],
    ['--motion-medium', '360ms', 'A bar or panel arriving, a check drawing'],
    ['--motion-long', '600ms', 'A ring drawing round'],
    ['--motion-celebrate', '900ms', 'Glows and bursts that fade'],
    ['--motion-stagger', '45ms', 'Between items of a wave, at most 20 steps'],
];
const EASINGS = [
    ['ease-out-soft', [0.2, 0.8, 0.2, 1], 'Arriving: fast start, long soft landing'],
    ['ease-in-out-soft', [0.4, 0, 0.2, 1], 'Moving across, and every settle'],
    ['ease-in-sharp', [0.5, 0, 0.75, 0], 'Gathering and leaving: slow start, fast end'],
    ['ease-launch', [0.12, 0.75, 0.25, 1], 'Sparks and rings: thrown out, then drifting'],
    ['ease-spring', [0.2, 0.9, 0.3, 1.35], 'Overshoots its end a little'],
    ['ease-stamp', [0.5, 0, 0.6, 1.2], 'Comes down hard, small bounce'],
];

// A cubic-bezier as an SVG path, 0..1 time across, progress up (above 1 when it overshoots).
function curve([x1, y1, x2, y2]) {
    const pts = [];
    for (let i = 0; i <= 40; i++) {
        const t = i / 40;
        const x = 3 * (1 - t) ** 2 * t * x1 + 3 * (1 - t) * t ** 2 * x2 + t ** 3;
        const y = 3 * (1 - t) ** 2 * t * y1 + 3 * (1 - t) * t ** 2 * y2 + t ** 3;
        pts.push(`${4 + x * 72},${60 - y * 44}`);
    }

    return pts.join(' ');
}

const UTILITIES = [
    { group: 'Confirm', name: 'pop', note: 'A press: squashes, springs past full size with a ring, settles.', demo: 'button' },
    { group: 'Confirm', name: 'fill', note: 'Dips, then the tone fills the button from the left as it swells.', demo: 'button' },
    { group: 'Confirm', name: 'ripple', note: 'A circle grows from where you pressed.', demo: 'ripple' },
    { group: 'Confirm', name: 'glow', note: 'A row washes in the tone fast and fades slow.', demo: 'row' },
    { group: 'Confirm', name: 'shake', note: 'No: a quick side to side that dies down.', demo: 'input' },
    { group: 'Celebrate', name: 'badge', note: 'A badge grows past full size, swings under, settles, with a ring.', demo: 'badge' },
    { group: 'Celebrate', name: 'burst', note: 'The badge gathers, then springs out as the sparks leave.', demo: 'sparks', marks: [{ at: 216, label: 'sparks' }] },
    { group: 'Celebrate', name: 'draw', note: 'A stroke draws itself (MotionCheck).', demo: 'check', probe: 'path' },
    { group: 'Celebrate', name: 'flash', note: 'A row flashes the tone; staggered, it is a wave.', demo: 'wave' },
    { group: 'Celebrate', name: 'glint', note: 'A chosen control lifts and brightens for a beat.', demo: 'button' },
    { group: 'Celebrate', name: 'stamp', note: 'Held up, slammed down fast, a small bounce, square on.', demo: 'stamp' },
    { group: 'Celebrate', name: 'progress', note: 'A bar fills, passes its mark a hair, settles.', demo: 'progress', probe: 'bar' },
    { group: 'Celebrate', name: 'count', note: 'A number runs up on ease-out-soft (useMotion countTo).', demo: 'count', graph: false },
    { group: 'Attention', name: 'pulse', note: 'Two rings, the second a beat behind.', demo: 'button' },
    { group: 'Attention', name: 'nudge', note: 'Look here: leans one way, the other, then still.', demo: 'button' },
    { group: 'Attention', name: 'edge', note: 'A glow round the screen edge: in fast, held, out slow. For a mode that has no frame of its own.', demo: 'edge' },
    { group: 'Attention', name: 'frame', note: 'A frame that stays (the tutorial): draws in thick with a glow, settles to its width.', demo: 'frame' },
    { group: 'Place', name: 'rise', note: 'Comes up from below out of a blur, a hair past, back.', demo: 'text' },
    { group: 'Place', name: 'enter', note: 'An item added to a list.', demo: 'item' },
    { group: 'Place', name: 'leave', note: 'An item removed: shrinks and fades, quickly.', demo: 'item' },
    { group: 'Place', name: 'toast', note: 'From the right, past its place, back.', demo: 'toast' },
    { group: 'Place', name: 'flip', note: 'A changed number comes up from below.', demo: 'number' },
    { group: 'Place', name: 'highlight', note: 'A value that changed under you: a gold wash that fades.', demo: 'value' },
    { group: 'Place', name: 'slide-down', note: 'Opens from nothing, a hair past its height, pushing the page.', demo: 'bar' },
    { group: 'Place', name: 'collapse', note: 'The way out: lifts a hair, closes.', demo: 'bar' },
    { group: 'Place', name: 'swap-in', note: 'Takes the place of what just left upward (swap-out).', demo: 'text' },
    { group: 'Place', name: 'wipe', note: 'Wipes in from the left.', demo: 'bar' },
];
const playing = ref({});
const counts = ref({ count: 0, number: 41 });

function play(u, event) {
    const card = event.currentTarget.closest('[data-motion-card]');
    playing.value = { ...playing.value, [u.name]: 0 };
    window.requestAnimationFrame(() => {
        playing.value = { ...playing.value, [u.name]: performance.now() };
        window.setTimeout(() => playing.value[u.name] && (playing.value = { ...playing.value, [u.name]: 0 }), 1800);
    });
    if (u.name === 'count') return countTo(0, 42, (v) => (counts.value.count = v), 900);
    if (u.name === 'flip') counts.value.number = counts.value.number === 41 ? 42 : 41;
    if (u.name === 'ripple') {
        const target = card.querySelector('[data-target]');
        const box = target.getBoundingClientRect();
        return ripple({ clientX: box.left + box.width * 0.3, clientY: box.top + box.height * 0.5 }, target);
    }
    if (['badge', 'burst', 'draw', 'edge', 'flash', 'frame'].includes(u.name)) return;
    for (const target of card.querySelectorAll('[data-target]')) replay(target, `animate-motion-${u.name}`);
}
</script>

<template>
    <div class="mx-auto max-w-[1120px] px-6 py-8 text-body">
        <h1 class="text-page-title font-semibold">Motion</h1>
        <p class="mt-1 max-w-[680px] text-muted-foreground">
            Motion says one of four things: a press took (confirm), a job is done (celebrate), the mode changed (attention), or something came or went (place).
            Each move has a dip before it, a pass beyond its end and a swing back, and the parts of one moment are timed against each other.
            Nothing loops, nothing plays on page load by itself, and with motion reduced every animation shows its end state.
        </p>

        <h2 class="mt-8 font-semibold">Durations</h2>
        <table class="mt-2 w-full text-left text-compact">
            <tr v-for="[token, value, use] in DURATIONS" :key="token" class="border-b border-border">
                <td class="py-1.5 font-mono">{{ token }}</td>
                <td class="tabular-nums">{{ value }}</td>
                <td class="text-muted-foreground">{{ use }}</td>
            </tr>
        </table>

        <h2 class="mt-8 font-semibold">Easings</h2>
        <p class="mt-1 text-compact text-muted-foreground">Time runs across, progress up. The dashed lines are the start and the end; a curve above the top line overshoots.</p>
        <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <figure v-for="[name, points, use] in EASINGS" :key="name" class="rounded-md border border-border bg-card p-3">
                <svg viewBox="0 0 80 66" class="w-full" role="img" :aria-label="`${name} curve`">
                    <line x1="4" x2="76" y1="60" y2="60" stroke="var(--border)" stroke-dasharray="2 2" />
                    <line x1="4" x2="76" y1="16" y2="16" stroke="var(--border)" stroke-dasharray="2 2" />
                    <polyline :points="curve(points)" fill="none" stroke="var(--primary)" stroke-width="2" />
                </svg>
                <figcaption class="mt-1 font-mono text-caption font-semibold">{{ name }}</figcaption>
                <p class="text-micro text-muted-foreground">{{ use }}</p>
            </figure>
        </div>

        <h2 class="mt-8 font-semibold">Animations</h2>
        <p class="mt-1 text-compact text-muted-foreground">
            Utility <code class="font-mono text-caption">animate-motion-&lt;name&gt;</code>; the colour is <code class="font-mono text-caption">--motion-tone</code> (success unless set). Each graph
            is read from the CSS: every property that changes, each on its own scale, dashed where it equals 1. Ticks are keyframes. Press Play and the line runs with it.
        </p>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div v-for="u in UTILITIES" :key="u.name" class="flex flex-col gap-3 rounded-md border border-border bg-card p-4" data-motion-card>
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-caption text-muted-foreground">{{ u.group }}</p>
                        <p class="font-mono text-compact font-semibold">{{ u.name }}</p>
                    </div>
                    <button type="button" class="inline-flex h-7 items-center gap-1 rounded-md border border-input px-2 text-caption hover:bg-muted" :data-testid="`play-${u.name}`" @click="play(u, $event)">
                        <PhPlay class="size-3.5" weight="fill" aria-hidden="true" />Play
                    </button>
                </div>
                <div class="relative grid h-20 place-items-center overflow-visible">
                    <button v-if="u.demo === 'button'" type="button" data-target class="relative h-7 rounded-md border border-success/50 bg-success/12 px-2.5 text-caption font-semibold text-success">Attended</button>
                    <button v-else-if="u.demo === 'ripple'" type="button" data-target class="relative h-8 rounded-md bg-primary px-4 text-compact font-semibold text-primary-foreground">Close and send report</button>
                    <div v-else-if="u.demo === 'row'" data-target class="w-full rounded-md border border-border bg-card px-3 py-2">SGT J. Miller</div>
                    <input v-else-if="u.demo === 'input'" data-target class="h-8 w-48 rounded-md border border-destructive px-2 text-compact" value="Reason" aria-label="Reason" />
                    <span v-else-if="u.demo === 'badge'" class="grid size-9 place-items-center rounded-full bg-success text-white" :class="playing[u.name] && 'animate-motion-badge'"><MotionCheck class="size-5" :play="Boolean(playing[u.name])" /></span>
                    <span v-else-if="u.demo === 'sparks'" class="relative grid size-9 place-items-center rounded-full bg-success text-white" :class="playing[u.name] && 'animate-motion-burst'">
                        <MotionCheck class="size-5" />
                        <MotionSparks :play="Boolean(playing[u.name])" :delay="216" :reach="54" />
                    </span>
                    <MotionCheck v-else-if="u.demo === 'check'" ring class="size-12 text-success" :play="Boolean(playing[u.name])" />
                    <div v-else-if="u.demo === 'wave'" class="w-full divide-y divide-border overflow-hidden rounded-md border border-border">
                        <div v-for="i in 3" :key="i" class="bg-card px-3 py-0.5 text-caption" :class="playing[u.name] && 'animate-motion-flash'" :style="{ '--motion-i': i * 2 }">Row {{ i }}</div>
                    </div>
                    <span v-else-if="u.demo === 'stamp'" data-target class="inline-flex rotate-[-8deg] rounded border-2 border-success px-2 py-0.5 font-bold tracking-widest text-success uppercase">Closed</span>
                    <div v-else-if="u.demo === 'progress'" class="h-2 w-full overflow-hidden rounded-full bg-muted"><div data-target class="h-full rounded-full bg-success" style="width: 80%; --motion-to: 80%" /></div>
                    <p v-else-if="u.demo === 'count'" class="text-page-title font-semibold tabular-nums">{{ counts.count }}<span class="text-compact font-normal text-muted-foreground"> attended</span></p>
                    <div v-else-if="u.demo === 'edge'" class="relative h-full w-full rounded-md border border-border bg-background" :style="{ '--motion-tone': 'var(--destructive)' }">
                        <div v-if="playing[u.name]" class="absolute inset-0 rounded-md animate-motion-edge" />
                    </div>
                    <div v-else-if="u.demo === 'frame'" class="relative h-full w-full rounded-md bg-background" :style="{ '--motion-tone': 'var(--changelog)' }">
                        <div class="absolute inset-0 rounded-md border-4 border-changelog" :class="playing[u.name] && 'animate-motion-frame'" />
                    </div>
                    <div v-else-if="u.demo === 'item'" class="w-full space-y-1">
                        <div class="rounded-md border border-border px-3 py-1 text-caption">PFC D. Castillo</div>
                        <div data-target class="rounded-md border border-border px-3 py-1 text-caption">PV2 S. Haines</div>
                    </div>
                    <div v-else-if="u.demo === 'toast'" data-target class="justify-self-end rounded-md border border-border bg-card px-3 py-2 text-caption shadow-floating">Report sent for review.</div>
                    <p v-else-if="u.demo === 'number'" class="overflow-hidden text-page-title font-semibold tabular-nums"><span :key="counts.number" data-target class="inline-block animate-motion-flip">{{ counts.number }}</span></p>
                    <p v-else-if="u.demo === 'value'" class="text-compact">Last sync <span data-target class="rounded px-1 font-semibold">2359Z</span></p>
                    <div v-else-if="u.demo === 'bar'" class="w-full self-start overflow-hidden rounded-md border border-border">
                        <div data-target class="flex h-7 items-center justify-center bg-primary text-caption text-primary-foreground" style="--motion-height: 1.75rem">Viewing as SGT J. Miller</div>
                        <div class="h-6 bg-card" />
                    </div>
                    <p v-else data-target class="font-semibold">All 6 attended at SP</p>
                </div>
                <MotionGraph v-if="u.graph !== false" :utility="`animate-motion-${u.name}`" :probe="u.probe ?? 'box'" :marks="u.marks ?? []" :playing="playing[u.name] || 0" />
                <p class="text-caption text-muted-foreground">{{ u.note }}</p>
            </div>
        </div>

        <h2 class="mt-8 font-semibold">In code</h2>
        <pre class="mt-2 overflow-x-auto rounded-md border border-border bg-muted p-3 font-mono text-caption">import { useMotion } from '@/composables/useMotion';
const { reduced, replay, ripple, countTo, stagger, moment, onTurnsTrue } = useMotion();

replay(button, 'animate-motion-pop');            // a press, again from the start on every press
ripple(event);                                   // a ripple from the pointer, in the pressed element
countTo(0, 42, (v) => (count.value = v));        // a number that runs up (jumps there with motion reduced)
const { playing, play } = moment(1600);          // true for 1.6s after play(): bind a class to it
onTurnsTrue(allAttended, play);                  // only when it becomes true while open, never on load
:style="stagger(i)"                              // item i of a wave waits i x --motion-stagger</pre>
    </div>
</template>
