<script setup>
import { computed } from 'vue';
import { PhPlus, PhUploadSimple, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel, select, table } from '../foundation/foundation.js';
import { collision, coverage, focus, games, HINT, missingAny, missingMain, people, SOURCE } from './data.js';

// Epic 7, variant A "Console": the identities page is a table of everyone in scope with a column per game, filter tabs
// for who still needs a link and a flyout to add one. Only the identities page was picked from A; the roll call
// capture is variant C's.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['identities', 'identities-collision'].includes(value) },
});

const clash = computed(() => props.screen === 'identities-collision');
const tail = (id) => (id.length > 12 ? `…${id.slice(-6)}` : id);
const pct = (game) => Math.round((coverage[game].linked / coverage[game].total) * 100);
</script>

<template>
    <!-- Game identities (7.2) -->
    <AppShell active="roster" :crumbs="['Roster', 'Game identities']" title="Game identities" description="Link each trooper's in-game ID once, so attendance at practice can be read from the server." :aside-width="380">
        <template #actions><FButton><PhUploadSimple class="size-4" aria-hidden="true" />Import identities</FButton></template>

        <div class="mb-4 grid grid-cols-3 gap-3">
            <div v-for="game in games" :key="game.value" :class="[panel, 'px-4 py-3']">
                <p class="text-caption text-muted-foreground">{{ game.label }}<span v-if="game.value === 'hll'"> · Alpha Company's game</span></p>
                <p class="mt-0.5 text-heading font-semibold tabular-nums">{{ pct(game.value) }}% <span class="text-compact font-normal text-muted-foreground">{{ coverage[game.value].linked }} of {{ coverage[game.value].total }} linked</span></p>
                <span class="mt-2 block h-1 overflow-hidden rounded-full bg-border" aria-hidden="true"><span class="block h-full bg-foreground/60" :style="{ width: `${pct(game.value)}%` }" /></span>
            </div>
            <div :class="[panel, 'px-4 py-3']">
                <p class="text-caption text-muted-foreground">Read on the server</p>
                <p class="mt-0.5">{{ games.map((game) => `${game.short} by ${game.capture}`).join(' · ') }}</p>
                <p class="mt-1 text-caption text-muted-foreground">Read-only. Matching is by ID, never by name.</p>
            </div>
        </div>

        <div class="mb-3 flex items-center gap-1 border-b border-border" role="tablist">
            <button v-for="tab in [{ label: 'Missing HLL', n: missingMain.length }, { label: 'Missing any game', n: missingAny.length }, { label: 'Everyone', n: people.length, on: true }]" :key="tab.label" type="button" role="tab" :aria-selected="!!tab.on" class="-mb-px flex h-9 items-center gap-1.5 border-b-2 px-3" :class="tab.on ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">
                {{ tab.label }} <span class="text-caption tabular-nums text-muted-foreground">{{ tab.n }}</span>
            </button>
        </div>

        <div :class="table.wrap">
            <table :class="table.table">
                <thead><tr :class="table.headRow"><th :class="table.th">Trooper</th><th :class="table.th">Section</th><th v-for="game in games" :key="game.value" :class="table.th">{{ game.label }}</th></tr></thead>
                <tbody>
                    <tr v-for="person in people" :key="person.id" :class="[table.row, person.id === focus.id ? 'bg-primary/8 hover:bg-primary/8' : '']">
                        <td :class="table.td"><a href="#" class="font-medium hover:underline">{{ person.name }}</a><span class="ml-1.5 text-caption text-muted-foreground">{{ person.billet }}</span></td>
                        <td :class="[table.td, 'text-muted-foreground']">{{ person.section }}</td>
                        <td v-for="game in games" :key="game.value" :class="table.td">
                            <span v-if="person.ids[game.value]" class="flex items-center gap-2"><span class="font-mono text-caption">{{ tail(person.ids[game.value].id) }}</span><span class="text-caption text-muted-foreground">{{ person.ids[game.value].kind }}</span></span>
                            <a v-else href="#" class="inline-flex items-center gap-1 text-compact" :class="game.value === 'hll' ? 'text-destructive underline underline-offset-2' : 'text-muted-foreground hover:text-foreground'"><PhPlus class="size-3.5" aria-hidden="true" />Add</a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <template #aside>
            <div class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div><h2 class="text-section font-semibold">{{ focus.name }}</h2><p class="text-muted-foreground">{{ focus.billet }} · {{ focus.section }}</p></div>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <form class="flex-1 space-y-4 overflow-y-auto px-5 py-4" @submit.prevent>
                    <p class="font-semibold">Add a Hell Let Loose identity</p>
                    <label class="block"><span class="mb-1.5 block text-compact font-semibold">Kind of ID</span><select :class="select"><option v-for="kind in games[0].kinds" :key="kind">{{ kind }}</option></select></label>
                    <label class="block">
                        <span class="mb-1.5 block text-compact font-semibold">Steam ID</span>
                        <input :class="[input, 'font-mono']" :value="clash ? collision.typed : ''" :aria-invalid="clash" placeholder="76561198…" />
                        <span v-if="clash" class="mt-1.5 block text-compact text-destructive">This Steam ID is already linked to {{ collision.owner }} ({{ collision.ownerSection }}) since {{ collision.since }}. One ID belongs to one trooper; remove it there first if it was linked to the wrong person.</span>
                        <span v-else class="mt-1 block text-caption text-muted-foreground">{{ HINT['Steam ID'] }}</span>
                    </label>
                    <label class="flex items-start gap-2"><input type="checkbox" class="mt-0.5 size-4" checked /><span>Also link it on every game that uses this Steam account<span class="block text-caption text-muted-foreground">Only Hell Let Loose asks for Steam today.</span></span></label>
                    <div class="flex gap-2 border-t border-border pt-4"><FButton variant="primary" :disabled="clash">Link identity</FButton><FButton variant="ghost">Cancel</FButton></div>
                    <div class="border-t border-border pt-4">
                        <p class="mb-1 text-compact font-semibold">Arma Reforger</p>
                        <p class="text-muted-foreground">Not linked. Alpha Company does not play it, so it is optional.</p>
                    </div>
                    <p class="text-caption text-muted-foreground">Every link, edit and removal is written to the audit log. Sources: {{ Object.values(SOURCE).join(', ') }}.</p>
                </form>
            </div>
        </template>
    </AppShell>
</template>
