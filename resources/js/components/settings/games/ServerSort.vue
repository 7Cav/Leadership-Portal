<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { PhHardDrives } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { NativeSelect } from '@/components/ui/native-select';
import EmptyState from '@/components/EmptyState.vue';
import Notice from '@/components/Notice.vue';
import { onHttpException } from '@/lib/httpError';

// The Servers tab of Games and servers (Story 10.19, variant B's sorted lists): the servers the telemetry APIs list
// (#389), each in exactly one list. Needs a decision: one not selected, no longer listed, or a training server with no
// game. Read for attendance: a selected training server with a game. Known, never read: a selected public server. Each
// row keeps the controls it had (selected, game, type, a CRCON server's BattleMetrics fallback), saved with the row's
// own button; they are open in the first list and behind Change in the other two. Only a selected training server is
// read for attendance.
const props = defineProps({
    // `[{ id, interface, externalId, name, gameId, type, selected, fallbackId, missing, credentialsSet }]`.
    servers: { type: Array, required: true },
    // The games, for the Game choice: `[{ id, name, retired }]`.
    games: { type: Array, required: true },
    // `[{ value, label, credentialsSet }]`: the interfaces that list servers.
    interfaces: { type: Array, required: true },
    // `[{ value, label }]`: training, public.
    types: { type: Array, required: true },
    // What the last fetch found per interface, flashed once: `[{ interface, status, listed?, added?, missing?, message? }]`.
    fetchResult: { type: Array, default: null },
});

const interfaceLabel = (value) => props.interfaces.find((option) => option.value === value)?.label ?? value;

const decide = computed(() => props.servers.filter((server) => !server.selected || server.missing || (server.type === 'training' && !server.gameId)));
const read = computed(() => props.servers.filter((server) => server.selected && !server.missing && server.type === 'training' && server.gameId));
const known = computed(() => props.servers.filter((server) => server.selected && !server.missing && server.type !== 'training'));
const lists = computed(() => [
    { key: 'decide', title: 'Needs a decision', rows: decide.value, open: true },
    { key: 'read', title: 'Read for attendance', rows: read.value, open: false },
    { key: 'known', title: 'Known, never read', rows: known.value, open: false, note: 'Public servers: kept so they can be told apart from ours, never read.' },
]);

// A CRCON server's fallback is a selected BattleMetrics server: the same game server, tracked there.
const fallbackOptions = computed(() => props.servers.filter((server) => server.interface === 'battlemetrics' && server.selected));
const gameName = (id) => props.games.find((game) => game.id === id)?.name ?? 'No game';
const serverName = (id) => props.servers.find((server) => server.id === id)?.name;

// Each row's choices, edited in place and saved with the row's own button. When the server sends the list again (after
// a save or a fetch), a new server gets a row and a row whose stored choices changed shows them; any other row keeps
// what the Admin has typed but not yet saved.
const stored = (server) => ({ selected: server.selected, game_id: server.gameId, type: server.type, fallback_server_id: server.fallbackId });
const drafts = reactive({});
watch(
    () => props.servers,
    (servers, previous = []) => {
        const before = Object.fromEntries(previous.map((server) => [server.id, JSON.stringify(stored(server))]));

        for (const id of Object.keys(drafts)) {
            if (!servers.some((server) => String(server.id) === id)) delete drafts[id];
        }
        for (const server of servers) {
            if (!drafts[server.id] || before[server.id] !== JSON.stringify(stored(server))) drafts[server.id] = stored(server);
        }
    },
    { immediate: true },
);
const rowErrors = ref({});
// The rows whose controls are open in the read and known lists.
const editing = ref({});
const toggle = (server) => (editing.value = { ...editing.value, [server.id]: !editing.value[server.id] });

function changed(server) {
    const draft = drafts[server.id];

    return draft.selected !== server.selected || draft.game_id !== server.gameId || draft.type !== server.type || draft.fallback_server_id !== server.fallbackId;
}

function save(server) {
    rowErrors.value = { ...rowErrors.value, [server.id]: null };
    router.patch(`/settings/servers/${server.id}`, { ...drafts[server.id] }, {
        preserveScroll: true,
        onError: (errors) => {
            rowErrors.value = {
                ...rowErrors.value,
                [server.id]: errors.server ?? errors.game_id ?? errors.type ?? errors.fallback_server_id ?? `${server.name} was not saved. Reload the page and try again.`,
            };
        },
        onHttpException: onHttpException(`${server.name} was not saved`, (message) => toast.error(message)),
    });
}

function fetchLine(outcome) {
    const name = interfaceLabel(outcome.interface);

    if (outcome.status === 'not_configured') return `${name}: credentials not set, not asked.`;
    if (outcome.status === 'empty') return `${name}: listed no servers, so its stored servers were left as they are.`;
    if (outcome.status === 'failed') return `${name}: could not be read. ${outcome.message} Stored servers were left as they are.`;

    const parts = [`${outcome.listed} listed`];
    if (outcome.added) parts.push(`${outcome.added} new`);
    if (outcome.missing) parts.push(`${outcome.missing} no longer listed`);

    return `${name}: ${parts.join(', ')}.`;
}
const fetchFailed = computed(() => (props.fetchResult ?? []).some((outcome) => outcome.status === 'failed'));
</script>

<template>
    <div class="max-w-[960px] space-y-8">
        <Notice v-if="fetchResult" :tone="fetchFailed ? 'warning' : 'info'" title="Fetched" live="status" data-testid="fetch-result">
            <p v-for="outcome in fetchResult" :key="outcome.interface" :data-testid="`fetch-${outcome.interface}`" :class="outcome.status === 'failed' ? 'text-destructive' : ''">
                {{ fetchLine(outcome) }}
            </p>
        </Notice>
        <p v-else class="text-[13px] text-muted-foreground">Only a selected training server is read for attendance; a public one never is.</p>

        <EmptyState v-if="!servers.length" :icon="PhHardDrives" title="No servers fetched yet" class="py-10">
            Choose Fetch servers to list the servers each telemetry service with credentials can see.
        </EmptyState>

        <template v-else>
            <section v-for="list in lists" :key="list.key" :aria-labelledby="`servers-${list.key}`" :data-testid="`list-${list.key}`">
                <h2 :id="`servers-${list.key}`" class="mb-1 text-[16px] font-semibold">
                    {{ list.title }} <span class="font-normal text-muted-foreground" :data-testid="`count-${list.key}`">{{ list.rows.length }}</span>
                </h2>
                <p v-if="list.note" class="mb-2 text-[13px] text-muted-foreground">{{ list.note }}</p>
                <ul v-if="list.rows.length" class="mt-2 divide-y divide-border rounded-md border border-border bg-card">
                    <li v-for="server in list.rows" :key="server.id" class="px-5 py-3" :data-testid="`server-row-${server.id}`">
                        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                            <div class="min-w-0">
                                <p class="flex flex-wrap items-center gap-2 font-semibold">
                                    {{ server.name }}
                                    <Badge v-if="server.missing" variant="warn" :data-testid="`missing-${server.id}`">No longer listed</Badge>
                                </p>
                                <p class="text-[12px] text-muted-foreground">
                                    {{ interfaceLabel(server.interface) }} · <span class="font-mono">{{ server.externalId }}</span>
                                    <span v-if="!server.credentialsSet" class="text-destructive"> · credentials not set</span>
                                </p>
                            </div>
                            <div v-if="!list.open" class="flex items-center gap-4 text-[13px]">
                                <span>{{ gameName(server.gameId) }}</span>
                                <span v-if="server.fallbackId" class="text-muted-foreground">Falls back to {{ serverName(server.fallbackId) }}</span>
                                <button
                                    type="button"
                                    class="underline underline-offset-2 hover:text-foreground"
                                    :aria-expanded="!!editing[server.id]"
                                    :aria-controls="`server-editor-${server.id}`"
                                    :data-testid="`change-${server.id}`"
                                    @click="toggle(server)"
                                >
                                    {{ editing[server.id] ? 'Close' : 'Change' }}
                                </button>
                            </div>
                        </div>
                        <div v-show="list.open || editing[server.id]" :id="`server-editor-${server.id}`" class="mt-3 flex flex-wrap items-end gap-3">
                            <label class="flex h-9 items-center gap-2 text-[13px]">
                                <Checkbox v-model="drafts[server.id].selected" :aria-label="`Select ${server.name}`" :data-testid="`selected-${server.id}`" />
                                Selected
                            </label>
                            <label class="block w-[200px]">
                                <span class="mb-1 block text-[12px] font-semibold">Game</span>
                                <NativeSelect v-model="drafts[server.id].game_id" :aria-label="`Game of ${server.name}`" :data-testid="`game-${server.id}-select`">
                                    <option :value="null">No game</option>
                                    <option v-for="game in games" :key="game.id" :value="game.id" :disabled="game.retired && game.id !== server.gameId">
                                        {{ game.name }}{{ game.retired ? ' (retired)' : '' }}
                                    </option>
                                </NativeSelect>
                            </label>
                            <label class="block w-[140px]">
                                <span class="mb-1 block text-[12px] font-semibold">Type</span>
                                <NativeSelect v-model="drafts[server.id].type" :aria-label="`Type of ${server.name}`" :data-testid="`type-${server.id}`">
                                    <option v-for="type in types" :key="type.value" :value="type.value">{{ type.label }}</option>
                                </NativeSelect>
                            </label>
                            <label v-if="server.interface === 'crcon'" class="block w-[220px]">
                                <span class="mb-1 block text-[12px] font-semibold">Fallback</span>
                                <NativeSelect v-model="drafts[server.id].fallback_server_id" :aria-label="`Fallback of ${server.name}`" :data-testid="`fallback-${server.id}`">
                                    <option :value="null">No fallback</option>
                                    <option v-for="option in fallbackOptions" :key="option.id" :value="option.id">{{ option.name }}</option>
                                </NativeSelect>
                            </label>
                            <Button variant="primary" :disabled="!changed(server)" :data-testid="`save-${server.id}`" @click="save(server)">Save</Button>
                        </div>
                        <p v-if="rowErrors[server.id]" class="mt-2 text-[12px] text-destructive" role="alert" :data-testid="`row-error-${server.id}`">{{ rowErrors[server.id] }}</p>
                    </li>
                </ul>
                <p v-else class="mt-2 text-[13px] text-muted-foreground">None.</p>
            </section>
        </template>
    </div>
</template>
