<script setup>
import PageTabs from '@/components/patterns/PageTabs.vue';

// The tabs on Org structure (Story 10.20): the units, and Placement changes (Admin-only, so the tabs show only to
// Admins). The default slot sits on the right of the row (Placement changes' span).
defineProps({
    current: { type: String, required: true, validator: (value) => ['units', 'changes'].includes(value) },
});

const TABS = [
    { id: 'units', label: 'Units', href: '/settings/org-structure' },
    { id: 'changes', label: 'Placement changes', href: '/settings/placement-changes' },
];
</script>

<template>
    <PageTabs :tabs="TABS" :current="current" label="Org structure" testid="org-structure-tabs"><slot /></PageTabs>
</template>
