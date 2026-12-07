<script setup>
import { PhLockSimple } from '@phosphor-icons/vue';
import { MARKS, PRACTICE } from './data.js';

// The practice mark of one trooper: a segmented control of the four marks a leader may set (3.8). LOA rows get the
// locked badge in its place (3.4): LOA comes from the synced leave and is never picked. `short` uses the short labels.
defineProps({
    value: { type: String, default: null },
    loa: { type: String, default: null },
    name: { type: String, required: true },
    short: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});

const ON = {
    present: 'bg-success/12 text-success border-success/50',
    missed: 'bg-destructive/10 text-destructive border-destructive/50',
    excused: 'bg-muted text-foreground border-input',
    makeup: 'bg-info/10 text-info border-info/50',
};
</script>

<template>
    <span v-if="loa" class="inline-flex h-7 items-center gap-1.5 rounded-md border border-dashed border-border px-2.5 text-[12px] text-muted-foreground" :title="`On leave; set from the LOA thread, not by hand`">
        <PhLockSimple class="size-3.5" aria-hidden="true" />{{ loa }}
    </span>
    <span v-else role="radiogroup" :aria-label="`Practice mark for ${name}`" class="inline-flex rounded-md">
        <button
            v-for="(mark, index) in MARKS"
            :key="mark"
            type="button"
            role="radio"
            :aria-checked="value === mark"
            :disabled="disabled"
            class="h-7 border px-2.5 text-[12px] whitespace-nowrap disabled:opacity-60"
            :class="[
                value === mark ? `${ON[mark]} relative z-10 font-semibold` : 'border-input bg-card text-muted-foreground hover:bg-muted hover:text-foreground',
                index === 0 ? 'rounded-l-md' : '-ml-px',
                index === MARKS.length - 1 ? 'rounded-r-md' : '',
            ]"
        >
            {{ short ? PRACTICE[mark].short : PRACTICE[mark].label }}
        </button>
    </span>
</template>
