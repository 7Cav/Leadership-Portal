<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"
import { vStickyHead } from "@/lib/stickyHead"

// Portal additions: `sticky-header` keeps the header row in view on a long table (see lib/stickyHead.js);
// `sticky-header="box"` always scrolls the table in its own capped box. `framed` (Story 10.2) draws foundation A's
// table box, a hairline border on the card surface, for a table that stands on the page on its own; a table inside a
// panel leaves it off so the two borders do not double.
const props = defineProps<{
  class?: HTMLAttributes["class"]
  stickyHeader?: boolean | "box"
  framed?: boolean
}>()
</script>

<template>
  <div
    v-sticky-head="props.stickyHeader ?? false"
    data-slot="table-container"
    :data-framed="props.framed || undefined"
    :class="cn('relative w-full overflow-auto', props.framed && 'rounded-md border border-border bg-card')"
  >
    <table data-slot="table" :class="cn('w-full caption-bottom border-collapse text-left text-body', props.class)">
      <slot />
    </table>
  </div>
</template>
