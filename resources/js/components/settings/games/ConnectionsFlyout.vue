<script setup>
import { computed } from 'vue';
import { PhCheckCircle, PhPlugsConnected, PhWarningCircle } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import RecordFlyout from '@/components/patterns/RecordFlyout.vue';
import { forumDateTime } from '@/lib/forumDate';
import { ENV_KEYS, failingNow } from '@/lib/gameReading';

// A game's connections (#183), in the flyout of Games and servers (Story 10.19), opened from its Reading status: every
// source a capture would read for it, with its last good read and its last failure and why, then "Test again", which
// reads each source once and records the outcome as a capture run would. The keys live in env, so the flyout only names
// them. Nothing here is probed on opening: it shows what the capture runs and the last test recorded.
const props = defineProps({
    game: { type: Object, default: null },
    // The game's row from the servers data: `{ id, interface, readsEnvServer, captureConfigured, connections }`.
    row: { type: Object, default: null },
    reading: { type: Object, default: null },
    // `[{ value, label, credentialsSet }]`.
    interfaces: { type: Array, required: true },
    // The last test, flashed once: `{ gameId, outcomes: [{ server, interface, status, reason? }] }`.
    testResult: { type: Object, default: null },
    testing: { type: Boolean, default: false },
    interfaceLabel: { type: Function, required: true },
});
const emit = defineEmits(['test']);
const open = defineModel('open', { type: Boolean, default: false });

const zulu = (at) => `${forumDateTime(at)}Z`;
const connections = computed(() => props.row?.connections ?? []);
const result = computed(() => (props.testResult && props.game && props.testResult.gameId === props.game.id ? props.testResult : null));
// The env keys the game's sources read, each named once.
// The keys to name: the failing readers' when one fails (the key to replace), otherwise every reader's.
const keys = computed(() => {
    const sources = connections.value.flatMap((connection) => connection.sources);
    const failing = sources.filter(failingNow);

    return [...new Set((failing.length ? failing : sources).map((source) => source.interface))].filter((value) => ENV_KEYS[value]);
});
const keySet = (value) => props.interfaces.find((option) => option.value === value)?.credentialsSet ?? false;

// "7Cav HLL #1, CRCON" then how it went, muted: answered, or why it was not read.
const outcomeName = (outcome) => `${outcome.server}, ${props.interfaceLabel(outcome.interface)}`;
function outcomeLine(outcome) {
    if (outcome.status === 'not_configured') return 'credentials not set, not read';
    if (outcome.status === 'no_server') return 'no server selected, not read. Select a training server for this game';
    if (outcome.status === 'failed') return outcome.reason;

    return 'answered';
}

// "CRCON, falling back to BattleMetrics" under the title, from the first server's sources.
const path = computed(() => {
    if (!props.game) return null;
    const first = connections.value[0]?.sources ?? [];
    if (first.length > 1) return `${props.interfaceLabel(first[0].interface)}, falling back to ${props.interfaceLabel(first[1].interface)}`;

    return props.interfaceLabel(props.game.interface);
});
</script>

<template>
    <RecordFlyout v-model:open="open" :title="game ? `${game.name} reading` : 'Reading'" :kind="path">
        <div v-if="game" class="space-y-5" :data-testid="`connections-${game.id}`">
            <ul v-if="connections.length" class="divide-y divide-border rounded-md border border-border">
                <template v-for="connection in connections" :key="connection.label">
                    <li
                        v-for="(source, index) in connection.sources"
                        :key="`${connection.label}-${source.interface}`"
                        class="px-3 py-2.5"
                        :data-testid="`source-${game.id}-${source.interface}`"
                    >
                        <p class="flex items-center justify-between gap-2">
                            <span class="font-medium">{{ connection.label }}</span>
                            <span class="text-caption text-muted-foreground">{{ interfaceLabel(source.interface) }}{{ index ? ' · fallback' : '' }}</span>
                        </p>
                        <p v-if="!source.configured && source.noServer" class="text-caption text-destructive">No server selected: select a training server.</p>
                        <p v-else-if="!source.configured" class="text-caption text-destructive">Credentials not set.</p>
                        <p v-if="source.lastFailedAt && failingNow(source)" class="text-caption text-destructive" :title="source.lastFailureReason ?? undefined">
                            Failing since {{ zulu(source.lastFailedAt) }}<template v-if="source.lastSucceededAt">. Last good read {{ zulu(source.lastSucceededAt) }}</template>
                            <span class="sr-only">: {{ source.lastFailureReason }}</span>
                        </p>
                        <template v-else>
                            <p class="text-caption text-muted-foreground">{{ source.lastSucceededAt ? `Last read ${zulu(source.lastSucceededAt)}` : 'Never read' }}</p>
                            <p v-if="source.lastFailedAt" class="text-caption text-muted-foreground">Last failed {{ zulu(source.lastFailedAt) }}: {{ source.lastFailureReason }}</p>
                        </template>
                    </li>
                </template>
            </ul>
            <p v-else class="text-compact text-muted-foreground" data-testid="connections-none">
                <template v-if="game.interface === 'impossible'">Attendance can't be read automatically for this game: leaders mark it by hand and reports say it is self-reported.</template>
                <template v-else-if="game.interface === 'none'">Attendance read by none: not set up yet, so leaders mark it by hand.</template>
                <template v-else>No training server selected: nothing is read.</template>
            </p>
            <p v-if="row?.readsEnvServer" class="text-compact text-muted-foreground" :data-testid="`env-note-${game.id}`">No server selected: reads the {{ interfaceLabel(game.interface) }} server set in env.</p>

            <div v-if="connections.length">
                <div class="flex items-center justify-between gap-3">
                    <p class="font-semibold">Test connection</p>
                    <Button size="sm" variant="secondary" :disabled="testing" :data-testid="`test-${game.id}`" @click="emit('test', game)">
                        <PhPlugsConnected aria-hidden="true" />{{ testing ? 'Testing' : 'Test again' }}
                    </Button>
                </div>
                <ul v-if="result" class="mt-2 space-y-1 text-compact" role="status" :data-testid="`test-result-${game.id}`">
                    <li v-for="(outcome, index) in result.outcomes" :key="index" class="flex items-start gap-2">
                        <PhCheckCircle v-if="outcome.status === 'ok'" class="mt-0.5 size-4 shrink-0 text-success" weight="fill" aria-hidden="true" />
                        <PhWarningCircle v-else class="mt-0.5 size-4 shrink-0 text-destructive" weight="fill" aria-hidden="true" />
                        <span>{{ outcomeName(outcome) }}<span class="ml-2 text-muted-foreground">{{ outcomeLine(outcome) }}</span></span>
                    </li>
                </ul>
            </div>

            <p v-if="keys.length" class="border-t border-border pt-4 text-caption text-muted-foreground" data-testid="env-keys">
                <template v-for="(value, index) in keys" :key="value">
                    {{ index ? ' ' : '' }}The {{ interfaceLabel(value) }} key is {{ keySet(value) ? 'set' : 'not set' }} in env (<span class="font-mono">{{ ENV_KEYS[value] }}</span>).
                </template>
                Replace it there and test again; this page cannot change it.
            </p>
        </div>
    </RecordFlyout>
</template>
