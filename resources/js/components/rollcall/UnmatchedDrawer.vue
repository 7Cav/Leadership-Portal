<script setup>
import { computed, reactive, ref } from 'vue';
import { PhCaretRight, PhCircleNotch, PhUserCircleDashed } from '@phosphor-icons/vue';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { postJson } from '@/lib/postJson';
import { fullName } from '@/lib/rollcall';
import { likelyTroopers } from '@/lib/unmatched';
import SearchSelect from '@/components/SearchSelect.vue';
import OutsideTrooperSearch from '@/components/rollcall/OutsideTrooperSearch.vue';

// The "Not matched to a trooper" drawer (Story 7.7), binding design mockups/v2/capture-review.html
// variant C: every player the capture saw but no trooper is linked to, each with a trooper picker
// and two actions. The picker only *orders* by name closeness: nothing is ever chosen for the
// leader, and "Link and mark attended" stays disabled until they choose (AD-19). The server does the
// work (an audited link, then the manual-wins pre-mark) and scope-gates both actions (AD-8). A trooper who already
// holds another ID on the game is never overwritten silently: the leader is asked to replace or cancel (#176).
// A player may also be linked to anyone in the regiment from outside the section (0.9.0): the server lists them as a
// guest at this practice, a staff guest when it is under their own HQ, with the make-up their own roll call takes.
const props = defineProps({
    sectionId: { type: Number, required: true },
    // The practice's week (`YYYY-MM-DD`).
    week: { type: String, required: true },
    // `[{ platform, platformLabel, playerName, platformId, retired, idSource, minutes }]`; `minutes` is their time on the
    // server in the practice window, null when the source only knows they were seen (#176); `retired` is true when the player's game is
    // retired, which takes no new links (#388); `idSource` is `battlemetrics` when the ID is a BattleMetrics player number
    // read through CRCON's fallback, not a game ID.
    players: { type: Array, required: true },
    // The section's troopers, as the rollcall rows: `[{ id, name, displayName, ... }]`.
    troopers: { type: Array, required: true },
    editable: { type: Boolean, default: true },
    disabledReason: { type: String, default: null },
    // Called with the chosen trooper id before a link is sent; resolves false to hold the link back
    // (the rollcall saves the leader's pending marks first, so the pre-mark cannot race them).
    beforeLink: { type: Function, default: null },
    // Players this practice's capture saw that a leader dismissed (#176), in the `players` shape, listed under
    // "Dismissed" with an Undo each.
    dismissed: { type: Array, default: () => [] },
    // Undoes one dismissal (the rollcall's, shared with its toast): resolves true once the player is listed again.
    restore: { type: Function, default: null },
    // Players linked to a trooper who has left, in the `players` shape plus `trooperName`: listed so they are not lost,
    // with nothing to link or mark (the link exists, and a departed trooper is on no rollcall).
    departed: { type: Array, default: () => [] },
    // Players linked from this list since the page loaded: `[{ player, trooperId, trooperName }]`, kept greyed out in
    // their place with an Undo each, so a wrong link is taken back where it was made.
    linked: { type: Array, default: () => [] },
    // Undoes one link (the rollcall's, shared with its toast): resolves true once the player is unmatched again.
    undoLink: { type: Function, default: null },
});

// `linked` carries the server's answer ({ marked, trooper, before, atRisk }) and the ID the link replaced (`replaced`);
// `dismissed` the player.
const emit = defineEmits(['linked', 'dismissed']);

const keyOf = (player) => `${player.platform}:${player.platformId}`;

// Per player: the chosen trooper id ('' = none), a request in flight, the inline error, and
// whether the dismissal is waiting for its confirmation.
const state = reactive({});
// The trooper picker's rows: the closest names first under their own heading, then everyone else in the section.
function trooperRows(player) {
    const { likely, rest } = options.value[keyOf(player)];
    const row = (group) => (t) => ({ value: String(t.id), label: fullName(t), group });
    if (!likely.length) return rest.map(row(null));

    // Each likely trooper says why it is suggested (#177); the leader still picks.
    return [...likely.map(({ trooper, reason }) => ({ ...row('Likely troopers')(trooper), description: reason })), ...rest.map(row('Everyone in this section'))];
}

// `outside` is the trooper from outside the section the leader picked (`{ id, name, rank, section }`), else null;
// `searching` shows the regiment-wide search in place of the section's picker.
const of = (player) => (state[keyOf(player)] ??= { trooperId: '', outside: null, searching: false, busy: false, error: null, confirming: false });
const chosen = (s) => (s.outside ? s.outside.id : s.trooperId === '' ? null : Number(s.trooperId));

function pickOutside(player, trooper) {
    const s = of(player);
    Object.assign(s, { outside: trooper, trooperId: '', searching: false, error: null });
}

function startSearch(player) {
    Object.assign(of(player), { searching: true, trooperId: '', error: null });
}

function clearOutside(player) {
    Object.assign(of(player), { outside: null, searching: false, error: null });
}

const options = computed(() =>
    Object.fromEntries(
        props.players.map((player) => {
            const likely = likelyTroopers(player, props.troopers);
            const ids = new Set(likely.map(({ trooper }) => trooper.id));

            return [keyOf(player), { likely, rest: props.troopers.filter((t) => !ids.has(t.id)) }];
        }),
    ),
);

const body = (player) => ({ week: props.week, platform: player.platform, platform_id: player.platformId });

// "Replace or cancel" (#176): the server refused a link because the chosen trooper already holds a different
// identity on that game, and said which (`reason: has_other_identity`, `current`). Nothing is overwritten until the
// leader answers: Replace sends the same link again with `replace: true` and `replacing`, the ID the dialog showed,
// so the server overwrites only that one; Cancel leaves everything as it was. If the trooper's ID changed in the
// meantime the server refuses the replace with the new `current`, and the dialog asks again with it.
// `{ player, trooperId, current: { platformId } }` while the question is open, else null.
const replacing = ref(null);
const trooperName = (id, outside = null) => {
    const trooper = props.troopers.find((t) => t.id === id);

    return trooper ? fullName(trooper) : (outside?.name ?? `trooper ${id}`);
};

// `replace`: the platform ID the leader agreed to replace, or null for a plain link.
// Why a player cannot be linked, when they cannot: their game is retired (#388), or their ID is the BattleMetrics player
// number read while the game server was down, not their game ID (it would never match a later capture). Dismiss still works.
const linkBlocked = (player) => {
    if (player.retired) return `${player.platformLabel} is retired, so no new links can be made. Mark the trooper by hand.`;
    if (player.idSource === 'battlemetrics') {
        return 'Seen through BattleMetrics while the game server could not be read. This is their BattleMetrics number, not their game ID, so it cannot be linked. Mark the trooper by hand.';
    }

    return null;
};

async function link(player, replace = null) {
    const s = of(player);
    if (!props.editable || s.busy || chosen(s) === null || linkBlocked(player)) return;

    s.busy = true;
    s.error = null;
    const outside = s.outside;
    try {
        const trooperId = chosen(s);
        if (props.beforeLink && !(await props.beforeLink(trooperId))) {
            s.error = 'Your marks are not saved yet, so the player was not linked. Retry saving them, then link again.';

            return;
        }
        const result = await postJson(`/rollcall/${props.sectionId}/unmatched/link`, {
            ...body(player),
            trooper_id: trooperId,
            ...(replace !== null ? { replace: true, replacing: replace } : {}),
        }).catch(unreachable);
        const current = result.data?.reason === 'has_other_identity' ? result.data.current : null;
        if (result.ok) {
            if (outside) s.outside = null;
            emit('linked', { player, replaced: replace, ...result.data, ...(outside ? { trooperName: result.data?.trooperName ?? outside.name } : {}) });
        }
        // Asked for the first time, or asked again because the ID changed since the leader answered. The same ID
        // refused twice would only loop the question, so it shows inline instead.
        else if (current && current.platformId !== replace) replacing.value = { player, trooperId, outside, current };
        else s.error = messageFor(result);
    } finally {
        s.busy = false;
    }
}

// The dismissals being undone right now, by key, so each Undo shows it is busy and cannot be sent twice.
const restoring = reactive(new Set());
// The same for the links being undone.
const unlinking = reactive(new Set());

async function undoLinked(entry) {
    const key = keyOf(entry.player);
    if (!props.editable || !props.undoLink || unlinking.has(key)) return;

    unlinking.add(key);
    try {
        await props.undoLink(entry);
    } finally {
        unlinking.delete(key);
    }
}

async function undoDismissal(player) {
    const key = keyOf(player);
    if (!props.editable || !props.restore || restoring.has(key)) return;

    restoring.add(key);
    try {
        await props.restore(player);
    } finally {
        restoring.delete(key);
    }
}

function cancelReplace() {
    replacing.value = null;
}

// The leader chose Replace: the same player and trooper as asked about, even if the picker moved since.
async function confirmReplace() {
    const ask = replacing.value;
    replacing.value = null;
    if (!ask) return;
    if (ask.outside) Object.assign(of(ask.player), { outside: ask.outside, trooperId: '' });
    else Object.assign(of(ask.player), { outside: null, trooperId: String(ask.trooperId) });
    await link(ask.player, ask.current.platformId);
}

async function dismiss(player) {
    const s = of(player);
    if (!props.editable || s.busy) return;

    s.busy = true;
    s.error = null;
    try {
        const result = await postJson(`/rollcall/${props.sectionId}/unmatched/dismiss`, body(player)).catch(unreachable);
        if (result.ok) {
            // An undone dismissal lists the player again: their row comes back with Dismiss, not the question.
            s.confirming = false;
            emit('dismissed', player);
        } else {
            s.error = messageFor(result);
            s.confirming = false;
        }
    } finally {
        s.busy = false;
    }
}
</script>

<template>
    <Card class="gap-0 overflow-hidden py-0 text-compact" data-testid="unmatched-drawer" aria-labelledby="unmatched-title">
        <div class="border-b border-border px-4 py-3">
            <h3 id="unmatched-title" class="flex items-center gap-2 text-body font-semibold">
                <PhUserCircleDashed class="size-4 text-muted-foreground" aria-hidden="true" />Unmatched players
            </h3>
            <p class="mt-0.5 text-caption text-muted-foreground tabular-nums">
                <template v-if="players.length">{{ players.length }} seen on the game server</template>
                <template v-else-if="linked.length">Everyone seen on the game server is linked, dismissed or undone</template>
                <template v-else>Everyone seen on the game server is linked or dismissed</template>{{ disabledReason ? `. ${disabledReason}` : '' }}
            </p>
        </div>

        <ul v-if="players.length" class="max-h-[70vh] divide-y divide-border overflow-y-auto">
            <li v-for="player in players" :key="keyOf(player)" class="grid gap-2 px-4 py-3" :data-testid="`unmatched-${player.platformId}`">
                <div class="min-w-0">
                    <p class="flex items-center gap-2">
                        <b class="truncate font-medium" data-testid="unmatched-name">{{ player.playerName }}</b>
                        <Badge variant="neutral" class="shrink-0">{{ player.platformLabel }}</Badge>
                    </p>
                    <p class="flex min-w-0 items-center gap-2 text-caption text-muted-foreground">
                        <span class="truncate font-mono" data-testid="unmatched-id">{{ player.platformId }}</span>
                        <span v-if="player.minutes != null" class="shrink-0" data-testid="unmatched-minutes">{{ player.minutes }} min on the server</span>
                    </p>
                </div>

                <p v-if="linkBlocked(player)" class="text-caption text-muted-foreground" data-testid="unmatched-blocked">{{ linkBlocked(player) }}</p>

                <template v-else>
                    <OutsideTrooperSearch
                        v-if="of(player).searching"
                        :section-id="sectionId"
                        :player-name="player.playerName"
                        :disabled="!editable || of(player).busy"
                        @pick="(trooper) => pickOutside(player, trooper)"
                        @close="clearOutside(player)"
                    />
                    <div
                        v-else-if="of(player).outside"
                        class="flex items-center gap-2 rounded-md border border-border px-2.5 py-1.5"
                        data-testid="unmatched-outside-chosen"
                    >
                        <span class="min-w-0 flex-1 truncate">
                            <b class="font-medium">{{ of(player).outside.name }}</b>
                            <span class="ml-1.5 font-mono text-caption text-muted-foreground">{{ of(player).outside.section ?? 'No section' }}</span>
                        </span>
                        <Badge variant="neutral" class="shrink-0">Guest</Badge>
                        <Button variant="ghost" size="xs" :disabled="of(player).busy" data-testid="unmatched-outside-change" @click="clearOutside(player)">Change</Button>
                    </div>
                    <template v-else>
                        <SearchSelect
                            v-model="of(player).trooperId"
                            :options="trooperRows(player)"
                            placeholder="Choose a trooper"
                            search-placeholder="Search troopers"
                            empty-text="No trooper matches that search."
                            :aria-label="`Trooper for ${player.playerName}`"
                            testid="unmatched-trooper"
                            :disabled="!editable || of(player).busy"
                        />
                        <button
                            type="button"
                            class="justify-self-start rounded-sm text-caption text-muted-foreground underline-offset-2 hover:text-foreground hover:underline disabled:opacity-60"
                            :disabled="!editable || of(player).busy"
                            data-testid="unmatched-outside"
                            @click="startSearch(player)"
                        >
                            Not in this section? Find anyone in the regiment
                        </button>
                    </template>
                </template>

                <p
                    v-if="of(player).error"
                    role="alert"
                    class="rounded-md bg-destructive/10 px-2.5 py-1.5 text-compact text-destructive"
                    data-testid="unmatched-error"
                >
                    {{ of(player).error }}
                </p>

                <div v-if="of(player).confirming" class="flex flex-wrap items-center gap-2 text-caption" data-testid="dismiss-confirm">
                    <span class="text-muted-foreground">Not a trooper? They stay off the lists until linked.</span>
                    <Button variant="danger" size="xs" data-testid="confirm-dismiss" :disabled="of(player).busy" @click="dismiss(player)">Dismiss</Button>
                    <Button variant="secondary" size="xs" :disabled="of(player).busy" @click="of(player).confirming = false">Keep</Button>
                </div>
                <div v-else class="flex flex-wrap items-center gap-2">
                    <Button variant="primary"
                        v-if="!linkBlocked(player)"
                        size="sm"
                        data-testid="unmatched-link"
                        :disabled="!editable || of(player).busy || chosen(of(player)) === null"
                        :title="disabledReason ?? undefined"
                        @click="link(player)"
                    >
                        <PhCircleNotch v-if="of(player).busy" class="animate-spin" aria-hidden="true" />{{ of(player).outside ? 'Link and add as guest' : 'Link and mark attended' }}
                    </Button>
                    <Button
                        variant="secondary"
                        size="sm"
                        data-testid="unmatched-dismiss"
                        :disabled="!editable || of(player).busy"
                        :title="disabledReason ?? undefined"
                        @click="of(player).confirming = true"
                    >
                        Dismiss
                    </Button>
                </div>
            </li>
        </ul>

        <!-- Linked from here since the page loaded: greyed out where they were, with an Undo. -->
        <ul v-if="linked.length" class="divide-y divide-border border-t border-border" data-testid="linked-list">
            <li v-for="entry in linked" :key="keyOf(entry.player)" class="flex items-center gap-2 px-4 py-2" :data-testid="`linked-${entry.player.platformId}`">
                <div class="min-w-0 flex-1 opacity-60">
                    <p class="flex items-center gap-2">
                        <span class="truncate">{{ entry.player.playerName }}</span>
                        <Badge variant="neutral" class="shrink-0">{{ entry.player.platformLabel }}</Badge>
                    </p>
                    <p class="truncate text-caption text-muted-foreground" data-testid="linked-note">
                        Linked to <bdi>{{ entry.trooperName }}</bdi>
                    </p>
                </div>
                <Button
                    variant="secondary"
                    size="xs"
                    data-testid="undo-link"
                    :disabled="!editable || !undoLink || unlinking.has(keyOf(entry.player))"
                    :title="disabledReason ?? undefined"
                    @click="undoLinked(entry)"
                >
                    <PhCircleNotch v-if="unlinking.has(keyOf(entry.player))" class="animate-spin" aria-hidden="true" />Undo
                </Button>
            </li>
        </ul>

        <div v-if="departed.length" class="border-t border-border" data-testid="departed-list">
            <p class="px-4 pt-2.5 text-caption font-medium text-muted-foreground tabular-nums">Departed ({{ departed.length }})</p>
            <ul class="max-h-[40vh] divide-y divide-border overflow-y-auto">
                <li v-for="player in departed" :key="keyOf(player)" class="px-4 py-2" :data-testid="`departed-${player.platformId}`">
                    <p class="flex items-center gap-2">
                        <span class="truncate text-muted-foreground">{{ player.playerName }}</span>
                        <Badge variant="neutral" class="shrink-0">{{ player.platformLabel }}</Badge>
                        <Badge variant="neutral" class="shrink-0">Departed</Badge>
                    </p>
                    <p class="truncate font-mono text-caption text-muted-foreground">{{ player.platformId }}</p>
                    <p class="text-caption text-muted-foreground" data-testid="departed-note">
                        Linked to <bdi>{{ player.trooperName ?? 'a trooper' }}</bdi>, who has left. Not marked on any roll call.
                    </p>
                </li>
            </ul>
        </div>

        <!-- Dismissed for this practice (#176): closed by default, since a dismissal is usually right. -->
        <details v-if="dismissed.length" class="group border-t border-border" data-testid="dismissed-list">
            <summary
                class="flex cursor-pointer list-none items-center gap-1.5 px-4 py-2.5 text-caption font-medium text-muted-foreground hover:text-foreground tabular-nums [&::-webkit-details-marker]:hidden"
            >
                <PhCaretRight class="size-3 transition-transform group-open:rotate-90" aria-hidden="true" />Dismissed ({{ dismissed.length }})
            </summary>
            <ul class="max-h-[40vh] divide-y divide-border overflow-y-auto border-t border-border">
                <li v-for="player in dismissed" :key="keyOf(player)" class="flex items-center gap-2 px-4 py-2" :data-testid="`dismissed-${player.platformId}`">
                    <div class="min-w-0 flex-1">
                        <p class="flex items-center gap-2">
                            <span class="truncate text-muted-foreground">{{ player.playerName }}</span>
                            <Badge variant="neutral" class="shrink-0">{{ player.platformLabel }}</Badge>
                        </p>
                        <p class="truncate font-mono text-caption text-muted-foreground">{{ player.platformId }}</p>
                    </div>
                    <Button
                        variant="secondary"
                        size="xs"
                        data-testid="undo-dismiss"
                        :disabled="!editable || !restore || restoring.has(keyOf(player))"
                        :title="disabledReason ?? undefined"
                        :aria-label="`Undo dismissing ${player.playerName}`"
                        @click="undoDismissal(player)"
                    >
                        <PhCircleNotch v-if="restoring.has(keyOf(player))" class="animate-spin" aria-hidden="true" />Undo
                    </Button>
                </li>
            </ul>
        </details>

        <AlertDialog :open="replacing !== null" @update:open="(open) => !open && cancelReplace()">
            <AlertDialogContent class="sm:max-w-md" data-testid="replace-dialog">
                <AlertDialogTitle class="text-section leading-snug font-semibold">
                    Replace <bdi>{{ replacing ? trooperName(replacing.trooperId, replacing.outside) : '' }}</bdi>'s {{ replacing?.player.platformLabel }} ID?
                </AlertDialogTitle>
                <!-- Each name and ID is isolated with <bdi>, so a direction override in a player's name cannot reorder
                     the ID shown next to it: the ID the leader reads is the one that gets linked. -->
                <AlertDialogDescription v-if="replacing" class="text-compact text-muted-foreground" data-testid="replace-question">
                    <bdi data-testid="replace-trooper">{{ trooperName(replacing.trooperId, replacing.outside) }}</bdi> is linked to
                    <bdi data-testid="replace-current-id">{{ replacing.current.platformId }}</bdi> on {{ replacing.player.platformLabel }}. Replace it with
                    <bdi data-testid="replace-new-name">{{ replacing.player.playerName }}</bdi> (<bdi data-testid="replace-new-id">{{
                        replacing.player.platformId
                    }}</bdi>)?
                </AlertDialogDescription>
                <AlertDialogFooter class="flex-row flex-wrap justify-end gap-2">
                    <AlertDialogCancel class="mt-0" data-testid="replace-cancel">Cancel</AlertDialogCancel>
                    <Button variant="primary" data-testid="replace-confirm" @click="confirmReplace">Replace</Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </Card>
</template>
