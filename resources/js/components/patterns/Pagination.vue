<script setup>
import { computed, watch } from 'vue';
import { PhCaretLeft, PhCaretRight } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';

// A table's foot (Story 10.4, Epic 1): "1–25 of 1,284", rows per page, and previous/next. Pages count from 1. Changing
// the rows per page goes back to the first page, so the user never lands past the end.
const props = defineProps({
    total: { type: Number, required: true },
    sizes: { type: Array, default: () => [25, 50, 100] },
});
const page = defineModel('page', { type: Number, default: 1 });
const perPage = defineModel('perPage', { type: Number, default: 25 });

const pages = computed(() => Math.max(1, Math.ceil(props.total / perPage.value)));
const from = computed(() => (props.total ? (page.value - 1) * perPage.value + 1 : 0));
const to = computed(() => Math.min(page.value * perPage.value, props.total));
const fmt = (n) => n.toLocaleString('en-US');
const range = computed(() => (props.total ? `${fmt(from.value)}–${fmt(to.value)} of ${fmt(props.total)}` : 'No rows'));

// A filter that cuts the rows while the user is far down the list moves them to the new last page, never past the end.
watch(pages, (last) => {
    if (page.value > last) page.value = last;
});

function resize(value) {
    perPage.value = Number(value);
    page.value = 1;
}
</script>

<template>
    <nav aria-label="Pagination" data-slot="pagination" class="flex flex-wrap items-center justify-between gap-3 border-t border-border px-4 py-2 text-caption text-muted-foreground">
        <span class="tabular-nums" data-testid="page-range">{{ range }}</span>
        <div class="flex items-center gap-3">
            <label class="flex items-center gap-2">
                Rows per page
                <NativeSelect :model-value="perPage" class="h-7 w-[4.5rem] text-caption" data-testid="page-size" @update:model-value="resize">
                    <NativeSelectOption v-for="size in sizes" :key="size" :value="size">{{ size }}</NativeSelectOption>
                </NativeSelect>
            </label>
            <div class="flex gap-1">
                <Button variant="secondary" size="icon-sm" :disabled="page <= 1" aria-label="Previous page" data-testid="page-prev" @click="page -= 1"><PhCaretLeft aria-hidden="true" /></Button>
                <Button variant="secondary" size="icon-sm" :disabled="page >= pages" aria-label="Next page" data-testid="page-next" @click="page += 1"><PhCaretRight aria-hidden="true" /></Button>
            </div>
        </div>
    </nav>
</template>
