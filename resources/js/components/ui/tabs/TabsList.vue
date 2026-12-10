<script setup lang="ts">
import type { TabsListProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { TabsList } from "reka-ui"
import { computed, provide } from "vue"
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
</script>

<template>
  <TabsList
    data-slot="tabs-list"
    :data-variant="variant"
    v-bind="delegatedProps"
    :class="cn(
      variant === 'underline'
        ? 'text-muted-foreground flex w-full items-center gap-6 overflow-x-auto overflow-y-hidden whitespace-nowrap shadow-[inset_0_-1px_0_var(--border)] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden'
        : 'text-muted-foreground inline-flex w-fit items-center gap-0.5 rounded-md border border-border bg-muted p-0.5',
      props.class,
    )"
  >
    <slot />
  </TabsList>
</template>
