<script setup>
import { computed } from 'vue';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { FILTERS } from '@/lib/roster';

// The attendance grid's chips (Story 10.9, the Epic 4 mockup): All, At risk, On LOA, Joined recently and Departed, each
// with its live count. "Departed" only shows when the subtree has departed troopers, which All leaves out.
const props = defineProps({
    troopers: { type: Array, required: true },
    currentWeek: { type: String, required: true },
});
const model = defineModel({ type: String, default: 'all' });

const chips = computed(() =>
    [
        { key: 'all', label: 'All' },
        { key: 'risk', label: 'At risk', tone: 'text-destructive' },
        { key: 'loa', label: 'On LOA' },
        { key: 'new', label: 'Joined recently' },
        { key: 'departed', label: 'Departed' },
    ]
        .map((chip) => ({ ...chip, count: props.troopers.filter((t) => FILTERS[chip.key](t, props.currentWeek)).length }))
        .filter((chip) => chip.key !== 'departed' || chip.count > 0),
);

function select(value) {
    // A single-select group emits an empty value when the active chip is pressed again.
    model.value = value || 'all';
}
</script>

<template>
    <!-- On a phone the chips wrap to a second line rather than run off the card. -->
    <div class="max-w-full">
        <ToggleGroup type="single" variant="outline" :spacing="1" class="flex-wrap" :model-value="model" aria-label="Show troopers" @update:model-value="select">
            <ToggleGroupItem
                v-for="chip in chips"
                :key="chip.key"
                :value="chip.key"
                class="h-8 rounded-md border-input px-2.5 text-muted-foreground hover:text-foreground data-[state=on]:border-foreground data-[state=on]:bg-muted data-[state=on]:font-semibold data-[state=on]:text-foreground"
                :data-testid="`filter-${chip.key}`"
            >
                {{ chip.label }}
                <span class="tabular-nums" :class="chip.count ? chip.tone : ''">{{ chip.count }}</span>
            </ToggleGroupItem>
        </ToggleGroup>
    </div>
</template>
