<script setup>
import VAConsole from './VAConsole.vue';
import VBGuided from './VBGuided.vue';

// Games and servers as picked: variant A's page (Games and Servers tabs, the Reading column, the flyout for adding,
// editing and a failing feed's connections) with variant B's sorted lists as its Servers tab, and B's three numbered
// steps for a portal with nothing set up.
defineProps({
    screen: { type: String, required: true, validator: (value) => ['games', 'game-edit', 'servers', 'feed-down', 'first-run'].includes(value) },
});
</script>

<template>
    <VBGuided v-if="screen === 'first-run'" screen="first-run" />
    <VAConsole v-else :screen="screen" servers-view="sorted" />
</template>
