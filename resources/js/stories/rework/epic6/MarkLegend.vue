<script setup>
import ReadinessMark from '@/components/milpac/ReadinessMark.vue';
import { STATUS } from './data.js';

// What a matrix mark means: the app's own ReadinessMark, so the legend can never drift from the cells.
</script>

<template>
    <ul class="flex flex-wrap items-center gap-x-5 gap-y-1.5 text-caption text-muted-foreground">
        <li v-for="(item, status) in STATUS" :key="status" class="flex items-center gap-1.5"><ReadinessMark :status="status" size="sm" decorative />{{ item.label }}</li>
    </ul>
</template>
