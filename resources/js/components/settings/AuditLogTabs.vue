<script setup>
import PageTabs from '@/components/patterns/PageTabs.vue';

// The tabs on Audit log (Admin only): every change made in the portal, and Make-up checks, the make-ups leaders marked
// by hand set against what the game servers saw. The default slot sits on the right of the row (Make-up checks' span).
defineProps({
    current: { type: String, required: true, validator: (value) => ['log', 'makeups'].includes(value) },
});

const TABS = [
    { id: 'log', label: 'Changes', href: '/settings/audit-log' },
    { id: 'makeups', label: 'Make-up checks', href: '/settings/makeup-checks' },
];
</script>

<template>
    <PageTabs :tabs="TABS" :current="current" label="Audit log" testid="audit-log-tabs"><slot /></PageTabs>
</template>
