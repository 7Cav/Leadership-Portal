<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhCheck, PhMagnifyingGlass, PhPlus, PhWarning, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import { floating, input, panel, select } from '../foundation/foundation.js';
import RollcallPicked from '../epic3/VPicked.vue';
import { capture, collision, coverage, down, focus, games, HINT, people, troopersDown, unmatched } from './data.js';

// Epic 7, variant C "Inline": identities as a trooper-by-game grid, every cell either the linked ID or an empty slot,
// and the add form a popover on the cell itself. On the picked roll call (Epic 3) the server is one status line above
// the rows, and a trooper with no identity for the section's game gets a warning icon beside their name: it opens a
// popup to link one, offering the players the server saw who match nobody (the suggested one first) or a typed ID.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['identities', 'identities-collision', 'capture', 'unmatched-link', 'telemetry-down', 'not-configured'].includes(value) },
});

const identities = computed(() => props.screen.startsWith('identities'));
const clash = computed(() => props.screen === 'identities-collision');
const tail = (id) => (id.length > 12 ? `…${id.slice(-6)}` : id);
const linking = computed(() => props.screen === 'unmatched-link');
const live = computed(() => props.screen === 'capture' || linking.value);
// Roll call troopers with no identity for the section's game (Epic 3 ids): PVT N. Ferreira.
const unlinked = [9];
</script>

<template>
    <!-- Game identities (7.2) -->
    <AppShell v-if="identities" active="roster" :crumbs="['Roster', 'Game identities']" title="Game identities">
        <template #description>1st Platoon, Alpha Company · {{ games.map((game) => `${game.short} ${coverage[game.value].linked} of ${coverage[game.value].total}`).join(' · ') }}</template>
        <template #actions><FButton variant="ghost">1st Platoon <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton><FButton>Import</FButton></template>

        <div class="mb-3 flex items-center gap-3">
            <label class="flex h-8 w-[280px] items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground"><PhMagnifyingGlass class="size-4" aria-hidden="true" /><span class="sr-only">Find a trooper</span><input class="min-w-0 flex-1 bg-transparent outline-none placeholder:text-muted-foreground" placeholder="Find a trooper or an ID" /></label>
            <label class="flex items-center gap-2 text-[13px]"><input type="checkbox" class="size-4" />Only troopers missing HLL</label>
        </div>

        <div :class="[panel, 'relative max-w-[920px]']">
            <table class="w-full text-[14px]">
                <thead>
                    <tr class="border-b border-border">
                        <th scope="col" class="px-4 py-2 text-left text-[12px] font-semibold text-muted-foreground">Trooper</th>
                        <th v-for="game in games" :key="game.value" scope="col" class="w-[260px] px-4 py-2 text-left text-[12px] font-semibold text-muted-foreground">{{ game.label }}<span v-if="game.value === 'hll'" class="ml-1 font-normal">· played</span></th>
                    </tr>
                </thead>
                <tbody v-for="label in ['1st Section', '2nd Section', '3rd Section']" :key="label">
                    <tr><th scope="rowgroup" colspan="3" class="bg-muted/40 px-4 py-1 text-left text-[12px] font-semibold">{{ label }}</th></tr>
                    <tr v-for="person in people.filter((item) => item.section === label)" :key="person.id" class="border-t border-border">
                        <th scope="row" class="px-4 py-2 text-left font-normal">{{ person.name }}</th>
                        <td v-for="game in games" :key="game.value" class="relative px-2 py-1.5">
                            <span v-if="person.ids[game.value]" class="flex items-center gap-2 rounded px-2 py-1 hover:bg-muted">
                                <PhCheck class="size-3.5 text-success" weight="bold" aria-hidden="true" />
                                <span class="font-mono text-[12px]">{{ person.ids[game.value].gamertag ?? tail(person.ids[game.value].id) }}</span>
                                <span class="text-[12px] text-muted-foreground">{{ person.ids[game.value].kind.replace(' ID', '') }}</span>
                            </span>
                            <button v-else type="button" class="flex w-full items-center gap-1.5 rounded border border-dashed px-2 py-1 text-[13px]" :class="[game.value === 'hll' ? 'border-destructive/50 text-destructive' : 'border-transparent text-muted-foreground hover:border-border', person.id === focus.id && game.value === 'hll' ? 'bg-primary/10 outline-2 outline-primary' : '']">
                                <PhPlus class="size-3.5" aria-hidden="true" />{{ game.value === 'hll' ? 'Needs a link' : 'Add' }}
                            </button>

                            <!-- The add form, as a popover on the cell -->
                            <form v-if="person.id === focus.id && game.value === 'hll'" :class="[floating, 'absolute top-full left-2 z-30 mt-1 w-[360px] p-4']" @submit.prevent>
                                <div class="flex items-center justify-between"><p class="font-semibold">{{ person.name }} · HLL</p><button type="button" class="grid size-6 place-items-center rounded hover:bg-muted" aria-label="Close"><PhX class="size-3.5" aria-hidden="true" /></button></div>
                                <div class="mt-3 grid grid-cols-[120px_minmax(0,1fr)] gap-2">
                                    <label><span class="sr-only">Kind of ID</span><select :class="select"><option v-for="kind in games[0].kinds" :key="kind">{{ kind }}</option></select></label>
                                    <label><span class="sr-only">Steam ID</span><input :class="[input, 'font-mono']" :value="clash ? collision.typed : ''" :aria-invalid="clash" placeholder="76561198…" /></label>
                                </div>
                                <p v-if="clash" role="alert" class="mt-2 text-[13px] text-destructive">Already {{ collision.owner }}'s ({{ collision.ownerSection }}), since {{ collision.since }}. An ID belongs to one trooper.</p>
                                <p v-else class="mt-1.5 text-[12px] text-muted-foreground">{{ HINT['Steam ID'] }}</p>
                                <div class="mt-3 flex justify-end gap-2"><FButton size="sm" variant="ghost">Cancel</FButton><FButton size="sm" variant="primary" :disabled="clash">Link</FButton></div>
                            </form>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-[12px] text-muted-foreground">Matching is by ID, never by name. Every change is audited.</p>
    </AppShell>

    <!-- On the picked roll call (Epic 3) -->
    <RollcallPicked v-else screen="mark" :rows-override="live ? null : troopersDown" :intro="live ? 'Signings come from the thread and SP from the server. Change any that are wrong.' : 'Signings come from the thread. Choose every SP mark by hand this week.'">
        <template #capture>
            <!-- One short line: what was read and how much of it matched. The source, window and time are in the tooltip. -->
            <p class="mt-4 flex items-center gap-2 text-[13px]" :title="live ? `${capture.source} · ${capture.window} · read ${capture.capturedAt}` : undefined">
                <span class="size-2 rounded-full" :class="live ? 'bg-success' : screen === 'telemetry-down' ? 'bg-warning' : 'bg-muted-foreground/50'" aria-hidden="true" />
                <template v-if="live">Read from {{ capture.server }}<span class="text-muted-foreground">· {{ capture.matched }} of {{ capture.seen }} players matched</span></template>
                <template v-else-if="screen === 'telemetry-down'">The server could not be read<span class="text-muted-foreground">· next try {{ down.next }}</span><a href="#" class="underline underline-offset-2">Try now</a></template>
                <template v-else>No server set up for this section<a href="#" class="text-muted-foreground underline underline-offset-2">Games and servers</a></template>
            </p>
        </template>

        <!-- A trooper the server cannot see: no identity for the section's game. The icon opens the link popup. -->
        <template #after-name="{ trooper }">
            <span v-if="unlinked.includes(trooper.id)" class="relative inline-flex font-normal">
                <button
                    type="button"
                    class="grid size-6 place-items-center rounded-md text-warning hover:bg-warning/10"
                    :class="linking ? 'bg-warning/10 outline-2 outline-warning/60' : ''"
                    :aria-label="`${trooper.rank} ${trooper.name} has no Hell Let Loose identity: link one`"
                    :aria-expanded="linking"
                    :title="live ? 'No HLL identity: the server cannot see him. Click to link one.' : 'No HLL identity yet. Click to link one.'"
                >
                    <PhWarning class="size-4" weight="fill" aria-hidden="true" />
                </button>

                <form v-if="linking" :class="[floating, 'absolute top-full left-0 z-30 mt-1.5 w-[400px] p-4 text-left']" role="dialog" :aria-label="`Link a Hell Let Loose identity for ${trooper.rank} ${trooper.name}`" @submit.prevent>
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold">{{ trooper.rank }} {{ trooper.name }} has no HLL identity</p>
                            <p class="text-[12px] text-muted-foreground">So the server cannot see him. Link one and this practice fills in.</p>
                        </div>
                        <button type="button" class="grid size-6 shrink-0 place-items-center rounded hover:bg-muted" aria-label="Close"><PhX class="size-3.5" aria-hidden="true" /></button>
                    </div>

                    <fieldset class="mt-3">
                        <legend class="mb-1.5 text-[12px] font-semibold text-muted-foreground">On the server in the window, matching nobody</legend>
                        <label v-for="(player, index) in unmatched" :key="player.id" class="flex cursor-pointer items-start gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted has-[:checked]:bg-muted">
                            <input type="radio" name="player" class="mt-1 size-4" :checked="index === 0" />
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center justify-between gap-2"><span class="font-medium">{{ player.name }}</span><span class="text-[12px] tabular-nums text-muted-foreground">{{ player.seen }}</span></span>
                                <span class="block font-mono text-[12px] text-muted-foreground">{{ tail(player.id) }} · {{ player.kind }}</span>
                                <span v-if="player.suggest" class="block text-[12px] text-muted-foreground">Suggested: {{ player.suggest.why }}</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted"><input type="radio" name="player" class="size-4" /><span>Type an ID instead</span></label>
                    </fieldset>

                    <div class="mt-3 flex items-center justify-between gap-2 border-t border-border pt-3">
                        <span class="text-[12px] text-muted-foreground">Marks him Attended as auto</span>
                        <span class="flex gap-2"><FButton size="sm" variant="ghost">Cancel</FButton><FButton size="sm" variant="primary">Link Hawk_77</FButton></span>
                    </div>
                </form>
            </span>
        </template>
        <template #after>
            <p v-if="live" class="mt-2 text-[12px] text-muted-foreground"><PhWarning class="mr-1 inline size-3.5 text-warning" weight="fill" aria-hidden="true" />No game identity, so the server cannot see them: click the icon to link one. <a href="#" class="underline underline-offset-2">Players who are not ours</a></p>
            <span v-else />
        </template>
    </RollcallPicked>
</template>
