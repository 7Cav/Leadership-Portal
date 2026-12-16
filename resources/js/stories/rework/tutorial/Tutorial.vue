<script setup>
import { computed, onMounted } from 'vue';
import {
    PhArrowLeft,
    PhArrowRight,
    PhArrowSquareOut,
    PhCaretRight,
    PhCheck,
    PhCheckCircle,
    PhClock,
    PhGraduationCap,
    PhMagnifyingGlass,
} from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import { input, kbd, panel, table, text } from '../foundation/foundation.js';
import CoachCard from './CoachCard.vue';
import TutorialBar from './TutorialBar.vue';
import { guide, helpStep, practice, rollcallStep, section, week } from './data.js';

// The tutorial area on foundation A, built as recommended (no variant round): the getting started guide in the docs
// (its card on docs home and a step page) and the hands-on tutorial on practice data (the tutorial bar, the blue frame
// and the coach card over a real page). Same content and actions as the live pages (Pages/Docs/Index.vue and
// Tutorial.vue, Layouts/partials/Tutorial*.vue); the look follows the picked shell and pages.
const props = defineProps({
    screen: {
        type: String,
        required: true,
        validator: (value) => ['docs-home', 'step', 'step-last', 'practice', 'practice-ready', 'practice-scrolled', 'practice-finished'].includes(value),
    },
});

const docs = computed(() => props.screen === 'docs-home' || props.screen.startsWith('step'));

// --- The getting started guide -----------------------------------------------------------------------------------
const doneGuide = 2;
const stepIndex = computed(() => (props.screen === 'step-last' ? guide.length - 1 : 2));
const reading = computed(() => (props.screen === 'step-last' ? helpStep : rollcallStep));
const guideState = (i) => (i === stepIndex.value ? 'now' : props.screen === 'step-last' || i < doneGuide ? 'done' : 'open');
const contents = [
    { label: 'Basics', items: ['Sign in', 'Find a trooper', 'Bookmarks', 'Practice in the tutorial'] },
    { label: 'Every week', items: ['Run roll call', 'Send the weekly report', 'Your staff report'] },
    { label: 'When it comes up', items: ['Make-ups and guests', 'Leave of absence', 'Move a trooper'] },
];

// --- The hands-on tutorial ---------------------------------------------------------------------------------------
const finished = computed(() => props.screen === 'practice-finished');
const coachIndex = computed(() => (finished.value ? 3 : 0));
const coachStep = computed(() => practice.steps[coachIndex.value]);
const coachDone = computed(() => {
    if (finished.value) return [true, true, true];
    if (props.screen === 'practice-ready') return [true, true, true, true, true, true];

    return [true, true, true, false, false, false];
});
const barSteps = computed(() =>
    practice.steps.map((step, i) => ({ ...step, state: i === coachIndex.value ? 'now' : i < coachIndex.value ? 'done' : 'open' })),
);
const demoMarked = computed(() => props.screen === 'practice-ready');
const rollcallSteps = ['Create', 'Post', 'Sign and mark', 'Close for review'];

// The scrolled screen shows the point of the bar: the page has moved, Start over and Exit tutorial have not.
onMounted(() => {
    if (props.screen === 'practice-scrolled' && typeof window !== 'undefined') window.scrollTo?.(0, 420);
});
</script>

<template>
    <!-- The getting started guide in the docs -->
    <AppShell
        v-if="docs"
        active="docs"
        :admin="false"
        help
        :crumbs="screen === 'docs-home' ? ['Docs'] : ['Docs', 'Getting started', reading.title]"
        :title="screen === 'docs-home' ? 'What do you need to do?' : reading.title"
    >
        <template #description>
            <template v-if="screen === 'docs-home'">Guides shown for your role: <strong class="font-semibold text-foreground">Section Leader</strong>.</template>
            <template v-else>{{ reading.summary }}</template>
        </template>
        <template v-if="screen !== 'docs-home'" #actions>
            <span class="inline-flex h-8 items-center gap-1.5 text-compact text-muted-foreground"><PhClock class="size-4" aria-hidden="true" />About {{ reading.minutes }} minutes</span>
        </template>

        <div class="grid grid-cols-[220px_minmax(0,1fr)] items-start gap-8" :class="screen === 'docs-home' ? '' : 'xl:grid-cols-[220px_minmax(0,1fr)_260px]'">
            <!-- The docs contents, as before: search, the getting started entry, then every section -->
            <nav class="sticky top-[72px] space-y-4 text-compact" aria-label="Docs contents">
                <label class="flex h-8 items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground">
                    <PhMagnifyingGlass class="size-4" aria-hidden="true" />
                    <span class="sr-only">Search the docs</span>
                    <input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="Search the docs" />
                    <kbd :class="kbd">/</kbd>
                </label>
                <div>
                    <p class="mb-1 px-2 text-caption font-semibold text-muted-foreground">Start here</p>
                    <a href="#" class="flex h-7 items-center rounded-md px-2 hover:bg-muted" :class="screen === 'docs-home' ? '' : 'bg-muted font-semibold'">Getting started</a>
                </div>
                <div v-for="group in contents" :key="group.label">
                    <p class="mb-1 px-2 text-caption font-semibold text-muted-foreground">{{ group.label }}</p>
                    <a v-for="item in group.items" :key="item" href="#" class="flex h-7 items-center rounded-md px-2 hover:bg-muted">{{ item }}</a>
                </div>
            </nav>

            <!-- Docs home: the way into both tutorials -->
            <div v-if="screen === 'docs-home'" class="max-w-[720px] space-y-6">
                <section :class="[panel, 'px-6 py-5']" aria-labelledby="t-guide">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0 flex-1 basis-[18rem]">
                            <h2 id="t-guide" :class="text.section">Getting started tutorial</h2>
                            <p class="mt-1 text-muted-foreground">8 short steps, from signing in to sending your weekly report. Each one has a page to try it on, or try them all in the tutorial, on practice data.</p>
                        </div>
                        <div class="flex shrink-0 flex-col items-stretch gap-2">
                            <FButton variant="primary"><PhGraduationCap class="size-4" weight="bold" aria-hidden="true" />Start the tutorial</FButton>
                            <FButton>Continue with step {{ doneGuide + 1 }}</FButton>
                        </div>
                    </div>
                    <ol class="mt-5 grid grid-cols-4 gap-x-3 gap-y-2 border-t border-border pt-4 text-compact" aria-label="Tutorial progress">
                        <li v-for="(step, i) in guide" :key="step.id" class="min-w-0">
                            <span class="mb-1.5 block h-1 rounded-full" :class="i < doneGuide ? 'bg-foreground/70' : 'bg-border'" aria-hidden="true" />
                            <a href="#" class="block truncate hover:underline" :class="i < doneGuide ? 'text-muted-foreground' : ''">
                                <PhCheck v-if="i < doneGuide" class="mr-1 inline size-3.5 align-[-2px]" weight="bold" aria-label="Done:" />{{ step.title }}
                            </a>
                        </li>
                    </ol>
                    <p class="mt-3 text-caption text-muted-foreground tabular-nums">{{ doneGuide }} of {{ guide.length }} done</p>
                </section>

                <section :class="[panel, 'flex flex-wrap items-center justify-between gap-4 px-6 py-4']" aria-labelledby="t-fix">
                    <div class="min-w-0 flex-1 basis-[18rem]">
                        <h2 id="t-fix" class="font-semibold">Fixing problems tutorial</h2>
                        <p class="mt-0.5 text-muted-foreground">Add a make-up and a guest, get a blocked report sent, and chase one that is missing, on practice data.</p>
                    </div>
                    <FButton><PhGraduationCap class="size-4" weight="bold" aria-hidden="true" />Start</FButton>
                </section>

                <section aria-labelledby="t-week">
                    <h2 id="t-week" class="mb-2 font-semibold">Every week</h2>
                    <ul :class="[panel, 'divide-y divide-border']">
                        <li v-for="item in contents[1].items" :key="item">
                            <a href="#" class="flex h-11 items-center justify-between px-4 hover:bg-muted/50">{{ item }}<PhCaretRight class="size-3.5 text-muted-foreground" aria-hidden="true" /></a>
                        </li>
                    </ul>
                </section>
            </div>

            <!-- A step of the guide -->
            <template v-else>
                <article class="max-w-[680px] min-w-0">
                    <div class="mb-6">
                        <p class="mb-2 flex items-center text-compact font-semibold">
                            Step {{ stepIndex + 1 }} of {{ guide.length }}
                            <span class="ml-auto font-normal text-muted-foreground tabular-nums">{{ screen === 'step-last' ? guide.length - 1 : doneGuide }} done</span>
                        </p>
                        <ol class="flex gap-1" aria-label="Tutorial steps">
                            <li v-for="(step, i) in guide" :key="step.id" class="flex-1">
                                <a
                                    href="#"
                                    class="block h-1 rounded-full"
                                    :class="guideState(i) === 'now' ? 'bg-primary' : guideState(i) === 'done' ? 'bg-foreground/70' : 'bg-border hover:bg-input'"
                                    :aria-current="guideState(i) === 'now' ? 'step' : undefined"
                                    :aria-label="`Step ${i + 1}: ${step.title}${guideState(i) === 'done' ? ', done' : ''}`"
                                />
                            </li>
                        </ol>
                    </div>

                    <div class="space-y-4 text-body leading-[22px]">
                        <p>{{ reading.lead }}</p>
                        <template v-for="part in reading.parts" :key="part.heading">
                            <h2 class="pt-2" :class="text.section">{{ part.heading }}</h2>
                            <ol class="list-decimal space-y-1.5 pl-5 marker:text-muted-foreground">
                                <li v-for="item in part.items" :key="item">{{ item }}</li>
                            </ol>
                        </template>
                        <p v-if="reading.note" class="rounded-md border border-border bg-muted/50 px-4 py-3 text-compact"><span class="font-semibold">Good to know.</span> {{ reading.note }}</p>
                    </div>

                    <section v-if="reading.try" :class="[panel, 'mt-8 flex flex-wrap items-center gap-3 px-4 py-3']" aria-label="Try it">
                        <div class="min-w-0 flex-1 basis-[16rem]">
                            <p class="font-semibold">Try it</p>
                            <p class="text-compact text-muted-foreground">Open the page and look for what this step describes. Come back here with your browser’s back button.</p>
                        </div>
                        <FButton><PhArrowSquareOut class="size-4" aria-hidden="true" />{{ reading.try }}</FButton>
                    </section>

                    <label class="mt-6 flex w-fit cursor-pointer items-center gap-2">
                        <input type="checkbox" class="size-4 rounded border-input accent-[var(--foreground)]" :checked="screen === 'step-last'" />
                        I have done this step
                    </label>

                    <nav class="mt-8 flex items-center gap-3 border-t border-border pt-5" aria-label="Tutorial">
                        <FButton variant="ghost"><PhArrowLeft class="size-4" aria-hidden="true" />Back</FButton>
                        <FButton v-if="screen === 'step-last'" variant="primary" class="ml-auto"><PhCheck class="size-4" weight="bold" aria-hidden="true" />Finish the tutorial</FButton>
                        <FButton v-else variant="primary" class="ml-auto">Next step<PhArrowRight class="size-4" aria-hidden="true" /></FButton>
                    </nav>
                    <p class="mt-6 text-caption text-muted-foreground">Was this step clear? <a href="#" :class="text.link">Tell S6</a></p>
                </article>

                <!-- The step list: the right rail on a wide screen -->
                <nav :class="[panel, 'sticky top-[72px] hidden p-3 text-compact xl:block']" aria-labelledby="t-steps">
                    <h2 id="t-steps" class="mb-1.5 px-1.5 font-semibold">Getting started</h2>
                    <ol>
                        <li v-for="(step, i) in guide" :key="step.id">
                            <a
                                href="#"
                                class="relative flex h-8 items-center gap-2.5 rounded-md px-1.5 hover:bg-muted"
                                :class="guideState(i) === 'now' ? 'bg-muted font-semibold' : guideState(i) === 'done' ? 'text-muted-foreground' : ''"
                                :aria-current="guideState(i) === 'now' ? 'step' : undefined"
                            >
                                <PhCheckCircle v-if="guideState(i) === 'done'" weight="fill" class="size-4 shrink-0 text-success" aria-label="Done" />
                                <span v-else class="grid size-4 shrink-0 place-items-center rounded-full border border-current text-micro font-semibold tabular-nums" aria-hidden="true">{{ i + 1 }}</span>
                                <span class="min-w-0 truncate">{{ step.title }}</span>
                            </a>
                        </li>
                    </ol>
                </nav>
            </template>
        </div>
    </AppShell>

    <!-- The hands-on tutorial: the portal on practice data -->
    <div v-else class="relative">
        <AppShell
            :active="finished ? 'roster' : 'rollcall'"
            :admin="false"
            help
            :crumbs="finished ? ['9-7', 'Roster'] : ['Roll call', section.designation]"
            :title="finished ? 'Roster' : section.label"
        >
            <template #bar><TutorialBar :title="practice.title" :steps="barSteps" :index="coachIndex" /></template>
            <template #description>
                <template v-if="finished">9-7, Alpha Company · 8 troopers in 1st Section</template>
                <template v-else>{{ week.label }} · practice {{ week.practice }}</template>
            </template>

            <!-- Roll call, Sign and mark: what the coach card points at is drawn in the tutorial blue -->
            <div v-if="!finished" class="max-w-[960px] space-y-5 pb-40">
                <ol class="flex items-center gap-2 text-compact" aria-label="Roll call steps">
                    <li v-for="(label, i) in rollcallSteps" :key="label" class="flex items-center gap-2">
                        <PhCaretRight v-if="i > 0" class="size-3 text-muted-foreground" aria-hidden="true" />
                        <span
                            class="inline-flex h-7 items-center gap-1.5 rounded-md px-2"
                            :class="i === 2 ? 'bg-muted font-semibold' : i < 2 ? 'text-muted-foreground' : 'text-muted-foreground'"
                            :aria-current="i === 2 ? 'step' : undefined"
                        >
                            <PhCheck v-if="i < 2" class="size-3.5" weight="bold" aria-label="Done:" /><span v-else class="tabular-nums">{{ i + 1 }}</span>{{ label }}
                        </span>
                    </li>
                </ol>

                <div>
                    <h2 :class="text.section">Sign and mark</h2>
                    <p class="mt-1 text-muted-foreground">Each trooper needs a roll call answer and a practice mark. Marks are read from the practice game server; change any that are wrong.</p>
                </div>

                <div :class="table.wrap">
                    <table :class="table.table">
                        <thead>
                            <tr :class="table.headRow">
                                <th :class="table.th" scope="col">Trooper</th>
                                <th :class="table.th" scope="col">Roll call answer</th>
                                <th :class="table.th" scope="col">Practice</th>
                                <th :class="table.th" scope="col">From</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="trooper in section.troopers"
                                :key="trooper.name"
                                :class="[table.row, trooper.target && !demoMarked ? 'outline-2 -outline-offset-2 outline-changelog' : '']"
                            >
                                <td :class="table.td">
                                    <span class="font-medium">{{ trooper.rank }} {{ trooper.name }}</span>
                                    <span class="block text-caption text-muted-foreground">{{ trooper.billet }}</span>
                                </td>
                                <td :class="table.td">
                                    <template v-if="trooper.answer || (trooper.target && demoMarked)">{{ trooper.answer ?? 'Will attend' }}</template>
                                    <select v-else :class="[input, 'h-7 w-[150px]! px-2 text-compact']" aria-label="Roll call answer for SPC Demo.K"><option>Pick an answer</option></select>
                                </td>
                                <td :class="table.td">
                                    <template v-if="trooper.mark || (trooper.target && demoMarked)">{{ trooper.mark ?? 'Present' }}</template>
                                    <select v-else :class="[input, 'h-7 w-[130px]! px-2 text-compact']" aria-label="Practice mark for SPC Demo.K"><option>Set a mark</option></select>
                                </td>
                                <td :class="[table.td, 'text-caption text-muted-foreground']">{{ trooper.target ? (demoMarked ? 'You' : 'Not seen') : trooper.source }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <section aria-labelledby="t-guests">
                    <h2 id="t-guests" :class="text.section">Guests</h2>
                    <p class="mt-1 text-muted-foreground">Troopers of another section who played at your practice. Each gets a make-up on their own section’s roll call.</p>
                    <div :class="[panel, 'mt-3 flex items-center gap-3 px-4 py-3']">
                        <input :class="[input, 'max-w-[320px]']" placeholder="Find a trooper to add" aria-label="Find a trooper to add as a guest" />
                        <FButton>Add guest</FButton>
                        <span class="text-compact text-muted-foreground">No guests this week.</span>
                    </div>
                </section>

                <section aria-labelledby="t-notes">
                    <h2 id="t-notes" :class="text.section">Practice notes</h2>
                    <p class="mt-1 text-muted-foreground">Optional. They go in the weekly report.</p>
                    <textarea :class="[input, 'mt-3 h-24 py-2']" aria-label="Practice notes" placeholder="What the section trained, anything worth passing up" />
                </section>

                <div class="flex items-center gap-3 border-t border-border pt-5">
                    <FButton variant="primary">Confirm the practice</FButton>
                    <span class="text-compact text-muted-foreground">{{ demoMarked ? 'Practice confirmed.' : '1 trooper still needs an answer and a mark.' }}</span>
                </div>
            </div>

            <!-- Roster, at the last step -->
            <div v-else class="max-w-[960px] pb-40">
                <div :class="table.wrap">
                    <table :class="table.table">
                        <thead>
                            <tr :class="table.headRow">
                                <th :class="table.th" scope="col">Trooper</th>
                                <th :class="table.th" scope="col">Billet</th>
                                <th :class="table.th" scope="col">Practice this week</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="trooper in section.troopers" :key="trooper.name" :class="table.row">
                                <td :class="[table.td, 'font-medium']">{{ trooper.rank }} {{ trooper.name }}</td>
                                <td :class="[table.td, 'text-muted-foreground']">{{ trooper.billet }}</td>
                                <td :class="table.td">{{ trooper.mark ?? 'Present' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </AppShell>

        <!-- The frame: round the whole portal, click-through, on top of everything -->
        <div aria-hidden="true" class="pointer-events-none fixed inset-0 z-[60] border-4 border-changelog" />
        <CoachCard :step="coachStep" :index="coachIndex" :total="practice.steps.length" :done="coachDone" :collapsed="screen === 'practice-scrolled'" />
    </div>
</template>
