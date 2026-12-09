<script setup>
import { PRACTICE } from './data.js';

// The last four weeks' practice marks, oldest first: four small squares with a text label for screen readers.
const props = defineProps({ history: { type: Array, required: true } });
const FILL = { present: 'bg-success/70', missed: 'bg-destructive/70', excused: 'bg-muted-foreground/40', makeup: 'bg-info/60', loa: 'border border-dashed border-muted-foreground/60' };
const label = () => props.history.map((mark) => (mark ? PRACTICE[mark].label : 'Not in the section')).join(', ');
</script>

<template>
    <span class="inline-flex gap-[3px]" role="img" :aria-label="`Last four weeks: ${label()}`">
        <span v-for="(mark, index) in history" :key="index" class="size-2.5 rounded-[2px]" :class="mark ? FILL[mark] : 'bg-muted'" />
    </span>
</template>
