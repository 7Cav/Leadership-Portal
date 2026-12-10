<script setup>
// A row of figures (Story 10.4): the Home KPI band, the report's KPI grid and the staff HQ health strip today, and the
// page stories' strength rows and coverage tiles as they are rebuilt. A description list with hairlines between the
// figures; the columns are the caller's (`class`), as each place fits a different count. Each figure is a `Figure`.
// `flush` drops the outer frame for a row that sits inside a card, which draws its own.
// `plain` sets the figures in one line with no frame or hairlines, as the picked attendance grid does (Story 10.9).
defineProps({
    flush: { type: Boolean, default: false },
    plain: { type: Boolean, default: false },
});
</script>

<template>
    <dl v-if="plain" class="flex flex-wrap gap-x-10 gap-y-2 *:bg-transparent *:p-0" data-slot="figures-row">
        <slot />
    </dl>
    <dl v-else class="grid grid-cols-2 gap-px bg-border" :class="flush ? '' : 'overflow-hidden rounded-xl border border-border'" data-slot="figures-row">
        <slot />
    </dl>
</template>
