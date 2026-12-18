<script setup>
import { Link } from '@inertiajs/vue3';

// Tabs that are each their own page and address (Org structure and Placement changes, Staff grants and Who can sign in,
// Audit log and Make-up checks), so any tab can be bookmarked or linked. They sit in the PageHeader's tabs row, drawn
// like the underline tabs. `tabs` is `[{ id, label, href, count }]` (`count` optional, the pill a saved view carries, so a
// row shared with SavedViews looks the same on both pages); `current` is the id of the page this is. The default slot
// sits on the right of the row (a page's span picker).
defineProps({
    tabs: { type: Array, required: true },
    current: { type: String, required: true },
    label: { type: String, required: true },
    testid: { type: String, default: undefined },
});
</script>

<template>
    <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-2">
        <nav
            class="flex items-center gap-6 overflow-x-auto overflow-y-hidden text-muted-foreground [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
            :aria-label="label"
            :data-testid="testid"
        >
            <Link
                v-for="tab in tabs"
                :key="tab.id"
                :href="tab.href"
                :aria-current="tab.id === current ? 'page' : undefined"
                :data-tab="tab.id"
                :class="[
                    'relative inline-flex h-10 items-center text-body font-medium whitespace-nowrap transition-colors after:absolute after:inset-x-0 after:bottom-0 after:h-0.5',
                    tab.id === current ? 'text-foreground after:bg-primary' : 'after:bg-transparent hover:text-foreground',
                ]"
            >
                {{ tab.label }}
                <span
                    v-if="tab.count !== undefined && tab.count !== null"
                    data-slot="tabs-count"
                    class="num ml-1.5 inline-grid h-5 min-w-5 place-items-center rounded-full border border-border px-1.5 text-micro font-medium text-muted-foreground"
                    >{{ tab.count.toLocaleString('en-US') }}</span
                >
            </Link>
        </nav>
        <div v-if="$slots.default" class="pb-1.5"><slot /></div>
    </div>
</template>
