<script setup>
import { nextTick, ref, watch } from 'vue';
import { PhLockSimple } from '@phosphor-icons/vue';
import { replay } from '@/composables/useMotion';

// A required single choice drawn as a segmented control (Story 10.12, the picked rework/epic3/Choice.vue): the roll
// call signing and the SP attendance on the Sign and mark step. Nothing is chosen until someone picks or a pre-fill set
// it; a required control with nothing chosen shows a warning outline that hugs it. `locked` replaces the control with a
// dashed label and a lock (a leave synced from the LOA thread, never picked by hand).
//
// `options` are `[{ value, label, tone, title? }]` with the tones of lib/rollcall.js (ok, bad, info, warn, neutral).
// `kind` and `face` make the control a keyboard stop of the page's J / K and number keys: it is then focusable and
// carries `data-card-face` and `data-kind`, which the page's key handler reads.
const props = defineProps({
    options: { type: Array, required: true },
    value: { type: String, default: null },
    label: { type: String, required: true },
    locked: { type: String, default: null },
    lockedTitle: { type: String, default: 'Set from the LOA thread, not by hand' },
    required: { type: Boolean, default: true },
    disabled: { type: Boolean, default: false },
    disabledReason: { type: String, default: null },
    kind: { type: String, default: null },
    face: { type: Boolean, default: false },
    // `{ value: 'animate-motion-…' }`: the animation the chosen button plays when that value is picked on this visit
    // (a click, a number key or a swipe), never for a value it opened with. Empty: no motion.
    confirm: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['set']);

const ON = {
    ok: 'border-success/50 bg-success/12 text-success',
    bad: 'border-destructive/50 bg-destructive/10 text-destructive',
    info: 'border-info/50 bg-info/10 text-info',
    warn: 'border-warning/50 bg-warning/12 text-warning',
    neutral: 'border-input bg-muted text-foreground',
};

const group = ref(null);
watch(
    () => props.value,
    (now, before) => {
        const animation = props.confirm[now];
        if (!animation || now === before) return;
        nextTick(() => replay(group.value?.querySelector(`[data-value="${now}"]`), animation));
    },
);

function pick(option) {
    if (props.disabled || option.value === props.value) return;
    emit('set', option.value);
}
</script>

<template>
    <span
        v-if="locked"
        class="inline-flex h-7 w-fit items-center gap-1.5 justify-self-start rounded-md border border-dashed border-border px-2.5 text-caption text-muted-foreground"
        :title="lockedTitle"
        :data-kind="kind ?? undefined"
        data-slot="choice-locked"
    >
        <PhLockSimple class="size-3.5" aria-hidden="true" />{{ locked }}
    </span>
    <span
        v-else
        ref="group"
        role="radiogroup"
        :aria-label="label"
        :aria-required="required"
        :aria-invalid="required && !value"
        :tabindex="face ? 0 : undefined"
        :data-card-face="face ? '' : undefined"
        :data-kind="kind ?? undefined"
        :data-chosen="value ?? undefined"
        data-slot="choice"
        class="inline-flex w-fit justify-self-start rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        :class="required && !value ? 'outline-2 outline-offset-2 outline-warning/70' : ''"
    >
        <button
            v-for="(option, index) in options"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="value === option.value"
            :disabled="disabled"
            :title="disabled && disabledReason ? disabledReason : option.title"
            :data-value="option.value"
            :tabindex="face ? -1 : undefined"
            class="h-7 border px-2.5 text-caption whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-60"
            :class="[
                value === option.value ? `${ON[option.tone] ?? ON.neutral} relative z-10 font-semibold` : 'border-input bg-card text-muted-foreground enabled:hover:bg-muted enabled:hover:text-foreground',
                index === 0 ? 'rounded-l-md' : '-ml-px',
                index === options.length - 1 ? 'rounded-r-md' : '',
            ]"
            @click="pick(option)"
        >
            {{ option.label }}<span class="sr-only">, key {{ index + 1 }}</span>
        </button>
    </span>
</template>
