<script setup>
import VAConsole from './VAConsole.vue';
import VBBriefing from './VBBriefing.vue';

// Epic 5 as picked (7 December 2026): Home and the command roll-up from variant B (the brief, and the chain as an
// outline that says in words what each unit is waiting on); the section report, its check and the sent state from
// variant A (checks and notes beside the live preview, confirm dialog).
defineProps({
    screen: { type: String, required: true, validator: (value) => ['home', 'home-new', 'report', 'report-empty', 'presend', 'sent', 'rollup'].includes(value) },
});
</script>

<template>
    <VBBriefing v-if="screen === 'home' || screen === 'home-new' || screen === 'rollup'" :screen="screen" />
    <VAConsole v-else :screen="screen" />
</template>
