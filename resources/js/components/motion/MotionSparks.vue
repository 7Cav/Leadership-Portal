<script setup>
// A burst of sparks from the middle of its parent (motion system, `animate-motion-spark`), in the portal's gold and
// the motion tone. Put it inside a `relative` element; it takes no room and no clicks. Plays while `play` is on.
defineProps({
    play: { type: Boolean, default: false },
    count: { type: Number, default: 14 },
    reach: { type: Number, default: 48 },
});
</script>

<template>
    <span v-if="play" class="pointer-events-none absolute top-1/2 left-1/2" aria-hidden="true" data-slot="motion-sparks">
        <i
            v-for="i in count"
            :key="i"
            class="absolute -mt-[3px] -ml-[3px] size-1.5 rounded-full animate-motion-spark"
            :class="i % 3 === 1 ? 'bg-primary' : 'bg-[var(--motion-tone)]'"
            :style="{ '--motion-angle': `${(360 / count) * i + (i % 2) * 9}deg`, '--motion-distance': `${reach * (0.7 + (i % 3) * 0.25)}px` }"
        />
    </span>
</template>
