<script setup>
import { computed } from 'vue';
import { PhTrendDown, PhTrendUp } from '@phosphor-icons/vue';

// A KPI's signed change against the last sent report (Story 5.4; since Story 10.4 it replaces DeltaBadge and the Epic 5 mockup's Delta): an
// arrow and the number, green when the move is good for that KPI, red when it needs attention, and neutral at zero and
// for a KPI with no polarity (LOA, make-ups: see `changeTone` in lib/report). Direction is carried by the arrow and the
// sign too, never by colour alone, and a screen reader hears what it is compared with. `change` is `kpiChange()`'s shape.
const props = defineProps({
    change: { type: Object, default: null },
});

const TONES = { good: 'text-success', bad: 'text-destructive' };
const tone = computed(() => TONES[props.change?.tone] ?? 'text-muted-foreground');
const icon = computed(() => ({ up: PhTrendUp, down: PhTrendDown })[props.change?.direction] ?? null);
</script>

<template>
    <span v-if="change" class="inline-flex items-center gap-0.5 text-[12px] font-medium whitespace-nowrap tabular-nums" :class="tone" :data-tone="change.tone ?? 'neutral'" data-testid="delta">
        <component :is="icon" v-if="icon" class="size-3.5" weight="bold" aria-hidden="true" />{{ change.text }}<span class="sr-only">{{ change.unit ? ` ${change.unit}` : '' }} compared with the last sent report</span>
    </span>
</template>
