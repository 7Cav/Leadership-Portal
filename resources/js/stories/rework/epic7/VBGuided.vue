<script setup>
import { computed } from 'vue';
import { PhCheck, PhPencilSimple, PhPlus, PhQuestion, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel, select } from '../foundation/foundation.js';
import RollcallPicked from '../epic3/VPicked.vue';
import { capture, collision, coverage, down, focus, games, HINT, MAIN, missingMain, people, SOURCE, troopersDown, troopersLinked, unmatched } from './data.js';

// Epic 7, variant B "Guided": the identities page is the roster in sections, each trooper with a slot per game that
// says what is linked and how, or offers to add one; adding opens in the row. On the picked roll call (Epic 3) the
// capture is said in a sentence, and the unmatched players come first as a short "who is this?" step with the
// suggestion as a button, so the marks below are final once they are answered. A server that cannot be read is said
// plainly, with when it is tried again.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['identities', 'identities-collision', 'capture', 'unmatched-link', 'telemetry-down', 'not-configured'].includes(value) },
});

const identities = computed(() => props.screen.startsWith('identities'));
const clash = computed(() => props.screen === 'identities-collision');
const sections = [...new Set(people.map((person) => person.section))].map((label) => ({ label, people: people.filter((person) => person.section === label) }));
const tail = (id) => (id.length > 12 ? `…${id.slice(-6)}` : id);
const linking = computed(() => props.screen === 'unmatched-link');
const intro = {
    capture: `Signings are read from the replies in the thread. ${capture.source} saw ${capture.seen} players on ${capture.server} between 19:00 and 21:00Z and marked ${capture.marked} troopers Attended.`,
    'unmatched-link': `Signings are read from the replies in the thread. ${capture.source} saw ${capture.seen} players on ${capture.server} between 19:00 and 21:00Z and marked ${capture.marked} troopers Attended.`,
    'telemetry-down': 'Signings are read from the replies in the thread. SP marks are yours to set this week.',
    'not-configured': 'Signings are read from the replies in the thread. SP marks are yours to set: this section has no server to read.',
};
</script>

<template>
    <!-- Game identities (7.2) -->
    <AppShell v-if="identities" active="roster" :crumbs="['Roster', 'Game identities']" title="Game identities">
        <template #description>1st Platoon · {{ coverage[MAIN].linked }} of {{ coverage[MAIN].total }} linked on Hell Let Loose, the game Alpha Company plays</template>
        <template #actions><FButton>Import identities</FButton></template>

        <div class="max-w-[960px]">
            <p class="mb-6 text-[16px] leading-7">
                <strong class="font-semibold">{{ missingMain.length }} troopers have no HLL identity yet</strong>, so their attendance cannot be read from the server: {{ missingMain.map((person) => person.name).join(', ') }}.
                Link each one once; matching is by ID, never by name.
            </p>

            <section v-for="group in sections" :key="group.label" class="mb-8">
                <h2 class="mb-2 text-[16px] font-semibold">{{ group.label }}</h2>
                <ul :class="[panel, 'divide-y divide-border']">
                    <li v-for="person in group.people" :key="person.id" class="px-5 py-3">
                        <div class="grid grid-cols-[minmax(0,1fr)_260px_260px] items-center gap-4">
                            <span class="min-w-0"><span class="font-medium">{{ person.name }}</span><span class="block truncate text-[12px] text-muted-foreground">{{ person.billet }}{{ person.note ? ` · ${person.note}` : '' }}</span></span>
                            <span v-for="game in games" :key="game.value">
                                <span v-if="person.ids[game.value]" class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-1.5">
                                    <span class="min-w-0"><span class="block text-[12px] text-muted-foreground">{{ game.short }} · {{ person.ids[game.value].kind }}</span><span class="block truncate font-mono text-[12px]">{{ person.ids[game.value].gamertag ?? tail(person.ids[game.value].id) }}</span></span>
                                    <span class="flex items-center gap-2"><span class="text-[12px] text-muted-foreground">{{ SOURCE[person.ids[game.value].source] }}</span><button type="button" class="grid size-6 place-items-center rounded hover:bg-muted" :aria-label="`Edit ${game.short} identity of ${person.name}`"><PhPencilSimple class="size-3.5" aria-hidden="true" /></button></span>
                                </span>
                                <button v-else type="button" class="flex h-[46px] w-full items-center gap-1.5 rounded-md border border-dashed px-3 text-left" :class="[game.value === MAIN ? 'border-destructive/50 text-destructive' : 'border-border text-muted-foreground', person.id === focus.id && game.value === MAIN ? 'bg-muted' : '']">
                                    <PhPlus class="size-3.5" aria-hidden="true" />Add {{ game.short }} identity
                                </button>
                            </span>
                        </div>

                        <form v-if="person.id === focus.id" class="mt-3 rounded-md bg-muted/60 px-4 py-4" @submit.prevent>
                            <p class="mb-3 font-semibold">{{ person.name }}'s Hell Let Loose identity</p>
                            <div class="grid grid-cols-[180px_minmax(0,1fr)] gap-4">
                                <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Kind of ID</span><select :class="select"><option v-for="kind in games[0].kinds" :key="kind">{{ kind }}</option></select></label>
                                <label class="block">
                                    <span class="mb-1.5 block text-[13px] font-semibold">Steam ID</span>
                                    <input :class="[input, 'font-mono']" :value="clash ? collision.typed : ''" :aria-invalid="clash" placeholder="76561198…" />
                                    <span v-if="!clash" class="mt-1 block text-[12px] text-muted-foreground">{{ HINT['Steam ID'] }}</span>
                                </label>
                            </div>
                            <p v-if="clash" role="alert" class="mt-3 flex items-start gap-2 text-destructive">
                                <PhWarning class="mt-0.5 size-4 shrink-0" weight="fill" aria-hidden="true" />
                                <span>That Steam ID is {{ collision.owner }}'s, linked {{ collision.since }}. Two troopers cannot share one ID, or one player would count twice. Check which of them it really belongs to; <a href="#" class="text-foreground underline underline-offset-2">open {{ collision.owner }}</a>.</span>
                            </p>
                            <div class="mt-4 flex gap-2"><FButton variant="primary" :disabled="clash">Link</FButton><FButton variant="ghost">Cancel</FButton></div>
                        </form>
                    </li>
                </ul>
            </section>
        </div>
    </AppShell>

    <!-- On the picked roll call (Epic 3) -->
    <RollcallPicked v-else screen="mark" :rows-override="screen === 'telemetry-down' || screen === 'not-configured' ? troopersDown : linking ? troopersLinked : null" :intro="intro[screen]">
        <template #capture>
            <section v-if="screen === 'capture' || linking" :class="[panel, 'mt-5 px-5 py-4']" aria-labelledby="b-who">
                <h3 id="b-who" class="flex items-center gap-2 font-semibold"><PhQuestion class="size-4 text-warning" weight="fill" aria-hidden="true" />{{ linking ? '1 player still to place' : `${unmatched.length} players on the server match nobody` }}</h3>
                <p class="mt-0.5 text-muted-foreground">Say who they are and their attendance fills in. The portal suggests, it never decides.</p>
                <ol class="mt-3 space-y-3">
                    <li v-for="(player, index) in unmatched" :key="player.id" class="rounded-md border border-border px-4 py-3" :class="linking && index === 0 ? 'border-success/50 bg-success/6' : ''">
                        <p><span class="font-semibold">{{ player.name }}</span> <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ tail(player.id) }} · {{ player.kind }}</span> <span class="ml-1 text-[12px] text-muted-foreground">· on the server {{ player.seen }}</span></p>
                        <p v-if="linking && index === 0" class="mt-2 flex items-center gap-2">
                            <PhCheck class="size-4 text-success" weight="bold" aria-hidden="true" />Linked to {{ player.suggest.name }} and marked Attended. <a href="#" class="underline underline-offset-2">Undo</a>
                        </p>
                        <div v-else class="mt-2 flex flex-wrap items-center gap-2">
                            <FButton v-if="player.suggest" size="sm">It's {{ player.suggest.name }}</FButton>
                            <FButton size="sm" variant="ghost">{{ player.suggest ? 'Someone else…' : 'Choose a trooper…' }}</FButton>
                            <FButton size="sm" variant="ghost">Not one of ours</FButton>
                            <span v-if="player.suggest" class="text-[12px] text-muted-foreground">Suggested: {{ player.suggest.why }}</span>
                        </div>
                    </li>
                </ol>
            </section>
            <section v-else :class="[panel, 'mt-5 border-l-[3px] px-5 py-4', screen === 'telemetry-down' ? 'border-l-warning' : 'border-l-info']">
                <template v-if="screen === 'telemetry-down'">
                    <h3 class="font-semibold">{{ down.title }}, so nothing was filled in from it</h3>
                    <p class="mt-1 text-muted-foreground">{{ down.reason }} The portal tried at {{ down.attempted }} and {{ down.retried }} and tries again {{ down.next }}. If it gets through, it fills in only the marks you have not set.</p>
                    <FButton size="sm" class="mt-3">Try again now</FButton>
                </template>
                <template v-else>
                    <h3 class="font-semibold">No server is set up to read attendance from</h3>
                    <p class="mt-1 text-muted-foreground">Alpha Company plays Hell Let Loose. Once an Admin adds its server in Games and servers, practices fill in on their own.</p>
                </template>
            </section>
        </template>
        <template #after><span /></template>
    </RollcallPicked>
</template>
