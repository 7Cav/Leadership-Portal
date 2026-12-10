<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { PhArrowsClockwise, PhCheckCircle, PhLockSimple, PhPlus, PhWarningCircle } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import Notice from '@/components/Notice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import SavedViews from '@/components/patterns/SavedViews.vue';
import ConnectionsFlyout from '@/components/settings/games/ConnectionsFlyout.vue';
import FirstRunSteps from '@/components/settings/games/FirstRunSteps.vue';
import GameFlyout from '@/components/settings/games/GameFlyout.vue';
import GamesTable from '@/components/settings/games/GamesTable.vue';
import ServerSort from '@/components/settings/games/ServerSort.vue';
import { forumDateTime } from '@/lib/forumDate';
import { onHttpException } from '@/lib/httpError';
import { readingOf } from '@/lib/gameReading';

// Administration › Games and servers (Story 10.19, the picked "A with B servers"): one page for telling the portal
// which game server to read attendance from and seeing whether that reading works. The Games tab is the table of games
// (#388) with a Reading column; adding, editing and a game's connections (#183) open in a flyout on the right. The
// Servers tab is the fetched servers (#389) sorted into what needs a decision, what is read and what is only known.
// A portal with no games yet shows three numbered steps. The servers and the reading are an Admin's only: anyone else
// sees the games, read-only, as before.
const props = defineProps({
    // `games` or `servers`; the server sends `games` to anyone but an Admin.
    tab: { type: String, default: 'games' },
    // `[{ id, slug, name, abbreviation, identities, sections, idKinds, checkedKinds, interface, eventTags, eventCalendars,
    // retired, inUse, accounts, pendingAccountLinks }]`, in the order they were added.
    games: { type: Array, required: true },
    // `[{ value, label }]`: every telemetry interface, for the game form.
    interfaces: { type: Array, required: true },
    isAdmin: { type: Boolean, required: true },
    // Admin only: `[{ id, trooper, game, idKind, platformId, problems }]`.
    identitiesToCheck: { type: Array, default: () => [] },
    // Admin only, else null: `{ servers, games: [{ id, interface, readsEnvServer, captureConfigured, connections }],
    // interfaces: [{ value, label, credentialsSet }], types, fetchResult, testResult }` (ServersController::telemetry).
    telemetry: { type: Object, default: null },
});

const view = ref(props.tab);
watch(
    () => props.tab,
    (tab) => (view.value = tab),
);
const views = computed(() => [
    { key: 'games', label: 'Games', count: props.games.length },
    { key: 'servers', label: 'Servers', count: props.telemetry?.servers.length ?? 0 },
]);

// Each game's reading, by game id, from the servers data (Admin only).
const readingRows = computed(() => Object.fromEntries((props.telemetry?.games ?? []).map((game) => [game.id, game])));
const readings = computed(() => Object.fromEntries(props.games.map((game) => [game.id, readingOf(readingRows.value[game.id])])));
const live = computed(() => props.games.filter((game) => !game.retired));
const readCount = computed(() => live.value.filter((game) => readings.value[game.id]?.state === 'ok').length);
const down = computed(() => (props.telemetry ? live.value.filter((game) => readings.value[game.id]?.state === 'failing') : []));

// The reader's label: the servers data lists only the interfaces that read, the game form lists them all.
const interfaceLabel = (value) => props.interfaces.find((option) => option.value === value)?.label ?? value;
const zulu = (at) => `${forumDateTime(at)}Z`;
// A portal with nothing set up yet. Once servers are fetched, or a fetch has something to report, the tabs show instead.
const firstRun = computed(() => props.isAdmin && props.games.length === 0 && !props.telemetry?.servers.length && !props.telemetry?.fetchResult);

// ── The flyouts: one at a time ────────────────────────────────────────────────────────────────────────────────────
const editingId = ref(null);
const adding = ref(false);
const editing = computed(() => props.games.find((game) => game.id === editingId.value) ?? null);
const gameFlyoutOpen = computed({
    get: () => adding.value || editing.value !== null,
    set: (open) => {
        if (!open) {
            adding.value = false;
            editingId.value = null;
        }
    },
});
function openAdd() {
    connectionsId.value = null;
    editingId.value = null;
    adding.value = true;
}
function openEdit(game) {
    connectionsId.value = null;
    adding.value = false;
    editingId.value = game.id;
}

const connectionsId = ref(null);
const connectionsGame = computed(() => props.games.find((game) => game.id === connectionsId.value) ?? null);
const connectionsOpen = computed({
    get: () => connectionsGame.value !== null,
    set: (open) => {
        if (!open) connectionsId.value = null;
    },
});
function openConnections(game) {
    gameFlyoutOpen.value = false;
    connectionsId.value = game.id;
}
// A test comes back with its result for one game: its connections open again to show it.
watch(
    () => props.telemetry?.testResult,
    (result) => {
        if (result?.gameId) connectionsId.value = result.gameId;
    },
    { immediate: true },
);

// ── Writes ───────────────────────────────────────────────────────────────────────────────────────────────────────
// Retire, reinstate, delete and apply links are one click each: a retire is undone by Bring back, and a delete is
// refused by the server for a game anything uses.
const rowError = ref(null);
function act(method, url, failure) {
    rowError.value = null;
    const options = {
        preserveScroll: true,
        onError: (errors) => {
            rowError.value = errors.game ?? `${failure}. Reload the page and try again.`;
        },
        onHttpException: onHttpException(failure, (message) => toast.error(message)),
    };
    // A post takes its body first, so its options go third; a delete has no body (Story 10.19 review findings).
    if (method === 'delete') router.delete(url, options);
    else router.post(url, {}, options);
}
const retire = (game) => act('post', `/settings/games/${game.id}/retire`, `${game.name} was not retired`);
const reinstate = (game) => act('delete', `/settings/games/${game.id}/retire`, `${game.name} was not brought back`);
const remove = (game) => act('delete', `/settings/games/${game.id}`, `${game.name} was not deleted`);
const applyAccountLinks = (game) => act('post', `/settings/games/${game.id}/account-links`, `The ${(game.accounts ?? []).join(' and ')} links were not applied to ${game.name}`);

const fetching = ref(false);
function fetchServers() {
    fetching.value = true;
    router.post('/settings/servers/fetch', {}, {
        preserveScroll: true,
        onFinish: () => (fetching.value = false),
        onHttpException: onHttpException('The servers were not fetched', (message) => toast.error(message)),
    });
}

const testing = ref(null);
function testConnection(game) {
    testing.value = game.id;
    router.post(`/settings/servers/games/${game.id}/test`, {}, {
        preserveScroll: true,
        onFinish: () => (testing.value = null),
        onHttpException: onHttpException(`${game.name} was not tested`, (message) => toast.error(message)),
    });
}
</script>

<template>
    <Head title="Settings · Games and servers · 7Cav Leadership Portal" />

    <PageHeader title="Games and servers">
        <template v-if="isAdmin" #title-suffix>
            <Badge variant="neutral" class="ml-3 gap-1 align-middle" data-testid="admin-badge"><PhLockSimple aria-hidden="true" />Admin</Badge>
        </template>
        <template #meta>
            <template v-if="!games.length">No games yet</template>
            <template v-else>
                {{ live.length }} {{ live.length === 1 ? 'game' : 'games' }} in play<template v-if="telemetry"> · attendance read for {{ readCount }} of them</template>
            </template>
        </template>
        <template v-if="isAdmin && !firstRun" #actions>
            <Button v-if="view === 'servers'" variant="primary" data-testid="fetch-servers" :disabled="fetching" @click="fetchServers">
                <PhArrowsClockwise aria-hidden="true" />{{ fetching ? 'Fetching' : 'Fetch servers' }}
            </Button>
            <Button v-else variant="primary" data-testid="add-game" @click="openAdd"><PhPlus aria-hidden="true" />Add a game</Button>
        </template>
        <template v-if="view === 'games' && down.length" #notice>
            <NoticeStack>
                <Notice
                    v-for="game in down"
                    :key="game.id"
                    tone="critical"
                    :title="`${interfaceLabel(game.interface)} cannot be read for ${game.name} since ${zulu(readings[game.id].failingSince)}`"
                    :data-testid="`feed-down-${game.slug}`"
                >
                    {{ readings[game.id].reason }}
                    {{ readings[game.id].fallingBack ? 'Attendance is read from the fallback meanwhile.' : 'Nothing is read for it until it answers again.' }}
                    <button type="button" class="ml-1 underline underline-offset-2" :data-testid="`feed-down-open-${game.slug}`" @click="openConnections(game)">Open its connections</button>
                </Notice>
            </NoticeStack>
        </template>
        <template v-if="telemetry && !firstRun" #tabs>
            <div class="flex flex-wrap items-end justify-between gap-x-4">
                <SavedViews v-model="view" :views="views" param="tab" label="Games and servers" />
                <!-- The keys live in env, so the page can only say whether each is set. -->
                <p class="flex flex-wrap items-center gap-3 pb-2 text-[12px] text-muted-foreground" data-testid="credentials">
                    <span v-for="option in telemetry.interfaces" :key="option.value" class="flex items-center gap-1" :data-testid="`credentials-${option.value}`">
                        <PhCheckCircle v-if="option.credentialsSet" class="size-3.5 text-success" weight="fill" aria-hidden="true" />
                        <PhWarningCircle v-else class="size-3.5 text-warning" weight="fill" aria-hidden="true" />
                        {{ option.label }} {{ option.credentialsSet ? 'key set' : 'key not set' }}
                    </span>
                </p>
            </div>
        </template>
    </PageHeader>

    <Notice v-if="rowError && view === 'games'" tone="warning" class="mb-4" data-testid="row-error">{{ rowError }}</Notice>
    <FirstRunSteps v-if="firstRun" :credentials="telemetry?.interfaces ?? []" :fetching="fetching" @add="openAdd" @fetch="fetchServers" />

    <GamesTable
        v-else-if="view === 'games'"
        :games="games"
        :is-admin="isAdmin"
        :readings="telemetry ? readings : null"
        :reading-rows="readingRows"
        :interface-label="interfaceLabel"
        :identities-to-check="identitiesToCheck"
        :selected-id="editingId ?? connectionsId"
        @edit="openEdit"
        @connections="openConnections"
        @retire="retire"
        @reinstate="reinstate"
        @remove="remove"
        @apply-links="applyAccountLinks"
    />

    <!-- Kept mounted across a tab switch, so a server row's unsaved edits survive it (Story 10.19 review findings). -->
    <ServerSort
        v-if="telemetry && !firstRun"
        v-show="view === 'servers'"
        :servers="telemetry.servers"
        :games="games"
        :interfaces="telemetry.interfaces"
        :types="telemetry.types"
        :fetch-result="telemetry.fetchResult"
    />

    <GameFlyout v-if="isAdmin" v-model:open="gameFlyoutOpen" :game="editing" :interfaces="interfaces" />
    <ConnectionsFlyout
        v-if="telemetry"
        v-model:open="connectionsOpen"
        :game="connectionsGame"
        :row="connectionsGame ? readingRows[connectionsGame.id] : null"
        :reading="connectionsGame ? readings[connectionsGame.id] : null"
        :interfaces="telemetry.interfaces"
        :test-result="telemetry.testResult"
        :testing="testing !== null"
        :interface-label="interfaceLabel"
        @test="testConnection"
    />
</template>
