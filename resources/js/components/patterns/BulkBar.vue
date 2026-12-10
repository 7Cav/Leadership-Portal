<script setup>
// The bulk bar (Story 10.4, Epic 1): a gold-tinted bar over a table with "N selected" and what can be done to them, shown
// only while rows are selected. "Clear" drops the selection. The count is announced as it changes.
defineProps({
    count: { type: Number, default: 0 },
});
defineEmits(['clear']);
</script>

<template>
    <div v-if="count > 0" data-slot="bulk-bar" class="flex min-h-10 flex-wrap items-center gap-3 border-b border-border bg-primary/8 px-4 py-1.5 text-[14px]">
        <span role="status" class="font-semibold tabular-nums" data-testid="bulk-count">{{ count.toLocaleString('en-US') }} selected</span>
        <div class="flex flex-wrap items-center gap-2"><slot /></div>
        <button type="button" class="ml-auto text-[13px] text-muted-foreground underline-offset-2 hover:text-foreground hover:underline" data-testid="bulk-clear" @click="$emit('clear')">
            Clear
        </button>
    </div>
</template>
