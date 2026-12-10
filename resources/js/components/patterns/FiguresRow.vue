<script setup>
// A row of figures (Story 10.4): the Epic 4 strength row, the Epic 5 band, the staff HQ health strip and the Epic 7
// coverage tiles. A description list with hairlines between the figures; the columns are the caller's (`class`), as
// each place fits a different count. Each figure is a `Figure`.
</script>

<template>
    <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-border bg-border" data-slot="figures-row">
        <slot />
    </dl>
</template>
