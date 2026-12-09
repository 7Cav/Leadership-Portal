<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

// The record flyout's middle (Story 10.2): it scrolls on its own, so the title row above and the footer's buttons
// below stay in view.
const props = defineProps<{ class?: HTMLAttributes["class"] }>()
</script>

<template>
  <div data-slot="sheet-body" :class="cn('min-h-0 flex-1 overflow-y-auto px-4 pb-4', props.class)">
    <slot />
  </div>
</template>
