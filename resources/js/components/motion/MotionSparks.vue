<script setup>
import { computed } from 'vue';

// A burst from the middle of its parent (motion system), in two layers: short streaks that shoot out first, then
// gold and tone-coloured dots that fly further and dim. Put it inside a `relative` element; it takes no room and no
// clicks. Plays while `play` is on, after `delay` ms: with `animate-motion-burst` on the badge, 216 is the moment the
// badge springs back out (24% of its 900ms), so the sparks leave as it releases.
const props = defineProps({
    play: { type: Boolean, default: false },
    count: { type: Number, default: 12 },
    reach: { type: Number, default: 48 },
    delay: { type: Number, default: 0 },
});

// Fixed, slightly uneven angles and reaches (no randomness, so a replay looks the same and tests can rely on it).
const streaks = computed(() =>
    Array.from({ length: props.count }, (_, i) => ({ angle: (360 / props.count) * i + 8, distance: props.reach * (0.55 + (i % 2) * 0.12), delay: props.delay + (i % 3) * 12 })),
);
const dots = computed(() =>
    Array.from({ length: props.count }, (_, i) => ({
        angle: (360 / props.count) * i + (360 / props.count) / 2 + (i % 2 ? 6 : -6),
        distance: props.reach * (0.8 + (i % 3) * 0.18),
        delay: props.delay + 40 + (i % 4) * 18,
        gold: i % 3 === 0,
        size: i % 2 ? 6 : 4,
    })),
);
</script>

<template>
    <span v-if="play" class="pointer-events-none absolute top-1/2 left-1/2" aria-hidden="true" data-slot="motion-sparks">
        <i
            v-for="(s, i) in streaks"
            :key="`s${i}`"
            class="absolute -mt-px h-0.5 w-2.5 origin-left rounded-full bg-[var(--motion-tone)] animate-motion-streak"
            :style="{ '--motion-angle': `${s.angle}deg`, '--motion-distance': `${s.distance}px`, animationDelay: `${s.delay}ms` }"
        />
        <i
            v-for="(d, i) in dots"
            :key="`d${i}`"
            class="absolute rounded-full animate-motion-spark"
            :class="d.gold ? 'bg-primary' : 'bg-[var(--motion-tone)]'"
            :style="{ width: `${d.size}px`, height: `${d.size}px`, margin: `-${d.size / 2}px 0 0 -${d.size / 2}px`, '--motion-angle': `${d.angle}deg`, '--motion-distance': `${d.distance}px`, animationDelay: `${d.delay}ms` }"
        />
    </span>
</template>
