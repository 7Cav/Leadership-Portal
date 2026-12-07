<script setup>
import VAConsole from './VAConsole.vue';
import VBGuided from './VBGuided.vue';

// The Staff report as picked: the overview (this week, and with no staff to read) from variant A, writing, sending,
// reading and the locked report from variant B.
defineProps({
    screen: { type: String, required: true, validator: (value) => ['overview', 'overview-empty', 'compose', 'compose-presence', 'sent', 'reader', 'locked'].includes(value) },
});
</script>

<template>
    <VAConsole v-if="screen.startsWith('overview')" :screen="screen" />
    <VBGuided v-else :screen="screen" />
</template>
