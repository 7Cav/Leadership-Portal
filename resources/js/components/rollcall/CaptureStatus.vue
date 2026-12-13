<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhCircleNotch } from '@phosphor-icons/vue';
import TimeAgo from '@/components/TimeAgo.vue';
import { forumDateTime } from '@/lib/forumDate';
import { captureSourceLabel, feedLabel } from '@/lib/rollcall';

// What the game server read for this practice, in one line on the Sign and mark step (Story 10.13, the picked Epic 7
// inline capture): "Read from CRCON · 9 of 11 players matched", with the source, the window and the time in its
// tooltip. When the server could not be read it says so, when it was last tried and why, with Try now; when no server
// is set up for the section's game it says that, with a link to where an Admin sets one. The step's intro then says
// SP is chosen by hand.
const props = defineProps({
    // `{ source, capturedAt, seen, matched, serverName }` once a capture stamped the practice, else null. The line names
    // the server by its display name when one is stored (as picked: "Read from 7Cav HLL #2"), else the source.
    capture: { type: Object, default: null },
    // Why there is no capture: the roll call's `telemetry` prop, else null.
    telemetry: { type: Object, default: null },
    // When the practice hour starts and ends (ISO), for the tooltip; null without a slot.
    windowStart: { type: String, default: null },
    windowEnd: { type: String, default: null },
    retrying: { type: Boolean, default: false },
    editable: { type: Boolean, default: false },
});

const emit = defineEmits(['retry']);

const source = computed(() => (props.capture ? captureSourceLabel(props.capture.source) : null));
const zulu = (at) => `${forumDateTime(at)}Z`;
const tooltip = computed(() => {
    if (!props.capture) return undefined;
    const window = props.windowStart && props.windowEnd ? `window ${zulu(props.windowStart)} to ${forumDateTime(props.windowEnd).split(' ')[1]}Z` : null;

    return [source.value, window, `read ${zulu(props.capture.capturedAt)}`].filter(Boolean).join(' · ');
});
const failed = computed(() => props.telemetry?.state === 'failed');
const feed = computed(() => (props.telemetry ? feedLabel(props.telemetry) : null));
const tried = computed(() => (props.telemetry?.lastAttemptAt ? zulu(props.telemetry.lastAttemptAt) : null));
// The feed's failure reason, said after the line.
const reason = computed(() => {
    if (!failed.value) return null;
    if (props.telemetry.detail === 'internal_error') return 'The portal hit an error capturing this practice.';

    return `${feed.value} could not be read.`;
});
// Said in the tooltip (and to a screen reader), as the picked line keeps to one row.
const noServer = computed(() =>
    props.telemetry?.detail === 'no_server'
        ? `The portal can read who joined ${props.telemetry.platformLabel} practice, but no training server is picked for it yet. Nothing is wrong with your roll call.`
        : null,
);
const telemetryTooltip = computed(() => (failed.value ? `${reason.value} Nothing was pre-filled.` : (noServer.value ?? undefined)));
</script>

<template>
    <p
        v-if="capture"
        class="mt-4 flex items-center gap-2 text-compact"
        :title="tooltip"
        data-testid="capture-banner"
    >
        <span class="size-2 rounded-full bg-success" aria-hidden="true" />
        <span>Read from {{ capture.serverName || source }}</span>
        <span v-if="capture.seen !== undefined" class="text-muted-foreground tabular-nums" data-testid="capture-matched">· {{ capture.matched }} of {{ capture.seen }} players matched</span>
        <span class="sr-only">. {{ tooltip }}</span>
    </p>
    <p
        v-else-if="telemetry"
        class="mt-4 flex items-center gap-2 text-compact"
        :title="telemetryTooltip"
        data-testid="telemetry-banner"
        :data-state="telemetry.state"
        role="status"
    >
        <span class="size-2 rounded-full" :class="failed ? 'bg-warning' : 'bg-muted-foreground/50'" aria-hidden="true" />
        <template v-if="failed">
            <span>The server could not be read</span>
            <span v-if="tried" class="text-muted-foreground">· last tried <TimeAgo :at="telemetry.lastAttemptAt" quiet>{{ tried }}</TimeAgo></span>
            <button
                v-if="telemetry.canRetry"
                type="button"
                class="inline-flex items-center gap-1 underline underline-offset-2 hover:decoration-2 disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="!editable || retrying"
                data-testid="telemetry-retry"
                @click="emit('retry')"
            >
                <PhCircleNotch v-if="retrying" class="size-3.5 animate-spin" aria-hidden="true" />{{ retrying ? 'Trying' : 'Try now' }}
            </button>
            <span class="sr-only" data-testid="telemetry-reason">{{ reason }} Nothing was pre-filled.</span>
        </template>
        <template v-else-if="telemetry.detail === 'impossible'">
            <span>Server data can't be read automatically for {{ telemetry.platformLabel }}</span>
        </template>
        <template v-else>
            <span>No server set up for this section</span>
            <Link href="/settings/games" class="text-muted-foreground underline underline-offset-2 hover:text-foreground" data-testid="telemetry-games">Games and servers</Link>
            <span v-if="noServer" class="sr-only">{{ noServer }}</span>
        </template>
    </p>
</template>
