<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhCheck, PhCopySimple, PhKeyboard, PhLink, PhPlus, PhUsersThree, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { floating, input, kbd, panel, select } from '../foundation/foundation.js';
import MarkSegment from './MarkSegment.vue';
import PostPreview from './PostPreview.vue';
import SourceLegend from './SourceLegend.vue';
import SourceTag from './SourceTag.vue';
import WeekStrip from './WeekStrip.vue';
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
    STAGE,
    template,
    templateBody,
    templateVersions,
    thisWeek,
    thread,
    troopers,
    troopersClosing,
    troopersNoPrior,
    unmatched,
    week,
} from './data.js';

// Epic 3, variant C "Split workspace": what you mark is what you post. The list is a rail of weeks beside the selected
// week's sections. A roll call is two panes that never leave the screen: the marks on the left, the forum post on the
// right, re-rendered on every mark, with one primary button in the header that names the next step. Built for the
// keyboard: J and K move, 1 to 4 set the mark. Creating is a short dialog over the list.
const props = defineProps({
    screen: {
        type: String,
        required: true,
        validator: (value) => ['list', 'create', 'post', 'mark', 'mark-noprior', 'mark-empty', 'no-template', 'close', 'templates'].includes(value),
    },
});

const onList = computed(() => props.screen === 'list' || props.screen === 'create');
const rows = computed(() => ({ 'mark-noprior': troopersNoPrior, 'mark-empty': [], close: troopersClosing, post: troopers.map((trooper) => ({ ...trooper, status: trooper.status === 'loa' ? 'loa' : null, source: null, signature: 'unsigned' })) })[props.screen] ?? troopers);
const tally = computed(() => counts(rows.value));
const look = computed(() => needsLook(rows.value));
const noTemplate = computed(() => props.screen === 'no-template');
const stage = computed(() => ({ post: 1, 'no-template': 1, close: 3 })[props.screen] ?? 2);
const PATH = ['Create', 'Post', 'Sign and mark', 'Close'];
const focused = 5;

const weeks = [
    { label: 'This week', range: 'Sat 5 – Fri 11 Dec', note: '5 need action', tone: 'warn', active: true },
    ...earlier.map((group) => ({ label: group.forum, range: group.week, note: group.rows.some((row) => row.stage === 'late') ? '1 not closed' : 'All closed', tone: group.rows.some((row) => row.stage === 'late') ? 'bad' : null })),
];
const bar = (pair) => (pair ? Math.round((pair[0] / pair[1]) * 100) : 0);
</script>

<template>
    <!-- Admin: the company's roll call template (3.5, 3.6) -->
    <AppShell v-if="screen === 'templates'" active="templates" :crumbs="['Administration', 'Templates', 'Alpha Company']" title="Alpha Company roll call">
        <template #description>Used by every section of Alpha Company · version {{ template.version }} active</template>
        <template #actions>
            <FButton>Version 4 (active) <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
            <FButton variant="primary" disabled>Save as version 5</FButton>
        </template>

        <div class="grid h-[440px] grid-cols-2 overflow-hidden rounded-md border border-border bg-card">
            <section class="flex flex-col border-r border-border" aria-labelledby="tpl-src">
                <header class="flex h-10 items-center justify-between border-b border-border px-4">
                    <h2 id="tpl-src" class="font-semibold">Template</h2>
                    <a href="#" class="text-[12px] underline underline-offset-2">Codes</a>
                </header>
                <textarea class="block flex-1 resize-none bg-card px-4 py-3 font-mono text-[12.5px] leading-5 outline-none" :value="templateBody" aria-label="Template" spellcheck="false" />
            </section>
            <section class="flex flex-col" aria-labelledby="tpl-prev">
                <header class="flex h-10 items-center justify-between border-b border-border px-4">
                    <h2 id="tpl-prev" class="font-semibold">Forum preview</h2>
                    <select :class="[select, 'h-7 w-auto text-[12px]']" aria-label="Fill the preview with"><option>2nd Section · this week</option></select>
                </header>
                <div class="flex-1 overflow-auto px-4 py-3"><PostPreview :code="bbcode(troopers)" /></div>
            </section>
        </div>
        <div class="mt-3 flex items-center gap-3">
            <input :class="[input, 'max-w-[520px]']" placeholder="Reason for the change, kept in the audit log" aria-label="Reason for the change" />
            <span class="text-[12px] text-muted-foreground">Saving makes version 5 and leaves version 4 as it is.</span>
        </div>

        <div class="mt-8 grid grid-cols-[minmax(0,1fr)_320px] gap-8">
            <section aria-labelledby="versions">
                <h2 id="versions" class="mb-3 text-[16px] font-semibold">Versions</h2>
                <ul :class="[panel, 'divide-y divide-border']">
                    <li v-for="version in templateVersions" :key="version.version" class="grid grid-cols-[48px_minmax(0,1fr)_auto] items-center gap-3 px-4 py-2.5">
                        <span class="font-mono text-[13px]">v{{ version.version }}</span>
                        <span class="min-w-0"><span class="block truncate">{{ version.reason }}</span><span class="block text-[12px] text-muted-foreground">{{ version.at }} · {{ version.by }}</span></span>
                        <FBadge v-if="version.active" tone="good">Active</FBadge>
                        <FButton v-else size="sm" variant="ghost">Make active</FButton>
                    </li>
                </ul>
            </section>
            <section aria-labelledby="usedby">
                <h2 id="usedby" class="mb-3 text-[16px] font-semibold">Resolves for</h2>
                <ul class="font-mono text-[13px]">
                    <li v-for="unit in resolution" :key="unit.unit" class="flex justify-between gap-2 py-1" :style="{ paddingLeft: `${unit.depth * 16}px` }">
                        <span class="font-sans" :class="unit.depth === 0 ? 'font-semibold' : ''">{{ unit.unit }}</span>
                        <span class="text-muted-foreground">{{ unit.own ? 'own v4' : '↑ company' }}</span>
                    </li>
                </ul>
            </section>
        </div>
    </AppShell>

    <!-- The list: weeks on the left, the week's sections on the right -->
    <AppShell v-else-if="onList" active="rollcall" :crumbs="['Roll call']" title="Roll call">
        <template #description>{{ week.range }} · threads close {{ week.closes }}</template>
        <template #actions><FButton variant="primary"><PhPlus class="size-4" aria-hidden="true" />New roll call <kbd :class="[kbd, 'ml-1 border-primary-foreground/20 bg-transparent text-primary-foreground/70']">N</kbd></FButton></template>

        <div class="grid grid-cols-[240px_minmax(0,1fr)] gap-5">
            <nav :class="[panel, 'self-start']" aria-label="Weeks">
                <ul class="py-1">
                    <li v-for="item in weeks" :key="item.label">
                        <a href="#" class="relative block px-4 py-2.5 hover:bg-muted/60" :class="item.active ? 'bg-muted before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-r before:bg-primary' : ''" :aria-current="item.active ? 'page' : undefined">
                            <span class="flex items-center justify-between gap-2"><span :class="item.active ? 'font-semibold' : ''">{{ item.label }}</span><span class="text-[12px]" :class="item.tone === 'bad' ? 'text-destructive' : item.tone === 'warn' ? 'text-warning' : 'text-muted-foreground'">{{ item.note }}</span></span>
                            <span class="block text-[12px] text-muted-foreground">{{ item.range }}</span>
                        </a>
                    </li>
                </ul>
            </nav>

            <div :class="panel">
                <div class="grid grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_120px_120px_170px] gap-4 border-b border-border bg-muted px-4 py-2.5 text-[12px] font-semibold text-muted-foreground">
                    <span>Section</span><span>Practice</span><span>Signed</span><span>Marked</span><span>Stage</span>
                </div>
                <template v-for="platoon in ['1st Platoon', '2nd Platoon']" :key="platoon">
                    <p class="border-b border-border px-4 pt-3 pb-1.5 text-[12px] font-semibold text-muted-foreground">{{ platoon }}</p>
                    <a v-for="row in thisWeek.filter((item) => item.platoon === platoon)" :key="row.id" href="#" class="grid grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_120px_120px_170px] items-center gap-4 border-b border-border px-4 py-2.5 last:border-b-0 hover:bg-muted/50">
                        <span class="min-w-0"><span class="font-medium">{{ row.section }}</span><span class="ml-2 font-mono text-[12px] text-muted-foreground">{{ row.designation }}</span><span class="block truncate text-[12px] text-muted-foreground">{{ row.leader }}</span></span>
                        <span class="tabular-nums">{{ row.practice }}</span>
                        <span v-for="pair in [row.signed, row.marked]" :key="String(pair)" class="flex items-center gap-2 text-[12px] tabular-nums">
                            <template v-if="pair"><span class="h-1.5 w-12 overflow-hidden rounded-full bg-muted"><span class="block h-full bg-foreground/60" :style="{ width: `${bar(pair)}%` }" /></span>{{ pair[0] }}/{{ pair[1] }}</template>
                            <span v-else class="text-muted-foreground">–</span>
                        </span>
                        <span><FBadge :tone="STAGE[row.stage].tone">{{ STAGE[row.stage].label }}</FBadge></span>
                    </a>
                </template>
            </div>
        </div>

        <!-- New roll call dialog -->
        <div v-if="screen === 'create'" class="fixed inset-0 z-30 grid place-items-center bg-foreground/20 p-6">
            <form :class="[floating, 'w-full max-w-[520px]']" role="dialog" aria-modal="true" aria-labelledby="new-title" @submit.prevent>
                <div class="flex items-start justify-between gap-3 px-6 pt-5">
                    <div>
                        <h2 id="new-title" class="text-[18px] font-semibold">New roll call</h2>
                        <p class="mt-0.5 text-muted-foreground">{{ week.range }}</p>
                    </div>
                    <button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </div>
                <div class="grid grid-cols-2 gap-4 px-6 py-5">
                    <label class="col-span-2 block"><span class="mb-1.5 block font-semibold">Section</span><select :class="select"><option>2nd Section · 2/2/A/1-7 (no roll call yet)</option></select></label>
                    <label class="block"><span class="mb-1.5 block font-semibold">Practice day</span><select :class="select"><option v-for="(day, index) in week.days" :key="day" :selected="index === 5">{{ day }} Dec{{ index === 5 ? ' · slot' : '' }}</option></select></label>
                    <label class="block"><span class="mb-1.5 block font-semibold">Time (Zulu)</span><input :class="input" value="20:00" /></label>
                    <label class="col-span-2 block"><span class="mb-1.5 block font-semibold">Topic</span><input :class="input" :value="practice.topic" /><span class="mt-1 block text-[12px] text-muted-foreground">{{ practice.topicFrom }}</span></label>
                    <label class="col-span-2 flex items-center gap-2"><input type="checkbox" class="size-4" />Practice will not take place this week</label>
                </div>
                <div class="flex items-center justify-between gap-2 border-t border-border px-6 py-3">
                    <span class="text-[12px] text-muted-foreground">Nothing is posted to the forum.</span>
                    <div class="flex gap-2"><FButton variant="ghost">Cancel</FButton><FButton variant="primary">Create</FButton></div>
                </div>
            </form>
        </div>
    </AppShell>

    <!-- One roll call: marks and post, side by side -->
    <AppShell v-else active="rollcall" :crumbs="noTemplate ? ['Roll call', week.forum, '1/1/B/1-7'] : ['Roll call', week.forum, section.designation]" :title="noTemplate ? '1/1/B/1-7 · 1st Section' : `${section.designation} · ${section.label}`">
        <template #description>
            <span class="inline-flex items-center gap-2 align-middle">
                <span class="inline-flex overflow-hidden rounded-full border border-border" aria-label="Stage">
                    <span v-for="(item, index) in PATH" :key="item" class="h-[22px] px-2.5 text-[12px] leading-[22px]" :class="[index > 0 ? 'border-l border-border' : '', index === stage ? 'bg-primary/20 font-semibold text-foreground' : index < stage ? 'text-foreground' : 'text-muted-foreground']" :aria-current="index === stage ? 'step' : undefined"><template v-if="index < stage"><PhCheck class="mr-1 -mt-px inline size-3 text-success" weight="bold" aria-hidden="true" /><span class="sr-only">Done: </span></template>{{ item }}</span>
                </span>
                <span class="tabular-nums">{{ practice.date }} {{ practice.time }} · {{ practice.topic }}</span>
            </span>
        </template>
        <template #actions>
            <FButton>Section <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
            <FButton v-if="stage === 1" variant="primary" :disabled="noTemplate"><PhCopySimple class="size-4" aria-hidden="true" />Copy post</FButton>
            <FButton v-else-if="screen === 'close'" variant="primary" disabled>Close and send report</FButton>
            <FButton v-else variant="primary">Close for review</FButton>
        </template>

        <div class="grid grid-cols-[minmax(0,1fr)_400px] gap-5">
            <!-- Left: the marks -->
            <section aria-labelledby="marks" class="min-w-0">
                <div class="mb-2 flex items-center gap-3">
                    <h2 id="marks" class="font-semibold">{{ screen === 'post' ? 'On the roll call' : 'Marks' }}</h2>
                    <span class="text-[12px] text-muted-foreground tabular-nums">{{ tally.signed }}/{{ tally.total }} signed · {{ tally.marked }}/{{ tally.counted }} marked<template v-if="look.length && screen !== 'post'"> · <span class="font-semibold text-warning">{{ look.length }} open</span></template></span>
                    <div class="ml-auto flex items-center gap-2">
                        <SourceLegend v-if="screen === 'mark' || screen === 'close'" />
                        <FButton v-if="screen !== 'post' && screen !== 'close'" size="sm" :disabled="!rows.length">Mark all attended</FButton>
                    </div>
                </div>

                <FNotice v-if="screen === 'mark-noprior'" tone="warning" title="Nothing pre-filled" class="mb-2">No marks last week and nobody seen on the server. Use 1 to 4 to mark as you go.</FNotice>
                <FNotice v-if="screen === 'post'" tone="info" title="Signatures and marks open once the thread is posted" class="mb-2">Copy the post on the right into a new thread, then paste its link below the preview.</FNotice>

                <div :class="panel">
                    <div v-if="!rows.length" class="px-6 py-14 text-center">
                        <PhUsersThree class="mx-auto size-6 text-muted-foreground" aria-hidden="true" />
                        <p class="mt-2 font-semibold">No troopers placed in this section</p>
                        <p class="mt-1 text-muted-foreground">The roll call can close with no marks.</p>
                        <FButton size="sm" class="mt-3">Open the roster</FButton>
                    </div>
                    <div
                        v-for="(trooper, index) in rows"
                        :key="trooper.id"
                        class="grid grid-cols-[minmax(0,1fr)_auto_64px] items-center gap-3 border-b border-border px-3 py-2 last:border-b-0"
                        :class="screen === 'mark' && index === focused - 1 ? 'bg-primary/8 shadow-[inset_3px_0_0_var(--primary)]' : look.includes(trooper) && screen !== 'post' ? 'bg-warning/5' : ''"
                    >
                        <div class="min-w-0">
                            <p class="truncate"><span class="mr-1 text-[12px] text-muted-foreground">{{ trooper.rank }}</span><span class="font-medium">{{ trooper.name }}</span><span v-if="trooper.role" class="ml-1 text-[12px] text-muted-foreground">{{ trooper.role }}</span></p>
                            <p class="flex items-center gap-2 text-[12px] text-muted-foreground">
                                <span :class="trooper.signature === 'unsigned' && screen !== 'post' ? 'text-warning' : trooper.signature === 'cannot_attend' ? 'text-destructive' : ''">{{ SIGNATURE[trooper.signature].label }}</span>
                                <span v-if="trooper.owesMakeup" class="text-info">owes a make-up</span>
                                <span v-if="trooper.placement">{{ PLACEMENT[trooper.placement] }}</span>
                                <WeekStrip :history="trooper.history" />
                            </p>
                        </div>
                        <MarkSegment :value="trooper.status" :loa="trooper.loa" :name="trooper.name" short :disabled="screen === 'post' || screen === 'close'" />
                        <SourceTag :source="trooper.source" :status="trooper.status" />
                    </div>
                </div>

                <div v-if="screen === 'mark'" class="mt-2 flex items-center justify-between text-[12px] text-muted-foreground">
                    <span class="flex items-center gap-1.5"><PhKeyboard class="size-4" aria-hidden="true" /><kbd :class="kbd">J</kbd><kbd :class="kbd">K</kbd> move · <kbd :class="kbd">1</kbd>–<kbd :class="kbd">4</kbd> mark · <kbd :class="kbd">A</kbd> mark all</span>
                    <a href="#" class="underline underline-offset-2">{{ unmatched.length }} unmatched players on the server</a>
                </div>

                <!-- Close: reasons -->
                <section v-if="screen === 'close'" :class="[panel, 'mt-4 p-4']" aria-labelledby="reasons">
                    <h2 id="reasons" class="font-semibold">Reasons for the report</h2>
                    <p class="text-[12px] text-muted-foreground">Everyone who missed practice with no make-up.</p>
                    <div class="mt-3 space-y-2">
                        <label v-for="row in reasonsNeeded" :key="row.id" class="grid grid-cols-[170px_minmax(0,1fr)] items-center gap-3">
                            <span>{{ row.rank }} {{ row.name }}<span class="block text-[12px] text-muted-foreground">{{ row.why }}</span></span>
                            <input :class="input" :value="row.reason" :aria-invalid="!row.reason" placeholder="Reason, required" />
                        </label>
                    </div>
                </section>
            </section>

            <!-- Right: the forum post, always in view -->
            <aside class="sticky top-4 self-start" aria-labelledby="post">
                <div :class="panel">
                    <header class="flex items-center justify-between border-b border-border px-4 py-2.5">
                        <h2 id="post" class="font-semibold">Forum post</h2>
                        <div class="flex items-center gap-2">
                            <a v-if="!noTemplate" href="#" class="text-[12px] underline underline-offset-2">BBCode</a>
                            <FButton size="sm" :disabled="noTemplate"><PhCopySimple class="size-3.5" aria-hidden="true" />Copy</FButton>
                        </div>
                    </header>
                    <div v-if="noTemplate" class="px-4 py-10 text-center">
                        <p class="font-semibold">No roll call template</p>
                        <p class="mx-auto mt-1 max-w-[300px] text-muted-foreground">{{ noTemplateCompany }} has none active, so there is nothing to post. An Admin sets one in Templates. Your marks still save.</p>
                    </div>
                    <div v-else class="max-h-[460px] overflow-auto px-4 py-3"><PostPreview :code="bbcode(rows, { marks: screen !== 'post' })" /></div>
                    <footer v-if="!noTemplate" class="border-t border-border px-4 py-2.5 text-[12px] text-muted-foreground">{{ template.name }} v{{ template.version }}, from {{ template.owner }} · follows your marks</footer>
                </div>

                <div v-if="screen === 'post'" :class="[panel, 'mt-3 p-4']">
                    <p class="font-semibold">Posted it?</p>
                    <div class="mt-2 flex gap-2">
                        <label class="flex h-8 flex-1 items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground"><PhLink class="size-4" aria-hidden="true" /><span class="sr-only">Thread link</span><input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="Thread link" /></label>
                        <FButton variant="primary">Mark posted</FButton>
                    </div>
                </div>
                <div v-else-if="screen === 'close'" :class="[panel, 'mt-3 p-4']">
                    <label class="flex items-start gap-2"><input type="checkbox" class="mt-0.5 size-4" disabled /><span>I copied this and edited the post in the thread<span class="block text-[12px] text-muted-foreground">Copy first. Closing locks the marks; editing the report reopens them.</span></span></label>
                </div>
                <p v-else-if="!noTemplate" class="mt-2 text-[12px] text-muted-foreground">Posted {{ thread.postedAt }} by {{ thread.postedBy }} · <a href="#" class="underline underline-offset-2">Open thread</a></p>
            </aside>
        </div>
    </AppShell>
</template>
