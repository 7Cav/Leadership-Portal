<script setup>
import { computed, ref } from 'vue';
import { PhArrowClockwise, PhEye, PhGraduationCap, PhWarningOctagon } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { useMotion } from '@/composables/useMotion';
import ShellBar from '@/Layouts/partials/ShellBar.vue';
import AppShell from '../foundation/AppShell.vue';

// Entering a mode (asked for 11 December 2026): the tutorial (blue bar), View as (gold) and Act as (red). Each opens
// with its bar above the header, on the page the portal lands on. Variants, all from the motion system:
//   a  Slide down   the bar opens from nothing and pushes the page down (`animate-motion-slide-down`)
//   b  Wipe         the bar's colour wipes in from the left, then its words fade in (`animate-motion-wipe`)
//   c  Edge glow    a glow in the mode's colour runs round the screen's edge once (`animate-motion-edge`). In the
//                   tutorial the blue frame stays for the whole tutorial, so there the frame itself draws in and
//                   settles to its width (`animate-motion-frame`) instead of flashing and going.
//   d  Slide + edge both
//   e  None         as today: the bar is simply there
const props = defineProps({
    mode: { type: String, required: true },
    variant: { type: String, required: true },
});

const MODES = {
    tutorial: { label: 'Start the tutorial', tone: 'var(--changelog)', icon: PhGraduationCap, text: 'Tutorial: you are on a practice copy, nothing here is real.', action: 'Exit tutorial' },
    view: { label: 'View as SGT J. Miller', tone: 'var(--primary)', icon: PhEye, text: 'You are viewing as SGT J. Miller (SL). Changes are disabled.', action: 'Exit view' },
    act: { label: 'Act as SGT J. Miller', tone: 'var(--destructive)', icon: PhWarningOctagon, text: 'Acting as SGT J. Miller. Changes are real and recorded as CPT R. Hale acting for them.', action: 'Stop acting' },
};
const m = computed(() => MODES[props.mode]);

const { moment } = useMotion();
const { playing, play } = moment(1600);
const on = ref(false);

function enter() {
    on.value = true;
    play();
}
function replay() {
    on.value = false;
    window.setTimeout(enter, 350);
}
const slides = computed(() => ['a', 'd'].includes(props.variant));
const edges = computed(() => ['c', 'd'].includes(props.variant));
</script>

<template>
    <div class="relative" :style="{ '--motion-tone': m.tone }">
        <AppShell active="roster" :crumbs="['Roster', 'Alpha Company']" title="Alpha Company">
            <template #bar>
                <div
                    v-if="on"
                    class="overflow-hidden"
                    :class="playing && slides && 'animate-motion-slide-down'"
                    data-testid="mode-bar"
                >
                    <div :class="playing && variant === 'b' && 'animate-motion-wipe'">
                        <ShellBar v-if="mode !== 'tutorial'" :tone="mode === 'act' ? 'red' : 'gold'" :icon="m.icon">
                            <span :class="playing && variant === 'b' && 'animate-[motion-fade_240ms_280ms_ease-out_both]'">{{ m.text }}</span>
                            <template #actions><button type="button">{{ m.action }}</button></template>
                        </ShellBar>
                        <!-- The tutorial's blue bar, as the shell draws it once the tutorial moves to the bar. -->
                        <div v-else role="status" class="flex h-9 items-center justify-center gap-3 bg-changelog px-4 text-compact text-changelog-foreground" data-slot="shell-bar">
                            <PhGraduationCap class="size-4 shrink-0" weight="bold" aria-hidden="true" />
                            <p class="min-w-0 truncate" :class="playing && variant === 'b' && 'animate-[motion-fade_240ms_280ms_ease-out_both]'">{{ m.text }}</p>
                            <button type="button" class="h-6 rounded border border-current/40 px-2 font-semibold">{{ m.action }}</button>
                        </div>
                    </div>
                </div>
            </template>
            <template #actions>
                <Button size="sm" variant="secondary" data-testid="replay" @click="replay"><PhArrowClockwise class="size-4" aria-hidden="true" />Replay</Button>
                <Button size="sm" variant="primary" :disabled="on" data-testid="enter" @click="enter">{{ m.label }}</Button>
            </template>
            <p class="text-muted-foreground">Press {{ m.label }}, or Replay. In the portal this plays once, on the first page after the switch.</p>
            <div class="mt-6 grid gap-3">
                <div v-for="i in 6" :key="i" class="h-10 rounded-md border border-border bg-card" />
            </div>
        </AppShell>
        <!-- The tutorial's frame (AppLayout's tutorial-frame) stays while the tutorial runs: it draws in, never flashes out. -->
        <div
            v-if="on && mode === 'tutorial'"
            class="pointer-events-none fixed inset-0 z-50 border-4 border-changelog"
            :class="playing && edges && 'animate-motion-frame'"
            aria-hidden="true"
        />
        <div v-else-if="on && playing && edges" class="pointer-events-none fixed inset-0 z-50 animate-motion-edge" aria-hidden="true" />
    </div>
</template>
