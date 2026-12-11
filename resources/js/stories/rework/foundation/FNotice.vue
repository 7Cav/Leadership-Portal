<script setup>
import Notice from '@/components/Notice.vue';

// Foundation A notice, now the real Notice (Story 10.3); kept under its prototype name so the picked mockups render
// unchanged (Story 10.25).
defineProps({
    tone: { type: String, default: 'info', validator: (value) => ['critical', 'warning', 'info', 'success'].includes(value) },
    title: { type: String, required: true },
});
</script>

<template>
    <Notice :tone="tone" :title="title">
        <slot />
        <template v-if="$slots.action" #action><slot name="action" /></template>
    </Notice>
</template>
