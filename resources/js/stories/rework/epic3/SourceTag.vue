<script setup>
import { SOURCE } from './data.js';

// Where a mark came from (3.9): a dot and a word. Auto is seen on the server, manual set by hand (wins over auto),
// make-up read from the status. Nothing for an unmarked row; LOA rows show their badge instead.
const props = defineProps({ source: { type: String, default: null }, status: { type: String, default: null }, compact: { type: Boolean, default: false } });

const kind = () => (props.status === 'makeup' ? 'makeup' : props.status === 'loa' ? null : props.source);
const DOT = { auto: 'bg-muted-foreground/60', manual: 'bg-info', makeup: 'border border-info bg-transparent' };
</script>

<template>
    <span v-if="kind()" class="inline-flex items-center gap-1.5 text-[12px] text-muted-foreground" :title="SOURCE[kind()].hint">
        <span class="size-2 rounded-full" :class="DOT[kind()]" aria-hidden="true" />
        <span :class="compact ? 'sr-only' : ''">{{ SOURCE[kind()].label }}</span>
    </span>
    <span v-else class="text-[12px] text-muted-foreground"><span class="sr-only">No source</span><span aria-hidden="true">–</span></span>
</template>
