<script setup>
import { Link } from '@inertiajs/vue3';

// The tabs on Org structure (Story 10.20): the units, and Placement changes (Admin-only, so the tabs show only to
// Admins). Each tab is its own page and address, so either can be bookmarked or linked; they sit in the PageHeader's
// tabs row, drawn like the underline tabs. The default slot sits on the right of the row (Placement changes' span).
defineProps({
    current: { type: String, required: true, validator: (value) => ['units', 'changes'].includes(value) },
});

const TABS = [
    { id: 'units', label: 'Units', href: '/settings/org-structure' },
    { id: 'changes', label: 'Placement changes', href: '/settings/placement-changes' },
];
</script>

<template>
    <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-2">
        <nav class="flex items-center gap-6 text-muted-foreground" aria-label="Org structure" data-testid="org-structure-tabs">
            <Link
                v-for="tab in TABS"
                :key="tab.id"
                :href="tab.href"
                :aria-current="tab.id === current ? 'page' : undefined"
                :data-tab="tab.id"
                :class="[
                    'relative inline-flex h-10 items-center text-body font-medium whitespace-nowrap transition-colors after:absolute after:inset-x-0 after:-bottom-px after:h-0.5',
                    tab.id === current ? 'text-foreground after:bg-primary' : 'after:bg-transparent hover:text-foreground',
                ]"
            >
                {{ tab.label }}
            </Link>
        </nav>
        <div v-if="$slots.default" class="pb-1.5"><slot /></div>
    </div>
</template>
