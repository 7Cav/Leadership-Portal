<script setup lang="ts">
import type { PrimitiveProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import type { ButtonVariants } from "."
import { PhCircleNotch } from "@phosphor-icons/vue"
import { Primitive } from "reka-ui"
import { computed } from "vue"
import { cn } from "@/lib/utils"
import { buttonVariants } from "."

// Portal additions (Story 10.2, from FButton): `loading` shows a spinner and blocks the press; `block` fills the row;
// `href` renders a link with the same look, which `disabled` makes unfollowable (aria-disabled, out of the tab order,
// click, middle-click and Enter cancelled), since an <a> has no disabled state of its own.
interface Props extends PrimitiveProps {
  variant?: ButtonVariants["variant"]
  size?: ButtonVariants["size"]
  class?: HTMLAttributes["class"]
  href?: string
  loading?: boolean
  disabled?: boolean
  block?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  as: "button",
  variant: "secondary",
  size: "md",
  href: undefined,
  loading: false,
  disabled: false,
  block: false,
})

const isLink = computed(() => props.href !== undefined)
const inert = computed(() => props.disabled || props.loading)

const attrs = computed(() => {
  if (isLink.value) {
    return {
      "href": props.href,
      "aria-disabled": inert.value || undefined,
      "tabindex": inert.value ? -1 : undefined,
      // Plain (not capture) listeners: Vue merges them ahead of the caller's own @click, so stopImmediatePropagation
      // keeps that from running too. A capture listener here made the caller's @click go missing (TrooperSearch.spec,
      // and on CI). Only a link needs them: a <button> has its own disabled state.
      "onClick": stopInert,
      "onAuxclick": stopInert,
      "onKeydown": stopInertEnter,
    }
  }

  // No default `type`: the portal's forms rely on a plain <Button> submitting them, as a <button> does.
  return { disabled: inert.value || undefined }
})

function stopInert(event: Event) {
  if (isLink.value && inert.value) {
    event.preventDefault()
    event.stopImmediatePropagation()
  }
}

function stopInertEnter(event: KeyboardEvent) {
  if (event.key === "Enter") {
    stopInert(event)
  }
}
</script>

<template>
  <Primitive
    data-slot="button"
    :data-variant="variant"
    :data-size="size"
    :as="isLink ? 'a' : as"
    :as-child="isLink ? false : asChild"
    v-bind="attrs"
    :aria-busy="loading || undefined"
    :class="cn(buttonVariants({ variant, size }), block && 'w-full', props.class)"
  >
    <PhCircleNotch v-if="loading" data-slot="button-spinner" class="animate-spin" aria-hidden="true" />
    <slot />
  </Primitive>
</template>
