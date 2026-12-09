<script setup>
import { computed } from 'vue';
import { PhArrowsClockwise, PhCaretDown, PhCheckCircle, PhDownloadSimple } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { input, panel, table } from '../foundation/foundation.js';
import { lastImport, RUN_STATUS, runs, sections, sync, unit, unplaced } from './data.js';

// Epic 2, variant C "Section workspace": master and detail. Pick a section on the left, read its roster on the right;
// people who left are listed apart, never dropped. Unplaced troopers become an admin queue worked one at a time with
// the facts beside the form. The sync page answers "what changed?": pick a run, see each change it brought in.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['roster', 'roster-stale', 'unplaced', 'unplaced-none', 'sync'].includes(value) },
});

const stale = computed(() => props.screen === 'roster-stale');
const section = sections[2];
const active = section.troopers.filter((trooper) => trooper.status === 'active');
const departed = section.troopers.filter((trooper) => trooper.status === 'departed');

const changes = [
    { kind: 'Left', text: 'PV2 C. Dubois was discharged', where: '1st Section' },
    { kind: 'Moved', text: 'PV2 T. Kowalski transferred to Bravo Company', where: '2nd Section' },
    { kind: 'Rank', text: 'PV2 O. Milne promoted to PFC', where: '1st Section' },
    { kind: 'Billet', text: 'CPL A. Novak became Assistant Section Leader', where: '2nd Section' },
    { kind: 'Joined', text: 'PVT D. Hollis joined, not placed in a section', where: '1st Platoon' },
    { kind: 'Joined', text: 'PV2 K. Sorensen joined, not placed in a section', where: '1st Platoon' },
];
</script>

<template>
    <!-- Roster sync: runs on the left, what the chosen run changed on the right. -->
    <AppShell v-if="screen === 'sync'" active="sync" :crumbs="['Administration', 'Roster sync']" title="Roster sync" description="The portal copies the Cav roster every 4 hours. The forum stays the record; nothing is written back.">
        <template #actions>
            <FButton>Import org structure</FButton>
            <FButton variant="primary"><PhArrowsClockwise class="size-4" aria-hidden="true" />Sync now</FButton>
        </template>
        <div class="grid grid-cols-[340px_1fr] gap-6">
            <section :class="panel" aria-labelledby="runs-title">
                <h2 id="runs-title" class="border-b border-border px-4 py-3 font-semibold">Runs</h2>
                <ul>
                    <li v-for="run in runs" :key="run.id">
                        <a href="#" class="flex items-center gap-3 border-b border-border px-4 py-2.5 last:border-b-0" :class="run.id === 412 ? 'bg-muted' : 'hover:bg-muted/50'" :aria-current="run.id === 412 ? 'true' : undefined">
                            <span class="min-w-0 flex-1">
                                <span class="block font-mono text-[13px]">{{ run.at }}</span>
                                <span class="block text-[12px] text-muted-foreground">{{ run.status === 'success' ? `${run.changed} ${run.changed === 1 ? 'change' : 'changes'}` : run.note }}</span>
                            </span>
                            <FBadge :tone="RUN_STATUS[run.status].tone">{{ RUN_STATUS[run.status].label }}</FBadge>
                        </a>
                    </li>
                </ul>
            </section>
            <section class="min-w-0" aria-labelledby="run-title">
                <h2 id="run-title" class="text-[16px] font-semibold">Mon 7 Dec 17:02Z</h2>
                <p class="text-muted-foreground">Succeeded in 41 s · read 1,184 troopers · started by the schedule</p>
                <div :class="[table.wrap, 'mt-4']">
                    <table :class="table.table">
                        <thead>
                            <tr :class="table.headRow">
                                <th scope="col" :class="[table.th, 'w-24']">Change</th>
                                <th scope="col" :class="table.th">What</th>
                                <th scope="col" :class="table.th">Unit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="change in changes" :key="change.text" :class="table.row">
                                <td :class="table.td"><FBadge :tone="change.kind === 'Joined' && change.where === '1st Platoon' ? 'warn' : 'neutral'">{{ change.kind }}</FBadge></td>
                                <td :class="table.td">{{ change.text }}</td>
                                <td :class="[table.td, 'text-muted-foreground']">{{ change.where }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-6 text-muted-foreground">
                    Last org import {{ lastImport.at }}: {{ lastImport.created.units }} units and {{ lastImport.created.mappings }} mappings created, {{ lastImport.skipped.length }} positions skipped.
                    <a href="#" class="text-foreground underline underline-offset-2">Open import report</a>
                </p>
            </section>
        </div>
    </AppShell>

    <!-- Placement queue (admin) -->
    <AppShell v-else-if="screen.startsWith('unplaced')" active="org" :crumbs="['Administration', 'Org structure', 'Placement queue']" title="Placement queue">
        <template #description>Troopers the sync could not match to a section. Work them one at a time.</template>

        <div v-if="screen === 'unplaced-none'" :class="[panel, 'grid place-items-center px-6 py-20 text-center']">
            <PhCheckCircle class="size-8 text-success" weight="duotone" aria-hidden="true" />
            <p class="mt-3 text-[16px] font-semibold">All synced troopers are placed</p>
            <p class="mt-1 max-w-[48ch] text-muted-foreground">The queue fills again if a sync meets a position it cannot match. Last sync 17:02Z.</p>
        </div>

        <template v-else>
            <p class="mb-3 font-semibold">Trooper 1 of {{ unplaced.length }}</p>
            <div :class="[panel, 'grid grid-cols-[1fr_1.2fr] divide-x divide-border']">
                <dl class="space-y-4 p-6">
                    <div>
                        <dt class="text-[12px] text-muted-foreground">Trooper</dt>
                        <dd class="text-[18px] font-semibold">PVT D. Hollis</dd>
                        <dd class="text-[12px] text-muted-foreground">Cav ID 20481 · joined Mon 7 Dec</dd>
                    </div>
                    <div><dt class="text-[12px] text-muted-foreground">The Cav roster says</dt><dd class="font-mono text-[13px]">Trooper 4/1/A/1-7</dd></div>
                    <div><dt class="text-[12px] text-muted-foreground">Why it did not match</dt><dd>No 4th Section exists in 1st Platoon.</dd></div>
                </dl>
                <form class="p-6" @submit.prevent>
                    <fieldset>
                        <legend class="mb-2 font-semibold">Place in</legend>
                        <div class="space-y-1.5">
                            <label v-for="option in sections" :key="option.id" class="flex cursor-pointer items-center gap-3 rounded-md border px-3 py-2" :class="option.id === 's3' ? 'border-ring bg-primary/6' : 'border-border hover:bg-muted/50'">
                                <input type="radio" name="section" :checked="option.id === 's3'" class="accent-[var(--primary)]" />
                                <span class="flex-1">{{ option.label }}</span>
                                <span class="text-[12px] text-muted-foreground tabular-nums">{{ option.troopers.filter((trooper) => trooper.status === 'active').length }} troopers</span>
                                <FBadge v-if="option.id === 's3'" tone="gold">Suggested</FBadge>
                            </label>
                        </div>
                    </fieldset>
                    <label class="mt-5 block">
                        <span class="mb-1.5 block font-semibold">Reason <span class="font-normal text-muted-foreground">(required)</span></span>
                        <textarea :class="[input, 'h-20 py-2']" required placeholder="Why this section?" />
                        <span class="mt-1.5 block text-[12px] text-muted-foreground">Kept in the audit log. The placement holds until the Cav roster gives a section that exists.</span>
                    </label>
                    <div class="mt-5 flex justify-end gap-2">
                        <FButton variant="ghost">Skip for now</FButton>
                        <FButton variant="primary" disabled>Place and go to next</FButton>
                    </div>
                </form>
            </div>
            <h2 class="mt-8 mb-2 font-semibold">Up next</h2>
            <ul :class="[panel, 'divide-y divide-border']">
                <li v-for="trooper in unplaced.slice(1)" :key="trooper.id" class="flex flex-wrap items-center gap-x-4 px-4 py-2.5">
                    <span class="w-44 font-semibold">{{ trooper.rank }} {{ trooper.name }}</span>
                    <span class="font-mono text-[13px]">{{ trooper.reported }}</span>
                    <span class="text-muted-foreground">{{ trooper.why }}</span>
                </li>
            </ul>
        </template>
    </AppShell>

    <!-- Roster: sections on the left, the chosen one on the right. -->
    <AppShell v-else active="roster" :crumbs="['Roster', ...unit.path]" :title="unit.label">
        <template #description>
            <span :class="stale ? 'font-semibold text-warning' : ''">Cav roster, synced {{ stale ? sync.staleSince : sync.lastSuccess }}</span>
        </template>
        <template #actions>
            <FButton>Alpha Company › 1st Platoon <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
            <FButton><PhDownloadSimple class="size-4" aria-hidden="true" />Export</FButton>
        </template>

        <FNotice v-if="stale" tone="warning" title="Showing the roster from 09:02Z" class="mb-5">
            The last two syncs failed: {{ sync.failure }} The next try is at 21:02Z.
            <template #action><FButton size="sm">See sync runs</FButton></template>
        </FNotice>

        <div class="grid grid-cols-[260px_1fr] gap-6">
            <nav :class="[panel, 'self-start py-1']" aria-label="Sections">
                <a
                    v-for="item in sections"
                    :key="item.id"
                    href="#"
                    class="mx-1 flex items-center gap-2 rounded-md px-3 py-2"
                    :class="item.id === section.id ? 'bg-muted' : 'hover:bg-muted/50'"
                    :aria-current="item.id === section.id ? 'page' : undefined"
                >
                    <span class="min-w-0 flex-1">
                        <span class="block" :class="item.id === section.id ? 'font-semibold' : ''">{{ item.label }}</span>
                        <span class="block truncate text-[12px] text-muted-foreground">{{ item.troopers.find((trooper) => trooper.leader)?.rank }} {{ item.troopers.find((trooper) => trooper.leader)?.name }}</span>
                    </span>
                    <span class="text-muted-foreground tabular-nums">{{ item.troopers.filter((trooper) => trooper.status === 'active').length }}</span>
                </a>
                <a href="#" class="mx-1 mt-1 flex items-center gap-2 rounded-md border-t border-border px-3 py-2 hover:bg-muted/50">
                    <span class="flex-1">Not placed</span>
                    <span class="rounded-full bg-warning/15 px-1.5 text-[12px] text-warning tabular-nums">{{ unplaced.length }}</span>
                </a>
            </nav>

            <section class="min-w-0" aria-labelledby="section-title">
                <div class="mb-3 flex items-baseline justify-between gap-3">
                    <div>
                        <h2 id="section-title" class="text-[16px] font-semibold">{{ section.label }}</h2>
                        <p class="text-muted-foreground"><span class="font-mono text-[12px]">{{ section.designation }}</span> · {{ active.length }} active</p>
                    </div>
                </div>
                <div :class="table.wrap">
                    <table :class="table.table">
                        <thead>
                            <tr :class="table.headRow">
                                <th scope="col" :class="table.th">Trooper</th>
                                <th scope="col" :class="table.th">Billet</th>
                                <th scope="col" :class="table.th">MOS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="trooper in active" :key="trooper.name" :class="table.row">
                                <td :class="table.td"><a href="#" class="font-semibold hover:underline"><span class="mr-1 font-normal text-muted-foreground">{{ trooper.rank }}</span>{{ trooper.name }}</a></td>
                                <td :class="table.td">{{ trooper.billet }}</td>
                                <td :class="[table.td, 'text-muted-foreground']">{{ trooper.mos }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <h3 class="mt-6 mb-2 font-semibold">Left this section <span class="font-normal text-muted-foreground tabular-nums">{{ departed.length }}</span></h3>
                <ul class="text-muted-foreground">
                    <li v-for="trooper in departed" :key="trooper.name">{{ trooper.rank }} {{ trooper.name }} · {{ trooper.departed }}</li>
                </ul>
            </section>
        </div>
    </AppShell>
</template>
