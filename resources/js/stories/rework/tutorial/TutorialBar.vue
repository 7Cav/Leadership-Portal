<script setup>
import { PhGraduationCap } from '@phosphor-icons/vue';

// The tutorial bar: the shell bar of the hands-on tutorial, in the tutorial blue, in the same place as the view-as and
// act-as bars (Layouts/partials/ShellBar.vue). Above the header and inside the sticky top, so Start over and Exit
// tutorial never scroll away (the 10DEC26 audit: as a page notice since Story 10.5 they did). The dots and the step label
// follow the coach card.
defineProps({
    title: { type: String, required: true },
    // `[{ id, title, state: 'done' | 'now' | 'open' }]`
    steps: { type: Array, required: true },
    index: { type: Number, required: true },
});
</script>

<template>
    <div role="status" class="flex h-9 items-center gap-3 bg-changelog px-4 text-compact text-white" data-slot="shell-bar" data-tone="tutorial">
        <PhGraduationCap class="size-4 shrink-0" weight="bold" aria-hidden="true" />
        <p class="min-w-0 truncate">
            <strong class="font-semibold">{{ title }}</strong>
            <span class="hidden md:inline"> on practice data. Nothing you do here counts.</span>
        </p>
        <span class="ml-auto hidden items-center gap-1 sm:flex" :aria-label="`Step ${index + 1} of ${steps.length}: ${steps[index].title}`">
            <i
                v-for="step in steps"
                :key="step.id"
                class="block h-1.5 rounded-full"
                :class="step.state === 'now' ? 'w-4 bg-white' : step.state === 'done' ? 'w-1.5 bg-white/80' : 'w-1.5 bg-white/30'"
                aria-hidden="true"
            />
        </span>
        <span class="hidden shrink-0 tabular-nums lg:inline">Step {{ index + 1 }} of {{ steps.length }}: {{ steps[index].title }}</span>
        <div
            class="ml-auto flex shrink-0 items-center gap-2 sm:ml-2 [&_button]:h-6 [&_button]:rounded [&_button]:border [&_button]:border-white/40 [&_button]:px-2 [&_button]:font-semibold [&_button]:whitespace-nowrap [&_button]:hover:bg-white/10"
        >
            <button type="button">Start over</button>
            <button type="button">Exit tutorial</button>
        </div>
    </div>
</template>
