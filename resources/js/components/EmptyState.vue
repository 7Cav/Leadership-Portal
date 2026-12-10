<script setup>
import { cn } from '@/lib/utils';

// The one quiet empty look (Story 10.3): a dashed hairline box with what is missing, and in the default slot what will
// appear here and what makes it appear. At most one action, in `action`. Says what to expect; never a placeholder number.
// `icon` is optional and stays muted, so the box never reads as a notice.
const props = defineProps({
    icon: { type: [Object, Function], default: null },
    title: { type: String, required: true },
    class: { type: [String, Array, Object], default: '' },
});
</script>

<template>
    <div data-slot="empty-state" :class="cn('flex flex-col items-center rounded-md border border-dashed border-border px-6 py-10 text-center', props.class)">
        <component :is="icon" v-if="icon" class="mb-2 size-5 text-muted-foreground" aria-hidden="true" />
        <p class="text-[14px] font-semibold">{{ title }}</p>
        <p v-if="$slots.default" class="mt-1 max-w-[46ch] text-[13px] text-muted-foreground"><slot /></p>
        <div v-if="$slots.action" class="mt-4"><slot name="action" /></div>
    </div>
</template>
