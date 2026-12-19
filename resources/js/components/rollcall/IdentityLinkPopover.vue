<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { PhCircleNotch, PhWarning, PhX } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { onHttpException } from '@/lib/httpError';
import { postJson } from '@/lib/postJson';
import { fullName } from '@/lib/rollcall';
import { similarity } from '@/lib/unmatched';

// The warning by the name of a trooper with no identity for the section's game (Story 10.13, the picked Epic 7 inline
// capture). It opens a popup to link one: the players the server saw in the practice window who match nobody, the
// closest name first, or an ID typed by hand. Linking a player is the unmatched list's own link (an audited save that
// marks the trooper Attended as auto, unless a leader's mark stands); the page shows the toast with its Undo. A trooper
// who already holds another ID on the game is asked "Replace existing ID?" before anything is overwritten (#176).
// A typed ID is saved as on Game identities and marks nothing.
const props = defineProps({
    trooper: { type: Object, required: true },
    sectionId: { type: Number, required: true },
    week: { type: String, required: true },
    // Unmatched players in the `UnmatchedDrawer` shape; empty when nothing was captured.
    players: { type: Array, default: () => [] },
    editable: { type: Boolean, default: false },
    disabledReason: { type: String, default: null },
    // As on the drawer: saves the leader's pending marks first, resolving false to hold the link back.
    beforeLink: { type: Function, default: null },
});

const emit = defineEmits(['linked']);

const open = ref(false);
const name = computed(() => fullName(props.trooper));
const game = computed(() => props.trooper.missingGame);
const automatic = computed(() => props.trooper.missingGameAutomatic !== false);
// The players that can be linked, the closest to the trooper's name first: a retired game or a BattleMetrics number
// cannot be (the drawer says why); they stay in the full list.
const KEY = (player) => `${player.platform}:${player.platformId}`;
const candidates = computed(() => {
    const names = [props.trooper.name?.split('.')[0], props.trooper.name, props.trooper.displayName].filter(Boolean);
    const score = (player) => Math.max(0, ...names.map((n) => similarity(player.playerName, n)));

    return props.players
        .filter((player) => !player.retired && player.idSource !== 'battlemetrics')
        .map((player) => ({ player, score: score(player) }))
        .sort((a, b) => b.score - a.score || a.player.playerName.localeCompare(b.player.playerName));
});
const TYPED = 'typed';
const choice = ref(null);
const typedId = ref('');
const busy = ref(false);
const error = ref(null);
// `{ platformId }` of the ID the trooper already holds, while "Replace existing ID?" is asked.
const asking = ref(null);

watch(open, (now) => {
    if (!now) return;
    choice.value = candidates.value.length ? KEY(candidates.value[0].player) : TYPED;
    typedId.value = '';
    error.value = null;
    asking.value = null;
});

// As the picked mockup: a long number, hex or UUID ID by its last six, the whole one in the tooltip; a name-like ID (an RSI
// handle) whole. Time on the server in hours and minutes.
const tail = (id) => (id && id.length > 12 && /^[0-9a-f-]+$/i.test(id) ? `…${id.slice(-6)}` : id);
const onServer = (minutes) => (minutes >= 60 ? `${Math.floor(minutes / 60)} h ${minutes % 60} min` : `${minutes} min`);

const chosenPlayer = computed(() => candidates.value.find(({ player }) => KEY(player) === choice.value)?.player ?? null);
const label = computed(() =>
    automatic.value ? `No ${game.value} identity linked, so the game server can't see them. Link one` : `No ${game.value} identity linked yet. Link one`,
);

async function linkPlayer(replace = null) {
    const player = chosenPlayer.value;
    if (!player || busy.value || !props.editable) return;
    busy.value = true;
    error.value = null;
    try {
        if (props.beforeLink && !(await props.beforeLink(props.trooper.id))) {
            error.value = 'Your marks are not saved yet, so the player was not linked. Retry saving them, then link again.';

            return;
        }
        const result = await postJson(`/rollcall/${props.sectionId}/unmatched/link`, {
            week: props.week,
            platform: player.platform,
            platform_id: player.platformId,
            trooper_id: props.trooper.id,
            ...(replace !== null ? { replace: true, replacing: replace } : {}),
        }).catch(unreachable);
        const current = result.data?.reason === 'has_other_identity' ? result.data.current : null;
        if (result.ok) {
            emit('linked', { player, replaced: replace, ...result.data });
            open.value = false;
        } else if (current && current.platformId !== replace) asking.value = current;
        else error.value = messageFor(result);
    } finally {
        busy.value = false;
    }
}

// A typed ID saves as on Game identities. The leader's pending marks go first, as for a link, and the save is a
// partial reload of the roster, so the autosave does not take it for leaving the page (Story 10.13 review findings).
async function saveTyped() {
    const id = typedId.value.trim();
    if (!id || busy.value || !props.editable || !props.trooper.missingPlatform) return;
    busy.value = true;
    error.value = null;
    if (props.beforeLink && !(await props.beforeLink(props.trooper.id))) {
        error.value = 'Your marks are not saved yet, so the ID was not saved. Retry saving them, then save it again.';
        busy.value = false;

        return;
    }
    router.put(
        `/game-identities/${props.trooper.id}/${props.trooper.missingPlatform}`,
        { platform_id: id },
        {
            only: ['troopers'],
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (open.value = false),
            onError: (errors) => (error.value = Object.values(errors)[0] ?? 'Could not save the ID.'),
            onHttpException: onHttpException('The ID was not saved', (message) => (error.value = message)),
            onFinish: () => (busy.value = false),
        },
    );
}

function submit() {
    if (choice.value === TYPED) saveTyped();
    else linkPlayer();
}
</script>

<template>
    <Popover v-if="game" v-model:open="open">
        <PopoverTrigger as-child>
            <button
                type="button"
                class="grid size-6 shrink-0 place-items-center rounded-md font-normal text-warning hover:bg-warning/10 aria-expanded:bg-warning/10 aria-expanded:outline-2 aria-expanded:outline-warning/60"
                :aria-label="`${name}: ${label}`"
                :title="label"
                data-testid="missing-identity"
            >
                <PhWarning class="size-4" weight="fill" aria-hidden="true" />
            </button>
        </PopoverTrigger>
        <PopoverContent align="start" :side-offset="6" class="w-[400px] max-w-[calc(100vw-2rem)] bg-card p-4 text-body" data-testid="identity-popover">
            <form :aria-label="`Link a ${game} identity for ${name}`" @submit.prevent="submit">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold">{{ name }} has no {{ game }} identity</p>
                        <p class="text-caption text-muted-foreground">
                            {{ automatic ? 'So the server cannot see them. Link one and this practice fills in.' : 'Attendance on this game is marked by hand, so nothing is missed; link one for the record.' }}
                        </p>
                    </div>
                    <button type="button" class="grid size-6 shrink-0 place-items-center rounded hover:bg-muted" aria-label="Close" data-testid="identity-close" @click="open = false">
                        <PhX class="size-3.5" aria-hidden="true" />
                    </button>
                </div>

                <template v-if="asking">
                    <div class="mt-3 rounded-md border border-warning/45 bg-warning/8 p-3" role="alert" data-testid="identity-replace">
                        <p class="font-semibold">Replace existing ID?</p>
                        <p class="mt-0.5 text-caption">{{ name }} already holds {{ asking.platformId }} on {{ game }}. Linking {{ chosenPlayer?.playerName }} replaces it.</p>
                        <div class="mt-2 flex justify-end gap-2">
                            <Button type="button" size="sm" variant="ghost" @click="asking = null">Cancel</Button>
                            <Button type="button" size="sm" variant="primary" :disabled="busy" data-testid="identity-replace-confirm" @click="linkPlayer(asking.platformId)">Replace</Button>
                        </div>
                        <p v-if="error" class="mt-2 text-caption text-destructive" role="alert" data-testid="identity-error">{{ error }}</p>
                    </div>
                </template>
                <template v-else>
                    <fieldset class="mt-3">
                        <legend class="mb-1.5 text-caption font-semibold text-muted-foreground">
                            {{ candidates.length ? 'On the server in the window, matching nobody' : 'Nobody unmatched was seen on the server' }}
                        </legend>
                        <label
                            v-for="({ player, score }, index) in candidates"
                            :key="KEY(player)"
                            class="flex cursor-pointer items-start gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted has-[:checked]:bg-muted"
                            :data-player="player.platformId"
                        >
                            <input v-model="choice" type="radio" name="identity-choice" class="mt-1 size-4" :value="KEY(player)" />
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="font-medium">{{ player.playerName }}</span>
                                    <span v-if="player.minutes !== null && player.minutes !== undefined" class="text-caption text-muted-foreground tabular-nums">{{ onServer(player.minutes) }}</span>
                                </span>
                                <span class="block font-mono text-caption text-muted-foreground" :title="player.platformId">{{ tail(player.platformId) }} · {{ player.platformLabel }}</span>
                                <span v-if="index === 0 && score >= 0.6" class="block text-caption text-muted-foreground" data-testid="identity-suggested">Suggested: closest to the name</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted has-[:checked]:bg-muted">
                            <input v-model="choice" type="radio" name="identity-choice" class="size-4" :value="TYPED" data-testid="identity-type" />
                            <span>Type an ID instead</span>
                        </label>
                        <Input
                            v-if="choice === TYPED"
                            v-model="typedId"
                            class="mt-1.5"
                            :placeholder="`${game} player ID`"
                            :aria-label="`${game} player ID for ${name}`"
                            data-testid="identity-typed"
                        />
                    </fieldset>
                    <p v-if="error" class="mt-2 text-caption text-destructive" role="alert" data-testid="identity-error">{{ error }}</p>
                    <div class="mt-3 flex items-center justify-between gap-2 border-t border-border pt-3">
                        <span class="text-caption text-muted-foreground">{{ choice === TYPED ? 'Saved as on Game identities, marks nothing' : 'Marks them Attended as auto' }}</span>
                        <span class="flex gap-2">
                            <Button type="button" size="sm" variant="ghost" @click="open = false">Cancel</Button>
                            <Button
                                type="submit"
                                size="sm"
                                variant="primary"
                                :disabled="!editable || busy || (choice === TYPED ? !typedId.trim() : !chosenPlayer)"
                                :title="editable ? undefined : (disabledReason ?? undefined)"
                                data-testid="identity-link"
                            >
                                <PhCircleNotch v-if="busy" class="animate-spin" aria-hidden="true" />{{ choice === TYPED ? 'Save ID' : `Link ${chosenPlayer?.playerName ?? ''}` }}
                            </Button>
                        </span>
                    </div>
                </template>
            </form>
        </PopoverContent>
    </Popover>
</template>
