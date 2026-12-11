<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { PhCaretDown, PhColumns, PhMagnifyingGlass, PhPlus } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

// A table's toolbar (Story 10.4, Epic 1): a search field, one dashed "+ Filter" chip per filter that fills in once set,
// a "Clear all" that shows only while something is searched or filtered, and on a wide table (more than 6 columns) a
// "Columns" menu that shows and hides columns, remembered per page in local storage. No density switch: the system has
// one density. The toolbar only holds the state; the page filters its rows from `search`, `values` and `hidden`.
const props = defineProps({
    // `[{ key, label, options: [{ value, label }] }]`.
    filters: { type: Array, default: () => [] },
    // `[{ key, label }]`: the columns the menu can hide.
    columns: { type: Array, default: () => [] },
    // How many columns the table has, the hideable ones and the rest; the menu shows from 7. Defaults to `columns`.
    columnCount: { type: Number, default: null },
    // Names the page in local storage, so each page remembers its own columns. Without it nothing is remembered.
    columnsKey: { type: String, default: null },
    placeholder: { type: String, default: 'Search' },
});
const search = defineModel('search', { type: String, default: '' });
// `{ [filterKey]: value }`; a filter not set is null or absent.
const values = defineModel('values', { type: Object, default: () => ({}) });
// The keys of the hidden columns.
const hidden = defineModel('hidden', { type: Array, default: () => [] });

const COLUMNS_MENU_FROM = 7;
const showColumns = computed(() => props.columns.length > 0 && (props.columnCount ?? props.columns.length) >= COLUMNS_MENU_FROM);
const storageKey = computed(() => (props.columnsKey ? `portal.columns.${props.columnsKey}` : null));

const isSet = (filter) => values.value[filter.key] !== null && values.value[filter.key] !== undefined;
const chosen = (filter) => filter.options.find((option) => option.value === values.value[filter.key])?.label ?? values.value[filter.key];
const anything = computed(() => search.value.trim() !== '' || props.filters.some(isSet));

function setFilter(key, value) {
    values.value = { ...values.value, [key]: value };
}

const searchInput = ref(null);

// "Clear all" removes itself, so focus moves to the search field rather than falling to the page.
function clearAll() {
    search.value = '';
    values.value = Object.fromEntries(props.filters.map((filter) => [filter.key, null]));
    searchInput.value?.focus();
}

// A page can send a shortcut to the search field (the roster's `/`).
defineExpose({ focus: () => searchInput.value?.focus() });

function toggleColumn(key, visible) {
    hidden.value = visible ? hidden.value.filter((k) => k !== key) : [...hidden.value, key];
}

// A stored choice that names columns no longer on the page is ignored, never trusted.
onMounted(() => {
    if (!showColumns.value || !storageKey.value) return;
    try {
        const stored = JSON.parse(window.localStorage.getItem(storageKey.value) ?? 'null');
        if (Array.isArray(stored)) hidden.value = stored.filter((key) => props.columns.some((column) => column.key === key));
    } catch {
        window.localStorage.removeItem(storageKey.value);
    }
});

watch(hidden, (keys) => {
    if (showColumns.value && storageKey.value) window.localStorage.setItem(storageKey.value, JSON.stringify(keys));
});
</script>

<template>
    <div data-slot="grid-toolbar" class="flex flex-wrap items-center gap-2 border-b border-border px-3 py-2 text-[14px]">
        <label class="flex h-8 w-full items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground focus-within:border-ring sm:w-[240px]">
            <PhMagnifyingGlass class="size-4 shrink-0" aria-hidden="true" />
            <span class="sr-only">{{ placeholder }}</span>
            <input ref="searchInput" v-model="search" type="search" class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" :placeholder="placeholder" data-testid="grid-search" />
        </label>

        <DropdownMenu v-for="filter in filters" :key="filter.key">
            <DropdownMenuTrigger
                class="flex h-8 items-center gap-1.5 rounded-md border px-2.5 outline-none focus-visible:ring-2 focus-visible:ring-ring"
                :class="isSet(filter) ? 'border-input bg-muted text-foreground' : 'border-dashed border-input text-muted-foreground hover:border-solid hover:text-foreground'"
                :data-set="isSet(filter) ? 'true' : 'false'"
                :data-testid="`filter-chip-${filter.key}`"
            >
                <template v-if="isSet(filter)">{{ filter.label }}: <span class="font-medium">{{ chosen(filter) }}</span><PhCaretDown class="size-3.5" aria-hidden="true" /></template>
                <template v-else><PhPlus class="size-3.5" aria-hidden="true" />{{ filter.label }}</template>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                <DropdownMenuItem v-for="option in filter.options" :key="String(option.value)" :data-testid="`filter-option-${filter.key}-${option.value}`" @select="setFilter(filter.key, option.value)">
                    {{ option.label }}
                </DropdownMenuItem>
                <template v-if="isSet(filter)">
                    <DropdownMenuSeparator />
                    <DropdownMenuItem @select="setFilter(filter.key, null)">Clear {{ filter.label.toLowerCase() }} filter</DropdownMenuItem>
                </template>
            </DropdownMenuContent>
        </DropdownMenu>

        <!-- A page's own filter controls beside the search, such as the attendance grid's chips with counts. -->
        <slot name="filters" />

        <button v-if="anything" type="button" class="h-8 px-1 text-[13px] text-muted-foreground underline-offset-2 hover:text-foreground hover:underline" data-testid="grid-clear-all" @click="clearAll">
            Clear all
        </button>

        <div v-if="showColumns || $slots.default" class="ml-auto flex items-center gap-1">
            <slot />
            <DropdownMenu v-if="showColumns">
                <DropdownMenuTrigger as-child>
                    <Button variant="ghost" size="sm" data-testid="grid-columns"><PhColumns aria-hidden="true" />Columns</Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuLabel>Show columns</DropdownMenuLabel>
                    <DropdownMenuCheckboxItem
                        v-for="column in columns"
                        :key="column.key"
                        :model-value="!hidden.includes(column.key)"
                        :data-testid="`grid-column-${column.key}`"
                        @select.prevent
                        @update:model-value="(visible) => toggleColumn(column.key, visible)"
                    >
                        {{ column.label }}
                    </DropdownMenuCheckboxItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </div>
</template>
