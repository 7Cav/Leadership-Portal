<script setup>
import { computed } from 'vue';
import { PhArrowRight, PhArrowUUpLeft } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import { table } from '../foundation/foundation.js';
import { placements } from './data.js';

// Placement changes, built as recommended: Org structure's second tab, a dated list of every move between units, newest
// first, so a wrong milpac edit is caught the day it happens. Each move reads from → to, with who made it; a move that
// was undone is struck through and the one that undid it says so. The span is three plain choices.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['list', 'empty'].includes(value) },
});

const empty = computed(() => props.screen === 'empty');
</script>

<template>
    <AppShell active="org" :crumbs="['Administration', 'Org structure', 'Placement changes']" title="Org structure">
        <div class="mb-4 flex items-center justify-between gap-4 border-b border-border">
            <div class="flex items-center gap-1" role="tablist">
                <button v-for="tab in ['Units', 'Placement changes']" :key="tab" type="button" role="tab" :aria-selected="tab !== 'Units'" class="-mb-px h-9 border-b-2 px-3" :class="tab !== 'Units' ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">{{ tab }}</button>
            </div>
            <div class="flex items-center gap-1 pb-1.5 text-compact" role="radiogroup" aria-label="Span">
                <span class="mr-1 text-muted-foreground">Last</span>
                <button v-for="span in placements.spans" :key="span" type="button" role="radio" :aria-checked="span === placements.days" class="h-7 rounded-md px-2.5" :class="span === placements.days ? 'bg-muted font-semibold' : 'text-muted-foreground hover:bg-muted'">{{ span }} days</button>
            </div>
        </div>

        <p class="mb-3 max-w-[70ch] text-compact text-muted-foreground">Every move between units, by the roster sync or an Admin. A move the sync made from a wrong milpac edit shows here the same day.</p>

        <div v-if="empty" class="rounded-md border border-dashed border-border px-6 py-12 text-center">
            <p class="font-semibold">No moves in the last {{ placements.days }} days</p>
            <p class="mt-1 text-muted-foreground">Nobody changed unit. Moves made before then are on each trooper’s page.</p>
        </div>

        <div v-else :class="[table.wrap, 'max-w-[960px]']">
            <table :class="table.table">
                <thead><tr :class="table.headRow"><th :class="[table.th, 'w-[76px]']" scope="col">Time</th><th :class="table.th" scope="col">Trooper</th><th :class="table.th" scope="col">Move</th><th :class="[table.th, 'w-[180px]']" scope="col">By</th></tr></thead>
                <tbody v-for="group in placements.groups" :key="group.day">
                    <tr><th scope="rowgroup" colspan="4" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-caption font-semibold">{{ group.day }}</th></tr>
                    <tr v-for="change in group.changes" :key="`${change.trooper}-${change.at}`" :class="table.row">
                        <td :class="[table.td, 'font-mono text-caption text-muted-foreground']">{{ change.at }}</td>
                        <td :class="table.td"><a href="#" class="font-medium hover:underline">{{ change.trooper }}</a></td>
                        <td :class="[table.td, 'py-2']">
                            <span class="flex items-center gap-2 font-mono text-compact" :class="change.reversedAt ? 'text-muted-foreground line-through decoration-muted-foreground/60' : ''">
                                <PhArrowUUpLeft v-if="change.reverses" class="size-4 text-info" aria-label="Undid an earlier move" />
                                {{ change.from }}<PhArrowRight class="size-3.5 text-muted-foreground" aria-hidden="true" />{{ change.to }}
                            </span>
                            <span v-if="change.reversedAt" class="block text-caption text-muted-foreground">Undone {{ change.reversedAt }}</span>
                            <span v-else-if="change.reverses" class="block text-caption text-muted-foreground">Undid the sync’s move</span>
                            <span v-else-if="change.note" class="block text-caption text-muted-foreground">{{ change.note }}</span>
                        </td>
                        <td :class="[table.td, change.by === 'Roster sync' ? 'text-muted-foreground' : '']">{{ change.by }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppShell>
</template>
