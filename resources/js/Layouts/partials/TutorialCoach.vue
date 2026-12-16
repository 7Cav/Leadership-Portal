<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { PhCaretDown, PhCaretUp, PhCheckCircle, PhCircle } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { leaving, recordClick, useTutorial } from '@/composables/useTutorial';
import { coachPlace, onStepPage, targetCss } from '@/lib/tutorial';

// The coach card beside the page while the tutorial is on: the step's instruction, its checklist and Next/Back. The
// checklist ticks itself from the person's practice copy: the shared `tutorialMode` prop is read again every few
// seconds, and soon after each click, as some actions (the roll call autosave) are not page visits.
const { active, steps, index, step, stepDone, next, skip, back } = useTutorial();
const page = usePage();
// On a phone the card starts folded to its title: open, it covered most of the screen and the page under it could not be
// used for the step it describes (13DEC26). Opened there, its body scrolls inside a capped height.
const phone = typeof window !== 'undefined' && window.matchMedia?.('(max-width: 639px)').matches;
const open = ref(!phone);
const doneCount = computed(() => step.value?.checklist?.filter((item) => item.done).length ?? 0);
const card = ref(null);

const REFRESH_MS = 4000;
const PLACE_MS = 400;
// After a click: once the page's own save is likely done, and once more for a slow one.
const AFTER_CLICK_MS = [800, 2500];
let timers = [];
let clickTimers = [];

function refresh() {
    if (!active.value || leaving.value || document.hidden) return;
    router.reload({ only: ['tutorialMode'], async: true, preserveScroll: true, preserveState: true, showProgress: false });
}

function onClick(event) {
    if (!active.value || card.value?.contains(event.target)) return;
    recordClick(steps.value, event.target);
    clickTimers.forEach((id) => window.clearTimeout(id));
    clickTimers = AFTER_CLICK_MS.map((ms) => window.setTimeout(refresh, ms));
}

// What to show in the tutorial blue: on the step's pages (`step.area`, one path or several, else its own page), what the step points at
// (`step.highlight`, such as Demo.K's card); elsewhere, the sidebar link to that page (`step.nav`).
const target = computed(() => {
    if (!active.value || !step.value) return null;
    // A finished step points nowhere: the reader moves on with Next step.
    if (step.value.done) return null;
    if (step.value.nav && ![step.value.area ?? step.value.href].flat().some((href) => onStepPage(page.url, href))) return step.value.nav;

    return step.value.highlight ?? null;
});

let style = null;
watch(
    target,
    (selector) => {
        if (typeof document === 'undefined') return;
        style ??= document.getElementById('tutorial-target-style') ?? Object.assign(document.createElement('style'), { id: 'tutorial-target-style' });
        if (!style.isConnected) document.head.appendChild(style);
        style.textContent = targetCss(selector);
    },
    { immediate: true },
);

// The card keeps clear of what the step points at, of the page's main buttons and of an open side panel (a trooper's panel on the roster): it
// moves to the bottom left while either is under it, and above the panel's backdrop while one is open.
const side = ref('right');
const overPanel = ref(false);
const PANELS = '[data-slot="sheet-content"]';
// The page's own main buttons (such as roll call's "Next: sign and mark") are never hidden under the card.
const PAGE_ACTIONS = 'main [data-slot="button"][data-variant="primary"]';

function place() {
    if (!card.value) return;
    const panels = [...document.querySelectorAll(PANELS)];
    let pointed = [];
    try {
        pointed = target.value ? [...document.querySelectorAll(target.value)] : [];
    } catch {
        pointed = [];
    }
    const rect = card.value.getBoundingClientRect();
    // Measured as the open card, even while it is folded, so folding never frees the room it is folded for.
    if (open.value) openHeight = rect.height;
    const obstacles = [...pointed, ...panels, ...document.querySelectorAll(PAGE_ACTIONS)].map((el) => el.getBoundingClientRect());
    const placed = coachPlace({ width: rect.width, top: rect.bottom - Math.max(rect.height, openHeight), bottom: rect.bottom }, window.innerWidth, obstacles);
    // Folded, it takes the side where the folded card itself covers nothing, if there is one.
    side.value = placed.crowded && !open.value ? coachPlace({ width: rect.width, top: rect.top, bottom: rect.bottom }, window.innerWidth, obstacles).side : placed.side;
    overPanel.value = panels.length > 0;
    // No side clear: fold to the title, and open again once a side is clear. A reader who opens it meanwhile keeps it open.
    if (placed.crowded) {
        if (open.value && !keptOpen) {
            open.value = false;
            autoFolded = true;
        }
    } else {
        keptOpen = false;
        if (autoFolded) {
            open.value = true;
            autoFolded = false;
        }
    }
}

let openHeight = 0;
let autoFolded = false;
let keptOpen = false;

function toggle() {
    open.value = !open.value;
    autoFolded = false;
    keptOpen = open.value;
}

// Back in the real portal, a later start of the tutorial refreshes again.
watch(active, (on) => !on && (leaving.value = false));

onMounted(() => {
    timers = [window.setInterval(refresh, REFRESH_MS), window.setInterval(place, PLACE_MS)];
    document.addEventListener('click', onClick, true);
    place();
});
onBeforeUnmount(() => {
    // Interval and timeout ids share one pool, so clearTimeout ends both.
    [...timers, ...clickTimers].forEach((id) => window.clearTimeout(id));
    document.removeEventListener('click', onClick, true);
    style?.remove();
    style = null;
});
</script>

<template>
    <aside
        v-if="active && step"
        aria-labelledby="tutorial-coach-title"
        data-testid="tutorial-coach"
        ref="card"
        :data-side="side"
        :class="[
            'pointer-events-auto fixed bottom-[max(1.25rem,env(safe-area-inset-bottom))] w-[min(352px,calc(100vw-2rem))] overflow-hidden max-sm:bottom-[max(0.75rem,env(safe-area-inset-bottom))] rounded-md border border-border bg-card text-card-foreground shadow-floating',
            side === 'left' ? 'left-5 max-sm:left-4' : 'right-5 max-sm:right-4',
            overPanel ? 'z-[60]' : 'z-40',
        ]"
    >
        <div class="flex items-center gap-2 border-b border-border px-4 py-2.5">
            <p class="text-caption font-semibold text-changelog dark:text-foreground">Step {{ index + 1 }} of {{ steps.length }}</p>
            <p class="text-caption text-muted-foreground tabular-nums" data-testid="tutorial-coach-count">· {{ doneCount }} of {{ step.checklist?.length ?? 0 }} done</p>
            <button
                type="button"
                class="ml-auto grid size-6 place-items-center rounded max-sm:-my-1.5 max-sm:size-9 text-muted-foreground outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                :aria-expanded="open"
                aria-controls="tutorial-coach-body"
                :aria-label="open ? 'Hide the step' : 'Show the step'"
                data-testid="tutorial-coach-toggle"
                @click="toggle"
            >
                <PhCaretDown v-if="open" class="size-3.5" aria-hidden="true" />
                <PhCaretUp v-else class="size-3.5" aria-hidden="true" />
            </button>
        </div>
        <div class="px-4 pt-3 pb-4">
            <h2 id="tutorial-coach-title" class="text-section leading-[22px] font-semibold">{{ step.title }}</h2>
            <div v-show="open" id="tutorial-coach-body" class="max-sm:max-h-[40vh] max-sm:overflow-y-auto">
                <p class="mt-1 text-compact leading-[19px] text-muted-foreground">{{ step.body }}</p>
                <ol class="mt-3 space-y-1.5 text-compact" data-testid="tutorial-checklist">
                    <li v-for="item in step.checklist" :key="item.label" class="flex items-start gap-2" :data-done="item.done">
                        <PhCheckCircle v-if="item.done" weight="fill" class="mt-px size-4 shrink-0 text-changelog dark:text-foreground" aria-hidden="true" />
                        <PhCircle v-else class="mt-px size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span :class="item.done ? 'text-muted-foreground line-through decoration-foreground/30' : ''">{{ item.label }}</span>
                        <span class="sr-only">{{ item.done ? '(done)' : '(to do)' }}</span>
                    </li>
                </ol>
                <p v-if="step.note" class="mt-3 border-l-2 border-border pl-2.5 text-caption leading-[18px] text-muted-foreground">{{ step.note }}</p>
            </div>
        </div>
        <div v-show="open" class="flex items-center gap-2 border-t border-border bg-muted/40 px-4 py-2.5">
            <Button variant="ghost" size="sm" :disabled="index === 0" data-testid="tutorial-back" @click="back">Back</Button>
            <Link :href="step.href" class="text-caption text-muted-foreground underline underline-offset-2 hover:text-foreground">Go to the page</Link>
            <template v-if="index < steps.length - 1">
                <Button v-if="!stepDone" variant="ghost" size="sm" class="ml-auto" data-testid="tutorial-skip" @click="skip">Skip</Button>
                <button
                    type="button"
                    class="inline-flex h-7 items-center rounded-md border border-changelog bg-changelog px-2.5 text-caption font-medium text-white hover:bg-changelog/90 disabled:cursor-not-allowed disabled:opacity-45"
                    :class="stepDone ? 'ml-auto' : ''"
                    :disabled="!stepDone"
                    :title="stepDone ? undefined : 'Finish every item above first, or Skip'"
                    data-testid="tutorial-next"
                    @click="next"
                >
                    Next step
                </button>
            </template>
            <span v-else-if="steps.every((s) => s.done)" class="ml-auto inline-flex items-center gap-1.5 text-caption font-semibold" data-testid="tutorial-last">
                <PhCheckCircle weight="fill" class="size-4 text-changelog dark:text-foreground" aria-hidden="true" />Finished
            </span>
            <span v-else class="ml-auto text-caption font-medium text-muted-foreground" data-testid="tutorial-last">Last step</span>
        </div>
    </aside>
</template>
