<script setup>
import VCWorkspace from './VCWorkspace.vue';

// Staff grants as picked: variant C (by person, one person's access in full with the actions in place), with variant
// A's Admin billets table as its own entry in the list.
defineProps({
    screen: { type: String, required: true, validator: (value) => ['grants', 'grant-new', 'revoke', 'admins', 'empty'].includes(value) },
});
</script>

<template>
    <VCWorkspace :screen="screen" admin-table />
</template>
