<script setup>
import VAConsole from './VAConsole.vue';
import VCInline from './VCInline.vue';

// Epic 7 as picked (7 December 2026): Game identities from variant A (the table with a column per game, coverage
// tiles, filter tabs and the add flyout); capture on the picked roll call from variant C (one status line for the
// server; a trooper with no game identity gets a warning icon by their name that opens a popup to link one).
defineProps({
    screen: { type: String, required: true, validator: (value) => ['identities', 'identities-collision', 'capture', 'unmatched-link', 'telemetry-down', 'not-configured'].includes(value) },
});
</script>

<template>
    <VAConsole v-if="screen.startsWith('identities')" :screen="screen" />
    <VCInline v-else :screen="screen" />
</template>
