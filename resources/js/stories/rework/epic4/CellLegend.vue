<script setup>
import WeekCell from './WeekCell.vue';

// What a week cell means: one legend shared by every view, so a cell reads the same everywhere.
defineProps({ split: { type: Boolean, default: true } });
const items = [
    { sp: 'P', label: 'Attended' },
    { sp: 'K', label: 'Make-up' },
    { sp: 'M', label: 'Missed or unsigned' },
    { sp: 'E', label: 'Excused' },
    { sp: 'L', label: 'LOA' },
    { sp: '?', label: 'LOA in review, not counted' },
    { sp: '.', label: 'Not in the section' },
];
</script>

<template>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-caption text-muted-foreground">
        <span v-if="split" class="flex items-center gap-1.5"><WeekCell rc="S" sp="P" week="Legend" :size="10" /><span>Top roll call, bottom SP</span></span>
        <span v-for="item in items" :key="item.sp" class="flex items-center gap-1.5"><WeekCell :sp="item.sp" week="Legend" :size="10" />{{ item.label }}</span>
        <span class="flex items-center gap-1.5"><WeekCell sp="-" week="Legend" :size="10" current />This week</span>
    </div>
</template>
