<script setup>
import { PhGraduationCap } from '@phosphor-icons/vue';
import { useMediaQuery } from '@vueuse/core';
import { dotState, stepLabel } from '@/lib/tutorial';
import { useTutorial } from '@/composables/useTutorial';

// The tutorial bar (Rework/Tutorial/Recommended): on every page while the request runs on the person's practice copy,
// in the tutorial blue, in the sticky top above the header with the view-as and act-as bars, so Start over and Exit
// tutorial never scroll away. The dots and the step label follow the coach card.
const { active, title, steps, index, restart, exit } = useTutorial();
// On a phone the bar's buttons say less, so the title beside them has room.
const phone = useMediaQuery('(max-width: 639px)');
</script>

<template>
    <div
        v-if="active"
        role="status"
        class="flex h-9 items-center gap-3 bg-changelog px-4 text-compact text-white max-sm:h-auto max-sm:min-h-9 max-sm:px-3 max-sm:py-1"
        data-slot="shell-bar"
        data-tone="tutorial"
        data-testid="tutorial-banner"
    >
        <PhGraduationCap class="size-4 shrink-0" weight="bold" aria-hidden="true" />
        <p class="min-w-0 truncate max-sm:line-clamp-2 max-sm:leading-tight max-sm:whitespace-normal">
            <strong class="font-semibold">{{ title }}</strong>
            <span class="hidden md:inline"> on practice data. Nothing you do here counts.</span>
        </p>
        <span class="ml-auto hidden items-center gap-1 sm:flex" :aria-label="stepLabel(steps, index)" data-testid="tutorial-dots">
            <i
                v-for="(step, i) in steps"
                :key="step.id"
                :data-state="dotState(step, i, index)"
                class="block h-1.5 rounded-full"
                :class="dotState(step, i, index) === 'now' ? 'w-4 bg-white' : dotState(step, i, index) === 'done' ? 'w-1.5 bg-white/80' : 'w-1.5 bg-white/30'"
                aria-hidden="true"
            />
        </span>
        <span class="hidden shrink-0 tabular-nums lg:inline" data-testid="tutorial-step-label">{{ stepLabel(steps, index) }}</span>
        <div
            class="ml-auto flex shrink-0 items-center gap-2 sm:ml-2 [&_button]:h-6 [&_button]:rounded [&_button]:border [&_button]:border-white/40 [&_button]:px-2 [&_button]:font-semibold [&_button]:whitespace-nowrap [&_button]:hover:bg-white/10"
        >
            <button type="button" data-testid="tutorial-restart" @click="restart">Start over</button>
            <button type="button" data-testid="tutorial-exit" @click="exit">{{ phone ? 'Exit' : 'Exit tutorial' }}</button>
        </div>
    </div>
</template>
