<script setup>
import { computed } from 'vue';
import { RC, SP } from './data.js';

// One Cav week as a split cell (the app's WeekCell): the top half the roll call signing, the bottom half the SP mark.
// Misses carry a slash and LOA a hatch, so the state never rests on colour alone. `current` outlines this week.
// Without `rc` only the SP half draws. `size` is the cell width in px; the height is 1.6 times it when split.
const props = defineProps({
    rc: { type: String, default: null },
    sp: { type: String, required: true },
    week: { type: String, required: true },
    current: { type: Boolean, default: false },
    size: { type: Number, default: 14 },
    dim: { type: Boolean, default: false },
});

const FILL = {
    good: 'bg-success/75',
    bad: 'bg-destructive/80 bg-[linear-gradient(135deg,transparent_45%,hsl(0_0%_100%/0.7)_45%,hsl(0_0%_100%/0.7)_55%,transparent_55%)]',
    makeup: 'bg-info/70 bg-[repeating-linear-gradient(90deg,transparent_0_2px,hsl(0_0%_100%/0.35)_2px_3px)]',
    excused: 'bg-warning/35',
    loa: 'bg-warning/60 bg-[repeating-linear-gradient(135deg,transparent_0_2px,hsl(0_0%_100%/0.45)_2px_3px)]',
    review: 'border border-dashed border-warning bg-transparent',
    none: 'bg-muted',
    pending: 'border border-dashed border-muted-foreground/50 bg-transparent',
};
const label = computed(() => `${props.week}: ${props.rc ? `roll call ${RC[props.rc].label}, ` : ''}SP ${SP[props.sp].label}`);
</script>

<template>
    <span
        role="img"
        :aria-label="label"
        :title="label"
        class="inline-flex shrink-0 flex-col gap-px rounded-[2px]"
        :class="[current ? 'outline-2 outline-offset-1 outline-primary' : '', dim ? 'opacity-55' : '']"
        :style="{ width: `${size}px` }"
    >
        <span v-if="rc" class="block rounded-t-[2px]" :class="FILL[RC[rc].tone]" :style="{ height: `${Math.round(size * 0.8)}px` }" />
        <span class="block" :class="[FILL[SP[sp].tone], rc ? 'rounded-b-[2px]' : 'rounded-[2px]']" :style="{ height: `${Math.round(size * 0.8)}px` }" />
    </span>
</template>
