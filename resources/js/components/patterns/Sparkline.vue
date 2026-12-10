<script setup>
import { computed } from 'vue';

// A word-sized trend line (Story 10.4, one for the Home tiles and the staff HQ health strip): one series, no axes, the
// last point marked. A null value is a gap, never a zero. No axis, because the figure beside it carries the number.
//
// Two ways in. `series` (`[{ week, value, live, reported }]`, oldest first, the KPI tiles): sent weeks are dots, a live
// last value is a hollow marker, and the screen-reader summary lists every value through `format`. `values` (plain
// numbers): the caller says them in words in `label`. `domain` fixes the scale (`[0, 100]` for a percentage), else the
// values' own range; a flat line sits mid-height.
const props = defineProps({
    series: { type: Array, default: null },
    values: { type: Array, default: null },
    label: { type: String, required: true },
    // How a value reads in the summary, e.g. `82%`.
    format: { type: Function, default: (value) => String(value) },
    domain: { type: Array, default: null },
    color: { type: String, default: 'var(--chart-2)' },
    width: { type: Number, default: 96 },
    height: { type: Number, default: 28 },
});

const PAD = 3;

const points = computed(() => props.series ?? (props.values ?? []).map((value) => ({ value, live: false })));
const has = (value) => value !== null && value !== undefined;

const range = computed(() => {
    if (props.domain) return props.domain;
    const known = points.value.map((point) => point.value).filter(has);
    if (!known.length) return [0, 1];

    return [Math.min(...known), Math.max(...known)];
});

const x = (index) => PAD + (index * (props.width - PAD * 2)) / Math.max(points.value.length - 1, 1);
const y = (value) => {
    const [lo, hi] = range.value;

    return hi === lo ? props.height / 2 : PAD + ((hi - value) / (hi - lo)) * (props.height - PAD * 2);
};

const path = computed(() => {
    let d = '';
    let pen = false;
    points.value.forEach((point, index) => {
        if (!has(point.value)) {
            pen = false;

            return;
        }
        d += `${pen ? 'L' : 'M'}${x(index).toFixed(1)},${y(point.value).toFixed(1)}`;
        pen = true;
    });

    return d;
});

const lastIndex = computed(() => points.value.length - 1);
const last = computed(() => points.value[lastIndex.value] ?? null);

const description = computed(() => {
    if (!props.series) return props.label;

    return `${props.label} over the last ${props.series.length - 1} weeks: ${props.series
        .map((point) => (has(point.value) ? props.format(point.value) : point.reported === false ? 'no sent report' : 'no data'))
        .join(', ')}`;
});
</script>

<template>
    <svg :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" role="img" :aria-label="description" class="block shrink-0 overflow-visible" data-testid="sparkline">
        <path :d="path" fill="none" :style="{ stroke: color }" stroke-width="1.75" stroke-linejoin="round" stroke-linecap="round" />
        <template v-if="series">
            <template v-for="(point, index) in series" :key="index">
                <circle v-if="has(point.value) && !point.live && index !== lastIndex" :cx="x(index)" :cy="y(point.value)" r="2" :style="{ fill: color }" />
            </template>
        </template>
        <template v-if="last && has(last.value)">
            <circle v-if="last.live" :cx="x(lastIndex)" :cy="y(last.value)" r="3" fill="var(--card)" stroke="var(--chart-1)" stroke-width="2" data-testid="sparkline-live" />
            <circle v-else :cx="x(lastIndex)" :cy="y(last.value)" r="2.5" :style="{ fill: color }" />
        </template>
    </svg>
</template>
