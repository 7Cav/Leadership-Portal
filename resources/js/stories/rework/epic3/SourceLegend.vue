<script setup>
// The shared source legend (3.9): the same three entries wherever marks show.
const items = [
    { label: 'Auto', hint: 'seen on the server', dot: 'bg-muted-foreground/60' },
    { label: 'Manual', hint: 'set by hand, wins', dot: 'bg-info' },
    { label: 'Make-up', hint: 'from a make-up', dot: 'border border-info' },
];
defineProps({ hints: { type: Boolean, default: false } });
</script>

<template>
    <ul class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[12px] text-muted-foreground" aria-label="Source of a mark">
        <li v-for="item in items" :key="item.label" class="inline-flex items-center gap-1.5">
            <span class="size-2 rounded-full" :class="item.dot" aria-hidden="true" />
            <span><span class="text-foreground">{{ item.label }}</span><span v-if="hints">, {{ item.hint }}</span></span>
        </li>
    </ul>
</template>
