<script setup>
import { computed } from 'vue';

// The signed change against last week's sent report (5.4): an arrow, the number and, for a screen reader, the words.
// Up is good except where `worseUp` (At risk); no prior report shows "first report" instead of a made-up change.
const props = defineProps({ value: { type: Number, default: null }, unit: { type: String, default: '' }, worseUp: { type: Boolean, default: false }, neutral: { type: Boolean, default: false }, first: { type: Boolean, default: false } });
const tone = computed(() => (!props.value || props.neutral ? 'text-muted-foreground' : (props.value > 0) !== props.worseUp ? 'text-success' : 'text-destructive'));
const unitText = computed(() => (props.unit === '%' ? ' points' : ''));
</script>

<template>
    <span v-if="first" class="text-caption text-muted-foreground">First report</span>
    <span v-else-if="value === null" class="text-caption text-muted-foreground">–</span>
    <span v-else class="inline-flex items-center gap-0.5 text-caption font-medium tabular-nums" :class="tone">
        <span aria-hidden="true">{{ value > 0 ? '▲' : value < 0 ? '▼' : '=' }}</span>{{ value === 0 ? '' : Math.abs(value) }}{{ value === 0 ? '' : unit === '%' ? 'pt' : '' }}
        <span class="sr-only">{{ value === 0 ? 'no change' : `${value > 0 ? 'up' : 'down'} ${Math.abs(value)}${unitText}` }} since last week</span>
    </span>
</template>
