<script setup>
import CellLegend from '../epic4/CellLegend.vue';
import WeekCell from '../epic4/WeekCell.vue';
import { weeks } from '../epic4/data.js';

// The trooper's last 20 Cav weeks as split cells, exactly as picked for the Epic 4 trooper page (variant B), with the
// shared legend. `size` shrinks it for a narrow column.
defineProps({
    rc: { type: String, required: true },
    sp: { type: String, required: true },
    size: { type: Number, default: 22 },
    legend: { type: Boolean, default: true },
    from: { type: String, default: '25Jul26' },
    to: { type: String, default: 'This week' },
});
const last = weeks.length - 1;
</script>

<template>
    <div>
        <div class="w-fit">
            <span class="flex gap-1"><WeekCell v-for="(code, n) in sp" :key="n" :rc="rc[n]" :sp="code" :week="weeks[n]" :current="n === last && to === 'This week'" :size="size" /></span>
            <div class="mt-1 flex justify-between text-caption text-muted-foreground"><span>{{ from }}</span><span>{{ to }}</span></div>
        </div>
        <div v-if="legend" class="mt-3 border-t border-border pt-3"><CellLegend /></div>
    </div>
</template>
