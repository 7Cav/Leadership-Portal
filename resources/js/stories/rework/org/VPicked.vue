<script setup>
import VCWorkspace from './VCWorkspace.vue';

// Org structure as picked: variant C (the explorer tree with the Needs a look inbox, the selected unit as lines edited
// in place), with variant A's dialog for a move, so renaming a designation is a step of its own.
defineProps({
    screen: { type: String, required: true, validator: (value) => ['overview', 'tree', 'battalion', 'billets', 'move', 'first-run'].includes(value) },
});
</script>

<template>
    <VCWorkspace :screen="screen" move-dialog />
</template>
