<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhArrowRight, PhCaretRight, PhCheck, PhGraduationCap, PhLifebuoy } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import DocsLayout from '@/components/docs/DocsLayout.vue';
import WalkthroughVideo from '@/components/docs/WalkthroughVideo.vue';
import { useTutorialProgress } from '@/composables/useTutorialProgress';
import { homeGroups, initialPath, roleLabel } from '@/lib/docs';

// Docs home (#410): the search first, then "New here?" into the tutorial, the guides that matter for one role, the
// guides changed last, and every guide the viewer may read grouped as Every week, When it comes up, For everyone and
// (Admin only) Admin. A group with nothing in it for this viewer is left out.
const props = defineProps({
    // `everyone`, `leader` or `admin`: which guides this viewer reads.
    audience: { type: String, required: true },
    // `[{ key, title, guides: [{ title, summary, url, audience, weekly }] }]`, only sections the viewer has a guide in.
    contents: { type: Array, required: true },
    feedbackUrl: { type: String, default: null },
    // The tutorial step ids the portal ticks off by itself (app/Docs/PortalProgress).
    portalDone: { type: Array, default: () => [] },
    // `[{ title, summary, url, section, headings, text }]`: the search index (#413).
    search: { type: Array, required: true },
    // `[{ key, title, blurb, guides: [{ title, summary, url }] }]`: the role paths this viewer can follow.
    paths: { type: Array, default: () => [] },
    // `[{ title, summary, url, updated }]`: the guides changed last.
    // `{ url, steps: [{ id, title, url }] }`, or null when this viewer has no tutorial.
    tutorial: { type: Object, default: null },
    // Whether the fixing problems tutorial is offered: to whoever leads a unit, and Admins.
    fixTutorial: { type: Boolean, default: false },
});

const page = usePage();
const groups = computed(() => homeGroups(props.contents));

// The role path on show: the one this viewer picked last time (kept in this browser), else their audience's.
const PICKED = 'docs-path';
function readPicked() {
    try {
        return localStorage.getItem(PICKED);
    } catch {
        return null;
    }
}
const role = ref(initialPath(props.paths, props.audience, readPicked()));
const path = computed(() => props.paths.find((p) => p.key === role.value) ?? null);
watch(role, (key) => {
    try {
        localStorage.setItem(PICKED, key);
    } catch {
        // Storage is unavailable: the pick lasts for this visit only.
    }
});

const progress = useTutorialProgress(
    () => props.tutorial?.steps ?? [],
    () => ({ userId: page.props.auth?.user?.id ?? null, previewing: page.props.viewAs != null, portal: page.props.portalDone ?? [] }),
);
// Where the reading link goes: the first step not done yet, or the first step once all are done.
const resume = computed(() => {
    const steps = props.tutorial?.steps ?? [];

    return steps.find((step) => !progress.isDone(step.id)) ?? steps[0] ?? null;
});
const tutorialAction = computed(() => {
    if (progress.finished.value) return 'Go through it again';

    return progress.count.value ? `Continue with step ${props.tutorial.steps.indexOf(resume.value) + 1}` : 'Read step 1';
});

// The hands-on tutorial (App\Tutorial): the same steps on a private practice copy of the portal. Not offered while the
// reader is already in it.
const inTutorial = computed(() => page.props.tutorialMode != null);
const starting = ref(false);
function startTutorial(track = 'basics') {
    starting.value = true;
    // A fresh run: no step picked and nothing ticked by a click from an earlier one in this tab.
    try {
        sessionStorage.removeItem('portal-tutorial-clicks');
        sessionStorage.removeItem('portal-tutorial-step');
    } catch {
        // Storage blocked: nothing kept to clear.
    }
    router.post('/tutorial', { track }, { onFinish: () => (starting.value = false) });
}

// Arrow keys move between the role buttons, as in any tab list.
function moveRole(event, index) {
    const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[event.key];
    if (!step) return;
    event.preventDefault();
    const next = props.paths[(index + step + props.paths.length) % props.paths.length];
    role.value = next.key;
    document.getElementById(`docs-path-${next.key}`)?.focus();
}
</script>

<template>
    <Head title="Docs · 7Cav Leadership Portal" />

    <DocsLayout :contents="contents" :search="search" :tutorial="tutorial">
        <template #head>
            <header data-testid="docs-home-head">
                <h1 class="text-page-title leading-8 font-semibold">What do you need to do?</h1>
                <p class="mt-1 text-muted-foreground">
                    Guides shown for your role: <strong class="font-semibold text-foreground" data-testid="docs-role">{{ roleLabel(audience) }}</strong>.
                </p>
            </header>
        </template>
        <div class="max-w-[720px] space-y-6" data-testid="docs-home">

            <section
                v-if="tutorial && resume"
                class="rounded-md border border-border bg-card px-6 py-5"
                aria-labelledby="docs-tutorial-title"
                data-testid="docs-tutorial-cta"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0 flex-1 basis-[18rem]">
                        <h2 id="docs-tutorial-title" class="text-section leading-6 font-semibold">Getting started tutorial</h2>
                        <p class="mt-1 text-muted-foreground">
                            {{ tutorial.steps.length }} short steps, from Home to sending your weekly report. Read them below, or practise the weekly loop on a made-up section where nothing you do counts.
                        </p>
                    </div>
                    <div class="flex shrink-0 flex-col items-stretch gap-2">
                        <Button variant="primary" v-if="!inTutorial" :disabled="starting" data-testid="docs-tutorial-practice" @click="startTutorial()">
                            <PhGraduationCap weight="bold" />Practise on made-up data
                        </Button>
                        <Button as-child :variant="inTutorial ? 'primary' : 'secondary'">
                            <Link :href="resume.url" data-testid="docs-tutorial-start">{{ tutorialAction }}</Link>
                        </Button>
                    </div>
                </div>
                <ol class="mt-5 grid grid-cols-2 gap-x-3 gap-y-2 border-t border-border pt-4 text-compact sm:grid-cols-4" aria-label="Tutorial progress" data-testid="docs-tutorial-steps">
                    <li v-for="step in tutorial.steps" :key="step.id" class="min-w-0" :data-done="progress.isDone(step.id)">
                        <span class="mb-1.5 block h-1 rounded-full" :class="progress.isDone(step.id) ? 'bg-foreground/70' : 'bg-border'" aria-hidden="true" />
                        <Link :href="step.url" class="block truncate hover:underline" :class="progress.isDone(step.id) ? 'text-muted-foreground' : ''">
                            <PhCheck v-if="progress.isDone(step.id)" class="mr-1 inline size-3.5 align-[-2px]" weight="bold" aria-label="Done:" />{{ step.title }}
                        </Link>
                    </li>
                </ol>
                <p class="mt-3 text-caption text-muted-foreground tabular-nums" data-testid="docs-tutorial-progress">{{ progress.count.value }} of {{ progress.total.value }} done</p>
            </section>

            <!-- The video follows a section leader's week, so it is for the readers who lead a unit. -->
            <WalkthroughVideo v-if="audience !== 'everyone'" />

            <section
                v-if="fixTutorial && !inTutorial"
                class="flex flex-wrap items-center justify-between gap-4 rounded-md border border-border bg-card px-6 py-4"
                aria-labelledby="docs-fix-tutorial-title"
                data-testid="docs-fix-tutorial"
            >
                <div class="min-w-0 flex-1 basis-[18rem]">
                    <h2 id="docs-fix-tutorial-title" class="font-semibold">Fixing problems tutorial</h2>
                    <p class="mt-0.5 text-muted-foreground">
                        Add a make-up and a guest, get a blocked report sent, and chase one that is missing, on practice data.
                    </p>
                </div>
                <Button variant="secondary" :disabled="starting" data-testid="docs-fix-tutorial-start" @click="startTutorial('fix-problems')">
                    <PhGraduationCap weight="bold" />Start
                </Button>
            </section>

            <section v-if="paths.length" aria-labelledby="docs-paths-title" data-testid="docs-paths">
                <h2 id="docs-paths-title" class="mb-1 font-semibold">Guides for your role</h2>
                <p class="mb-4 text-body text-muted-foreground">Pick the role closest to yours. The guides are in the order to read them.</p>

                <div role="tablist" aria-label="Roles" class="mb-4 flex flex-wrap gap-2">
                    <button
                        v-for="(option, index) in paths"
                        :id="`docs-path-${option.key}`"
                        :key="option.key"
                        type="button"
                        role="tab"
                        :aria-selected="role === option.key"
                        :tabindex="role === option.key ? 0 : -1"
                        aria-controls="docs-path-panel"
                        class="inline-flex h-9 items-center rounded-full border px-3.5 text-compact font-medium transition-colors focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
                        :class="
                            role === option.key
                                ? 'border-foreground bg-foreground text-background'
                                : 'border-border bg-card text-muted-foreground hover:border-input hover:text-foreground'
                        "
                        :data-testid="`docs-path-${option.key}`"
                        @click="role = option.key"
                        @keydown="moveRole($event, index)"
                    >
                        {{ option.title }}
                    </button>
                </div>

                <div v-if="path" id="docs-path-panel" role="tabpanel" :aria-labelledby="`docs-path-${path.key}`" data-testid="docs-path-panel">
                    <p class="mb-3 text-body">{{ path.blurb }}</p>
                    <ol class="divide-y divide-border overflow-hidden rounded-md border border-border bg-card">
                        <li v-for="(guide, index) in path.guides" :key="guide.url">
                            <Link :href="guide.url" class="group flex items-center gap-3.5 px-4 py-3 hover:bg-accent focus-visible:bg-accent">
                                <span
                                    class="grid size-7 flex-none place-items-center rounded-full border border-border text-caption font-semibold text-muted-foreground tabular-nums group-hover:border-primary group-hover:bg-primary group-hover:text-primary-foreground"
                                    aria-hidden="true"
                                    >{{ index + 1 }}</span
                                >
                                <span class="min-w-0">
                                    <span class="block font-medium">{{ guide.title }}</span>
                                    <span class="block text-compact leading-snug text-muted-foreground">{{ guide.summary }}</span>
                                </span>
                                <PhArrowRight class="ml-auto flex-none text-muted-foreground transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
                            </Link>
                        </li>
                    </ol>
                </div>
            </section>

            <section aria-labelledby="docs-all-title">
                <h2 id="docs-all-title" class="mb-2 font-semibold">All guides</h2>
                <div v-for="group in groups" :key="group.id" class="mb-6" :data-testid="`docs-group-${group.id}`">
                    <h3 class="mb-2 text-compact font-semibold text-muted-foreground">{{ group.title }}</h3>
                    <ul v-if="group.rows" class="divide-y divide-border rounded-md border border-border bg-card">
                        <li v-for="guide in group.guides" :key="guide.url">
                            <Link :href="guide.url" :title="guide.summary" class="flex min-h-11 items-center justify-between gap-3 px-4 py-2 hover:bg-muted/50">
                                <span class="min-w-0">
                                    <span class="block">{{ guide.title }}</span>
                                    <small class="block text-caption leading-snug text-muted-foreground">{{ guide.summary }}</small>
                                </span>
                                <PhCaretRight class="size-3.5 flex-none text-muted-foreground" aria-hidden="true" />
                            </Link>
                        </li>
                    </ul>
                    <ul v-else class="gap-x-5 sm:columns-2">
                        <li v-for="guide in group.guides" :key="guide.url" class="break-inside-avoid">
                            <Link :href="guide.url" class="block rounded-md px-2 py-1.5 text-body text-muted-foreground hover:bg-accent hover:text-foreground">
                                {{ guide.title }}
                            </Link>
                        </li>
                    </ul>
                </div>

                <p v-if="!groups.length" class="text-body text-muted-foreground">No guides have been written for your role yet.</p>
            </section>

            <aside class="flex items-start gap-3 rounded-md border border-border bg-card p-4" aria-labelledby="docs-help-title" data-testid="docs-help">
                <PhLifebuoy class="mt-0.5 size-5 flex-none text-[var(--nav-active-icon)]" aria-hidden="true" />
                <div>
                    <h2 id="docs-help-title" class="text-body font-semibold">Something not working, or a question?</h2>
                    <p class="text-compact text-muted-foreground">For any technical issue, question or concern, open a ticket with S6.</p>
                </div>
            </aside>
        </div>
    </DocsLayout>
</template>
