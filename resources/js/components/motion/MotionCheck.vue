<script setup>
// A check mark that draws itself (motion system, `animate-motion-draw`) when `play` is on; drawn and still otherwise.
// `ring` draws a circle round it first, for a bigger moment (a roll call closed).
defineProps({
    play: { type: Boolean, default: false },
    ring: { type: Boolean, default: false },
});
</script>

<template>
    <svg v-if="ring" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="24" cy="24" r="21" class="origin-center -rotate-90 [stroke-dasharray:132]" :class="play && 'animate-[motion-draw_600ms_ease-in-out_both]'" style="--motion-length: 132" />
        <path d="M14 24.5l7 7L34 18" class="[stroke-dasharray:30]" :class="play && 'animate-[motion-draw_320ms_560ms_ease-out_both]'" style="--motion-length: 30" />
    </svg>
    <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M5 12.5l4.5 4.5L19 7.5" class="[stroke-dasharray:24]" :class="play && 'animate-motion-draw'" style="--motion-length: 24" />
    </svg>
</template>
