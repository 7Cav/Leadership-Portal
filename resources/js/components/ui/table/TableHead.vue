<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

// Foundation A header cell (Story 10.2): 12px semibold muted on the muted header row. `sort` marks a sortable column's
// current order for assistive tech (`aria-sort`); leave it off on a column that does not sort.
const props = defineProps<{
  class?: HTMLAttributes["class"]
  sort?: "ascending" | "descending" | "none"
}>()
</script>

<template>
  <th
    data-slot="table-head"
    :aria-sort="props.sort"
    :class="cn('h-10 px-4 text-left align-middle text-caption font-semibold text-muted-foreground whitespace-nowrap [&:has([role=checkbox])]:pr-0 *:[[role=checkbox]]:translate-y-0.5', props.class)"
  >
    <slot />
  </th>
</template>
