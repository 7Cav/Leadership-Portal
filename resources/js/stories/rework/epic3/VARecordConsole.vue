<script setup>
import { computed } from 'vue';
import {
    PhCaretDown,
    PhCaretRight,
    PhCheck,
    PhCopySimple,
    PhDotsThree,
    PhFunnelSimple,
    PhLink,
    PhMagnifyingGlass,
    PhPlus,
    PhUsersThree,
    PhX,
} from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { input, panel, select, table } from '../foundation/foundation.js';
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
    section,
    SIGNATURE,
    STAGE,
    template,
    templateBody,
    templateCodes,
    templateVersions,
    thisWeek,
    thread,
    troopers,
    troopersClosing,
    troopersNoPrior,
    unmatched,
    week,
} from './data.js';

// Epic 3, variant A "Record console": the roll call as a record in the Epic 1 console. The list is a grid of this
// week's roll calls with saved views, earlier weeks folded below; a new roll call opens in the record flyout. A roll
// call is a record page: a stage path across the top (create, post, sign and mark, close), the marks as a grid, and the
// forum post live in a side panel that follows every mark. Admin templates are a record too: editor, versions, used by.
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
const stageIndex = computed(() => ({ post: 1, 'no-template': 1, close: 3 })[props.screen] ?? 2);
const code = computed(() => bbcode(rows.value, { marks: props.screen !== 'post' }));
const crumbs = computed(() => (noTemplate.value ? ['Roll call', week.forum, '1/1/B/1-7'] : ['Roll call', week.forum, section.designation]));
const title = computed(() => (noTemplate.value ? '1st Section, Bravo Company' : `${section.label}, ${section.platoon}`));

const PATH = ['Create', 'Post', 'Sign and mark', 'Close for review'];
const views = [
    { label: 'This week', count: thisWeek.length, active: true },
    { label: 'Needs action', count: thisWeek.filter((row) => row.stage !== 'ready').length },
    { label: 'Mine', count: 1 },
    { label: 'Earlier weeks', count: null },
];
const frac = (pair) => (pair ? `${pair[0]} of ${pair[1]}` : '–');
</script>

<template>
    <!-- Admin: the company's roll call template (3.5, 3.6) -->
    <AppShell v-if="screen === 'templates'" active="templates" :crumbs="['Administration', 'Templates', 'Alpha Company roll call']" title="Alpha Company roll call">
        <template #description>
            <FBadge tone="good">Active · version {{ template.version }}</FBadge>
            <span class="ml-2">Every section of Alpha Company renders its roll call with this. Saving makes a new version; versions never change.</span>
        </template>
        <template #actions>
            <FButton>Compare versions</FButton>
            <FButton variant="primary" disabled>Save as version 5</FButton>
        </template>

        <div class="mb-4 flex gap-1 border-b border-border">
            <button v-for="(tab, index) in ['Editor', 'Versions', 'Used by']" :key="tab" type="button" class="-mb-px h-9 border-b-2 px-3" :class="index === 0 ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">
                {{ tab }}<span v-if="tab === 'Versions'" class="ml-1.5 text-muted-foreground tabular-nums">{{ templateVersions.length }}</span>
            </button>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <section :class="panel" aria-labelledby="tpl-src">
                <header class="flex h-10 items-center justify-between border-b border-border px-4">
                    <h2 id="tpl-src" class="font-semibold">Template</h2>
                    <span class="text-[12px] text-muted-foreground">BBCode with codes · no edits yet</span>
                </header>
                <textarea class="block h-[300px] w-full resize-none bg-card px-4 py-3 font-mono text-[12.5px] leading-5 outline-none" :value="templateBody" aria-label="Template" spellcheck="false" />
            </section>
            <section :class="panel" aria-labelledby="tpl-prev">
                <header class="flex h-10 items-center justify-between border-b border-border px-4">
                    <h2 id="tpl-prev" class="font-semibold">Preview</h2>
                    <label class="flex items-center gap-2 text-[12px] whitespace-nowrap text-muted-foreground">Fill with <select :class="[select, 'h-7 w-auto text-[12px]']"><option>2nd Section, this week</option></select></label>
                </header>
                <div class="h-[300px] overflow-auto px-4 py-3"><PostPreview :code="bbcode(troopers)" /></div>
            </section>
        </div>

        <div class="mt-4 grid grid-cols-[minmax(0,1fr)_340px] gap-4">
            <section :class="table.wrap" aria-labelledby="codes">
                <h2 id="codes" class="sr-only">Template codes</h2>
                <table :class="table.table">
                    <thead><tr :class="table.headRow"><th :class="table.th">Code</th><th :class="table.th">Puts in</th></tr></thead>
                    <tbody>
                        <tr v-for="row in templateCodes" :key="row.code" :class="table.row">
                            <td :class="[table.td, 'font-mono text-[12.5px] whitespace-nowrap']">{{ row.code }}</td>
                            <td :class="[table.td, 'text-muted-foreground']">{{ row.means }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
            <div :class="[panel, 'p-4']">
                <label class="block">
                    <span class="mb-1.5 block font-semibold">Reason <span class="font-normal text-muted-foreground">(required, kept in the audit log)</span></span>
                    <textarea :class="[input, 'h-20 py-2']" placeholder="What changes for the sections?" />
                </label>
                <p class="mt-3 text-[12px] text-muted-foreground">Version 5 becomes active for every section of Alpha Company on its next render. Version 4 stays in Versions, and you can make it active again.</p>
            </div>
        </div>
    </AppShell>

    <!-- The list of roll calls, with the new roll call flyout -->
    <AppShell
        v-else-if="onList"
        active="rollcall"
        :crumbs="['Roll call']"
        title="Roll call"
        :description="`${week.range} · threads close ${week.closes}`"
        :aside-width="screen === 'create' ? 420 : 0"
    >
        <template #actions>
            <FButton>Export</FButton>
            <FButton variant="primary"><PhPlus class="size-4" aria-hidden="true" />New roll call</FButton>
        </template>

        <div class="mb-3 flex gap-1 border-b border-border">
            <button v-for="view in views" :key="view.label" type="button" class="-mb-px h-9 border-b-2 px-3" :class="view.active ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">
                {{ view.label }}<span v-if="view.count !== null" class="ml-1.5 text-muted-foreground tabular-nums">{{ view.count }}</span>
            </button>
        </div>
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <label class="flex h-8 w-[260px] items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground">
                <PhMagnifyingGlass class="size-4" aria-hidden="true" /><span class="sr-only">Search roll calls</span>
                <input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="Search sections and leaders" />
            </label>
            <button type="button" class="flex h-8 items-center gap-1.5 rounded-md border border-dashed border-input px-2.5 text-muted-foreground hover:text-foreground"><PhPlus class="size-3.5" aria-hidden="true" />Platoon</button>
            <button type="button" class="flex h-8 items-center gap-1.5 rounded-md border border-dashed border-input px-2.5 text-muted-foreground hover:text-foreground"><PhPlus class="size-3.5" aria-hidden="true" />Stage</button>
            <span class="ml-auto text-[12px] text-muted-foreground">Alpha Company · {{ thisWeek.length }} sections</span>
        </div>

        <div :class="table.wrap">
            <table :class="table.table">
                <thead>
                    <tr :class="table.headRow">
                        <th :class="table.th">Section</th>
                        <th :class="table.th">Leader</th>
                        <th :class="table.th">Practice</th>
                        <th :class="[table.th, 'text-right']">Signed</th>
                        <th :class="[table.th, 'text-right']">Marked</th>
                        <th :class="table.th">Stage</th>
                        <th :class="[table.th, 'w-10']"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in thisWeek" :key="row.id" :class="table.row">
                        <td :class="table.td">
                            <a href="#" class="font-medium hover:underline">{{ row.section }}</a>
                            <span class="ml-2 font-mono text-[12px] text-muted-foreground">{{ row.designation }}</span>
                        </td>
                        <td :class="[table.td, 'text-muted-foreground']">{{ row.leader }}</td>
                        <td :class="[table.td, 'tabular-nums']">{{ row.practice }}</td>
                        <td :class="[table.td, 'text-right tabular-nums']">{{ frac(row.signed) }}</td>
                        <td :class="[table.td, 'text-right tabular-nums']">{{ frac(row.marked) }}</td>
                        <td :class="table.td"><FBadge :tone="STAGE[row.stage].tone">{{ STAGE[row.stage].label }}</FBadge></td>
                        <td :class="table.td"><button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" :aria-label="`Actions for ${row.section}`"><PhDotsThree class="size-4" weight="bold" aria-hidden="true" /></button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h2 class="mt-8 mb-3 text-[16px] font-semibold">Earlier weeks</h2>
        <div :class="table.wrap">
            <table :class="table.table">
                <thead>
                    <tr :class="table.headRow">
                        <th :class="table.th">Week</th>
                        <th :class="table.th">Section</th>
                        <th :class="[table.th, 'text-right']">Attended</th>
                        <th :class="table.th">Closed</th>
                        <th :class="table.th">Stage</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="(group, index) in earlier" :key="group.forum">
                        <tr class="h-10 border-b border-border bg-muted/40">
                            <td :class="table.td" colspan="5">
                                <button type="button" class="flex items-center gap-2 font-semibold" :aria-expanded="index === 0">
                                    <component :is="index === 0 ? PhCaretDown : PhCaretRight" class="size-3.5 text-muted-foreground" aria-hidden="true" />{{ group.week }}
                                    <span class="font-normal text-muted-foreground">{{ group.summary ?? `${group.rows.filter((row) => row.stage === 'closed').length} of ${group.rows.length} closed` }}</span>
                                </button>
                            </td>
                        </tr>
                        <template v-if="index === 0">
                            <tr v-for="row in group.rows" :key="row.id" :class="table.row">
                                <td :class="[table.td, 'font-mono text-[12px] text-muted-foreground']">{{ group.forum }}</td>
                                <td :class="table.td"><a href="#" class="hover:underline">{{ row.section }}</a> <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ row.designation }}</span></td>
                                <td :class="[table.td, 'text-right tabular-nums']">{{ row.attended[0] }} of {{ row.attended[1] }}</td>
                                <td :class="[table.td, 'tabular-nums text-muted-foreground']">{{ row.closed ?? '–' }}</td>
                                <td :class="table.td"><FBadge :tone="STAGE[row.stage].tone">{{ STAGE[row.stage].label }}</FBadge></td>
                            </tr>
                        </template>
                    </template>
                </tbody>
            </table>
        </div>

        <!-- New roll call flyout -->
        <template v-if="screen === 'create'" #aside>
            <form class="flex h-full flex-col" aria-labelledby="new-title" @submit.prevent>
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div>
                        <h2 id="new-title" class="text-[16px] font-semibold">New roll call</h2>
                        <p class="text-[12px] text-muted-foreground">{{ week.range }}</p>
                    </div>
                    <button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <div class="flex-1 space-y-5 overflow-auto px-5 py-5">
                    <label class="block">
                        <span class="mb-1.5 block font-semibold">Section</span>
                        <select :class="select"><option>2nd Section · 2/2/A/1-7</option><option>3rd Section · 3/1/A/1-7</option></select>
                        <span class="mt-1 block text-[12px] text-muted-foreground">Only sections without a roll call this week.</span>
                    </label>
                    <fieldset>
                        <legend class="mb-1.5 font-semibold">Practice day</legend>
                        <div class="grid grid-cols-7 overflow-hidden rounded-md border border-input">
                            <label v-for="(day, index) in week.days" :key="day" class="flex h-12 cursor-pointer flex-col items-center justify-center border-input text-[12px] has-[:checked]:bg-primary/15 has-[:checked]:font-semibold" :class="index > 0 ? 'border-l' : ''">
                                <input type="radio" name="day" class="sr-only" :checked="index === 5" />
                                <span>{{ day.split(' ')[0] }}</span><span class="tabular-nums text-muted-foreground">{{ day.split(' ')[1] }}</span>
                            </label>
                        </div>
                        <p class="mt-1 text-[12px] text-muted-foreground">From the section's slot, Thursdays 20:00Z. Another day moves this week only.</p>
                    </fieldset>
                    <label class="block w-32">
                        <span class="mb-1.5 block font-semibold">Time (Zulu)</span>
                        <input :class="input" value="20:00" />
                    </label>
                    <label class="block">
                        <span class="mb-1.5 block font-semibold">Topic</span>
                        <input :class="input" :value="practice.topic" />
                        <span class="mt-1 block text-[12px] text-muted-foreground">{{ practice.topicFrom }}; you can change it for this section.</span>
                    </label>
                    <label class="flex items-start gap-2.5">
                        <input type="checkbox" class="mt-0.5 size-4 accent-[var(--primary)]" />
                        <span>Practice will not take place this week<span class="block text-[12px] text-muted-foreground">Creates the roll call without a practice to mark.</span></span>
                    </label>
                </div>
                <footer class="flex items-center justify-between gap-2 border-t border-border px-5 py-3">
                    <p class="text-[12px] text-muted-foreground">Nothing is posted to the forum.</p>
                    <div class="flex gap-2"><FButton variant="ghost">Cancel</FButton><FButton variant="primary">Create roll call</FButton></div>
                </footer>
            </form>
        </template>
    </AppShell>

    <!-- One roll call: the record -->
    <AppShell v-else active="rollcall" :crumbs="crumbs" :title="title" :aside-width="380">
        <template #description>
            <FBadge :tone="screen === 'close' ? 'gold' : stageIndex === 1 ? 'warn' : 'info'">{{ screen === 'close' ? 'Ready to close' : stageIndex === 1 ? 'Created · not posted' : 'Posted · open' }}</FBadge>
            <span class="ml-2 tabular-nums">{{ week.label }} · practice {{ practice.date }} {{ practice.time }} · {{ practice.topic }}</span>
        </template>
        <template #actions>
            <FButton>Switch section <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
            <FButton v-if="stageIndex === 1" variant="primary" :disabled="noTemplate"><PhCheck class="size-4" aria-hidden="true" />Mark as posted</FButton>
            <FButton v-else-if="screen === 'close'" variant="primary" disabled>Close and send report</FButton>
            <FButton v-else variant="primary">Continue to close</FButton>
        </template>

        <!-- Stage path -->
        <ol class="mb-5 grid grid-cols-4 overflow-hidden rounded-md border border-border bg-card" aria-label="Roll call stages">
            <li
                v-for="(stage, index) in PATH"
                :key="stage"
                class="flex h-10 items-center justify-center gap-2 text-[13px]"
                :class="[index > 0 ? 'border-l border-border' : '', index === stageIndex ? 'bg-primary/15 font-semibold' : index < stageIndex ? 'text-muted-foreground' : 'text-muted-foreground']"
                :aria-current="index === stageIndex ? 'step' : undefined"
            >
                <PhCheck v-if="index < stageIndex" class="size-4 text-success" weight="bold" aria-label="Done:" />
                <span v-else class="grid size-5 place-items-center rounded-full border text-[11px] tabular-nums" :class="index === stageIndex ? 'border-foreground' : 'border-border'">{{ index + 1 }}</span>
                {{ stage }}
            </li>
        </ol>

        <!-- Post stage -->
        <template v-if="screen === 'post'">
            <FNotice tone="info" title="Post the roll call so the section can sign" class="mb-5">
                Copy the post from the panel on the right and start a thread in the section's roll call forum. The portal never posts for you.
            </FNotice>
            <section :class="[panel, 'p-5']" aria-labelledby="posted">
                <h2 id="posted" class="font-semibold">After posting</h2>
                <p class="mt-1 text-muted-foreground">Paste the thread link, so the portal can read the signatures from it.</p>
                <div class="mt-3 flex max-w-[560px] gap-2">
                    <label class="flex h-8 flex-1 items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground"><PhLink class="size-4" aria-hidden="true" /><span class="sr-only">Thread link</span><input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="https://7cav.us/threads/…" /></label>
                    <FButton variant="primary"><PhCheck class="size-4" aria-hidden="true" />Mark as posted</FButton>
                </div>
            </section>
            <h2 class="mt-8 mb-3 text-[16px] font-semibold">On this roll call <span class="font-normal text-muted-foreground tabular-nums">{{ rows.length }}</span></h2>
            <p class="text-muted-foreground">{{ rows.map((trooper) => `${trooper.rank} ${trooper.name}`).join(' · ') }}</p>
        </template>

        <!-- Close stage -->
        <template v-else-if="screen === 'close'">
            <div class="mb-5 grid grid-cols-4 gap-4">
                <div v-for="stat in [['Attended', tally.present], ['Not attended', tally.missed], ['LOA', tally.loa], ['Signed', `${tally.signed} of ${tally.total}`]]" :key="stat[0]" :class="[panel, 'px-4 py-3']">
                    <p class="text-[12px] text-muted-foreground">{{ stat[0] }}</p>
                    <p class="mt-0.5 text-[20px] font-semibold tabular-nums">{{ stat[1] }}</p>
                </div>
            </div>
            <section :class="[panel, 'mb-5']" aria-labelledby="close-1">
                <header class="flex items-center justify-between border-b border-border px-5 py-3">
                    <h2 id="close-1" class="font-semibold">1. Update the forum post with every mark</h2>
                    <FBadge tone="warn">Not done</FBadge>
                </header>
                <div class="flex items-center gap-3 px-5 py-4">
                    <FButton><PhCopySimple class="size-4" aria-hidden="true" />Copy the post</FButton>
                    <label class="flex items-center gap-2 text-muted-foreground"><input type="checkbox" class="size-4 accent-[var(--primary)]" disabled />I edited the post in the thread</label>
                </div>
            </section>
            <section :class="[panel, 'mb-5']" aria-labelledby="close-2">
                <header class="flex items-center justify-between border-b border-border px-5 py-3">
                    <h2 id="close-2" class="font-semibold">2. Give a reason for each trooper who missed practice</h2>
                    <span class="text-[12px] text-muted-foreground">Goes in the weekly report</span>
                </header>
                <div>
                    <div v-for="row in reasonsNeeded" :key="row.id" class="grid grid-cols-[200px_220px_minmax(0,1fr)] items-center gap-4 border-b border-border px-5 py-2.5 last:border-b-0">
                        <span class="font-medium">{{ row.rank }} {{ row.name }}</span>
                        <span class="text-muted-foreground">{{ row.why }}</span>
                        <input :class="input" :value="row.reason" :aria-invalid="!row.reason" :aria-label="`Reason for ${row.name}`" placeholder="Reason, required" />
                    </div>
                </div>
            </section>
            <p class="text-[12px] text-muted-foreground">Closing locks signatures and marks and sends the weekly report for review. Editing the report reopens the roll call.</p>
        </template>

        <!-- Sign and mark stage -->
        <template v-else>
            <FNotice v-if="screen === 'mark'" tone="info" title="Marks pre-filled from the server" class="mb-4">
                {{ practice.capture }} matched 6 of 8 troopers at {{ practice.capturedAt }}; 1 changed by hand. {{ look.length }} need a look.
                <template #action><SourceLegend /></template>
            </FNotice>
            <FNotice v-else-if="screen === 'mark-noprior'" tone="warning" title="Nothing pre-filled" class="mb-4">No practice marks were recorded last week and the server saw nobody this week. Mark each trooper by hand.</FNotice>

            <div class="mb-3 flex flex-wrap items-center gap-2">
                <div class="flex gap-1 rounded-md bg-muted p-0.5" role="tablist" aria-label="Show">
                    <button type="button" role="tab" aria-selected="true" class="h-7 rounded bg-card px-2.5 font-medium shadow-[0_0_0_1px_var(--border)]">All <span class="text-muted-foreground tabular-nums">{{ rows.length }}</span></button>
                    <button type="button" role="tab" aria-selected="false" class="h-7 rounded px-2.5 text-muted-foreground hover:text-foreground">Needs a look <span class="tabular-nums">{{ look.length }}</span></button>
                </div>
                <span class="text-[12px] text-muted-foreground tabular-nums">{{ tally.signed }} of {{ tally.total }} signed · {{ tally.marked }} of {{ tally.counted }} marked</span>
                <div class="ml-auto flex gap-2">
                    <FButton size="sm"><PhFunnelSimple class="size-3.5" aria-hidden="true" />Columns</FButton>
                    <FButton size="sm" :disabled="!rows.length"><PhCheck class="size-3.5" aria-hidden="true" />Mark all attended</FButton>
                </div>
            </div>

            <div :class="table.wrap">
                <table :class="table.table">
                    <thead>
                        <tr :class="table.headRow">
                            <th :class="table.th">Trooper</th>
                            <th :class="table.th">Signature</th>
                            <th :class="table.th">Practice</th>
                            <th :class="table.th">Source</th>
                            <th :class="table.th">4 weeks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!rows.length">
                            <td colspan="5" class="px-4 py-12 text-center">
                                <PhUsersThree class="mx-auto size-6 text-muted-foreground" aria-hidden="true" />
                                <p class="mt-2 font-semibold">No troopers placed in this section</p>
                                <p class="mt-1 text-muted-foreground">The roll call still closes with zero marks. Place troopers on the roster.</p>
                                <FButton size="sm" class="mt-3">Open the roster</FButton>
                            </td>
                        </tr>
                        <tr v-for="trooper in rows" :key="trooper.id" :class="[table.row, look.includes(trooper) ? 'bg-warning/5' : '']">
                            <td :class="[table.td, 'py-1.5 whitespace-nowrap']">
                                <span class="mr-1.5 inline-block w-9 text-[12px] text-muted-foreground">{{ trooper.rank }}</span>
                                <a href="#" class="font-medium hover:underline">{{ trooper.name }}</a>
                                <span v-if="trooper.role" class="ml-1.5 text-[12px] text-muted-foreground">{{ trooper.role }}</span>
                                <span v-if="trooper.placement" class="block pl-[2.625rem] text-[12px] text-muted-foreground">{{ PLACEMENT[trooper.placement] }}</span>
                            </td>
                            <td :class="table.td">
                                <FBadge :tone="SIGNATURE[trooper.signature].tone">{{ SIGNATURE[trooper.signature].label }}</FBadge>
                                <span v-if="trooper.owesMakeup" class="ml-1.5 text-[12px] font-medium text-info">owes a make-up</span>
                            </td>
                            <td :class="[table.td, 'py-2']"><MarkSegment :value="trooper.status" :loa="trooper.loa" :name="trooper.name" short /></td>
                            <td :class="table.td"><SourceTag :source="trooper.source" :status="trooper.status" /></td>
                            <td :class="table.td"><WeekStrip :history="trooper.history" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="screen === 'mark'" :class="[panel, 'mt-4 flex items-center gap-3 px-4 py-3']">
                <span class="font-semibold">{{ unmatched.length }} players on the server match nobody</span>
                <span class="text-muted-foreground">{{ unmatched.map((player) => player.player).join(', ') }}</span>
                <FButton size="sm" class="ml-auto">Link players</FButton>
            </div>
        </template>

        <!-- The forum post, live -->
        <template #aside>
            <div class="flex h-full flex-col">
                <header class="flex items-center justify-between border-b border-border px-4 py-3">
                    <h2 class="font-semibold">Forum post</h2>
                    <FButton size="sm" variant="primary" :disabled="noTemplate"><PhCopySimple class="size-3.5" aria-hidden="true" />Copy BBCode</FButton>
                </header>
                <div v-if="noTemplate" class="p-4">
                    <FNotice tone="warning" title="No roll call template">
                        {{ noTemplateCompany }} has no active template, so there is no post to copy. An Admin sets one in Templates.
                        <template #action><FButton size="sm">Templates</FButton></template>
                    </FNotice>
                    <p class="mt-3 text-[12px] text-muted-foreground">Practice marks do not wait on it: mark the section meanwhile, and post once the template exists.</p>
                </div>
                <template v-else>
                    <div class="flex gap-1 border-b border-border px-4">
                        <button type="button" class="-mb-px h-9 border-b-2 border-primary px-2 font-semibold">Preview</button>
                        <button type="button" class="-mb-px h-9 border-b-2 border-transparent px-2 text-muted-foreground">BBCode</button>
                    </div>
                    <div class="flex-1 overflow-auto px-4 py-3"><PostPreview :code="code" /></div>
                    <footer class="border-t border-border px-4 py-3 text-[12px] text-muted-foreground">
                        Updates with every mark. {{ template.name }}, version {{ template.version }}, from {{ template.owner }}.
                        <span v-if="screen !== 'post'" class="block">Thread posted {{ thread.postedAt }} by {{ thread.postedBy }}.</span>
                    </footer>
                </template>
            </div>
        </template>
    </AppShell>
</template>
