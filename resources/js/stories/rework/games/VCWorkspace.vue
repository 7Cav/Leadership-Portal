<script setup>
import { computed } from 'vue';
import { PhArrowsClockwise, PhCheckCircle, PhDotsThree, PhHardDrives, PhPencilSimple, PhPlugsConnected, PhPlus, PhWarningCircle } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel, select, table } from '../foundation/foundation.js';
import { connections, credentials, down, editing, fetched, firstRun, gameName, games, INTERFACES, READING, serverName, servers } from './data.js';

// Games and servers, variant C "Workspace": a list on the left (each game with a status dot, and Servers below them)
// and the selected one on the right. A game's page holds its settings as read-only lines, each edited in place, and
// its reading: the servers it is read from and how each last went, with Test connection beside them.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['games', 'game-edit', 'servers', 'feed-down', 'first-run'].includes(value) },
});

const failing = computed(() => props.screen === 'feed-down');
const empty = computed(() => props.screen === 'first-run');
const selected = computed(() => (props.screen === 'servers' ? 'servers' : empty.value ? null : 'hll'));
const list = computed(() => (empty.value ? [] : games.map((game) => (failing.value && game.slug === down.game ? { ...game, reading: 'failing' } : game))));
const game = computed(() => list.value.find((item) => item.slug === 'hll'));
const DOT = { good: 'bg-success', bad: 'bg-destructive', warn: 'bg-warning', neutral: 'bg-muted-foreground/40' };
</script>

<template>
    <AppShell active="games" :crumbs="['Administration', 'Games and servers']" title="Games and servers">
        <template #description>{{ empty ? 'Nothing set up yet.' : `${games.filter((item) => item.reading === 'ok').length} of ${games.filter((item) => !item.retired).length} games read from a server · fetched ${fetched.at}` }}</template>

        <div class="grid grid-cols-[260px_minmax(0,1fr)] items-start gap-5">
            <!-- The list -->
            <nav :class="[panel, 'overflow-hidden']" aria-label="Games and servers">
                <p class="border-b border-border bg-muted px-4 py-1.5 text-[12px] font-semibold text-muted-foreground">Games</p>
                <ul>
                    <li v-for="item in list" :key="item.id">
                        <a href="#" class="relative flex items-center gap-2.5 border-b border-border px-4 py-2.5 hover:bg-muted/50" :class="selected === item.slug ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''" :aria-current="selected === item.slug ? 'page' : undefined">
                            <span class="size-2 shrink-0 rounded-full" :class="DOT[READING[item.reading].tone]" aria-hidden="true" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium" :class="item.retired ? 'text-muted-foreground' : ''">{{ item.name }}</span>
                                <span class="block text-[12px] text-muted-foreground">{{ item.retired ? 'Retired' : READING[item.reading].label }}</span>
                            </span>
                        </a>
                    </li>
                    <li v-if="empty" class="border-b border-border px-4 py-3 text-[13px] text-muted-foreground">No games yet</li>
                    <li><a href="#" class="flex items-center gap-2 px-4 py-2.5 text-[13px] font-medium hover:bg-muted/50"><PhPlus class="size-4" aria-hidden="true" />Add a game</a></li>
                </ul>
                <p class="border-y border-border bg-muted px-4 py-1.5 text-[12px] font-semibold text-muted-foreground">Servers</p>
                <a href="#" class="relative flex items-center gap-2.5 px-4 py-2.5 hover:bg-muted/50" :class="selected === 'servers' ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''">
                    <PhHardDrives class="size-4 text-muted-foreground" aria-hidden="true" />
                    <span class="flex-1"><span class="block font-medium">All fetched servers</span><span class="block text-[12px] text-muted-foreground">{{ empty ? 'None fetched' : `${servers.length} · 1 new` }}</span></span>
                </a>
            </nav>

            <!-- First run: the add form takes the whole right side -->
            <section v-if="empty" :class="[panel, 'px-6 py-5']" aria-labelledby="c-add">
                <h2 id="c-add" class="text-[16px] font-semibold">Add the first game</h2>
                <p class="mb-4 text-muted-foreground">Troopers link an identity per game; servers can be picked once a game exists.</p>
                <form class="grid max-w-[560px] gap-4" @submit.prevent>
                    <div class="grid grid-cols-[minmax(0,1fr)_110px] gap-3">
                        <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Name</span><input :class="input" placeholder="Hell Let Loose" /></label>
                        <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Short name</span><input :class="[input, 'font-mono uppercase']" placeholder="HLL" /></label>
                    </div>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Player ID kinds</span><input :class="input" placeholder="Steam ID, Epic ID" /><span class="mt-1 block text-[12px] text-muted-foreground">The first is the default.</span></label>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Attendance read by</span><select :class="select"><option>None yet</option></select></label>
                    <div><FButton variant="primary">Add game</FButton></div>
                </form>
                <div class="mt-6 border-t border-border pt-4 text-[13px]">
                    <p class="mb-1 font-semibold">Server keys, from env</p>
                    <p v-for="key in firstRun.credentials" :key="key.interface" class="flex items-center gap-2">
                        <PhCheckCircle v-if="key.set" class="size-4 text-success" weight="fill" aria-hidden="true" /><PhWarningCircle v-else class="size-4 text-warning" weight="fill" aria-hidden="true" />
                        {{ INTERFACES[key.interface].label }} {{ key.set ? 'set' : 'not set: BattleMetrics servers cannot be fetched' }}
                    </p>
                </div>
            </section>

            <!-- All fetched servers -->
            <section v-else-if="selected === 'servers'" aria-labelledby="c-servers">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <div>
                        <h2 id="c-servers" class="text-[16px] font-semibold">All fetched servers</h2>
                        <p class="text-[13px] text-muted-foreground">
                            <span v-for="key in credentials" :key="key.interface" class="mr-3 inline-flex items-center gap-1"><PhCheckCircle class="size-3.5 text-success" weight="fill" aria-hidden="true" />{{ INTERFACES[key.interface].label }} key set</span>
                        </p>
                    </div>
                    <FButton><PhArrowsClockwise class="size-4" aria-hidden="true" />Fetch servers</FButton>
                </div>
                <div :class="table.wrap">
                    <table :class="table.table">
                        <thead>
                            <tr :class="table.headRow">
                                <th :class="table.th" scope="col">Server</th>
                                <th :class="table.th" scope="col">Game</th>
                                <th :class="table.th" scope="col">Read</th>
                                <th :class="table.th" scope="col">Fallback</th>
                                <th :class="[table.th, 'w-[52px]']" scope="col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody v-for="group in [{ label: 'Needs a decision', rows: servers.filter((server) => server.isNew || server.missing) }, { label: 'Selected', rows: servers.filter((server) => server.selected) }]" :key="group.label">
                            <tr><th scope="rowgroup" colspan="5" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-[12px] font-semibold">{{ group.label }}</th></tr>
                            <tr v-for="server in group.rows" :key="server.id" :class="table.row">
                                <td :class="[table.td, 'py-2']">
                                    <p class="flex items-center gap-2 font-medium">{{ server.name }}<FBadge v-if="server.isNew" tone="info">New</FBadge><FBadge v-if="server.missing" tone="warn">No longer listed</FBadge></p>
                                    <p class="text-[12px] text-muted-foreground">{{ INTERFACES[server.interface].label }} · <span class="font-mono">{{ server.externalId }}</span></p>
                                </td>
                                <td :class="table.td">
                                    <select v-if="server.isNew" :class="[select, 'w-[170px]']" :aria-label="`Game of ${server.name}`"><option>{{ gameName(server.game) }}</option></select>
                                    <template v-else>{{ gameName(server.game) }}</template>
                                </td>
                                <td :class="table.td">
                                    <FButton v-if="server.isNew" size="sm" variant="primary">Read as training</FButton>
                                    <a v-else-if="server.missing" href="#" class="text-[13px] underline underline-offset-2">Forget it</a>
                                    <span v-else :class="server.type === 'public' ? 'text-muted-foreground' : ''">{{ server.type === 'training' ? 'Training' : 'Public, never read' }}</span>
                                </td>
                                <td :class="[table.td, 'text-[13px] text-muted-foreground']">{{ server.fallback ? `${serverName(server.fallback)} (BM)` : '' }}</td>
                                <td :class="[table.td, 'px-2 text-right']"><button v-if="!server.isNew" type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" :aria-label="`Change ${server.name}`"><PhDotsThree class="size-4" weight="bold" aria-hidden="true" /></button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-[12px] text-muted-foreground">Last fetch {{ fetched.at }}. Change a row's game, type or fallback from its ⋯ menu.</p>
            </section>

            <!-- One game -->
            <section v-else :class="panel" aria-labelledby="c-game">
                <header class="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
                    <div>
                        <h2 id="c-game" class="flex items-center gap-2 text-[18px] font-semibold">{{ game.name }}<span class="font-mono text-[12px] text-muted-foreground">{{ game.abbreviation }}</span></h2>
                        <p class="text-[13px] text-muted-foreground">{{ game.identities }} identities · {{ game.sections }} sections play it</p>
                    </div>
                    <FBadge :tone="READING[game.reading].tone">{{ READING[game.reading].label }}</FBadge>
                </header>

                <!-- Settings as lines, each edited in place -->
                <dl class="divide-y divide-border border-b border-border">
                    <div class="grid grid-cols-[160px_minmax(0,1fr)_auto] items-center gap-4 px-6 py-2.5">
                        <dt class="text-muted-foreground">Player IDs</dt>
                        <dd>{{ game.idKinds.join(', ') }}<span class="block text-[12px] text-muted-foreground">Default {{ game.idKinds[0] }} · shape checked: {{ game.checkedKinds.join(', ') }}</span></dd>
                        <dd><button type="button" class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-muted" aria-label="Edit player IDs"><PhPencilSimple class="size-4" aria-hidden="true" /></button></dd>
                    </div>
                    <div class="grid grid-cols-[160px_minmax(0,1fr)_auto] items-center gap-4 px-6 py-2.5" :class="screen === 'game-edit' ? 'bg-muted/50 py-3' : ''">
                        <dt class="text-muted-foreground">Calendar tags</dt>
                        <dd v-if="screen === 'game-edit'">
                            <input :class="input" :value="`${editing.eventTags.join(', ')}, HLL Practice`" aria-label="Calendar tags" />
                            <span class="mt-1 block text-[12px] text-muted-foreground">Text in a calendar event's title that marks it as this game's, separated by commas. Case is ignored.</span>
                        </dd>
                        <dd v-else>{{ game.eventTags.join(', ') }}</dd>
                        <dd v-if="screen === 'game-edit'" class="flex gap-2 self-start"><FButton size="sm" variant="primary">Save</FButton><FButton size="sm" variant="ghost">Cancel</FButton></dd>
                        <dd v-else><button type="button" class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-muted" aria-label="Edit calendar tags"><PhPencilSimple class="size-4" aria-hidden="true" /></button></dd>
                    </div>
                    <div class="grid grid-cols-[160px_minmax(0,1fr)_auto] items-center gap-4 px-6 py-2.5">
                        <dt class="text-muted-foreground">Read by</dt>
                        <dd>{{ INTERFACES[game.interface].label }}</dd>
                        <dd><button type="button" class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-muted" aria-label="Edit read by"><PhPencilSimple class="size-4" aria-hidden="true" /></button></dd>
                    </div>
                </dl>

                <!-- Reading -->
                <div class="px-6 py-4">
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="font-semibold">Read from</h3>
                        <FButton size="sm"><PhPlugsConnected class="size-4" aria-hidden="true" />Test connection</FButton>
                    </div>
                    <p v-if="failing" class="mb-3 rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2 text-[13px]">
                        <span class="font-semibold">CRCON refused the key since {{ down.since }}.</span> {{ down.affected }} Replace <span class="font-mono">CRCON_API_KEY</span> in env, then test. Tested {{ down.testedAt }}.
                    </p>
                    <table class="w-full text-[14px]">
                        <thead><tr class="border-b border-border text-left text-[12px] text-muted-foreground"><th scope="col" class="py-1.5 font-semibold">Server</th><th scope="col" class="py-1.5 font-semibold">Source</th><th scope="col" class="py-1.5 font-semibold">Last read</th></tr></thead>
                        <tbody v-if="failing">
                            <tr v-for="source in down.sources" :key="`${source.server}-${source.interface}`" class="border-b border-border last:border-b-0">
                                <td class="py-2">{{ source.server }}</td>
                                <td class="py-2">{{ INTERFACES[source.interface].label }}<span v-if="source.fallback" class="text-muted-foreground"> · fallback</span></td>
                                <td class="py-2" :class="source.failing ? 'text-destructive' : ''">{{ source.failing ? `Failing · last good ${source.lastRead}` : source.lastRead }}</td>
                            </tr>
                        </tbody>
                        <tbody v-else>
                            <tr v-for="item in connections.hll" :key="item.server" class="border-b border-border last:border-b-0" :class="item.type === 'public' ? 'text-muted-foreground' : ''">
                                <td class="py-2">{{ item.server }}<span v-if="item.type === 'public'" class="text-[12px]"> · public</span></td>
                                <td class="py-2">{{ INTERFACES[item.interface].label }}<span v-if="item.fallback" class="block text-[12px] text-muted-foreground">Falls back to BattleMetrics</span></td>
                                <td class="py-2">{{ item.lastRead ?? 'Never read' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer class="flex items-center justify-between border-t border-border px-6 py-3 text-[13px] text-muted-foreground">
                    <span>In use, so it can be retired but not deleted.</span>
                    <FButton size="sm" variant="ghost">Retire</FButton>
                </footer>
            </section>
        </div>
    </AppShell>
</template>
