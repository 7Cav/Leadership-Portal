<script setup>
import { PhArrowSquareOut, PhArrowsClockwise, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { panel } from '../foundation/foundation.js';
import { loaReview, loaRuns, loaSync, RUN_STATUS } from './data.js';

// Epic 4, the picked LOA sync page (from variant C "Heat map workspace"): runs on the left, the selected run on the
// right. The rest of variant C was not picked.
</script>

<template>
    <!-- Administration: LOA sync as runs and the selected run -->
    <AppShell active="sync" :crumbs="['Administration', 'Roster sync', 'LOA']" title="LOA sync" :description="`${loaSync.source}, ${loaSync.every} · last good ${loaSync.lastSuccess}`">
        <template #actions><FButton variant="primary"><PhArrowsClockwise class="size-4" aria-hidden="true" />Sync now</FButton></template>
        <div class="grid grid-cols-[320px_minmax(0,1fr)] gap-5">
            <ul :class="[panel, 'self-start py-1']" aria-label="Runs">
                <li v-for="(run, index) in loaRuns" :key="run.id">
                    <a href="#" class="relative flex items-center justify-between gap-2 px-4 py-2.5 hover:bg-muted/60" :class="index === 0 ? 'bg-muted before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-r before:bg-primary' : ''" :aria-current="index === 0 ? 'true' : undefined">
                        <span><span class="block font-mono text-compact">{{ run.at.slice(4) }}</span><span class="block text-caption text-muted-foreground">{{ run.trigger }}</span></span>
                        <FBadge :tone="RUN_STATUS[run.status].tone">{{ RUN_STATUS[run.status].label }}</FBadge>
                    </a>
                </li>
            </ul>
            <section :class="panel" aria-labelledby="run">
                <header class="flex flex-wrap items-baseline justify-between gap-3 border-b border-border px-5 py-3">
                    <h2 id="run" class="font-semibold">Run {{ loaRuns[0].at }}</h2>
                    <p class="text-caption text-muted-foreground tabular-nums">{{ loaRuns[0].created }} new · {{ loaRuns[0].updated }} updated · {{ loaRuns[0].review }} in review · took {{ loaRuns[0].duration }}</p>
                </header>
                <div class="px-5 py-4">
                    <h3 class="flex items-center gap-2 font-semibold"><PhWarning class="size-4 text-warning" weight="fill" aria-hidden="true" />Not read, kept for review</h3>
                    <p class="mt-0.5 mb-3 text-caption text-muted-foreground">Never guessed, never counted as absence. Fixed on the forum, they are read on the next run.</p>
                    <div class="divide-y divide-border rounded-md border border-border">
                        <div v-for="row in loaReview" :key="row.id" class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_auto] items-center gap-4 px-4 py-2.5">
                            <span><span class="font-medium">{{ row.trooper }}</span><span class="block font-mono text-caption text-muted-foreground">{{ row.unit }} · {{ row.type }}</span></span>
                            <span><span class="font-mono text-compact">{{ row.raw }}</span><span class="block text-caption text-muted-foreground">{{ row.why }}</span></span>
                            <a href="#" class="inline-flex items-center gap-1 text-compact underline underline-offset-2">Thread <PhArrowSquareOut class="size-3.5" aria-hidden="true" /></a>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </AppShell>
</template>
