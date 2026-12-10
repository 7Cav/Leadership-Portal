<script setup>
import { PhGraduationCap } from '@phosphor-icons/vue';
import Notice from '@/components/Notice.vue';
import { Button } from '@/components/ui/button';
import { dotState, stepLabel } from '@/lib/tutorial';
import { useTutorial } from '@/composables/useTutorial';

// The tutorial notice: on every page while the request runs on the person's practice copy. Since Story 10.5 it is the
// page's one notice (10.3) rather than a bar of its own; the blue frame round the portal and the coach card still mark
// the tutorial. The step dots and label follow the coach card.
const { active, title, steps, index, restart, exit } = useTutorial();
</script>

<template>
    <Notice v-if="active" tone="info" :icon="PhGraduationCap" :title="title" live="status" data-testid="tutorial-banner">
        <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <span>Works like the portal, with practice data. Nothing you do here counts.</span>
            <span class="flex items-center gap-1" :aria-label="stepLabel(steps, index)" data-testid="tutorial-dots">
                <i
                    v-for="(step, i) in steps"
                    :key="step.id"
                    :data-state="dotState(step, i, index)"
                    class="block size-2 rounded-full border border-info"
                    :class="{ 'bg-info': dotState(step, i, index) === 'done', 'w-4 bg-info/60': dotState(step, i, index) === 'now' }"
                />
            </span>
            <span class="text-muted-foreground" data-testid="tutorial-step-label">{{ stepLabel(steps, index) }}</span>
        </span>
        <template #action>
            <Button variant="ghost" size="sm" data-testid="tutorial-restart" @click="restart">Start over</Button>
            <Button variant="secondary" size="sm" data-testid="tutorial-exit" @click="exit">Exit tutorial</Button>
        </template>
    </Notice>
</template>
