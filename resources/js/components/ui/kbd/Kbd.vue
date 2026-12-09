<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

// A keyboard key, as foundation A draws it (Story 10.2; recipe `kbd` in stories/rework/foundation/foundation.js): the
// global search's ⌘K, the roll call's J / K, the shortcuts card.
const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <kbd
    data-slot="kbd"
    :class="cn('inline-grid h-5 min-w-5 place-items-center rounded-sm border border-border bg-muted px-1 font-mono text-[11px] text-muted-foreground', props.class)"
  >
    <slot />
  </kbd>
</template>
