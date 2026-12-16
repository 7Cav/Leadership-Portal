<script setup>
import { computed } from 'vue';
import { PhArrowLeft, PhArrowRight, PhCaretDown, PhCaretRight, PhCheck, PhCopySimple, PhLink, PhPlus, PhUsersThree, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { input, kbd, panel } from '../foundation/foundation.js';
import Choice from './Choice.vue';
import PostPreview from './PostPreview.vue';
import {
    bbcode,
    counts,
    earlier,
    missingChoice,
    noTemplateCompany,
    PLACEMENT,
    practice,
    reasonsNeeded,
    resolution,
    section,
    SIGN_OPTIONS,
    SP_OPTIONS,
    STAGE,
    template,
    templateBody,
    templateVersions,
    thisWeek,
    thread,
    troopers,
    troopersClosing,
    troopersNoPrior,
    UNREAD_REPLY,
    week,
} from './data.js';

// Epic 3 as picked (7 December 2026): the list of variant C (a rail of weeks beside the week's sections) and the
// guided week of variant B for everything else. Every trooper needs two choices, the roll call signing and the
// attendance at Section Practice (SP): a reply read from the thread or a server pre-fill counts as chosen and can be
// changed, an empty one is outlined and holds the step open. LOA rows are the one exception: both are set from the leave.
const props = defineProps({
    screen: {
        type: String,
        required: true,
        validator: (value) => ['list', 'create', 'post', 'mark', 'mark-noprior', 'mark-empty', 'no-template', 'close', 'templates'].includes(value),
    },
    // For Epic 7, which shows its capture states inside this marking step: other rows (the server unreachable, so no
    // SP pre-fill) and another line under the heading. The #capture slot sits above the rows, #after below them, and
    // #after-name beside each trooper's name.
    rowsOverride: { type: Array, default: null },
    intro: { type: String, default: null },
});

const rows = computed(() => props.rowsOverride ?? ({ 'mark-noprior': troopersNoPrior, 'mark-empty': [], close: troopersClosing })[props.screen] ?? troopers);
const tally = computed(() => counts(rows.value));
const open = computed(() => rows.value.filter(missingChoice));
const settled = computed(() => rows.value.filter((trooper) => !missingChoice(trooper)));
const step = computed(() => ({ create: 1, post: 2, 'no-template': 2, close: 4 })[props.screen] ?? 3);
const sign = (trooper) => (trooper.signature === 'unsigned' ? null : trooper.signature);
const signNote = (trooper) => {
    if (trooper.status === 'loa') return null;
    if (UNREAD_REPLY[trooper.id]) return { text: UNREAD_REPLY[trooper.id], action: 'Read the reply' };
    if (trooper.signature === 'unsigned') return { text: 'No reply in the thread yet' };

    return null;
};

const STEPS = computed(() => [
    { n: 1, title: 'Create', sub: step.value > 1 ? `${practice.date} ${practice.time}` : 'Date and topic' },
    { n: 2, title: 'Post', sub: step.value > 2 ? `Posted ${thread.postedAt.slice(0, 9)}` : 'Copy to the forum' },
    { n: 3, title: 'Sign and mark', sub: step.value === 3 ? (open.value.length ? `${open.value.length} still need a choice` : 'Everyone chosen') : step.value > 3 ? 'Everyone chosen' : 'After posting' },
    { n: 4, title: 'Close for review', sub: 'Sends the weekly report' },
]);

// The list (from variant C).
const weeks = [
    { label: 'This week', range: 'Sat 5 – Fri 11 Dec', note: '5 need action', tone: 'warn', active: true },
    ...earlier.map((group) => ({ label: group.forum, range: group.week, note: group.rows.some((row) => row.stage === 'late') ? '1 not closed' : 'All closed', tone: group.rows.some((row) => row.stage === 'late') ? 'bad' : null })),
];
const bar = (pair) => (pair ? Math.round((pair[0] / pair[1]) * 100) : 0);
const grid = 'grid grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_120px_120px_170px] gap-4';
// Fixed columns as wide as each control at its widest (a bold, chosen segment), so every row lines up and the
// required outline hugs the control; the name column takes the rest.
const rowGrid = 'grid grid-cols-[minmax(160px,1fr)_332px_322px] items-center gap-x-5';
</script>

<template>
    <!-- Admin: the company's roll call template (3.5, 3.6), from variant B -->
    <AppShell v-if="screen === 'templates'" active="templates" :crumbs="['Administration', 'Templates']" title="Roll call template" description="One template per company. Every section below it posts with it.">
        <template #actions><FButton>Alpha Company <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="max-w-[880px]">
            <section :class="panel" aria-labelledby="tpl">
                <header class="flex items-center justify-between gap-3 border-b border-border px-5 py-3">
                    <div>
                        <h2 id="tpl" class="font-semibold">{{ template.name }}</h2>
                        <p class="text-caption text-muted-foreground">Version {{ template.version }}, active since {{ template.activatedAt }}</p>
                    </div>
                    <div class="flex gap-1 rounded-md bg-muted p-0.5" role="tablist" aria-label="View">
                        <button type="button" role="tab" aria-selected="true" class="h-7 rounded bg-card px-3 font-medium shadow-[0_0_0_1px_var(--border)]">Edit</button>
                        <button type="button" role="tab" aria-selected="false" class="h-7 rounded px-3 text-muted-foreground">Preview</button>
                    </div>
                </header>
                <textarea class="block h-[260px] w-full resize-none bg-card px-5 py-4 font-mono text-caption leading-5 outline-none" :value="templateBody" aria-label="Template" spellcheck="false" />
                <footer class="flex items-end gap-3 border-t border-border px-5 py-4">
                    <label class="block flex-1">
                        <span class="mb-1.5 block font-semibold">Reason for the change <span class="font-normal text-muted-foreground">(kept in the audit log)</span></span>
                        <input :class="input" placeholder="What changes for the sections?" />
                    </label>
                    <FButton variant="primary" disabled>Save as version 5</FButton>
                </footer>
            </section>
            <p class="mt-2 text-caption text-muted-foreground"><a href="#" class="underline underline-offset-2">Template codes</a> · Saving never changes an earlier version.</p>

            <div class="mt-8 grid grid-cols-2 gap-8">
                <section aria-labelledby="versions">
                    <h2 id="versions" class="mb-3 text-section font-semibold">Versions</h2>
                    <ol class="relative space-y-4 border-l border-border pl-5">
                        <li v-for="version in templateVersions" :key="version.version" class="relative">
                            <span class="absolute top-1.5 -left-[25px] size-2.5 rounded-full border-2 border-card" :class="version.active ? 'bg-primary' : 'bg-border'" aria-hidden="true" />
                            <p class="flex items-center gap-2"><span class="font-semibold">Version {{ version.version }}</span><FBadge v-if="version.active" tone="good">Active</FBadge><a v-else href="#" class="ml-auto text-caption underline underline-offset-2">Make active</a></p>
                            <p class="text-muted-foreground">{{ version.reason }}</p>
                            <p class="text-caption text-muted-foreground">{{ version.at }} · {{ version.by }}</p>
                        </li>
                    </ol>
                </section>
                <section aria-labelledby="usedby">
                    <h2 id="usedby" class="mb-3 text-section font-semibold">Who posts with it</h2>
                    <ul class="space-y-2">
                        <li v-for="unit in resolution" :key="unit.unit" class="flex items-baseline gap-2" :style="{ paddingLeft: `${unit.depth * 18}px` }">
                            <span :class="unit.depth === 0 ? 'font-semibold' : ''">{{ unit.unit }}</span>
                            <span class="text-caption text-muted-foreground">{{ unit.own ? 'its own' : 'from Alpha Company' }}</span>
                        </li>
                    </ul>
                    <p class="mt-3 text-caption text-muted-foreground">Units below a company have no template of their own; they always use their company's active version.</p>
                </section>
            </div>
        </div>
    </AppShell>

    <!-- The list (from variant C): weeks on the left, the week's sections on the right -->
    <AppShell v-else-if="screen === 'list'" active="rollcall" :crumbs="['Roll call']" title="Roll call">
        <template #description>{{ week.range }} · threads close {{ week.closes }}</template>
        <template #actions><FButton variant="primary"><PhPlus class="size-4" aria-hidden="true" />New roll call <kbd :class="[kbd, 'ml-1 border-primary-foreground/20 bg-transparent text-primary-foreground/70']">N</kbd></FButton></template>

        <div class="grid grid-cols-[240px_minmax(0,1fr)] gap-5">
            <nav :class="[panel, 'self-start']" aria-label="Weeks">
                <ul class="py-1">
                    <li v-for="item in weeks" :key="item.label">
                        <a href="#" class="relative block px-4 py-2.5 hover:bg-muted/60" :class="item.active ? 'bg-muted before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-r before:bg-primary' : ''" :aria-current="item.active ? 'page' : undefined">
                            <span class="flex items-center justify-between gap-2"><span :class="item.active ? 'font-semibold' : ''">{{ item.label }}</span><span class="text-caption" :class="item.tone === 'bad' ? 'text-destructive' : item.tone === 'warn' ? 'text-warning' : 'text-muted-foreground'">{{ item.note }}</span></span>
                            <span class="block text-caption text-muted-foreground">{{ item.range }}</span>
                        </a>
                    </li>
                </ul>
            </nav>

            <div :class="panel">
                <div :class="[grid, 'border-b border-border bg-muted px-4 py-2.5 text-caption font-semibold text-muted-foreground']">
                    <span>Section</span><span>Practice</span><span>Signed</span><span>SP marked</span><span>Stage</span>
                </div>
                <template v-for="platoon in ['1st Platoon', '2nd Platoon']" :key="platoon">
                    <p class="border-b border-border px-4 pt-3 pb-1.5 text-caption font-semibold text-muted-foreground">{{ platoon }}</p>
                    <a v-for="row in thisWeek.filter((item) => item.platoon === platoon)" :key="row.id" href="#" :class="[grid, 'items-center border-b border-border px-4 py-2.5 last:border-b-0 hover:bg-muted/50']">
                        <span class="min-w-0"><span class="font-medium">{{ row.section }}</span><span class="ml-2 font-mono text-caption text-muted-foreground">{{ row.designation }}</span><span class="block truncate text-caption text-muted-foreground">{{ row.leader }}</span></span>
                        <span class="tabular-nums">{{ row.practice }}</span>
                        <span v-for="(pair, index) in [row.signed, row.marked]" :key="index" class="flex items-center gap-2 text-caption tabular-nums">
                            <template v-if="pair"><span class="h-1.5 w-12 overflow-hidden rounded-full bg-muted"><span class="block h-full bg-foreground/60" :style="{ width: `${bar(pair)}%` }" /></span>{{ pair[0] }}/{{ pair[1] }}</template>
                            <span v-else class="text-muted-foreground">–</span>
                        </span>
                        <span><FBadge :tone="STAGE[row.stage].tone">{{ STAGE[row.stage].label }}</FBadge></span>
                    </a>
                </template>
            </div>
        </div>
    </AppShell>

    <!-- One roll call: the guided week (from variant B) -->
    <AppShell
        v-else
        active="rollcall"
        :crumbs="screen === 'create' ? ['Roll call', week.forum, '2/2/A/1-7'] : screen === 'no-template' ? ['Roll call', week.forum, '1/1/B/1-7'] : ['Roll call', week.forum, section.designation]"
        :title="screen === 'create' ? '2nd Section, 2nd Platoon' : screen === 'no-template' ? '1st Section, Bravo Company' : `${section.label}, ${section.platoon}`"
    >
        <template #description>{{ week.label }} · {{ step > 1 ? `practice ${practice.date} ${practice.time}` : 'not created yet' }}</template>
        <template #actions><FButton variant="ghost">Switch section <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="grid grid-cols-[200px_minmax(0,1fr)] gap-8">
            <nav aria-label="Roll call steps">
                <ol class="space-y-1">
                    <li v-for="item in STEPS" :key="item.n">
                        <a href="#" class="flex gap-3 rounded-md px-2 py-2 hover:bg-muted" :class="item.n === step ? 'bg-muted' : ''" :aria-current="item.n === step ? 'step' : undefined">
                            <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full text-caption font-semibold tabular-nums" :class="item.n < step ? 'bg-success/15 text-success' : item.n === step ? 'bg-primary text-primary-foreground' : 'border border-border text-muted-foreground'">
                                <PhCheck v-if="item.n < step" class="size-3.5" weight="bold" aria-label="Done:" /><template v-else>{{ item.n }}</template>
                            </span>
                            <span class="min-w-0">
                                <span class="block" :class="item.n === step ? 'font-semibold' : item.n > step ? 'text-muted-foreground' : ''">{{ item.title }}</span>
                                <span class="block text-caption text-muted-foreground">{{ item.sub }}</span>
                            </span>
                        </a>
                    </li>
                </ol>
            </nav>

            <div class="min-w-0" :class="step === 3 ? '' : 'max-w-[760px]'">
                <!-- 1 Create -->
                <form v-if="screen === 'create'" @submit.prevent>
                    <h2 class="text-heading font-semibold">Create this week's roll call</h2>
                    <p class="mt-1 text-muted-foreground">Pick the practice and its topic. Nothing goes to the forum yet.</p>
                    <fieldset class="mt-6">
                        <legend class="mb-2 font-semibold">Practice day</legend>
                        <div class="grid grid-cols-7 gap-2">
                            <label v-for="(day, index) in week.days" :key="day" class="flex h-16 cursor-pointer flex-col items-center justify-center rounded-md border border-input bg-card has-[:checked]:border-foreground has-[:checked]:bg-primary/15 has-[:checked]:font-semibold">
                                <input type="radio" name="day" class="sr-only" :checked="index === 5" />
                                <span class="text-caption text-muted-foreground">{{ day.split(' ')[0] }}</span><span class="text-section tabular-nums">{{ day.split(' ')[1] }}</span>
                            </label>
                        </div>
                        <p class="mt-1.5 text-caption text-muted-foreground">From the section's slot, Thursdays 20:00Z. Another day moves this week only.</p>
                    </fieldset>
                    <div class="mt-5 grid grid-cols-[140px_minmax(0,1fr)] gap-4">
                        <label class="block"><span class="mb-1.5 block font-semibold">Time (Zulu)</span><input :class="input" value="20:00" /></label>
                        <label class="block"><span class="mb-1.5 block font-semibold">Topic</span><input :class="input" :value="practice.topic" /><span class="mt-1 block text-caption text-muted-foreground">{{ practice.topicFrom }}</span></label>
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
                            <h2 class="mt-3 text-heading font-semibold">There is no post to copy yet</h2>
                            <p class="mx-auto mt-1 max-w-[460px] text-muted-foreground">{{ noTemplateCompany }} has no roll call template, so the portal cannot write the forum post. An Admin sets one in Templates; this step fills in on its own once they do.</p>
                            <FButton class="mt-4">Who are the Admins?</FButton>
                        </div>
                        <p class="mt-3 text-caption text-muted-foreground">SP marks do not wait on it: you can mark the section meanwhile.</p>
                    </template>
                    <template v-else>
                        <h2 class="text-heading font-semibold">Post the roll call</h2>
                        <p class="mt-1 text-muted-foreground">Copy it, start a thread in the section's roll call forum, then paste the thread link here. The portal never posts for you.</p>
                        <div :class="[panel, 'mt-5']">
                            <div class="flex items-center justify-between border-b border-border px-5 py-2.5">
                                <span class="text-caption text-muted-foreground">As the forum will show it</span>
                                <a href="#" class="text-caption underline underline-offset-2">Show BBCode</a>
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

                <!-- 3 Sign and mark: two required choices per trooper -->
                <template v-else-if="step === 3">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-heading font-semibold">{{ !rows.length ? 'Nobody to sign or mark' : open.length ? `${open.length} troopers still need a choice` : 'Everyone has a signing and an SP mark' }}</h2>
                            <p v-if="intro" class="mt-1 text-muted-foreground">{{ intro }}</p>
                            <p v-else-if="screen === 'mark'" class="mt-1 text-muted-foreground">Each trooper needs a roll call signing and an attendance at SP. Signings are read from the replies in the thread and SP from the server ({{ practice.capture }}, {{ practice.capturedAt }}); change any that are wrong.</p>
                            <p v-else-if="screen === 'mark-noprior'" class="mt-1 text-muted-foreground">Nothing was pre-filled: no marks last week, and the server saw nobody. Choose a signing and an SP mark for each trooper.</p>
                        </div>
                        <FButton v-if="rows.length" class="shrink-0"><PhCheck class="size-4" aria-hidden="true" />Mark the rest attended at SP</FButton>
                    </div>

                    <slot name="capture" />

                    <div v-if="!rows.length" class="mt-6 rounded-md border border-dashed border-border px-8 py-12 text-center">
                        <PhUsersThree class="mx-auto size-7 text-muted-foreground" aria-hidden="true" />
                        <p class="mt-2 font-semibold">No troopers are placed in this section</p>
                        <p class="mt-1 text-muted-foreground">You can still close the week with no marks.</p>
                        <FButton size="sm" class="mt-3">Open the roster</FButton>
                    </div>

                    <template v-else>
                        <div :class="[rowGrid, 'mt-6 px-5 pb-2 text-caption font-semibold text-muted-foreground']">
                            <span>Trooper</span><span>Roll call signing</span><span>Attendance (SP)</span>
                        </div>

                        <ul v-if="open.length" :class="[panel, 'divide-y divide-border']" aria-label="Still need a choice">
                            <li v-for="trooper in open" :key="trooper.id" :class="[rowGrid, 'gap-y-1.5 px-5 py-3.5']">
                                <div class="min-w-0">
                                    <p class="flex items-center gap-1.5 font-semibold"><span class="truncate">{{ trooper.rank }} {{ trooper.name }}</span><slot name="after-name" :trooper="trooper" /></p>
                                    <p v-if="trooper.owesMakeup || trooper.placement" class="truncate text-caption text-muted-foreground">{{ trooper.owesMakeup ? 'Owes a make-up' : PLACEMENT[trooper.placement] }}</p>
                                </div>
                                <Choice :options="SIGN_OPTIONS" :value="sign(trooper)" :label="`Roll call signing for ${trooper.name}`" />
                                <Choice :options="SP_OPTIONS" :value="trooper.status" :label="`Attendance at SP for ${trooper.name}`" />
                                <p v-if="signNote(trooper)" class="col-span-3 text-caption text-muted-foreground">
                                    {{ signNote(trooper).text }}<template v-if="signNote(trooper).action"> · <a href="#" class="text-foreground underline underline-offset-2">{{ signNote(trooper).action }}</a></template>
                                </p>
                            </li>
                        </ul>

                        <details v-if="settled.length" class="mt-5" :open="screen === 'mark-noprior'">
                            <summary class="flex cursor-pointer list-none items-center gap-2 font-semibold"><PhCaretRight class="size-4 text-muted-foreground" aria-hidden="true" />Both chosen <span class="font-normal text-muted-foreground tabular-nums">{{ settled.length }}</span></summary>
                            <ul :class="[panel, 'mt-2 divide-y divide-border']">
                                <li v-for="trooper in settled" :key="trooper.id" :class="[rowGrid, 'px-5 py-2.5']">
                                    <span class="flex min-w-0 items-center gap-1.5"><span class="truncate">{{ trooper.rank }} {{ trooper.name }}</span><slot name="after-name" :trooper="trooper" /></span>
                                    <template v-if="trooper.loa">
                                        <span class="col-span-2"><Choice :options="SP_OPTIONS" :locked="`${trooper.loa} · signing and SP set from the leave`" label="" /></span>
                                    </template>
                                    <template v-else>
                                        <Choice :options="SIGN_OPTIONS" :value="sign(trooper)" :label="`Roll call signing for ${trooper.name}`" />
                                        <Choice :options="SP_OPTIONS" :value="trooper.status" :label="`Attendance at SP for ${trooper.name}`" />
                                    </template>
                                </li>
                            </ul>
                        </details>

                        <p v-if="screen === 'mark' && !$slots.after" class="mt-3 text-right"><a href="#" class="text-caption underline underline-offset-2">2 players on the server match nobody</a></p>
                        <slot name="after" />
                    </template>
                </template>

                <!-- 4 Close -->
                <template v-else>
                    <h2 class="text-heading font-semibold">Close for review</h2>
                    <p class="mt-1 text-muted-foreground tabular-nums">{{ tally.present }} attended · {{ tally.missed }} not attended · {{ tally.loa }} on LOA. Two things before the report goes out.</p>
                    <ol class="mt-6 space-y-6">
                        <li class="flex gap-4">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full border border-border text-caption font-semibold">1</span>
                            <div class="flex-1">
                                <p class="font-semibold">Update the forum post with every mark</p>
                                <div class="mt-2 flex items-center gap-4">
                                    <FButton><PhCopySimple class="size-4" aria-hidden="true" />Copy the post</FButton>
                                    <label class="flex items-center gap-2 text-muted-foreground"><input type="checkbox" class="size-4" disabled />I edited it in the thread</label>
                                </div>
                            </div>
                        </li>
                        <li class="flex gap-4">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full border border-border text-caption font-semibold">2</span>
                            <div class="flex-1">
                                <p class="font-semibold">Why did they miss practice?</p>
                                <p class="text-caption text-muted-foreground">Goes in the weekly report.</p>
                                <div class="mt-3 space-y-3">
                                    <label v-for="row in reasonsNeeded" :key="row.id" class="block">
                                        <span class="mb-1 block">{{ row.rank }} {{ row.name }} <span class="text-caption text-muted-foreground">· {{ row.why }}</span></span>
                                        <input :class="input" :value="row.reason" :aria-invalid="!row.reason" placeholder="Reason, required" />
                                    </label>
                                </div>
                            </div>
                        </li>
                    </ol>
                </template>

                <!-- Back and next -->
                <div v-if="screen !== 'create'" class="mt-10 flex items-center justify-between gap-4 border-t border-border pt-4">
                    <FButton variant="ghost"><PhArrowLeft class="size-4" aria-hidden="true" />{{ STEPS[step - 2]?.title ?? 'Back' }}</FButton>
                    <div class="flex items-center gap-3">
                        <span v-if="step === 3 && open.length" class="text-caption text-muted-foreground">Choose a signing and an SP mark for {{ open.length }} more first</span>
                        <FButton v-if="step === 4" variant="primary" size="lg" disabled>Close and send report</FButton>
                        <FButton v-else-if="step === 2" variant="primary">Next: sign and mark<PhArrowRight class="size-4" aria-hidden="true" /></FButton>
                        <FButton v-else variant="primary" :disabled="open.length > 0">Next: close for review<PhArrowRight class="size-4" aria-hidden="true" /></FButton>
                    </div>
                </div>
                <p v-if="step === 4" class="mt-2 text-right text-caption text-muted-foreground">Closing locks signatures and marks. Editing the report reopens it.</p>
            </div>
        </div>
    </AppShell>
</template>
