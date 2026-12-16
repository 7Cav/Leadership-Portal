<script setup>
import { computed } from 'vue';
import { PhArrowsClockwise, PhCaretDown, PhCheckCircle, PhColumns, PhDotsThree, PhDownloadSimple, PhMagnifyingGlass, PhPlus, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { input, panel, select, table } from '../foundation/foundation.js';
import { lastImport, RUN_STATUS, runs, sectionOptions, sections, strength, sync, unit, unplaced } from './data.js';

// Epic 2, variant A "Data grid": the roster is one grid grouped by section, like any enterprise list. Unplaced
// troopers are a saved view of the same page ("Unplaced 3"), so leaders see them where they look for people, and
// placing one opens the record flyout with the section and the required reason.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['roster', 'roster-stale', 'unplaced', 'unplaced-none', 'sync'].includes(value) },
});

const stale = computed(() => props.screen === 'roster-stale');
const unplacedView = computed(() => props.screen.startsWith('unplaced'));
const views = computed(() => [
    { label: 'All troopers', count: strength.active + strength.departed, on: !unplacedView.value },
    { label: 'Leaders', count: 5 },
    { label: 'Departed', count: strength.departed },
    { label: 'Unplaced', count: props.screen === 'unplaced-none' ? 0 : unplaced.length, on: unplacedView.value, warn: props.screen !== 'unplaced-none' },
]);
</script>

<template>
    <!-- Roster sync (admin) -->
    <AppShell v-if="screen === 'sync'" active="sync" :crumbs="['Administration', 'Roster sync']" title="Roster sync" description="The portal copies the Cav roster every 4 hours. The forum stays the record; nothing is written back.">
        <template #actions>
            <FButton>Import org structure</FButton>
            <FButton variant="primary"><PhArrowsClockwise class="size-4" aria-hidden="true" />Sync now</FButton>
        </template>
        <dl class="mb-5 flex flex-wrap gap-x-10 gap-y-2 border-b border-border pb-5">
            <div><dt class="text-caption text-muted-foreground">Last successful sync</dt><dd class="font-semibold tabular-nums">Mon 7 Dec 17:02Z</dd></div>
            <div><dt class="text-caption text-muted-foreground">Next sync</dt><dd class="font-semibold tabular-nums">Mon 7 Dec 21:02Z</dd></div>
            <div><dt class="text-caption text-muted-foreground">Troopers in the cache</dt><dd class="font-semibold tabular-nums">1,184</dd></div>
            <div><dt class="text-caption text-muted-foreground">Not placed in a section</dt><dd class="font-semibold text-warning tabular-nums">3</dd></div>
        </dl>
        <div :class="[panel, 'overflow-hidden']">
            <div class="flex items-center gap-2 border-b border-border px-3 py-2">
                <button type="button" class="flex h-8 items-center gap-1.5 rounded-md border border-input bg-muted px-2.5">Last 7 days <PhCaretDown class="size-3.5" aria-hidden="true" /></button>
                <button type="button" class="flex h-8 items-center gap-1.5 rounded-md border border-dashed border-input px-2.5 text-muted-foreground"><PhPlus class="size-3.5" aria-hidden="true" />Status</button>
            </div>
            <table :class="table.table">
                <thead>
                    <tr :class="table.headRow">
                        <th scope="col" :class="table.th">Started (Zulu)</th>
                        <th scope="col" :class="table.th">Status</th>
                        <th scope="col" :class="[table.th, 'text-right']">Troopers read</th>
                        <th scope="col" :class="[table.th, 'text-right']">Changed</th>
                        <th scope="col" :class="table.th">Took</th>
                        <th scope="col" :class="table.th">Started by</th>
                        <th scope="col" :class="table.th">Note</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="run in runs" :key="run.id" :class="table.row">
                        <td :class="[table.td, 'whitespace-nowrap font-mono text-compact']">{{ run.at.slice(4) }}</td>
                        <td :class="table.td"><FBadge :tone="RUN_STATUS[run.status].tone">{{ RUN_STATUS[run.status].label }}</FBadge></td>
                        <td :class="[table.td, 'text-right tabular-nums']">{{ run.trooper.toLocaleString('en-US') }}</td>
                        <td :class="[table.td, 'text-right tabular-nums']">{{ run.changed }}</td>
                        <td :class="[table.td, 'whitespace-nowrap text-muted-foreground']">{{ run.duration }}</td>
                        <td :class="[table.td, 'whitespace-nowrap']">{{ run.trigger }}</td>
                        <td :class="[table.td, 'text-muted-foreground']">{{ run.note ?? '' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <h2 class="mt-8 mb-3 text-section font-semibold">Last org import</h2>
        <div :class="[panel, 'p-4']">
            <p>
                <strong class="font-semibold">{{ lastImport.at }}</strong> by {{ lastImport.by }}: created {{ lastImport.created.units }} units and {{ lastImport.created.mappings }} billet
                mappings; {{ lastImport.unchanged.units }} units and {{ lastImport.unchanged.mappings }} mappings were already up to date.
            </p>
            <p class="mt-3 text-caption font-semibold text-muted-foreground">Skipped {{ lastImport.skipped.length }} positions</p>
            <ul class="mt-1 space-y-1">
                <li v-for="item in lastImport.skipped" :key="item.title"><span class="font-mono text-compact">{{ item.title }}</span> <span class="text-muted-foreground">· {{ item.why }}</span></li>
            </ul>
        </div>
    </AppShell>

    <!-- Roster and unplaced view -->
    <AppShell v-else active="roster" :crumbs="['Roster', ...unit.path]" :title="unit.label" :aside-width="screen === 'unplaced' ? 360 : 0">
        <template #description>
            <span class="inline-flex flex-wrap items-center gap-x-2">
                {{ strength.active }} active troopers in 4 sections ·
                <span :class="stale ? 'font-semibold text-warning' : ''">Cav roster, synced {{ stale ? sync.staleSince : sync.lastSuccess }}</span>
            </span>
        </template>
        <template #actions>
            <FButton>Alpha Company › 1st Platoon <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
            <FButton><PhDownloadSimple class="size-4" aria-hidden="true" />Export</FButton>
        </template>

        <FNotice v-if="stale" tone="warning" title="Showing the roster from 09:02Z" class="mb-4">
            The last two syncs failed: {{ sync.failure }} Changes on the forum since then are not here yet. The next try is at 21:02Z.
            <template #action><FButton size="sm">See sync runs</FButton></template>
        </FNotice>

        <nav class="mb-4 flex gap-6 border-b border-border" aria-label="Views">
            <a
                v-for="view in views"
                :key="view.label"
                href="#"
                class="-mb-px flex h-9 items-center gap-1.5 border-b-2"
                :class="view.on ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'"
                :aria-current="view.on ? 'page' : undefined"
            >
                {{ view.label }}
                <span class="rounded-full px-1.5 text-caption font-normal tabular-nums" :class="view.warn ? 'bg-warning/15 text-warning' : 'bg-muted text-muted-foreground'">{{ view.count }}</span>
            </a>
        </nav>

        <div :class="[panel, 'overflow-hidden']">
            <div class="flex flex-wrap items-center gap-2 border-b border-border px-3 py-2">
                <label class="flex h-8 w-[240px] items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground">
                    <PhMagnifyingGlass class="size-4" aria-hidden="true" />
                    <span class="sr-only">Search troopers</span>
                    <input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="Search troopers" />
                </label>
                <button v-for="filter in unplacedView ? ['Reported unit'] : ['Section', 'MOS', 'Status']" :key="filter" type="button" class="flex h-8 items-center gap-1.5 rounded-md border border-dashed border-input px-2.5 text-muted-foreground hover:border-solid hover:text-foreground">
                    <PhPlus class="size-3.5" aria-hidden="true" />{{ filter }}
                </button>
                <FButton v-if="!unplacedView" size="sm" variant="ghost" class="ml-auto"><PhColumns class="size-4" aria-hidden="true" />Columns</FButton>
            </div>

            <!-- Empty: everyone placed. -->
            <div v-if="screen === 'unplaced-none'" class="grid place-items-center px-6 py-16 text-center">
                <PhCheckCircle class="size-8 text-success" weight="duotone" aria-hidden="true" />
                <p class="mt-3 text-section font-semibold">All synced troopers are placed</p>
                <p class="mt-1 max-w-[48ch] text-muted-foreground">The 17:02Z sync put every trooper in a section. Anyone it cannot place shows up here.</p>
            </div>

            <!-- Unplaced troopers -->
            <table v-else-if="unplacedView" :class="table.table">
                <thead>
                    <tr :class="table.headRow">
                        <th scope="col" :class="table.th">Trooper</th>
                        <th scope="col" :class="table.th">Position on the Cav roster</th>
                        <th scope="col" :class="table.th">Why it was not placed</th>
                        <th scope="col" :class="table.th"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="trooper in unplaced" :key="trooper.id" :class="[table.row, trooper.id === 1 ? 'bg-muted' : '']">
                        <td :class="table.td">
                            <span class="font-semibold">{{ trooper.rank }} {{ trooper.name }}</span>
                            <span class="block text-caption text-muted-foreground">Cav ID {{ trooper.cavId }}</span>
                        </td>
                        <td :class="[table.td, 'font-mono text-compact']">{{ trooper.reported }}</td>
                        <td :class="[table.td, 'text-muted-foreground']">{{ trooper.why }}</td>
                        <td :class="[table.td, 'text-right']"><FButton size="sm">Place…</FButton></td>
                    </tr>
                </tbody>
            </table>

            <!-- The roster, grouped by section -->
            <table v-else :class="table.table">
                <thead>
                    <tr :class="table.headRow">
                        <th scope="col" :class="table.th">Trooper</th>
                        <th scope="col" :class="table.th">Billet</th>
                        <th scope="col" :class="table.th">MOS</th>
                        <th scope="col" :class="table.th">Status</th>
                        <th scope="col" :class="[table.th, 'w-12']"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody v-for="section in sections" :key="section.id">
                    <tr class="border-b border-border bg-muted/60">
                        <th colspan="5" scope="colgroup" class="h-9 px-4 text-left">
                            <span class="inline-flex items-center gap-2">
                                <PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                <span class="font-semibold">{{ section.label }}</span>
                                <span class="font-normal text-muted-foreground tabular-nums">{{ section.troopers.filter((trooper) => trooper.status === 'active').length }}</span>
                                <span class="font-mono text-caption font-normal text-muted-foreground">{{ section.designation }}</span>
                            </span>
                        </th>
                    </tr>
                    <tr v-for="trooper in section.troopers" :key="trooper.name" :class="[table.row, trooper.status === 'departed' ? 'text-muted-foreground' : '']">
                        <td :class="table.td">
                            <a href="#" class="hover:underline" :class="trooper.status === 'departed' ? '' : 'font-semibold'">
                                <span class="mr-1 font-normal text-muted-foreground">{{ trooper.rank }}</span>{{ trooper.name }}
                            </a>
                        </td>
                        <td :class="table.td">{{ trooper.billet }}</td>
                        <td :class="[table.td, 'text-muted-foreground']">{{ trooper.mos }}</td>
                        <td :class="table.td">
                            <span v-if="trooper.status === 'departed'" class="inline-flex flex-wrap items-center gap-2"><FBadge>Departed</FBadge><span class="text-caption">{{ trooper.departed }}</span></span>
                            <span v-else class="inline-flex items-center gap-2">
                                <FBadge tone="good">Active</FBadge>
                                <FBadge v-if="trooper.source === 'manual'" tone="info">Placed by hand</FBadge>
                            </span>
                        </td>
                        <td :class="[table.td, 'text-right']"><button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" :aria-label="`Actions for ${trooper.rank} ${trooper.name}`"><PhDotsThree class="size-5" weight="bold" aria-hidden="true" /></button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Placement flyout -->
        <template v-if="screen === 'unplaced'" #aside>
            <form class="flex h-full flex-col" aria-labelledby="place-title" @submit.prevent>
                <div class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div>
                        <p class="text-caption text-muted-foreground">Place in a section</p>
                        <h2 id="place-title" class="mt-0.5 text-heading font-semibold">PVT D. Hollis</h2>
                    </div>
                    <button type="button" class="grid size-7 place-items-center rounded hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </div>
                <div class="flex-1 space-y-5 px-5 py-5">
                    <dl class="space-y-2">
                        <div><dt class="text-caption text-muted-foreground">Cav roster says</dt><dd class="font-mono text-compact">Trooper 4/1/A/1-7</dd></div>
                        <div><dt class="text-caption text-muted-foreground">Why it was not placed</dt><dd>No 4th Section exists in 1st Platoon</dd></div>
                    </dl>
                    <label class="block">
                        <span class="mb-1.5 block font-semibold">Section</span>
                        <select :class="select"><option v-for="option in sectionOptions" :key="option" :selected="option === '3rd Section'">{{ option }}</option></select>
                        <span class="mt-1.5 block text-caption text-muted-foreground">Suggested from the designation: 3rd Section is the nearest one in 1st Platoon.</span>
                    </label>
                    <label class="block">
                        <span class="mb-1.5 block font-semibold">Reason <span class="font-normal text-muted-foreground">(required)</span></span>
                        <textarea :class="[input, 'h-24 py-2']" placeholder="Why this section?" required value="4th Section folded into 3rd on 1 Dec; the Cav roster is not updated yet." />
                        <span class="mt-1.5 block text-caption text-muted-foreground">Kept in the audit log with your name.</span>
                    </label>
                    <p class="rounded-md bg-muted px-3 py-2.5 text-caption text-muted-foreground">
                        This placement stays when the roster syncs. Once the Cav roster gives PVT Hollis a section that exists, that one wins and this placement is cleared.
                    </p>
                </div>
                <div class="flex justify-end gap-2 border-t border-border px-5 py-3">
                    <FButton variant="ghost">Cancel</FButton>
                    <FButton variant="primary">Place trooper</FButton>
                </div>
            </form>
        </template>
    </AppShell>
</template>
