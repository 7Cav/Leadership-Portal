<script setup>
import { computed } from 'vue';
import { PhCircleNotch, PhPlugsConnected, PhWarning } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { forumDateTime } from '@/lib/forumDate';
import { feedLabel } from '@/lib/rollcall';
import TimeAgo from '@/components/TimeAgo.vue';

// Why a practice has no server data (Story 7.9, mockups/v2/capture-review.html variant C, "Server data:
// Unavailable"): the game server could not be read (with when, AD-20), or telemetry is not set up for
// the game. Either way nothing was pre-filled and the leader marks by hand; "Try again" asks the portal
// to read the server once more. Not dismissible: it stays until a capture succeeds.
const props = defineProps({
    // `{ state: 'failed' | 'not_configured', platformLabel, feeds, lastAttemptAt, canRetry, detail }`; `feeds` names the
    // game's sources that were tried (`crcon`, `battlemetrics`, `nightwatch`). `detail` is `no_server` when no training
    // server is selected for the game (an env server belongs to one game only, #389), `impossible` when the game's
    // attendance can never be read automatically (its source is "None (impossible)"), `internal_error` when the last
    // capture broke on the portal's own error rather than a feed.
    telemetry: { type: Object, required: true },
    // A "Try again" is in flight.
    retrying: { type: Boolean, default: false },
    // False in a read-only (view-as) preview.
    editable: { type: Boolean, default: true },
});

defineEmits(['retry']);

const failed = computed(() => props.telemetry.state === 'failed');
// The feed that is down, by game and source (#176): "Hell Let Loose server (CRCON)", never a bare "server" that could
// read as nobody having been online.
const feed = computed(() => feedLabel(props.telemetry));
const lastTried = computed(() => (props.telemetry.lastAttemptAt ? `${forumDateTime(props.telemetry.lastAttemptAt)}Z` : null));
</script>

<template>
    <div
        role="status"
        class="mt-3 flex flex-wrap items-start gap-x-2.5 gap-y-2 rounded-lg border border-warning/35 bg-warning/8 px-3.5 py-2.5 text-[13px]"
        data-testid="telemetry-banner"
        :data-state="telemetry.state"
    >
        <component :is="failed ? PhWarning : PhPlugsConnected" class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />
        <p v-if="failed && telemetry.detail === 'internal_error'" class="min-w-[14rem] flex-1">
            The portal hit an error capturing this practice<template v-if="lastTried">, last tried <TimeAgo :at="telemetry.lastAttemptAt" quiet>{{ lastTried }}</TimeAgo></template>. Nothing was pre-filled. Mark attendance by hand.
        </p>
        <p v-else-if="failed" class="min-w-[14rem] flex-1">
            {{ feed }} could not be read<template v-if="lastTried">, last tried <TimeAgo :at="telemetry.lastAttemptAt" quiet>{{ lastTried }}</TimeAgo></template>. Nothing was pre-filled. Mark attendance by hand.
        </p>
        <p v-else-if="telemetry.detail === 'impossible'" class="min-w-[14rem] flex-1">
            Server data can't be read automatically for {{ telemetry.platformLabel }}. Mark attendance by hand.
        </p>
        <p v-else-if="telemetry.detail === 'no_server'" class="min-w-[14rem] flex-1">
            The portal can read who joined {{ telemetry.platformLabel }} practice from a game server, but no server is set up for it yet, so nobody was
            marked for you. Mark attendance by hand. Nothing is wrong with your roll call: an Admin picks the server under Settings, Servers.
        </p>
        <p v-else class="min-w-[14rem] flex-1">
            Capture is not set up yet<template v-if="telemetry.platformLabel"> for {{ telemetry.platformLabel }}</template>, so nothing was pre-filled. Mark attendance by hand.
        </p>
        <Button v-if="telemetry.canRetry" variant="secondary" size="sm" :disabled="!editable || retrying" data-testid="telemetry-retry" @click="$emit('retry')">
            <PhCircleNotch v-if="retrying" class="animate-spin" aria-hidden="true" />{{ retrying ? 'Trying' : 'Try again' }}
        </Button>
    </div>
</template>
