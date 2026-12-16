<script setup>
// The one bar above the whole shell (Story 10.5, the Enterprise console's impersonation bar): gold while viewing as
// someone, red while acting as them, because there every click is real. 36px, above the header, inside the sticky top
// so it never scrolls away: a leader must never forget whose eyes or hands they are using. The words go in the default
// slot, the way out in `actions`; `actions` buttons take the `shell-bar-action` look below.
defineProps({
    tone: { type: String, default: 'gold', validator: (value) => ['gold', 'red'].includes(value) },
    icon: { type: [Object, Function], required: true },
});
</script>

<template>
    <div
        role="status"
        class="flex h-9 items-center justify-center gap-3 px-3 text-compact max-sm:h-auto max-sm:min-h-9 max-sm:py-1 sm:px-4"
        :class="tone === 'red' ? 'bg-destructive text-white dark:bg-[hsl(3_68%_42%)]' : 'bg-primary text-primary-foreground'"
        :data-tone="tone"
        data-slot="shell-bar"
    >
        <component :is="icon" class="size-4 shrink-0" weight="bold" aria-hidden="true" />
        <p class="min-w-0 truncate max-sm:line-clamp-2 max-sm:leading-tight max-sm:whitespace-normal max-sm:[overflow-wrap:anywhere]">
            <slot />
        </p>
        <div class="flex shrink-0 items-center gap-1.5 [&_button]:h-5 [&_button]:rounded-sm [&_button]:border [&_button]:border-current/40 [&_button]:px-1.5 [&_button]:text-caption [&_button]:leading-none [&_button]:font-medium [&_button]:whitespace-nowrap [&_button]:outline-none [&_button]:hover:bg-current/10 [&_button]:focus-visible:ring-2 [&_button]:focus-visible:ring-current/70 [&_button]:disabled:opacity-60">
            <slot name="actions" />
        </div>
    </div>
</template>
