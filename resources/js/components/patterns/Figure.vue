<script setup>
import Delta from '@/components/patterns/Delta.vue';
import NoValue from '@/components/NoValue.vue';

// One figure, usually in a FiguresRow (Story 10.4; the staff HQ strip sets its own grid): its label, the value (an en dash when there is none, never a zero), an
// optional unit and change against the last sent report, then whatever sits under it: a Sparkline in `trend`, a
// second line in the default slot. `warn` colours the value when it alone needs attention; `compact` is the smaller
// value of a strip inside a card. The `label` slot replaces the label's text, e.g. with a tooltip trigger for its source.
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], default: null },
    unit: { type: String, default: null },
    change: { type: Object, default: null },
    warn: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
});
</script>

<template>
    <div class="flex min-w-0 flex-col bg-card" :class="compact ? 'gap-1 px-4 py-3' : 'p-3.5'" data-slot="figure">
        <dt class="text-caption text-muted-foreground"><slot name="label">{{ label }}</slot></dt>
        <dd class="flex items-baseline gap-2" :class="compact ? '' : 'mt-0.5'">
            <span class="font-semibold whitespace-nowrap tabular-nums" :class="[compact ? 'text-heading' : 'text-page-title tracking-tight', { 'text-warning': warn }]" data-slot="figure-value">
                <NoValue v-if="value === null || value === undefined" />
                <template v-else>{{ value }}<span v-if="unit" class="text-caption font-normal text-muted-foreground">{{ unit }}</span></template>
            </span>
            <Delta :change="change" />
        </dd>
        <slot />
        <dd v-if="$slots.trend" :class="compact ? 'mt-0.5' : 'mt-2 min-h-7'"><slot name="trend" /></dd>
    </div>
</template>
