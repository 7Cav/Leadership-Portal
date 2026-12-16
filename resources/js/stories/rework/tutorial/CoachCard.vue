<script setup>
import { computed, ref } from 'vue';
import { PhCaretDown, PhCaretUp, PhCheckCircle, PhCircle } from '@phosphor-icons/vue';
import FButton from '../foundation/FButton.vue';
import { floating, text } from '../foundation/foundation.js';

// The coach card, redrawn on foundation A: a floating panel (the one place a shadow is allowed) with the tutorial blue
// only where it means "the tutorial": the step count, the ticks and Next step. Next step is blue rather than the gold
// primary, so it never competes with the one gold button of the page under it.
const props = defineProps({
    step: { type: Object, required: true },
    index: { type: Number, required: true },
    total: { type: Number, required: true },
    // One boolean per checklist item.
    done: { type: Array, required: true },
    collapsed: { type: Boolean, default: false },
});

const open = ref(!props.collapsed);
const ready = computed(() => props.done.every(Boolean));
const last = computed(() => props.index === props.total - 1);
const count = computed(() => props.done.filter(Boolean).length);
</script>

<template>
    <aside :class="[floating, 'fixed right-5 bottom-5 z-40 w-[352px] overflow-hidden']" aria-labelledby="coach-title">
        <div class="flex items-center gap-2 border-b border-border px-4 py-2.5">
            <p class="text-caption font-semibold text-changelog dark:text-foreground">Step {{ index + 1 }} of {{ total }}</p>
            <p class="text-caption text-muted-foreground tabular-nums">· {{ count }} of {{ done.length }} done</p>
            <button
                type="button"
                class="ml-auto grid size-6 place-items-center rounded text-muted-foreground hover:bg-muted hover:text-foreground"
                :aria-expanded="open"
                :aria-label="open ? 'Hide the step' : 'Show the step'"
                @click="open = !open"
            >
                <PhCaretDown v-if="open" class="size-3.5" aria-hidden="true" />
                <PhCaretUp v-else class="size-3.5" aria-hidden="true" />
            </button>
        </div>

        <div class="px-4 pt-3 pb-4">
            <h2 id="coach-title" :class="text.section">{{ step.title }}</h2>
            <template v-if="open">
                <p class="mt-1 text-compact leading-[19px] text-muted-foreground">{{ step.body }}</p>
                <ol class="mt-3 space-y-1.5 text-compact">
                    <li v-for="(item, i) in step.checklist" :key="item" class="flex items-start gap-2">
                        <PhCheckCircle v-if="done[i]" weight="fill" class="mt-px size-4 shrink-0 text-changelog dark:text-foreground" aria-hidden="true" />
                        <PhCircle v-else class="mt-px size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span :class="done[i] ? 'text-muted-foreground line-through decoration-foreground/30' : ''">{{ item }}</span>
                        <span class="sr-only">{{ done[i] ? '(done)' : '(to do)' }}</span>
                    </li>
                </ol>
                <p v-if="step.note" class="mt-3 border-l-2 border-border pl-2.5 text-caption leading-[18px] text-muted-foreground">{{ step.note }}</p>
            </template>
        </div>

        <div v-if="open" class="flex items-center gap-2 border-t border-border bg-muted/40 px-4 py-2.5">
            <FButton variant="ghost" size="sm" :disabled="index === 0">Back</FButton>
            <a href="#" class="text-caption text-muted-foreground underline underline-offset-2 hover:text-foreground">Go to the page</a>
            <template v-if="!last">
                <FButton v-if="!ready" variant="ghost" size="sm" class="ml-auto">Skip</FButton>
                <button
                    type="button"
                    class="inline-flex h-7 items-center rounded-md border border-changelog bg-changelog px-2.5 text-caption font-medium text-white hover:bg-changelog/90 disabled:cursor-not-allowed disabled:opacity-45"
                    :class="ready ? 'ml-auto' : ''"
                    :disabled="!ready"
                    :title="ready ? undefined : 'Finish every item above first, or Skip'"
                >
                    Next step
                </button>
            </template>
            <span v-else-if="ready" class="ml-auto inline-flex items-center gap-1.5 text-caption font-semibold">
                <PhCheckCircle weight="fill" class="size-4 text-changelog dark:text-foreground" aria-hidden="true" />Finished
            </span>
            <span v-else class="ml-auto text-caption font-medium text-muted-foreground">Last step</span>
        </div>
    </aside>
</template>
