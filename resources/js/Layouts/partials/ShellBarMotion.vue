<script setup>
import { nextTick, ref, watch } from 'vue';
import { replay, useMotion } from '@/composables/useMotion';

// How the shell bar comes, changes and goes (motion system; the picks of 11 December 2026 in Storybook,
// Rework/Animations): entering View as or Act as slides the bar down and runs a glow round the screen's edge in its
// colour (D); switching between them swaps the bars in place, the old one up and out, the new one up from below, with
// no glow (B); leaving collapses the bar (A). It plays only on a change while the page is open, never on load.
//
// The bar that leaves is already gone from the page by the time it could animate (the server sent the new state), so
// a still copy of it plays the way out: cloned before Vue updates the DOM, click-through and hidden from assistive tech.
const props = defineProps({
    // 'view', 'act', 'tutorial' or null: which bar the slot shows (the tutorial has no edge glow: its frame stays).
    mode: { type: String, default: null },
});

const TONES = { view: 'var(--primary)', act: 'var(--destructive)' };
const host = ref(null);
const live = ref(null);
const edgeTone = ref(null);
const { reduced } = useMotion();
let edgeTimer = null;

function ghostOf(element) {
    const copy = element.cloneNode(true);
    copy.removeAttribute('data-shell-bar-live');
    copy.setAttribute('aria-hidden', 'true');
    copy.inert = true;
    copy.dataset.shellBarGhost = '';
    for (const el of [copy, ...copy.querySelectorAll('[data-testid],[id]')]) {
        el.removeAttribute('data-testid');
        el.removeAttribute('id');
    }
    copy.style.pointerEvents = 'none';

    return copy;
}

function playGhost(copy, animation, absolute) {
    if (absolute) Object.assign(copy.style, { position: 'absolute', top: '0', left: '0', right: '0', zIndex: '1' });
    copy.style.overflow = 'hidden';
    copy.style.animation = `var(--animate-motion-${animation})`;
    copy.addEventListener('animationend', (event) => event.target === copy && copy.remove());
    host.value.prepend(copy);
}

watch(
    () => props.mode,
    (now, before) => {
        if (reduced.value || now === before || !live.value?.children.length) {
            if (!before && now) nextTick(() => enter(now));
            return;
        }
        // Before the DOM changes: copy the bar that is about to go.
        const copy = ghostOf(live.value);
        if (now) {
            playGhost(copy, 'swap-out', true);
            nextTick(() => replay(live.value, 'animate-motion-swap-in'));
        } else {
            playGhost(copy, 'collapse', false);
        }
    },
    { flush: 'pre' },
);

function enter(mode) {
    if (reduced.value || !live.value) return;
    live.value.style.overflow = 'hidden';
    replay(live.value, 'animate-motion-slide-down');
    live.value.addEventListener('animationend', () => (live.value.style.overflow = ''), { once: true });
    window.clearTimeout(edgeTimer);
    edgeTone.value = null;
    nextTick(() => {
        edgeTone.value = TONES[mode] ?? null;
        edgeTimer = window.setTimeout(() => (edgeTone.value = null), 1400);
    });
}
</script>

<template>
    <div ref="host" class="relative overflow-hidden">
        <div ref="live" data-shell-bar-live style="--motion-height: 2.25rem">
            <slot />
        </div>
    </div>
    <div
        v-if="edgeTone"
        class="pointer-events-none fixed inset-0 z-[70] animate-motion-edge"
        :style="{ '--motion-tone': edgeTone }"
        aria-hidden="true"
        data-testid="shell-bar-edge"
    />
</template>
