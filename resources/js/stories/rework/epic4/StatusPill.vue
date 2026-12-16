<script setup>
import { computed } from 'vue';
import FBadge from '../foundation/FBadge.vue';
import { loaSync, statusOf } from './data.js';

// The one status of a roster row (4.5, 4.9): At risk with the count, the LOA badge (type and end date, or ongoing, or
// needs review), or a quiet clear state. LOA states name their source and last sync on hover (AD-20).
const props = defineProps({ trooper: { type: Object, required: true }, quietClear: { type: Boolean, default: false } });
const status = computed(() => statusOf(props.trooper));
const hint = computed(() =>
    props.trooper.loa
        ? `${loaSync.source}, synced ${loaSync.lastSuccess}${props.trooper.loa.raw ? `. The thread says ${props.trooper.loa.raw}; not counted as absent until it is fixed.` : ''}`
        : undefined,
);
</script>

<template>
    <span v-if="quietClear && status.key === 'clear'" class="text-caption text-muted-foreground">All clear</span>
    <FBadge v-else :tone="status.tone" :title="hint">{{ status.label }}</FBadge>
</template>
