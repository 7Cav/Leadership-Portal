<script setup>
import { computed } from 'vue';
import { PhArrowsClockwise, PhCheckCircle, PhDotsThree, PhPlugsConnected, PhPlus, PhWarningCircle, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import ServerSort from './ServerSort.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { input, select, table } from '../foundation/foundation.js';
import { credentials, down, editing, fetched, firstRun, gameName, games, INTERFACES, READING, serverName, servers, toCheck } from './data.js';

// Games and servers, variant A "Console": one admin page with two tabs. Games is a table with one status column for
// how attendance reading stands; editing, adding and a game's connections open in a flyout on the right. Servers is
// the fetched list edited in place, a row with unsaved changes marked and saved on its own.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['games', 'game-edit', 'servers', 'feed-down', 'first-run'].includes(value) },
    // The Servers tab as this variant's table edited in place, or as variant B's lists sorted by what needs doing.
    serversView: { type: String, default: 'table', validator: (value) => ['table', 'sorted'].includes(value) },
});

const tab = computed(() => (props.screen === 'servers' ? 'servers' : 'games'));
const failing = computed(() => props.screen === 'feed-down');
const empty = computed(() => props.screen === 'first-run');
const flyout = computed(() => (props.screen === 'game-edit' ? 'edit' : failing.value ? 'connections' : props.screen === 'first-run' ? 'add' : null));
const list = computed(() => (empty.value ? [] : games.map((game) => (failing.value && game.slug === down.game ? { ...game, reading: 'failing' } : game))));
const keys = computed(() => (empty.value ? firstRun.credentials : credentials));
const hll = games[0];
// With the flyout open the table loses its Player IDs column, so every row stays on one line.
const compact = computed(() => flyout.value !== null);
</script>

<template>
    <AppShell active="games" :crumbs="['Administration', 'Games and servers']" title="Games and servers" description="The games troopers link an identity for, and the servers attendance is read from." :aside-width="flyout ? 400 : 0">
        <template #actions>
            <FButton v-if="tab === 'servers'"><PhArrowsClockwise class="size-4" aria-hidden="true" />Fetch servers</FButton>
            <FButton v-else variant="primary"><PhPlus class="size-4" aria-hidden="true" />Add a game</FButton>
        </template>

        <div class="mb-4 flex items-center justify-between gap-4 border-b border-border">
            <div class="flex items-center gap-1" role="tablist">
                <button v-for="item in [{ id: 'games', label: 'Games', n: list.length }, { id: 'servers', label: 'Servers', n: empty ? 0 : servers.length }]" :key="item.id" type="button" role="tab" :aria-selected="tab === item.id" class="-mb-px flex h-9 items-center gap-1.5 border-b-2 px-3" :class="tab === item.id ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">
                    {{ item.label }}<span class="text-[12px] font-normal text-muted-foreground">{{ item.n }}</span>
                </button>
            </div>
            <!-- The credentials, as one quiet line: they live in env, so the page can only say whether they are set. -->
            <p class="flex items-center gap-3 pb-2 text-[12px] text-muted-foreground">
                <span v-for="key in keys" :key="key.interface" class="flex items-center gap-1">
                    <PhCheckCircle v-if="key.set" class="size-3.5 text-success" weight="fill" aria-hidden="true" />
                    <PhWarningCircle v-else class="size-3.5 text-warning" weight="fill" aria-hidden="true" />
                    {{ INTERFACES[key.interface].label }} {{ key.set ? 'key set' : 'key not set' }}
                </span>
            </p>
        </div>

        <!-- Games -->
        <template v-if="tab === 'games'">
            <FNotice v-if="failing" tone="critical" title="CRCON cannot be read since Sat 5 Dec 22:05Z" class="mb-4">
                {{ down.reason }} {{ down.affected }}
            </FNotice>

            <div v-if="list.length" :class="table.wrap">
                <table :class="table.table">
                    <thead>
                        <tr :class="table.headRow">
                            <th :class="table.th" scope="col">Game</th>
                            <th v-if="!compact" :class="table.th" scope="col">Player IDs</th>
                            <th :class="table.th" scope="col">Attendance read by</th>
                            <th :class="table.th" scope="col">Reading</th>
                            <th :class="table.th" scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="game in list" :key="game.id" :class="[table.row, game.retired ? 'text-muted-foreground' : '', (screen === 'game-edit' && game.slug === editing.slug) || (failing && game.slug === down.game) ? 'bg-muted/60' : '']">
                            <td :class="[table.td, 'py-2.5']">
                                <p class="flex items-center gap-2 font-semibold whitespace-nowrap">{{ game.name }}<span class="font-mono text-[11px] font-semibold text-muted-foreground">{{ game.abbreviation }}</span><FBadge v-if="game.retired">Retired</FBadge></p>
                                <p class="text-[12px] whitespace-nowrap text-muted-foreground">{{ game.identities }} identities · {{ game.sections }} sections</p>
                            </td>
                            <td v-if="!compact" :class="table.td">
                                {{ game.idKinds[0] }}<span v-if="game.idKinds.length > 1" class="text-muted-foreground"> +{{ game.idKinds.length - 1 }}</span>
                                <a v-if="game.pendingAccountLinks" href="#" class="block text-[12px] underline underline-offset-2">Apply {{ game.pendingAccountLinks }} Steam and Epic links</a>
                            </td>
                            <td :class="table.td">{{ INTERFACES[game.interface].label }}</td>
                            <td :class="table.td">
                                <FBadge :tone="READING[game.reading].tone">{{ READING[game.reading].label }}</FBadge>
                                <p v-if="game.reading === 'ok'" class="mt-0.5 text-[12px] whitespace-nowrap text-muted-foreground">Last read {{ game.lastRead }}</p>
                                <p v-else-if="game.reading === 'failing'" class="mt-0.5 text-[12px] whitespace-nowrap text-muted-foreground">On BattleMetrics meanwhile</p>
                            </td>
                            <td :class="[table.td, 'w-[96px] text-right']">
                                <span class="inline-flex items-center gap-1">
                                    <FButton size="sm" variant="ghost">Edit</FButton>
                                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" :aria-label="`More for ${game.name}`"><PhDotsThree class="size-4" weight="bold" aria-hidden="true" /></button>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="rounded-md border border-dashed border-border px-6 py-12 text-center">
                <p class="font-semibold">No games yet</p>
                <p class="mx-auto mt-1 max-w-[440px] text-muted-foreground">Add the first game in the panel on the right. Troopers can link an identity for it once it is here, and its servers can be picked on Servers.</p>
            </div>

            <section v-if="!empty && !failing && screen === 'games'" class="mt-8" aria-labelledby="a-check">
                <h2 id="a-check" class="text-[16px] font-semibold">Identities to check <span class="font-normal text-muted-foreground">{{ toCheck.length }}</span></h2>
                <p class="mb-3 text-muted-foreground">Saved before the ID checks existed. Nothing was changed; fix each one on Game identities.</p>
                <div :class="table.wrap">
                    <table :class="table.table">
                        <thead><tr :class="table.headRow"><th :class="table.th" scope="col">Trooper</th><th :class="table.th" scope="col">Game</th><th :class="table.th" scope="col">ID as saved</th><th :class="table.th" scope="col">What is wrong</th></tr></thead>
                        <tbody>
                            <tr v-for="row in toCheck" :key="row.id" :class="table.row">
                                <td :class="[table.td, 'font-medium']">{{ row.trooper }}</td>
                                <td :class="table.td">{{ row.game }}<span class="block text-[12px] text-muted-foreground">{{ row.idKind }}</span></td>
                                <td :class="[table.td, 'font-mono text-[12px]']">{{ row.platformId }}</td>
                                <td :class="[table.td, 'py-2']"><span v-for="problem in row.problems" :key="problem" class="block">{{ problem }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        <!-- Servers, sorted (the picked tab) -->
        <template v-else-if="serversView === 'sorted'">
            <p class="mb-5 text-[13px] text-muted-foreground">Fetched {{ fetched.at }}. Only a training server you select is read for attendance.</p>
            <ServerSort />
        </template>

        <!-- Servers -->
        <template v-else>
            <p class="mb-3 text-[13px] text-muted-foreground">
                Fetched {{ fetched.at }}:
                <template v-for="(line, index) in fetched.lines" :key="line.interface">{{ index ? '; ' : ' ' }}{{ INTERFACES[line.interface].label }} listed {{ line.listed }}<template v-if="line.added">, {{ line.added }} new</template><template v-if="line.missing">, {{ line.missing }} no longer listed</template></template>.
                Only a selected training server is read.
            </p>
            <div :class="table.wrap">
                <table :class="table.table">
                    <thead>
                        <tr :class="table.headRow">
                            <th :class="[table.th, 'w-[44px]']" scope="col"><span class="sr-only">Selected</span></th>
                            <th :class="table.th" scope="col">Server</th>
                            <th :class="[table.th, 'w-[190px]']" scope="col">Game</th>
                            <th :class="[table.th, 'w-[130px]']" scope="col">Type</th>
                            <th :class="[table.th, 'w-[200px]']" scope="col">Fallback</th>
                            <th :class="[table.th, 'w-[92px]']" scope="col"><span class="sr-only">Save</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="server in servers" :key="server.id" :class="[table.row, server.changed ? 'bg-primary/8' : '', !server.selected && !server.changed ? 'text-muted-foreground' : '']">
                            <td :class="table.td"><input type="checkbox" class="size-4" :checked="server.selected || server.changed" :aria-label="`Read ${server.name}`" /></td>
                            <td :class="[table.td, 'py-2']">
                                <p class="flex items-center gap-2 font-medium">{{ server.name }}<FBadge v-if="server.isNew" tone="info">New</FBadge><FBadge v-if="server.missing" tone="warn">No longer listed</FBadge></p>
                                <p class="text-[12px] text-muted-foreground">{{ INTERFACES[server.interface].label }} · <span class="font-mono">{{ server.externalId }}</span></p>
                            </td>
                            <td :class="table.td"><select :class="select" :aria-label="`Game of ${server.name}`"><option>{{ gameName(server.game) }}</option></select></td>
                            <td :class="table.td"><select :class="select" :aria-label="`Type of ${server.name}`"><option>{{ server.type === 'training' ? 'Training' : 'Public' }}</option></select></td>
                            <td :class="table.td">
                                <select v-if="server.interface === 'crcon'" :class="select" :aria-label="`Fallback of ${server.name}`"><option>{{ server.fallback ? `${serverName(server.fallback)} (BM)` : 'No fallback' }}</option></select>
                                <span v-else class="text-muted-foreground">–</span>
                            </td>
                            <td :class="[table.td, 'text-right']"><FButton v-if="server.changed" size="sm" variant="primary">Save</FButton></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <template #aside>
            <!-- Edit or add a game -->
            <div v-if="flyout === 'edit' || flyout === 'add'" class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <h2 class="text-[16px] font-semibold">{{ flyout === 'edit' ? `Edit ${editing.name}` : 'Add a game' }}</h2>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <form class="flex-1 space-y-4 overflow-y-auto px-5 py-4" @submit.prevent>
                    <div class="grid grid-cols-[minmax(0,1fr)_96px] gap-3">
                        <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Name</span><input :class="input" :value="flyout === 'edit' ? editing.name : ''" placeholder="Hell Let Loose" /></label>
                        <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Short</span><input :class="[input, 'font-mono uppercase']" :value="flyout === 'edit' ? editing.abbreviation : ''" maxlength="6" /></label>
                    </div>
                    <p class="-mt-2 text-[12px] text-muted-foreground">The short name shows on Org structure. Left blank, it is made from the name.</p>

                    <fieldset>
                        <legend class="mb-1.5 text-[13px] font-semibold">Player ID kinds</legend>
                        <ul class="space-y-1.5">
                            <li v-for="(kind, index) in flyout === 'edit' ? editing.idKinds : ['']" :key="index" class="flex items-center gap-2">
                                <input :class="input" :value="kind" :aria-label="`Player ID kind ${index + 1}`" placeholder="Steam ID" />
                                <span v-if="index === 0" class="w-[64px] shrink-0 text-[12px] text-muted-foreground">Default</span>
                                <button v-else type="button" class="grid size-8 w-[64px] shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted" :aria-label="`Remove ${kind}`"><PhX class="size-4" aria-hidden="true" /></button>
                            </li>
                        </ul>
                        <FButton size="sm" variant="link" class="mt-1">Add a kind</FButton>
                    </fieldset>

                    <label class="block">
                        <span class="mb-1.5 block text-[13px] font-semibold">Attendance read by</span>
                        <select :class="select"><option>{{ flyout === 'edit' ? INTERFACES[editing.interface].label : 'None yet' }}</option></select>
                        <span class="mt-1 block text-[12px] text-muted-foreground">None yet: leaders mark by hand until it is set up. None possible: always by hand, and reports say it is self-reported.</span>
                    </label>

                    <label class="block">
                        <span class="mb-1.5 block text-[13px] font-semibold">Calendar tags</span>
                        <input :class="input" :value="flyout === 'edit' ? editing.eventTags.join(', ') : ''" placeholder="[HLL], HLL |" />
                        <span class="mt-1 block text-[12px] text-muted-foreground">Text in a calendar event's title that marks it as this game's, separated by commas.</span>
                    </label>

                    <div class="flex gap-2 border-t border-border pt-4"><FButton variant="primary">{{ flyout === 'edit' ? 'Save changes' : 'Add game' }}</FButton><FButton variant="ghost">Cancel</FButton></div>
                    <p v-if="flyout === 'edit'" class="text-[12px] text-muted-foreground">In use by {{ hll.identities }} identities, so it can be retired but not deleted.</p>
                </form>
            </div>

            <!-- A game's connections, opened from its Reading status -->
            <div v-else-if="flyout === 'connections'" class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div><h2 class="text-[16px] font-semibold">Hell Let Loose reading</h2><p class="text-muted-foreground">CRCON, falling back to BattleMetrics</p></div>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4">
                    <ul class="divide-y divide-border rounded-md border border-border">
                        <li v-for="source in down.sources" :key="`${source.server}-${source.interface}`" class="px-3 py-2.5">
                            <p class="flex items-center justify-between gap-2"><span class="font-medium">{{ source.server }}</span><span class="text-[12px] text-muted-foreground">{{ INTERFACES[source.interface].label }}{{ source.fallback ? ' · fallback' : '' }}</span></p>
                            <p v-if="source.failing" class="text-[12px] text-destructive">Failing since {{ down.since }}. Last good read {{ source.lastRead }}</p>
                            <p v-else class="text-[12px] text-muted-foreground">Last read {{ source.lastRead }}</p>
                        </li>
                    </ul>
                    <div>
                        <div class="flex items-center justify-between"><p class="font-semibold">Test connection</p><FButton size="sm"><PhPlugsConnected class="size-4" aria-hidden="true" />Test again</FButton></div>
                        <p class="text-[12px] text-muted-foreground">Last tested {{ down.testedAt }}</p>
                        <ul class="mt-2 space-y-1 text-[13px]">
                            <li v-for="outcome in down.test" :key="`${outcome.server}-${outcome.interface}`" class="flex items-center gap-2">
                                <PhCheckCircle v-if="outcome.ok" class="size-4 text-success" weight="fill" aria-hidden="true" />
                                <PhWarningCircle v-else class="size-4 text-destructive" weight="fill" aria-hidden="true" />
                                {{ outcome.server }}, {{ INTERFACES[outcome.interface].label }}<span class="text-muted-foreground">{{ outcome.ok ? 'answered' : outcome.reason }}</span>
                            </li>
                        </ul>
                    </div>
                    <p class="border-t border-border pt-4 text-[12px] text-muted-foreground">The CRCON key is set in env (<span class="font-mono">CRCON_API_KEY</span>). Replace it there and test again; this page cannot change it.</p>
                </div>
            </div>
        </template>
    </AppShell>
</template>
