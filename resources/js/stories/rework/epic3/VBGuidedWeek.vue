<script setup>
import { computed } from 'vue';
import { PhArrowLeft, PhArrowRight, PhCaretDown, PhCaretRight, PhCheck, PhCheckCircle, PhCopySimple, PhLink, PhPlus, PhUsersThree, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { input, panel, select } from '../foundation/foundation.js';
import MarkSegment from './MarkSegment.vue';
import PostPreview from './PostPreview.vue';
import SourceLegend from './SourceLegend.vue';
import SourceTag from './SourceTag.vue';
import {
    bbcode,
    counts,
    earlier,
    needsLook,
    noTemplateCompany,
    PLACEMENT,
    practice,
    reasonsNeeded,
    resolution,
    section,
    SIGNATURE,
    template,
    templateBody,
    templateVersions,
    thisWeek,
    thread,
    troopers,
    troopersClosing,
    troopersNoPrior,
    week,
} from './data.js';

// Epic 3, variant B "Guided week": the week as four steps, one on screen at a time (Jens's October pick R3, made
// quieter). The list answers one question per section, "what is next", with one button. Marking puts the troopers who
// need a look first and folds the rest; the forum post sits under the marks and follows them. Nothing else is shown
// until it is needed.
const props = defineProps({
    screen: {
        type: String,
        required: true,
        validator: (value) => ['list', 'create', 'post', 'mark', 'mark-noprior', 'mark-empty', 'no-template', 'close', 'templates'].includes(value),
    },
});

const rows = computed(() => ({ 'mark-noprior': troopersNoPrior, 'mark-empty': [], close: troopersClosing })[props.screen] ?? troopers);
const tally = computed(() => counts(rows.value));
const look = computed(() => needsLook(rows.value));
const settled = computed(() => rows.value.filter((trooper) => !look.value.includes(trooper)));
const step = computed(() => ({ create: 1, post: 2, 'no-template': 2, close: 4 })[props.screen] ?? 3);
const marking = computed(() => step.value === 3);

const STEPS = computed(() => [
    { n: 1, title: 'Create', sub: step.value > 1 ? 'Sun 6 Dec 19:00Z' : 'Date and topic' },
    { n: 2, title: 'Post', sub: step.value > 2 ? `Posted ${thread.postedAt.slice(0, 9)}` : 'Copy to the forum' },
    { n: 3, title: 'Sign and mark', sub: step.value > 3 ? 'All marked' : step.value === 3 ? `${tally.value.signed} of ${tally.value.total} signed · ${tally.value.marked} of ${tally.value.counted} marked` : 'After posting' },
    { n: 4, title: 'Close for review', sub: 'Sends the weekly report' },
]);

const NEXT = {
    ready: 'Close for review',
    open: 'Sign and mark',
    created: 'Post to the forum',
    not_created: 'Create roll call',
};
const nextLine = (row) =>
    ({
        ready: 'Everyone is marked. Close it to send the weekly report.',
        open: row.marked ? `${row.marked[1] - row.marked[0]} left to mark, ${row.signed[1] - row.signed[0]} unsigned` : `Practice ${row.practice}. Signing is open.`,
        created: 'Created, not posted yet. The section cannot sign until it is.',
        not_created: `No roll call yet. Practice is ${row.practice}.`,
    })[row.stage];
const needsYou = thisWeek.filter((row) => row.stage !== 'ready');
const lateWeek = earlier[0];
const late = lateWeek.rows.filter((row) => row.stage === 'late');
</script>

<template>
    <!-- Admin: the company's roll call template (3.5, 3.6) -->
    <AppShell v-if="screen === 'templates'" active="templates" :crumbs="['Administration', 'Templates']" title="Roll call template" description="One template per company. Every section below it posts with it.">
        <template #actions>
            <FButton>Alpha Company <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
        </template>

        <div class="max-w-[880px]">
            <section :class="panel" aria-labelledby="tpl">
                <header class="flex items-center justify-between gap-3 border-b border-border px-5 py-3">
                    <div>
                        <h2 id="tpl" class="font-semibold">{{ template.name }}</h2>
                        <p class="text-[12px] text-muted-foreground">Version {{ template.version }}, active since {{ template.activatedAt }}</p>
                    </div>
                    <div class="flex gap-1 rounded-md bg-muted p-0.5" role="tablist" aria-label="View">
                        <button type="button" role="tab" aria-selected="true" class="h-7 rounded bg-card px-3 font-medium shadow-[0_0_0_1px_var(--border)]">Edit</button>
                        <button type="button" role="tab" aria-selected="false" class="h-7 rounded px-3 text-muted-foreground">Preview</button>
                    </div>
                </header>
                <textarea class="block h-[260px] w-full resize-none bg-card px-5 py-4 font-mono text-[12.5px] leading-5 outline-none" :value="templateBody" aria-label="Template" spellcheck="false" />
                <footer class="flex items-end gap-3 border-t border-border px-5 py-4">
                    <label class="block flex-1">
                        <span class="mb-1.5 block font-semibold">Reason for the change <span class="font-normal text-muted-foreground">(kept in the audit log)</span></span>
                        <input :class="input" placeholder="What changes for the sections?" />
                    </label>
                    <FButton variant="primary" disabled>Save as version 5</FButton>
                </footer>
            </section>
            <p class="mt-2 text-[12px] text-muted-foreground"><a href="#" class="underline underline-offset-2">Template codes</a> · Saving never changes an earlier version.</p>

            <div class="mt-8 grid grid-cols-2 gap-8">
                <section aria-labelledby="versions">
                    <h2 id="versions" class="mb-3 text-[16px] font-semibold">Versions</h2>
                    <ol class="relative space-y-4 border-l border-border pl-5">
                        <li v-for="version in templateVersions" :key="version.version" class="relative">
                            <span class="absolute top-1.5 -left-[25px] size-2.5 rounded-full border-2 border-card" :class="version.active ? 'bg-primary' : 'bg-border'" aria-hidden="true" />
                            <p class="flex items-center gap-2"><span class="font-semibold">Version {{ version.version }}</span><FBadge v-if="version.active" tone="good">Active</FBadge><a v-else href="#" class="ml-auto text-[12px] underline underline-offset-2">Make active</a></p>
                            <p class="text-muted-foreground">{{ version.reason }}</p>
                            <p class="text-[12px] text-muted-foreground">{{ version.at }} · {{ version.by }}</p>
                        </li>
                    </ol>
                </section>
                <section aria-labelledby="usedby">
                    <h2 id="usedby" class="mb-3 text-[16px] font-semibold">Who posts with it</h2>
                    <ul class="space-y-2">
                        <li v-for="unit in resolution" :key="unit.unit" class="flex items-baseline gap-2" :style="{ paddingLeft: `${unit.depth * 18}px` }">
                            <span :class="unit.depth === 0 ? 'font-semibold' : ''">{{ unit.unit }}</span>
                            <span class="text-[12px] text-muted-foreground">{{ unit.own ? 'its own' : 'from Alpha Company' }}</span>
                        </li>
                    </ul>
                    <p class="mt-3 text-[12px] text-muted-foreground">Units below a company have no template of their own; they always use their company's active version.</p>
                </section>
            </div>
        </div>
    </AppShell>

    <!-- The week: what is next for each section -->
    <AppShell v-else-if="screen === 'list'" active="rollcall" :crumbs="['Roll call']" title="Roll call">
        <template #description>{{ week.range }} · threads close {{ week.closes }}</template>
        <template #actions><FButton variant="primary"><PhPlus class="size-4" aria-hidden="true" />New roll call</FButton></template>

        <div class="max-w-[880px]">
            <FNotice v-if="late.length" tone="warning" :title="`Last week's roll call for ${late[0].section} ${late[0].designation} was never closed`" class="mb-6">
                Its weekly report has not gone out. Close it to send it.
                <template #action><FButton size="sm">Close it now</FButton></template>
            </FNotice>

            <h2 class="mb-3 text-[16px] font-semibold">Needs you <span class="font-normal text-muted-foreground tabular-nums">{{ needsYou.length }}</span></h2>
            <ul :class="[panel, 'divide-y divide-border']">
                <li v-for="row in needsYou" :key="row.id" class="flex items-center gap-4 px-5 py-3.5">
                    <div class="min-w-0 flex-1">
                        <p><a href="#" class="font-semibold hover:underline">{{ row.section }}</a> <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ row.designation }}</span> <span class="ml-1 text-[12px] text-muted-foreground">{{ row.leader }}</span></p>
                        <p class="text-muted-foreground">{{ nextLine(row) }}</p>
                    </div>
                    <FButton :variant="row.focus ? 'primary' : 'secondary'">{{ NEXT[row.stage] }}<PhArrowRight class="size-4" aria-hidden="true" /></FButton>
                </li>
            </ul>

            <h2 class="mt-8 mb-3 text-[16px] font-semibold">Ready to close <span class="font-normal text-muted-foreground tabular-nums">{{ thisWeek.length - needsYou.length }}</span></h2>
            <ul :class="[panel, 'divide-y divide-border']">
                <li v-for="row in thisWeek.filter((item) => item.stage === 'ready')" :key="row.id" class="flex items-center gap-4 px-5 py-3.5">
                    <PhCheckCircle class="size-5 text-success" weight="fill" aria-hidden="true" />
                    <p class="min-w-0 flex-1"><a href="#" class="font-semibold hover:underline">{{ row.section }}</a> <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ row.designation }}</span> <span class="ml-2 text-muted-foreground">All {{ row.marked[1] }} marked</span></p>
                    <FButton>Close for review</FButton>
                </li>
            </ul>

            <h2 class="mt-10 mb-3 text-[16px] font-semibold">Earlier weeks</h2>
            <ul class="divide-y divide-border border-y border-border">
                <li v-for="group in earlier" :key="group.forum">
                    <a href="#" class="flex items-center gap-4 py-3 hover:bg-muted/50">
                        <span class="w-[220px] font-medium">{{ group.week }}</span>
                        <span class="flex-1 text-muted-foreground tabular-nums">{{ group.summary ?? `${group.rows.filter((row) => row.stage === 'closed').length} of ${group.rows.length} closed · ${group.rows.reduce((sum, row) => sum + row.attended[0], 0)} of ${group.rows.reduce((sum, row) => sum + row.attended[1], 0)} attended` }}</span>
                        <FBadge v-if="group.rows.some((row) => row.stage === 'late')" tone="bad">1 not closed</FBadge>
                        <PhCaretRight class="size-4 text-muted-foreground" aria-hidden="true" />
                    </a>
                </li>
            </ul>
        </div>
    </AppShell>

    <!-- One roll call: the guided week -->
    <AppShell v-else active="rollcall" :crumbs="screen === 'create' ? ['Roll call', week.forum, '2/2/A/1-7'] : screen === 'no-template' ? ['Roll call', week.forum, '1/1/B/1-7'] : ['Roll call', week.forum, section.designation]" :title="screen === 'create' ? '2nd Section, 2nd Platoon' : screen === 'no-template' ? '1st Section, Bravo Company' : `${section.label}, ${section.platoon}`">
        <template #description>{{ week.label }} · {{ step > 1 ? `practice ${practice.date} ${practice.time}` : 'not created yet' }}</template>
        <template #actions><FButton variant="ghost">Switch section <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="grid grid-cols-[220px_minmax(0,1fr)] gap-10">
            <!-- Steps -->
            <nav aria-label="Roll call steps">
                <ol class="space-y-1">
                    <li v-for="item in STEPS" :key="item.n">
                        <a href="#" class="flex gap-3 rounded-md px-2 py-2 hover:bg-muted" :class="item.n === step ? 'bg-muted' : ''" :aria-current="item.n === step ? 'step' : undefined">
                            <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full text-[12px] font-semibold tabular-nums" :class="item.n < step ? 'bg-success/15 text-success' : item.n === step ? 'bg-primary text-primary-foreground' : 'border border-border text-muted-foreground'">
                                <PhCheck v-if="item.n < step" class="size-3.5" weight="bold" aria-label="Done:" /><template v-else>{{ item.n }}</template>
                            </span>
                            <span class="min-w-0">
                                <span class="block" :class="item.n === step ? 'font-semibold' : item.n > step ? 'text-muted-foreground' : ''">{{ item.title }}</span>
                                <span class="block text-[12px] text-muted-foreground">{{ item.sub }}</span>
                            </span>
                        </a>
                    </li>
                </ol>
            </nav>

            <div class="max-w-[760px] min-w-0">
                <!-- 1 Create -->
                <form v-if="screen === 'create'" @submit.prevent>
                    <h2 class="text-[18px] font-semibold">Create this week's roll call</h2>
                    <p class="mt-1 text-muted-foreground">Pick the practice and its topic. Nothing goes to the forum yet.</p>
                    <fieldset class="mt-6">
                        <legend class="mb-2 font-semibold">Practice day</legend>
                        <div class="grid grid-cols-7 gap-2">
                            <label v-for="(day, index) in week.days" :key="day" class="flex h-16 cursor-pointer flex-col items-center justify-center rounded-md border border-input bg-card has-[:checked]:border-foreground has-[:checked]:bg-primary/15 has-[:checked]:font-semibold">
                                <input type="radio" name="day" class="sr-only" :checked="index === 5" />
                                <span class="text-[12px] text-muted-foreground">{{ day.split(' ')[0] }}</span><span class="text-[16px] tabular-nums">{{ day.split(' ')[1] }}</span>
                            </label>
                        </div>
                        <p class="mt-1.5 text-[12px] text-muted-foreground">From the section's slot, Thursdays 20:00Z. Another day moves this week only.</p>
                    </fieldset>
                    <div class="mt-5 grid grid-cols-[140px_minmax(0,1fr)] gap-4">
                        <label class="block"><span class="mb-1.5 block font-semibold">Time (Zulu)</span><input :class="input" value="20:00" /></label>
                        <label class="block"><span class="mb-1.5 block font-semibold">Topic</span><input :class="input" :value="practice.topic" /><span class="mt-1 block text-[12px] text-muted-foreground">{{ practice.topicFrom }}</span></label>
                    </div>
                    <div class="mt-8 flex items-center justify-between border-t border-border pt-4">
                        <a href="#" class="text-muted-foreground underline underline-offset-2">Practice will not take place this week</a>
                        <FButton variant="primary" size="lg">Create roll call</FButton>
                    </div>
                </form>

                <!-- 2 Post, or no template -->
                <template v-else-if="step === 2">
                    <template v-if="screen === 'no-template'">
                        <div class="rounded-md border border-dashed border-border px-8 py-12 text-center">
                            <PhWarning class="mx-auto size-7 text-warning" weight="fill" aria-hidden="true" />
                            <h2 class="mt-3 text-[18px] font-semibold">There is no post to copy yet</h2>
                            <p class="mx-auto mt-1 max-w-[460px] text-muted-foreground">{{ noTemplateCompany }} has no roll call template, so the portal cannot write the forum post. An Admin sets one in Templates; this step fills in on its own once they do.</p>
                            <FButton class="mt-4">Who are the Admins?</FButton>
                        </div>
                        <p class="mt-3 text-[12px] text-muted-foreground">Practice marks do not wait on it: you can mark the section meanwhile.</p>
                    </template>
                    <template v-else>
                        <h2 class="text-[18px] font-semibold">Post the roll call</h2>
                        <p class="mt-1 text-muted-foreground">Copy it, start a thread in the section's roll call forum, then paste the thread link here. The portal never posts for you.</p>
                        <div :class="[panel, 'mt-5']">
                            <div class="flex items-center justify-between border-b border-border px-5 py-2.5">
                                <span class="text-[12px] text-muted-foreground">As the forum will show it</span>
                                <a href="#" class="text-[12px] underline underline-offset-2">Show BBCode</a>
                            </div>
                            <div class="px-5 py-4"><PostPreview :code="bbcode(troopers, { marks: false })" /></div>
                        </div>
                        <FButton variant="primary" size="lg" class="mt-4"><PhCopySimple class="size-4" aria-hidden="true" />Copy the post</FButton>
                        <div class="mt-8 border-t border-border pt-5">
                            <p class="font-semibold">Posted it?</p>
                            <div class="mt-2 flex max-w-[560px] gap-2">
                                <label class="flex h-8 flex-1 items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground"><PhLink class="size-4" aria-hidden="true" /><span class="sr-only">Thread link</span><input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="Paste the thread link" /></label>
                                <FButton>Mark as posted</FButton>
                            </div>
                        </div>
                    </template>
                </template>

                <!-- 3 Sign and mark -->
                <template v-else-if="marking">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-[18px] font-semibold">{{ look.length ? `${look.length} troopers need a look` : rows.length ? 'Everyone is signed and marked' : 'Nobody to mark' }}</h2>
                            <p v-if="screen === 'mark'" class="mt-1 text-muted-foreground">The rest were filled in from the server ({{ practice.capture }}, {{ practice.capturedAt }}). Change any that are wrong.</p>
                            <p v-else-if="screen === 'mark-noprior'" class="mt-1 text-muted-foreground">Nothing was pre-filled: no marks last week, and the server saw nobody. Mark each trooper.</p>
                        </div>
                        <FButton v-if="rows.length" class="shrink-0"><PhCheck class="size-4" aria-hidden="true" />Mark the rest attended</FButton>
                    </div>

                    <div v-if="!rows.length" class="mt-6 rounded-md border border-dashed border-border px-8 py-12 text-center">
                        <PhUsersThree class="mx-auto size-7 text-muted-foreground" aria-hidden="true" />
                        <p class="mt-2 font-semibold">No troopers are placed in this section</p>
                        <p class="mt-1 text-muted-foreground">You can still close the week with no marks.</p>
                        <FButton size="sm" class="mt-3">Open the roster</FButton>
                    </div>

                    <ul v-if="look.length" class="mt-5 space-y-2">
                        <li v-for="trooper in look" :key="trooper.id" :class="[panel, 'flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3']">
                            <div class="min-w-[220px] flex-1">
                                <p class="font-semibold">{{ trooper.rank }} {{ trooper.name }}</p>
                                <p class="text-[12px] text-muted-foreground">
                                    {{ SIGNATURE[trooper.signature].label }}<template v-if="trooper.owesMakeup"> · owes a make-up</template><template v-if="trooper.placement"> · {{ PLACEMENT[trooper.placement] }}</template>
                                </p>
                            </div>
                            <MarkSegment :value="trooper.status" :name="trooper.name" />
                        </li>
                    </ul>

                    <details v-if="settled.length" class="mt-6" :open="screen === 'mark-noprior'">
                        <summary class="flex cursor-pointer list-none items-center gap-2 font-semibold"><PhCaretRight class="size-4 text-muted-foreground" aria-hidden="true" />Already settled <span class="font-normal text-muted-foreground tabular-nums">{{ settled.length }}</span></summary>
                        <ul :class="[panel, 'mt-2 divide-y divide-border']">
                            <li v-for="trooper in settled" :key="trooper.id" class="flex items-center gap-4 px-4 py-2">
                                <span class="flex-1">{{ trooper.rank }} {{ trooper.name }}</span>
                                <MarkSegment :value="trooper.status" :loa="trooper.loa" :name="trooper.name" short />
                                <span class="w-16"><SourceTag :source="trooper.source" :status="trooper.status" /></span>
                            </li>
                        </ul>
                    </details>
                    <div v-if="screen === 'mark'" class="mt-3 flex items-center justify-between">
                        <SourceLegend hints />
                        <a href="#" class="text-[12px] underline underline-offset-2">2 players on the server match nobody</a>
                    </div>

                    <details class="mt-8 border-t border-border pt-4">
                        <summary class="flex cursor-pointer list-none items-center gap-2 font-semibold"><PhCaretRight class="size-4 text-muted-foreground" aria-hidden="true" />The forum post, as it stands <span class="font-normal text-muted-foreground">· follows your marks</span></summary>
                        <div :class="[panel, 'mt-2 px-5 py-4']"><PostPreview :code="bbcode(rows)" /></div>
                    </details>
                </template>

                <!-- 4 Close -->
                <template v-else>
                    <h2 class="text-[18px] font-semibold">Close for review</h2>
                    <p class="mt-1 text-muted-foreground tabular-nums">{{ tally.present }} attended · {{ tally.missed }} not attended · {{ tally.loa }} on LOA. Two things before the report goes out.</p>
                    <ol class="mt-6 space-y-6">
                        <li class="flex gap-4">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full border border-border text-[12px] font-semibold">1</span>
                            <div class="flex-1">
                                <p class="font-semibold">Update the forum post with every mark</p>
                                <div class="mt-2 flex items-center gap-4">
                                    <FButton><PhCopySimple class="size-4" aria-hidden="true" />Copy the post</FButton>
                                    <label class="flex items-center gap-2 text-muted-foreground"><input type="checkbox" class="size-4" disabled />I edited it in the thread</label>
                                </div>
                            </div>
                        </li>
                        <li class="flex gap-4">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full border border-border text-[12px] font-semibold">2</span>
                            <div class="flex-1">
                                <p class="font-semibold">Why did they miss practice?</p>
                                <p class="text-[12px] text-muted-foreground">Goes in the weekly report.</p>
                                <div class="mt-3 space-y-3">
                                    <label v-for="row in reasonsNeeded" :key="row.id" class="block">
                                        <span class="mb-1 block">{{ row.rank }} {{ row.name }} <span class="text-[12px] text-muted-foreground">· {{ row.why }}</span></span>
                                        <input :class="input" :value="row.reason" :aria-invalid="!row.reason" placeholder="Reason, required" />
                                    </label>
                                </div>
                            </div>
                        </li>
                    </ol>
                </template>

                <!-- Back and next -->
                <div v-if="screen !== 'create'" class="mt-10 flex items-center justify-between border-t border-border pt-4">
                    <FButton variant="ghost"><PhArrowLeft class="size-4" aria-hidden="true" />{{ STEPS[step - 2]?.title ?? 'Back' }}</FButton>
                    <FButton v-if="step === 4" variant="primary" size="lg" disabled>Close and send report</FButton>
                    <FButton v-else-if="step === 2" variant="primary" >Next: sign and mark<PhArrowRight class="size-4" aria-hidden="true" /></FButton>
                    <FButton v-else variant="primary">Next: close for review<PhArrowRight class="size-4" aria-hidden="true" /></FButton>
                </div>
                <p v-if="step === 4" class="mt-2 text-right text-[12px] text-muted-foreground">Closing locks signatures and marks. Editing the report reopens it.</p>
            </div>
        </div>
    </AppShell>
</template>
