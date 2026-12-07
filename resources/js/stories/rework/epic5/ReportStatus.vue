<script setup>
import { PhCheck, PhCircleDashed, PhHourglassMedium, PhPencilSimple } from '@phosphor-icons/vue';
import FBadge from '../foundation/FBadge.vue';
import { STATUS } from './data.js';

// A report's send status (the app's StatusPill): text and icon both carry it, never colour alone.
defineProps({ status: { type: String, required: true } });
const ICON = { sent: PhCheck, draft: PhPencilSimple, holding: PhHourglassMedium, not_started: PhCircleDashed };
</script>

<template>
    <FBadge :tone="STATUS[status].tone"><component :is="ICON[status]" class="size-3" weight="bold" aria-hidden="true" />{{ STATUS[status].label }}</FBadge>
</template>
