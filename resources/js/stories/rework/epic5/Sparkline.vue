<script setup>
import { computed } from 'vue';

// A 30-day sparkline (5.9): one line, no axes, the last point marked. With fewer than 7 points it says the history is
// still building instead of drawing a flat or made-up line.
const props = defineProps({ points: { type: Array, default: () => [] }, label: { type: String, required: true }, width: { type: Number, default: 120 }, height: { type: Number, default: 28 } });

const path = computed(() => {
    const min = Math.min(...props.points);
    const max = Math.max(...props.points);
    const span = max - min || 1;
    return props.points.map((value, index) => [(index / (props.points.length - 1)) * (props.width - 4) + 2, props.height - 3 - ((value - min) / span) * (props.height - 6)]);
});
</script>

<template>
    <span v-if="points.length < 7" class="text-caption text-muted-foreground">Building history</span>
    <svg v-else :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" role="img" :aria-label="`${label}, last 30 days: from ${points[0]} to ${points[points.length - 1]}`" class="overflow-visible">
        <polyline :points="path.map((point) => point.join(',')).join(' ')" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" class="text-muted-foreground" />
        <circle :cx="path[path.length - 1][0]" :cy="path[path.length - 1][1]" r="2.5" class="fill-foreground" />
    </svg>
</template>
