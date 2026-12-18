<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhArrowLeft, PhArrowRight, PhArrowSquareOut, PhCheck, PhCheckCircle, PhClock, PhPlayCircle } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import DocsLayout from '@/components/docs/DocsLayout.vue';
import GuideFeedback from '@/components/docs/GuideFeedback.vue';
import { usePageTrail } from '@/composables/usePageTrail';
import { useTutorialProgress } from '@/composables/useTutorialProgress';
import { openablePage } from '@/lib/docs';
import { Checkbox } from '@/components/ui/checkbox';
import film from '@/lib/walkthrough.json';

// The video walkthrough on docs home (#890), linked beside the steps: the same week, to watch instead of read.
const filmMinutes = Math.max(1, Math.round(film.seconds / 60));

// One step of the getting started tutorial: "Step 3 of 8" with a bar of every step, the step's text (the same
// renderer as a guide), "Try it" into the real portal page, and Back and Next. Moving on with Next marks the step
// done; the step list on the right (below on a phone) shows which are done, kept in this browser.
const props = defineProps({
    audience: { type: String, required: true },
    contents: { type: Array, required: true },
    feedbackUrl: { type: String, default: null },
    // How readers answered "Did this answer your question?" here, for an Admin only, else null.
    ratings: { type: Object, default: null },
    // The tutorial step ids the portal ticks off by itself (app/Docs/PortalProgress).
    portalDone: { type: Array, default: () => [] },
    search: { type: Array, required: true },
    // The step, shaped as a guide: `{ title, summary, url, page, try, minutes, html, headings, ... }`.
    guide: { type: Object, required: true },
    previous: { type: Object, default: null },
    next: { type: Object, default: null },
    // `[{ id, title, url }]`: every step of the tutorial, in order.
    steps: { type: Array, required: true },
    tutorial: { type: Object, default: null },
});

const page = usePage();
// One breadcrumb, the shell's: Docs › Getting started › the step.
usePageTrail(computed(() => [{ label: 'Getting started', href: null }]));
const progress = useTutorialProgress(
    () => props.steps,
    () => ({ userId: page.props.auth?.user?.id ?? null, previewing: page.props.viewAs != null, portal: page.props.portalDone ?? [] }),
);

const index = computed(() => props.steps.findIndex((step) => step.url === props.guide.url));
const step = computed(() => props.steps[index.value] ?? null);
const tryIt = computed(() => {
    const href = openablePage(props.guide.page);

    return href && props.guide.try ? { href, label: props.guide.try } : null;
});

// The portal already knows this step is done: the tick is set and cannot be undone here.
const portalDone = computed(() => (step.value ? progress.byPortal(step.value.id) : false));

function toggleDone() {
    if (step.value) progress.mark(step.value.id, !progress.isDone(step.value.id));
}

// Next, or Finish on the last step: both mark this step done first.
function advance() {
    if (step.value) progress.mark(step.value.id, true);
    router.visit(props.next?.url ?? '/docs');
}
</script>

<template>
    <Head :title="`${guide.title} · Getting started · Docs · 7Cav Leadership Portal`" />

    <DocsLayout :contents="contents" :current="guide.url" :search="search" :tutorial="tutorial">
        <template #head>
            <header class="flex flex-wrap items-start gap-x-4 gap-y-1">
                <div class="min-w-0 flex-1 basis-[14rem]">
                    <h1 class="text-page-title leading-8 font-semibold">{{ guide.title }}</h1>
                    <p class="mt-1 text-muted-foreground">{{ guide.summary }}</p>
                </div>
                <span v-if="guide.minutes" class="inline-flex h-8 items-center gap-1.5 text-compact text-muted-foreground">
                    <PhClock class="size-4" aria-hidden="true" />About {{ guide.minutes }} {{ guide.minutes === 1 ? 'minute' : 'minutes' }}
                </span>
            </header>
        </template>
        <article class="max-w-[680px]" data-testid="tutorial-step">
            <div class="mb-6">
                <p class="mb-2 flex items-center text-compact font-semibold" data-testid="tutorial-position">
                    Step {{ index + 1 }} of {{ steps.length }}
                    <span class="ml-auto font-normal text-muted-foreground tabular-nums">{{ progress.count.value }} done</span>
                </p>
                <ol class="flex gap-1" aria-label="Tutorial steps">
                    <li v-for="(s, i) in steps" :key="s.id" class="flex-1">
                        <Link
                            :href="s.url"
                            class="block h-1 rounded-full transition-colors focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
                            :class="i === index ? 'bg-primary' : progress.isDone(s.id) ? 'bg-foreground/70' : 'bg-border hover:bg-input'"
                            :aria-current="i === index ? 'step' : undefined"
                            :aria-label="`Step ${i + 1}: ${s.title}${progress.isDone(s.id) ? ', done' : ''}`"
                            :data-testid="`tutorial-bar-${s.id}`"
                        />
                    </li>
                </ol>
            </div>

            <!-- eslint-disable-next-line vue/no-v-html -- server-rendered markdown, raw HTML stripped (#408) -->
            <div class="docs-prose docs-prose-step" data-testid="guide-body" v-html="guide.html" />

            <section v-if="tryIt" class="mt-8 flex flex-wrap items-center gap-3 rounded-md border border-border bg-card px-4 py-3" aria-label="Try it">
                <div class="min-w-0 flex-1 basis-[16rem]">
                    <p class="font-semibold">Try it</p>
                    <p class="text-compact text-muted-foreground">Open the page and look for what this step describes. Come back here with your browser's back button.</p>
                </div>
                <Button as-child variant="secondary">
                    <Link :href="tryIt.href" data-testid="tutorial-try"><PhArrowSquareOut />{{ tryIt.label }}</Link>
                </Button>
            </section>

            <label for="tutorial-done" class="mt-6 flex w-fit items-center gap-2" :class="portalDone ? '' : 'cursor-pointer'">
                <Checkbox
                    id="tutorial-done"
                    :model-value="step ? progress.isDone(step.id) : false"
                    :disabled="portalDone"
                    :aria-describedby="portalDone ? 'tutorial-done-hint' : undefined"
                    data-testid="tutorial-done"
                    @update:model-value="toggleDone"
                />
                I have done this step
            </label>
            <p v-if="portalDone" id="tutorial-done-hint" class="mt-1 ml-6 text-compact text-muted-foreground" data-testid="tutorial-done-hint">
                Done in the portal
            </p>

            <nav class="mt-8 flex items-center gap-3 border-t border-border pt-5" aria-label="Tutorial">
                <Button v-if="previous" as-child variant="ghost">
                    <Link :href="previous.url" rel="prev" data-testid="tutorial-back"><PhArrowLeft />Back</Link>
                </Button>
                <Button variant="primary" class="ml-auto" data-testid="tutorial-next" @click="advance">
                    <template v-if="next">Next step<PhArrowRight /></template>
                    <template v-else><PhCheck weight="bold" />Finish the tutorial</template>
                </Button>
            </nav>

            <GuideFeedback :guide-url="guide.url" :url="feedbackUrl" :ratings="ratings" />
        </article>

        <template #rail>
            <nav class="rounded-md border border-border bg-card p-3 text-compact" aria-labelledby="tutorial-steps-title" data-testid="tutorial-steps">
                <h2 id="tutorial-steps-title" class="mb-1.5 px-1.5 font-semibold">Getting started</h2>
                <ol>
                    <li v-for="(s, i) in steps" :key="s.id">
                        <Link
                            :href="s.url"
                            class="relative flex h-8 items-center gap-2.5 rounded-md px-1.5 hover:bg-muted"
                            :class="i === index ? 'bg-muted font-semibold' : progress.isDone(s.id) ? 'text-muted-foreground' : ''"
                            :aria-current="i === index ? 'step' : undefined"
                        >
                            <PhCheckCircle v-if="progress.isDone(s.id)" weight="fill" class="size-4 shrink-0 text-success" aria-label="Done" />
                            <span
                                v-else
                                class="grid size-4 shrink-0 place-items-center rounded-full border border-current text-micro font-semibold tabular-nums"
                                aria-hidden="true"
                                >{{ i + 1 }}</span
                            >
                            <span class="min-w-0 truncate">{{ s.title }}</span>
                        </Link>
                    </li>
                </ol>
                <Link
                    href="/docs#walkthrough"
                    class="mt-2 flex items-center gap-2.5 rounded-md border-t border-border px-1.5 pt-3 pb-1 hover:underline"
                    data-testid="tutorial-walkthrough"
                >
                    <PhPlayCircle class="size-4 shrink-0 text-[var(--nav-active-icon)]" aria-hidden="true" />
                    <span>Watch it as a video, {{ filmMinutes }} {{ filmMinutes === 1 ? 'minute' : 'minutes' }}</span>
                </Link>
            </nav>
        </template>
    </DocsLayout>
</template>
