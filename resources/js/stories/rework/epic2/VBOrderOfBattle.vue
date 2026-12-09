<script setup>
import { computed } from 'vue';
import { PhArrowsClockwise, PhCaretDown, PhCheckCircle, PhDownloadSimple, PhStar, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { floating, input, panel, select } from '../foundation/foundation.js';
import { lastImport, RUN_STATUS, runs, sectionOptions, sections, strength, sync, unit, unplaced } from './data.js';

// Epic 2, variant B "Order of battle": the platoon drawn the way a unit is drawn on paper, one block per section with
// its leader on top (Jens's October pick S2). Troopers the sync could not place wait in a tray beside the blocks, and
// placing one is a short dialog, because it is a personnel action that needs a reason. The sync page leads with its
// problems: a week of runs as a strip, then only the runs that went wrong.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['roster', 'roster-stale', 'unplaced', 'unplaced-none', 'sync'].includes(value) },
});

const stale = computed(() => props.screen === 'roster-stale');
const tray = computed(() => props.screen === 'unplaced' || props.screen === 'roster' || props.screen === 'roster-stale');

// A week of runs, 6 a day, oldest first: the strip on the sync page.
const strip = Array.from({ length: 42 }, (_, index) => (index === 37 ? 'failed' : index === 38 ? 'partial' : index === 21 ? 'failed' : 'success'));
const problems = runs.filter((run) => run.status !== 'success');
const STRIP = { success: 'bg-success/70', partial: 'bg-warning', failed: 'bg-destructive' };
</script>

<template>
    <!-- Roster sync (admin): problems first. -->
    <AppShell v-if="screen === 'sync'" active="sync" :crumbs="['Administration', 'Roster sync']" title="Roster sync" description="The portal copies the Cav roster every 4 hours. The forum stays the record; nothing is written back.">
        <template #actions>
            <FButton>Import org structure</FButton>
            <FButton variant="primary"><PhArrowsClockwise class="size-4" aria-hidden="true" />Sync now</FButton>
        </template>

        <section :class="[panel, 'mb-6 p-5']" aria-labelledby="health">
            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <h2 id="health" class="flex items-center gap-2 text-[16px] font-semibold">
                    <PhCheckCircle class="size-5 text-success" weight="fill" aria-hidden="true" />
                    Up to date
                </h2>
                <p class="text-muted-foreground tabular-nums">Last sync 17:02Z · next 21:02Z · 1,184 troopers</p>
            </div>
            <div class="mt-4">
                <p class="mb-1.5 text-[12px] text-muted-foreground">The last 7 days, one mark per run</p>
                <ol class="grid grid-cols-[repeat(42,minmax(0,1fr))] gap-[3px]" aria-label="Sync runs, last 7 days: 40 succeeded, 1 partial, 2 failed">
                    <li v-for="(status, index) in strip" :key="index" class="h-6 rounded-[2px]" :class="STRIP[status]" :title="RUN_STATUS[status].label" />
                </ol>
                <div class="mt-1 flex justify-between text-[12px] text-muted-foreground"><span>Tue 1 Dec</span><span>Today</span></div>
            </div>
        </section>

        <h2 class="mb-3 text-[16px] font-semibold">Runs that went wrong <span class="font-normal text-muted-foreground tabular-nums">{{ problems.length }}</span></h2>
        <ul :class="[panel, 'mb-8 divide-y divide-border']">
            <li v-for="run in problems" :key="run.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
                <FBadge :tone="RUN_STATUS[run.status].tone">{{ RUN_STATUS[run.status].label }}</FBadge>
                <span class="font-mono text-[13px]">{{ run.at }}</span>
                <span class="min-w-0 flex-1">{{ run.note }}</span>
                <a href="#" class="underline underline-offset-2">Details</a>
            </li>
        </ul>

        <h2 class="mb-3 text-[16px] font-semibold">Last org import</h2>
        <div :class="[panel, 'grid gap-6 p-5 sm:grid-cols-3']">
            <div><p class="text-[12px] text-muted-foreground">Created</p><p class="mt-0.5"><strong class="font-semibold tabular-nums">{{ lastImport.created.units }}</strong> units, <strong class="font-semibold tabular-nums">{{ lastImport.created.mappings }}</strong> billet mappings</p></div>
            <div><p class="text-[12px] text-muted-foreground">Already up to date</p><p class="mt-0.5 tabular-nums">{{ lastImport.unchanged.units }} units, {{ lastImport.unchanged.mappings }} mappings</p></div>
            <div><p class="text-[12px] text-muted-foreground">Skipped</p><p class="mt-0.5"><span class="tabular-nums">{{ lastImport.skipped.length }}</span> positions · <a href="#" class="underline underline-offset-2">See which</a></p></div>
            <p class="text-[12px] text-muted-foreground sm:col-span-3">{{ lastImport.at }} by {{ lastImport.by }}</p>
        </div>
    </AppShell>

    <!-- The order of battle -->
    <AppShell v-else active="roster" :crumbs="['Roster', ...unit.path]" :title="unit.label">
        <template #description>
            {{ strength.active }} active · <span :class="stale ? 'font-semibold text-warning' : ''">Cav roster, synced {{ stale ? sync.staleSince : sync.lastSuccess }}</span>
            <template v-if="screen === 'unplaced-none'"> · all synced troopers are placed</template>
        </template>
        <template #actions>
            <FButton>Alpha Company › 1st Platoon <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
            <FButton><PhDownloadSimple class="size-4" aria-hidden="true" />Export</FButton>
        </template>

        <FNotice v-if="stale" tone="warning" title="Showing the roster from 09:02Z" class="mb-5">
            The last two syncs failed: {{ sync.failure }} The next try is at 21:02Z.
            <template #action><FButton size="sm">See sync runs</FButton></template>
        </FNotice>

        <div class="grid items-start gap-4" :class="tray ? 'grid-cols-[repeat(4,minmax(0,1fr))_260px]' : 'grid-cols-4'">
            <section v-for="section in sections" :key="section.id" :class="panel" :aria-labelledby="`sec-${section.id}`">
                <header class="border-b border-border px-4 py-3">
                    <div class="flex items-baseline justify-between gap-2">
                        <h2 :id="`sec-${section.id}`" class="font-semibold">{{ section.label }}</h2>
                        <span class="text-muted-foreground tabular-nums">{{ section.troopers.filter((trooper) => trooper.status === 'active').length }}</span>
                    </div>
                    <p class="font-mono text-[12px] text-muted-foreground">{{ section.designation }}</p>
                </header>
                <ul class="py-1">
                    <li v-for="trooper in section.troopers" :key="trooper.name" class="px-4 py-1.5" :class="trooper.status === 'departed' ? 'text-muted-foreground' : ''">
                        <p class="flex items-center gap-1.5">
                            <PhStar v-if="trooper.leader" class="size-3 text-gold-ink" weight="fill" aria-label="Leader" />
                            <span class="w-9 shrink-0 text-[12px] text-muted-foreground">{{ trooper.rank }}</span>
                            <a href="#" class="truncate hover:underline" :class="trooper.leader && trooper.status !== 'departed' ? 'font-semibold' : ''">{{ trooper.name }}</a>
                            <span v-if="trooper.source === 'manual'" class="ml-auto text-[11px] text-info" title="Placed by hand">by hand</span>
                        </p>
                        <p class="truncate pl-[3.1rem] text-[12px] text-muted-foreground">{{ trooper.status === 'departed' ? trooper.departed : trooper.billet }}</p>
                    </li>
                </ul>
            </section>

            <!-- The tray: troopers the sync could not place. -->
            <section v-if="tray" class="rounded-md border border-dashed border-warning/60 bg-warning/5" aria-labelledby="tray-title">
                <header class="px-4 py-3">
                    <h2 id="tray-title" class="font-semibold">Not placed <span class="font-normal text-muted-foreground tabular-nums">{{ unplaced.length }}</span></h2>
                    <p class="text-[12px] text-muted-foreground">The sync could not match their Cav position to a section.</p>
                </header>
                <ul class="space-y-2 px-3 pb-3">
                    <li v-for="trooper in unplaced" :key="trooper.id" class="rounded-md border border-border bg-card px-3 py-2.5">
                        <p class="font-semibold">{{ trooper.rank }} {{ trooper.name }}</p>
                        <p class="font-mono text-[12px] text-muted-foreground">{{ trooper.reported }}</p>
                        <FButton size="sm" class="mt-2">Place…</FButton>
                    </li>
                </ul>
            </section>
        </div>

        <!-- Placement dialog -->
        <div v-if="screen === 'unplaced'" class="fixed inset-0 z-30 grid place-items-center bg-foreground/20 p-6">
            <form :class="[floating, 'w-full max-w-[460px]']" role="dialog" aria-modal="true" aria-labelledby="place-title" @submit.prevent>
                <div class="flex items-start justify-between gap-3 px-6 pt-5">
                    <div>
                        <h2 id="place-title" class="text-[18px] font-semibold">Place PVT D. Hollis</h2>
                        <p class="mt-1 text-muted-foreground">The Cav roster says <span class="font-mono text-[13px] text-foreground">Trooper 4/1/A/1-7</span>, but 1st Platoon has no 4th Section.</p>
                    </div>
                    <button type="button" class="grid size-7 shrink-0 place-items-center rounded hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </div>
                <div class="space-y-4 px-6 py-5">
                    <label class="block">
                        <span class="mb-1.5 block font-semibold">Section</span>
                        <select :class="select"><option v-for="option in sectionOptions" :key="option" :selected="option === '3rd Section'">{{ option }}</option></select>
                    </label>
                    <label class="block">
                        <span class="mb-1.5 block font-semibold">Reason <span class="font-normal text-muted-foreground">(required, kept in the audit log)</span></span>
                        <textarea :class="[input, 'h-20 py-2']" required placeholder="Why this section?" />
                    </label>
                    <p class="text-[12px] text-muted-foreground">Stays through future syncs, until the Cav roster gives a section that exists.</p>
                </div>
                <div class="flex justify-end gap-2 border-t border-border px-6 py-3">
                    <FButton variant="ghost">Cancel</FButton>
                    <FButton variant="primary" disabled>Place trooper</FButton>
                </div>
            </form>
        </div>
    </AppShell>
</template>
