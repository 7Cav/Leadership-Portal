<script setup>
// Foundation A page header: where you are (crumb), what this is (title), one line of context (meta), and the page's
// actions on the right, the gold one last. A hairline closes it.
defineProps({
    crumb: { type: String, default: null },
    title: { type: String, required: true },
});
</script>

<template>
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4 border-b border-border pb-6">
        <div class="min-w-0">
            <p v-if="crumb" class="text-[14px] text-muted-foreground">{{ crumb }}</p>
            <h1 class="mt-1 text-[24px] leading-8 font-semibold">{{ title }}</h1>
            <p v-if="$slots.meta" class="mt-1 max-w-[70ch] text-[14px] text-muted-foreground"><slot name="meta" /></p>
        </div>
        <div v-if="$slots.actions" class="flex shrink-0 flex-wrap items-center gap-2"><slot name="actions" /></div>
    </header>
</template>
