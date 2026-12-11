<script setup>
import { PhGraduationCap } from '@phosphor-icons/vue';
import { dotState, stepLabel } from '@/lib/tutorial';
import { useTutorial } from '@/composables/useTutorial';
import ShellBar from './ShellBar.vue';

// The tutorial bar: on every page while the request runs on the person's practice copy, in the sticky top above the
// header like the view-as and act-as bars (live feedback 11DEC26: a bar across the top, not a notice in the page). The
// blue frame round the portal and the coach card still mark the tutorial; the step dots and label follow the coach card.
const { active, title, steps, index, restart, exit } = useTutorial();
</script>

<template>
    <ShellBar v-if="active" tone="blue" :icon="PhGraduationCap" data-testid="tutorial-banner">
        <strong class="font-semibold">{{ title }}</strong>
        <span class="hidden md:inline">. Works like the portal, with practice data. Nothing you do here counts.</span>
        <span class="ml-3 inline-flex items-center gap-1 align-middle" :aria-label="stepLabel(steps, index)" data-testid="tutorial-dots">
            <i
                v-for="(step, i) in steps"
                :key="step.id"
                :data-state="dotState(step, i, index)"
                class="block size-2 rounded-full border border-current"
                :class="{ 'bg-current': dotState(step, i, index) === 'done', 'w-4 bg-current/60': dotState(step, i, index) === 'now' }"
            />
        </span>
        <span class="ml-2 opacity-80" data-testid="tutorial-step-label">{{ stepLabel(steps, index) }}</span>
        <template #actions>
            <button type="button" data-testid="tutorial-restart" @click="restart">Start over</button>
            <button type="button" data-testid="tutorial-exit" @click="exit">Exit tutorial</button>
        </template>
    </ShellBar>
</template>
