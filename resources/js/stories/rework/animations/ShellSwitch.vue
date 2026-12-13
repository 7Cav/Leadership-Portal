<script setup>
import { computed, ref } from 'vue';
import { PhArrowClockwise, PhEye, PhWarningOctagon } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { useMotion } from '@/composables/useMotion';
import ShellBar from '@/Layouts/partials/ShellBar.vue';
import AppShell from '../foundation/AppShell.vue';

// Switching between View as and Act as, and leaving either (asked for 11 December 2026, after View as D and Act as D,
// slide down with an edge glow, were picked for entering). Variants:
//   switch  a  Wipe over      the new bar's colour wipes across the old one; a glow in the new colour runs round the edge
//           b  Swap           the old bar leaves upward, the new one comes up from below; no edge glow (picked)
//           c  Colour morph   the bar stays and turns from one colour to the other; the edge glows
//   leave   a  Collapse       the bar lifts a hair and closes (the way in, backwards); no glow, back to normal is quiet
//           b  Wipe out       the colour wipes away to the left, then the bar closes
//           c  Collapse + toast  the bar closes and a toast says whose view you are back in
const props = defineProps({
    // view-to-act, act-to-view, leave-view, leave-act
    change: { type: String, required: true },
    variant: { type: String, required: true },
});

const BARS = {
    view: { tone: 'gold', css: 'var(--primary)', icon: PhEye, text: 'You are viewing as SGT J. Miller (SL). Changes are disabled.', actions: ['Act as them', 'Exit view'] },
    act: { tone: 'red', css: 'var(--destructive)', icon: PhWarningOctagon, text: 'Acting as SGT J. Miller. Changes are real and recorded as CPT R. Hale acting for them.', actions: ['View only', 'Stop acting'] },
};
const from = computed(() => (props.change === 'view-to-act' || props.change === 'leave-view' ? 'view' : 'act'));
const to = computed(() => (props.change === 'view-to-act' ? 'act' : props.change === 'act-to-view' ? 'view' : null));
const leaving = computed(() => props.change.startsWith('leave'));
const press = computed(() => (props.change === 'view-to-act' ? 'Act as them' : props.change === 'act-to-view' ? 'View only' : BARS[from.value].actions[1]));

const { moment } = useMotion();
const { playing, play } = moment(2600);
const done = ref(false);
const current = computed(() => (done.value && to.value ? to.value : from.value));
const toast = ref(false);

function go() {
    if (done.value) return;
    done.value = true;
    play();
    if (leaving.value && props.variant === 'c') {
        toast.value = true;
        window.setTimeout(() => (toast.value = false), 2600);
    }
}
function replay() {
    done.value = false;
    toast.value = false;
    window.setTimeout(go, 400);
}
// The swap (b, picked for View as to Act as) has no edge glow: the bar's own change is the signal.
const edge = computed(() => !leaving.value && props.variant !== 'b' && playing.value);
</script>

<template>
    <div class="relative" :style="{ '--motion-tone': BARS[to ?? from].css }">
        <AppShell active="roster" :crumbs="['Roster', 'Alpha Company']" title="Alpha Company">
            <template #bar>
                <!-- Leaving: the bar goes; until then it is the one bar. -->
                <div
                    v-if="!(leaving && done && !playing)"
                    class="relative h-9 overflow-hidden"
                    :class="leaving && done && playing && (variant === 'b' ? 'animate-[motion-collapse_300ms_280ms_linear_both]' : 'animate-motion-collapse')"
                    data-testid="mode-bar"
                >
                    <!-- Switching, a and b: the old bar under (or leaving), the new one over (or arriving). -->
                    <template v-if="to && done && playing && variant !== 'c'">
                        <div class="absolute inset-0" :class="variant === 'b' && 'animate-motion-swap-out'">
                            <ShellBar :tone="BARS[from].tone" :icon="BARS[from].icon">{{ BARS[from].text }}<template #actions><button v-for="a in BARS[from].actions" :key="a" type="button">{{ a }}</button></template></ShellBar>
                        </div>
                        <div class="absolute inset-0" :class="variant === 'a' ? 'animate-motion-wipe' : 'animate-motion-swap-in'">
                            <ShellBar :tone="BARS[to].tone" :icon="BARS[to].icon">{{ BARS[to].text }}<template #actions><button v-for="a in BARS[to].actions" :key="a" type="button">{{ a }}</button></template></ShellBar>
                        </div>
                    </template>
                    <div
                        v-else
                        :class="[variant === 'c' && to && '[&_[data-slot=shell-bar]]:transition-colors [&_[data-slot=shell-bar]]:duration-500', leaving && done && playing && variant === 'b' && 'animate-motion-unwipe']"
                    >
                        <ShellBar :tone="BARS[current].tone" :icon="BARS[current].icon">
                            {{ BARS[current].text }}
                            <template #actions><button v-for="a in BARS[current].actions" :key="a" type="button" :data-testid="a === press ? 'press' : undefined" @click="a === press && go()">{{ a }}</button></template>
                        </ShellBar>
                    </div>
                </div>
            </template>
            <template #actions>
                <Button size="sm" variant="secondary" data-testid="replay" @click="replay"><PhArrowClockwise class="size-4" aria-hidden="true" />Replay</Button>
            </template>
            <p class="text-muted-foreground">Press {{ press }} on the bar, or Replay.</p>
            <div class="mt-6 grid gap-3">
                <div v-for="i in 6" :key="i" class="h-10 rounded-md border border-border bg-card" />
            </div>
        </AppShell>
        <div v-if="edge" class="pointer-events-none fixed inset-0 z-50 animate-motion-edge" aria-hidden="true" />
        <div v-if="toast" role="status" class="fixed right-6 bottom-6 z-50 rounded-md border border-border bg-card px-4 py-3 text-compact shadow-floating animate-motion-toast">
            Back in your own view, CPT R. Hale.
        </div>
    </div>
</template>
