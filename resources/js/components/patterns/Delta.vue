<script setup>
import { computed } from 'vue';

// A KPI's signed change against the last sent report (Story 5.4; since Story 10.4 it replaces DeltaBadge and the Epic 5 mockup's Delta): a
// triangle and the size of the move as the picked stories draw it ("▲1", "▼2pt"), green when the move is good for that
// KPI, red when it needs attention, and neutral at zero ("=") and for a KPI with no polarity (LOA, make-ups: see
// `changeTone` in lib/report). Direction is carried by the triangle, never by colour alone, and a screen reader hears
// the move in words and what it is compared with. `change` is `kpiChange()`'s shape.
const props = defineProps({
    change: { type: Object, default: null },
});

const TONES = { good: 'text-success', bad: 'text-destructive' };
const tone = computed(() => TONES[props.change?.tone] ?? 'text-muted-foreground');
const mark = computed(() => ({ up: '▲', down: '▼' })[props.change?.direction] ?? '=');
const size = computed(() => {
    if (!props.change || props.change.direction === 'flat') return '';
    const amount = Math.abs(props.change.value ?? Number.parseFloat(props.change.text));

    return `${amount}${props.change.unit === 'points' ? 'pt' : ''}`;
});
const spoken = computed(() => {
    if (!props.change) return '';
    if (props.change.direction === 'flat') return 'no change';
    const unit = props.change.unit ? ` ${props.change.unit}` : '';

    return `${props.change.direction} ${size.value.replace(/pt$/, '')}${unit}`;
});
</script>

<template>
    <span v-if="change" class="inline-flex items-center gap-0.5 text-caption font-medium whitespace-nowrap tabular-nums" :class="tone" :data-tone="change.tone ?? 'neutral'" data-testid="delta">
        <span aria-hidden="true">{{ mark }}{{ size }}</span><span class="sr-only">{{ spoken }} compared with the last sent report</span>
    </span>
</template>
