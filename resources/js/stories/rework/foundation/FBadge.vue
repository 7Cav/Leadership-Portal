<script setup>
// Foundation A status label: a word in a round outline, coloured by meaning. Status always carries a word; the colour
// only repeats it. `neutral` is for plain states (Excused, Expired) that need no decision.
defineProps({
    tone: { type: String, default: 'neutral', validator: (value) => ['good', 'neutral', 'info', 'bad', 'warn', 'gold'].includes(value) },
});

const TONES = {
    good: 'border-success/50 text-success',
    neutral: 'border-border text-muted-foreground',
    info: 'border-info/50 text-info',
    bad: 'border-destructive/50 text-destructive',
    warn: 'border-warning/60 text-warning',
    gold: 'border-[color-mix(in_oklab,var(--primary)_60%,transparent)] text-gold-ink',
};
</script>

<template>
    <span class="inline-flex h-[22px] items-center gap-1 rounded-full border px-2 text-[12px] font-medium whitespace-nowrap" :class="TONES[tone]">
        <slot />
    </span>
</template>
