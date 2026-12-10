<script setup>
import { KPIS, formatKpi, kpiChange } from '@/lib/report';
import Figure from '@/components/patterns/Figure.vue';
import FiguresRow from '@/components/patterns/FiguresRow.vue';

// The six canonical KPIs (AD-21) as a 2×3 / 3×2 grid, each with its change vs the baseline
// report when there is one (5.4) and a one-line hint underneath.
defineProps({
    kpis: { type: Object, required: true },
    delta: { type: Object, default: null },
    hints: { type: Object, default: () => ({}) },
});
</script>

<template>
    <FiguresRow flush class="sm:grid-cols-3" data-testid="kpi-grid">
        <Figure v-for="kpi in KPIS" :key="kpi.key" :label="kpi.label" :value="formatKpi(kpis, kpi)" :change="kpiChange(delta, kpi)" :data-kpi="kpi.key">
            <dd class="mt-0.5 truncate text-[11px] text-muted-foreground">{{ hints[kpi.key] || ' ' }}</dd>
        </Figure>
    </FiguresRow>
</template>
