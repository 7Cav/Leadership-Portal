<script setup>
import { PhLockSimple } from '@phosphor-icons/vue';

// A required single choice drawn as a segmented control: used for both the roll call signing and the SP attendance
// (picked Epic 3 flow). Nothing is chosen until the leader picks or a pre-fill set it; an unchosen, required control
// shows a warning outline. `locked` replaces the control with a badge (LOA, from the synced leave, never picked).
defineProps({
    options: { type: Array, required: true },
    value: { type: String, default: null },
    label: { type: String, required: true },
    locked: { type: String, default: null },
    required: { type: Boolean, default: true },
    disabled: { type: Boolean, default: false },
});

const ON = {
    good: 'bg-success/12 text-success border-success/50',
    bad: 'bg-destructive/10 text-destructive border-destructive/50',
    neutral: 'bg-muted text-foreground border-input',
    info: 'bg-info/10 text-info border-info/50',
};
</script>

<template>
    <span v-if="locked" class="inline-flex h-7 items-center gap-1.5 rounded-md border border-dashed border-border px-2.5 text-caption text-muted-foreground" title="Set from the LOA thread, not by hand">
        <PhLockSimple class="size-3.5" aria-hidden="true" />{{ locked }}
    </span>
    <span
        v-else
        role="radiogroup"
        :aria-label="label"
        :aria-required="required"
        :aria-invalid="required && !value"
        class="inline-flex w-fit justify-self-start rounded-md"
        :class="required && !value ? 'outline-2 outline-offset-2 outline-warning/70' : ''"
    >
        <button
            v-for="(option, index) in options"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="value === option.value"
            :disabled="disabled"
            :title="option.title"
            class="h-7 border px-2.5 text-caption whitespace-nowrap disabled:opacity-60"
            :class="[
                value === option.value ? `${ON[option.tone]} relative z-10 font-semibold` : 'border-input bg-card text-muted-foreground hover:bg-muted hover:text-foreground',
                index === 0 ? 'rounded-l-md' : '-ml-px',
                index === options.length - 1 ? 'rounded-r-md' : '',
            ]"
        >
            {{ option.label }}
        </button>
    </span>
</template>
