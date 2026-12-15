<script setup lang="ts">
import type { TabsListProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit, useEventListener, useResizeObserver } from "@vueuse/core"
import { TabsList } from "reka-ui"
import { computed, provide, ref } from "vue"
import { cn } from "@/lib/utils"
import { TABS_VARIANT } from "./variant"

// Portal addition (Story 10.2): `underline` (the default) is the page's saved views and sections, with a gold marker
// under the active tab; `boxed` is a small switch inside a panel, such as Edit / Preview. The underline row scrolls
// sideways when the tabs outgrow it (a phone), and never up and down: its base line is an inset shadow, not a border, so
// the active tab's marker sits inside the row instead of a pixel past it, which gave the row a vertical scrollbar nub.
const props = withDefaults(defineProps<TabsListProps & { class?: HTMLAttributes["class"], variant?: "underline" | "boxed" }>(), {
  variant: "underline",
})

const delegatedProps = reactiveOmit(props, "class", "variant")

provide(TABS_VARIANT, computed(() => props.variant))

// When the row scrolls, its hidden end fades out, so a phone shows there are more tabs past the edge (the roster's
// Unplaced tab sat cut in half at the edge with nothing to say the row scrolls, 13DEC26).
const list = ref<{ $el: HTMLElement } | null>(null)
const more = ref<"none" | "end" | "start" | "both">("none")
function measure() {
  const el = list.value?.$el
  if (!el) return
  const start = el.scrollLeft > 1
  const end = el.scrollLeft + el.clientWidth < el.scrollWidth - 1
  more.value = start && end ? "both" : end ? "end" : start ? "start" : "none"
}
useResizeObserver(() => list.value?.$el, measure)
useEventListener(() => list.value?.$el, "scroll", measure, { passive: true })
</script>

<template>
  <TabsList
    ref="list"
    data-slot="tabs-list"
    :data-more="variant === 'underline' ? more : undefined"
    :data-variant="variant"
    v-bind="delegatedProps"
    :class="cn(
      variant === 'underline'
        ? 'text-muted-foreground flex w-full items-center gap-6 overflow-x-auto overflow-y-hidden whitespace-nowrap shadow-[inset_0_-1px_0_var(--border)] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden data-[more=end]:[mask-image:linear-gradient(to_right,#000_calc(100%-2.5rem),transparent)] data-[more=start]:[mask-image:linear-gradient(to_left,#000_calc(100%-2.5rem),transparent)] data-[more=both]:[mask-image:linear-gradient(to_right,transparent,#000_2.5rem,#000_calc(100%-2.5rem),transparent)]'
        : 'text-muted-foreground inline-flex w-fit items-center gap-0.5 rounded-md border border-border bg-muted p-0.5',
      props.class,
    )"
  >
    <slot />
  </TabsList>
</template>
