<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { PhSidebarSimple as PanelLeft } from "@phosphor-icons/vue"
import { cn } from "@/lib/utils"
import { Button } from '@/components/ui/button'
import { useSidebar } from "./utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()

const { toggleSidebar } = useSidebar()
</script>

<template>
  <Button
    data-sidebar="trigger"
    data-slot="sidebar-trigger"
    variant="ghost"
    size="icon"
    :class="cn('h-7 w-7', props.class)"
    @click="toggleSidebar"
  >
    <slot><PanelLeft /></slot>
    <span v-if="!$attrs['aria-label']" class="sr-only">Toggle sidebar</span>
  </Button>
</template>
