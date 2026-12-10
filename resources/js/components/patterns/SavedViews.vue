<script setup>
import { onMounted, watch } from 'vue';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

// Saved views over a list (Story 10.4): underline tabs, each with a count pill. A count can carry a tone (`warn` for
// Unplaced, `bad`). The active view is kept in the URL query (`?view=unplaced`), so a reload or a shared link opens the
// same view; the first view is the default and leaves the query clean. Only the tabs: the page shows the rows.
const props = defineProps({
    // `[{ key, label, count, tone }]`; `count` and `tone` are optional.
    views: { type: Array, required: true },
    // The query parameter that holds the view.
    param: { type: String, default: 'view' },
    label: { type: String, default: 'Saved views' },
    // `segment` draws the views as a segmented control, for a page whose header already has a row of tabs, so two
    // rows of underline tabs never stack (Story 10.7).
    variant: { type: String, default: 'tabs' },
});
const model = defineModel({ type: String, default: null });

const known = (key) => props.views.some((view) => view.key === key);

// A view named in the URL wins over the default, so a link opens where it points.
onMounted(() => {
    const fromUrl = new URL(window.location.href).searchParams.get(props.param);
    if (fromUrl && known(fromUrl)) model.value = fromUrl;
    else if (!known(model.value)) model.value = props.views[0]?.key ?? null;
});

// The URL follows the view without a visit: Inertia's own history state is kept as it is.
watch(model, (key) => {
    const url = new URL(window.location.href);
    if (!key || key === props.views[0]?.key) url.searchParams.delete(props.param);
    else url.searchParams.set(props.param, key);
    if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
});
</script>

<template>
    <ToggleGroup
        v-if="variant === 'segment'"
        :model-value="model"
        type="single"
        variant="segment"
        :aria-label="label"
        data-slot="saved-views"
        @update:model-value="(key) => key && (model = key)"
    >
        <ToggleGroupItem v-for="view in views" :key="view.key" :value="view.key" :data-testid="`view-${view.key}`">
            {{ view.label }}
            <span
                v-if="view.count !== undefined && view.count !== null"
                class="tabular-nums"
                :class="view.tone === 'warn' && view.count ? 'text-warning' : view.tone === 'bad' && view.count ? 'text-destructive' : 'text-muted-foreground'"
                >{{ view.count }}</span
            >
        </ToggleGroupItem>
    </ToggleGroup>
    <Tabs v-else v-model="model" data-slot="saved-views">
        <TabsList :aria-label="label">
            <TabsTrigger
                v-for="view in views"
                :key="view.key"
                :value="view.key"
                :count="view.count"
                :count-tone="view.tone"
                :data-testid="`view-${view.key}`"
            >
                {{ view.label }}
            </TabsTrigger>
        </TabsList>
    </Tabs>
</template>
