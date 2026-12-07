<script setup>
import { computed } from 'vue';
import { PhArrowsClockwise, PhCheck, PhPlus, PhUploadSimple, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { input, panel, select, table } from '../foundation/foundation.js';
import RollcallPicked from '../epic3/VPicked.vue';
import { capture, collision, coverage, down, focus, games, HINT, missingAny, missingMain, people, SOURCE, troopersDown, unmatched } from './data.js';

// Epic 7, variant A "Console": the identities page is a table of everyone in scope with a column per game, filter tabs
// for who still needs a link and a flyout to add one. On the picked roll call (Epic 3), capture is a stats strip above
// the rows (server, window, seen, matched, not matched, read at) and the unmatched players a table below them, each
// with a trooper picker and Dismiss. When the server cannot be read the strip turns into a notice and marking is manual.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['identities', 'identities-collision', 'capture', 'unmatched-link', 'telemetry-down', 'not-configured'].includes(value) },
});

const identities = computed(() => props.screen.startsWith('identities'));
const clash = computed(() => props.screen === 'identities-collision');
const tail = (id) => (id.length > 12 ? `…${id.slice(-6)}` : id);
const pct = (game) => Math.round((coverage[game].linked / coverage[game].total) * 100);
const rollcallIntro = {
    'telemetry-down': 'Signings are read from the replies in the thread. The server could not be read, so choose every SP mark by hand.',
    'not-configured': 'Signings are read from the replies in the thread. No game server is set up for this section, so choose every SP mark by hand.',
};
const stats = [
    { label: 'Server', value: `${capture.source} · ${capture.server}` },
    { label: 'Window', value: capture.window },
    { label: 'Seen', value: capture.seen },
    { label: 'Matched', value: capture.matched },
    { label: 'Not matched', value: capture.unmatched, warn: true },
    { label: 'Read at', value: capture.capturedAt },
];
</script>

<template>
    <!-- Game identities (7.2) -->
    <AppShell v-if="identities" active="roster" :crumbs="['Roster', 'Game identities']" title="Game identities" description="Link each trooper's in-game ID once, so attendance at practice can be read from the server." :aside-width="380">
        <template #actions><FButton><PhUploadSimple class="size-4" aria-hidden="true" />Import identities</FButton></template>

        <div class="mb-4 grid grid-cols-3 gap-3">
            <div v-for="game in games" :key="game.value" :class="[panel, 'px-4 py-3']">
                <p class="text-[12px] text-muted-foreground">{{ game.label }}<span v-if="game.value === 'hll'"> · Alpha Company's game</span></p>
                <p class="mt-0.5 text-[18px] font-semibold tabular-nums">{{ pct(game.value) }}% <span class="text-[13px] font-normal text-muted-foreground">{{ coverage[game.value].linked }} of {{ coverage[game.value].total }} linked</span></p>
                <span class="mt-2 block h-1 overflow-hidden rounded-full bg-border" aria-hidden="true"><span class="block h-full bg-foreground/60" :style="{ width: `${pct(game.value)}%` }" /></span>
            </div>
            <div :class="[panel, 'px-4 py-3']">
                <p class="text-[12px] text-muted-foreground">Read on the server</p>
                <p class="mt-0.5">{{ games.map((game) => `${game.short} by ${game.capture}`).join(' · ') }}</p>
                <p class="mt-1 text-[12px] text-muted-foreground">Read-only. Matching is by ID, never by name.</p>
            </div>
        </div>

        <div class="mb-3 flex items-center gap-1 border-b border-border" role="tablist">
            <button v-for="tab in [{ label: 'Missing HLL', n: missingMain.length }, { label: 'Missing any game', n: missingAny.length }, { label: 'Everyone', n: people.length, on: true }]" :key="tab.label" type="button" role="tab" :aria-selected="!!tab.on" class="-mb-px flex h-9 items-center gap-1.5 border-b-2 px-3" :class="tab.on ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">
                {{ tab.label }} <span class="text-[12px] tabular-nums text-muted-foreground">{{ tab.n }}</span>
            </button>
        </div>

        <div :class="table.wrap">
            <table :class="table.table">
                <thead><tr :class="table.headRow"><th :class="table.th">Trooper</th><th :class="table.th">Section</th><th v-for="game in games" :key="game.value" :class="table.th">{{ game.label }}</th></tr></thead>
                <tbody>
                    <tr v-for="person in people" :key="person.id" :class="[table.row, person.id === focus.id ? 'bg-primary/8 hover:bg-primary/8' : '']">
                        <td :class="table.td"><a href="#" class="font-medium hover:underline">{{ person.name }}</a><span class="ml-1.5 text-[12px] text-muted-foreground">{{ person.billet }}</span></td>
                        <td :class="[table.td, 'text-muted-foreground']">{{ person.section }}</td>
                        <td v-for="game in games" :key="game.value" :class="table.td">
                            <span v-if="person.ids[game.value]" class="flex items-center gap-2"><span class="font-mono text-[12px]">{{ tail(person.ids[game.value].id) }}</span><span class="text-[12px] text-muted-foreground">{{ person.ids[game.value].kind }}</span></span>
                            <a v-else href="#" class="inline-flex items-center gap-1 text-[13px]" :class="game.value === 'hll' ? 'text-destructive underline underline-offset-2' : 'text-muted-foreground hover:text-foreground'"><PhPlus class="size-3.5" aria-hidden="true" />Add</a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <template #aside>
            <div class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div><h2 class="text-[16px] font-semibold">{{ focus.name }}</h2><p class="text-muted-foreground">{{ focus.billet }} · {{ focus.section }}</p></div>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <form class="flex-1 space-y-4 overflow-y-auto px-5 py-4" @submit.prevent>
                    <p class="font-semibold">Add a Hell Let Loose identity</p>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Kind of ID</span><select :class="select"><option v-for="kind in games[0].kinds" :key="kind">{{ kind }}</option></select></label>
                    <label class="block">
                        <span class="mb-1.5 block text-[13px] font-semibold">Steam ID</span>
                        <input :class="[input, 'font-mono']" :value="clash ? collision.typed : ''" :aria-invalid="clash" placeholder="76561198…" />
                        <span v-if="clash" class="mt-1.5 block text-[13px] text-destructive">This Steam ID is already linked to {{ collision.owner }} ({{ collision.ownerSection }}) since {{ collision.since }}. One ID belongs to one trooper; remove it there first if it was linked to the wrong person.</span>
                        <span v-else class="mt-1 block text-[12px] text-muted-foreground">{{ HINT['Steam ID'] }}</span>
                    </label>
                    <label class="flex items-start gap-2"><input type="checkbox" class="mt-0.5 size-4" checked /><span>Also link it on every game that uses this Steam account<span class="block text-[12px] text-muted-foreground">Only Hell Let Loose asks for Steam today.</span></span></label>
                    <div class="flex gap-2 border-t border-border pt-4"><FButton variant="primary" :disabled="clash">Link identity</FButton><FButton variant="ghost">Cancel</FButton></div>
                    <div class="border-t border-border pt-4">
                        <p class="mb-1 text-[13px] font-semibold">Arma Reforger</p>
                        <p class="text-muted-foreground">Not linked. Alpha Company does not play it, so it is optional.</p>
                    </div>
                    <p class="text-[12px] text-muted-foreground">Every link, edit and removal is written to the audit log. Sources: {{ Object.values(SOURCE).join(', ') }}.</p>
                </form>
            </div>
        </template>
    </AppShell>

    <!-- On the picked roll call (Epic 3): capture, unmatched, fallback (7.7 to 7.9) -->
    <RollcallPicked v-else screen="mark" :rows-override="screen === 'telemetry-down' || screen === 'not-configured' ? troopersDown : null" :intro="rollcallIntro[screen] ?? null">
        <template #capture>
            <dl v-if="screen === 'capture' || screen === 'unmatched-link'" :class="[panel, 'mt-5 grid grid-cols-[1.3fr_1.4fr_0.6fr_0.7fr_0.8fr_1fr] divide-x divide-border']">
                <div v-for="stat in stats" :key="stat.label" class="min-w-0 px-3 py-2">
                    <dt class="text-[12px] text-muted-foreground">{{ stat.label }}</dt>
                    <dd class="truncate tabular-nums" :class="stat.warn ? 'font-semibold text-warning' : 'font-medium'">{{ stat.value }}</dd>
                </div>
            </dl>
            <FNotice v-else-if="screen === 'telemetry-down'" tone="warning" :title="`${down.title}: mark SP by hand`" class="mt-5">
                {{ down.reason }} Tried {{ down.attempted }} and {{ down.retried }}; next try {{ down.next }}. Marks you set now stay yours if the server comes back.
                <span class="mt-2 flex gap-2"><FButton size="sm"><PhArrowsClockwise class="size-4" aria-hidden="true" />Try again now</FButton></span>
            </FNotice>
            <FNotice v-else tone="info" title="Attendance is not read from a server for this section" class="mt-5">
                Alpha Company plays Hell Let Loose, but no HLL server is set up for capture. An Admin adds one in Games and servers; until then SP is marked by hand.
            </FNotice>
        </template>
        <template #after>
            <section v-if="screen === 'capture' || screen === 'unmatched-link'" class="mt-8" aria-labelledby="a-unm">
                <h3 id="a-unm" class="font-semibold">Players not matched to a trooper <span class="font-normal text-muted-foreground tabular-nums">{{ unmatched.length }}</span></h3>
                <p class="mb-2 text-[12px] text-muted-foreground">Seen on {{ capture.server }} in the window, but their ID links to nobody. Nothing is assigned until you choose.</p>
                <div :class="table.wrap">
                    <table :class="table.table">
                        <thead><tr :class="table.headRow"><th :class="table.th">Player</th><th :class="table.th">ID</th><th :class="table.th">On the server</th><th :class="table.th">Link to</th><th :class="table.th"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            <tr v-for="(player, index) in unmatched" :key="player.id" :class="[table.row, screen === 'unmatched-link' && index === 0 ? 'bg-primary/8 hover:bg-primary/8' : '']">
                                <td :class="[table.td, 'font-medium']">{{ player.name }}</td>
                                <td :class="[table.td, 'font-mono text-[12px] text-muted-foreground']">{{ tail(player.id) }} · {{ player.kind }}</td>
                                <td :class="[table.td, 'tabular-nums']">{{ player.seen }}</td>
                                <td :class="[table.td, 'w-[260px] py-1.5']">
                                    <select :class="select" :aria-label="`Link ${player.name} to a trooper`">
                                        <option>{{ player.suggest && screen === 'unmatched-link' ? player.suggest.name : 'Choose a trooper' }}</option>
                                        <option v-if="player.suggest && screen !== 'unmatched-link'">{{ player.suggest.name }} (suggested)</option>
                                    </select>
                                    <span v-if="player.suggest" class="mt-0.5 block text-[12px] text-muted-foreground">Suggested: {{ player.suggest.why }}</span>
                                </td>
                                <td :class="[table.td, 'text-right whitespace-nowrap']">
                                    <FButton v-if="screen === 'unmatched-link' && index === 0" size="sm" variant="primary"><PhCheck class="size-4" aria-hidden="true" />Link and mark Attended</FButton>
                                    <FButton v-else size="sm" variant="ghost">Not one of ours</FButton>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="screen === 'unmatched-link'" class="mt-2 text-[12px] text-muted-foreground">Saves {{ unmatched[0].name }}'s {{ unmatched[0].kind }} as {{ unmatched[0].suggest.name }}'s HLL identity (from roll call) and marks him Attended as auto. A manual mark would stay.</p>
            </section>
            <p v-else class="mt-3 text-[12px] text-muted-foreground">No auto marks this week: every SP mark above is set by hand.</p>
        </template>
    </RollcallPicked>
</template>
