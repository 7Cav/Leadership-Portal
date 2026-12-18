<script setup>
import PageTabs from '@/components/patterns/PageTabs.vue';

// The tabs on Staff grants: the grants, and Who can sign in (Admin-only, so the tabs show only to Admins).
defineProps({
    current: { type: String, required: true, validator: (value) => ['grants', 'sign-in'].includes(value) },
});

const TABS = [
    { id: 'grants', label: 'Grants', href: '/settings/staff-grants' },
    { id: 'sign-in', label: 'Who can sign in', href: '/settings/who-can-sign-in' },
];
</script>

<template>
    <PageTabs :tabs="TABS" :current="current" label="Staff grants" testid="staff-grants-tabs"><slot /></PageTabs>
</template>
