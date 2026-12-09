<script setup>
import { computed } from 'vue';
import { PhCircleNotch } from '@phosphor-icons/vue';

// Foundation A button. `primary` is gold and appears once per screen; `link` is underlined text (GOV.UK) for
// navigation that should not look like an action. Pass `href` to render a link with the same look.
const props = defineProps({
    variant: { type: String, default: 'secondary', validator: (value) => ['primary', 'secondary', 'ghost', 'danger', 'link'].includes(value) },
    size: { type: String, default: 'md', validator: (value) => ['sm', 'md', 'lg'].includes(value) },
    href: { type: String, default: null },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
});

const VARIANTS = {
    primary:
        'border-[color-mix(in_oklab,var(--primary)_70%,black)] bg-primary text-primary-foreground shadow-[inset_0_-1px_0_hsl(0_0%_0%/0.12)] hover:bg-[color-mix(in_oklab,var(--primary)_90%,black)]',
    secondary: 'border-border bg-muted text-foreground hover:border-input hover:bg-accent',
    ghost: 'border-transparent text-foreground hover:bg-muted',
    danger: 'border-border bg-muted text-destructive hover:border-destructive hover:bg-destructive hover:text-white',
    link: 'border-transparent px-0! text-foreground underline underline-offset-2 decoration-foreground/40 hover:decoration-2 hover:decoration-foreground',
};
const SIZES = { sm: 'h-7 px-2.5 text-[12px]', md: 'h-8 px-3 text-[14px]', lg: 'h-10 px-4 text-[14px]' };

const classes = computed(() => [
    'inline-flex items-center justify-center gap-2 rounded-md border font-medium whitespace-nowrap transition-colors aria-disabled:pointer-events-none aria-disabled:opacity-55 disabled:cursor-not-allowed disabled:opacity-55',
    VARIANTS[props.variant],
    SIZES[props.size],
    props.block ? 'w-full' : '',
]);
</script>

<template>
    <a v-if="href" :href="href" :class="classes" :aria-disabled="disabled || loading || undefined" :aria-busy="loading || undefined">
        <PhCircleNotch v-if="loading" class="size-4 animate-spin" aria-hidden="true" />
        <slot />
    </a>
    <button v-else type="button" :class="classes" :disabled="disabled || loading" :aria-busy="loading || undefined">
        <PhCircleNotch v-if="loading" class="size-4 animate-spin" aria-hidden="true" />
        <slot />
    </button>
</template>
