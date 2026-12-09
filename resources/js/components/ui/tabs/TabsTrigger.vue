<script setup lang="ts">
import type { TabsTriggerProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { TabsTrigger, useForwardProps } from "reka-ui"
import { computed, inject } from "vue"
import { cn } from "@/lib/utils"
import { TABS_VARIANT } from "./variant"

// Portal addition (Story 10.2): `count` shows a pill beside the label (a saved view's number of rows), and
// `count-tone="warn"` colours it when the number needs a look (Unplaced).
const props = defineProps<TabsTriggerProps & {
  class?: HTMLAttributes["class"]
  count?: number
  countTone?: "neutral" | "warn" | "bad"
}>()

const delegatedProps = reactiveOmit(props, "class", "count", "countTone")
const forwardedProps = useForwardProps(delegatedProps)

const variant = inject(TABS_VARIANT, computed(() => "underline" as const))

const COUNT_TONES = {
  neutral: "border-border text-muted-foreground",
  warn: "border-warning/60 text-warning",
  bad: "border-destructive/50 text-destructive",
}
</script>

<template>
  <TabsTrigger
    data-slot="tabs-trigger"
    :class="cn(
      `inline-flex items-center gap-1.5 text-body font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground disabled:pointer-events-none disabled:opacity-50 data-[state=active]:text-foreground [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4`,
      variant === 'underline'
        ? 'relative h-10 after:absolute after:inset-x-0 after:-bottom-px after:h-0.5 after:bg-transparent data-[state=active]:after:bg-primary'
        : 'h-7 rounded-sm px-2.5 text-caption data-[state=active]:bg-card data-[state=active]:shadow-[0_0_0_1px_var(--border)]',
      props.class,
    )"
    v-bind="forwardedProps"
  >
    <slot />
    <span
      v-if="count !== undefined"
      data-slot="tabs-count"
      :data-tone="countTone ?? 'neutral'"
      :class="cn('num inline-grid h-5 min-w-5 place-items-center rounded-full border px-1.5 text-[11px] font-medium', COUNT_TONES[countTone ?? 'neutral'])"
    >{{ count.toLocaleString('en-US') }}</span>
  </TabsTrigger>
</template>
