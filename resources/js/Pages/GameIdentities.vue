<script setup>
import { computed, nextTick, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { PhGameController, PhLockSimple, PhUploadSimple, PhUsersThree } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import EmptyState from '@/components/EmptyState.vue';
import IdentityImportDialog from '@/components/IdentityImportDialog.vue';
import KeptIdentitiesList from '@/components/KeptIdentitiesList.vue';
import { onHttpException } from '@/lib/httpError';
import { postJson } from '@/lib/postJson';
import { cn } from '@/lib/utils';
import { Checkbox } from '@/components/ui/checkbox';

// The link-identity screen (Story 7.2), binding design mockups/v2/link-identity.html variant C
// "Needs-a-link queue": a coverage summary, a queue of the troopers still missing a game, and a
// side panel for the one picked. A trooper holds one identity per game (AD-19); the slots come
// from `platforms`, so a new game appears here without a change to this page. A retired game (#388)
// is offered for no new link and left out of the coverage; the links it already has stay listed and
// can be removed. A game may ask for several kinds of player ID (#428: Steam, Epic, Xbox): with more than one, the
// form asks for the kind first, and the ID field's label and placeholder follow it. A kind with a known shape (#450)
// shows its hint under the ID field; the server checks it (and asks Steam about a Steam ID), this page never does. An
// identity is shown by its ID: matching is by ID, so no player name is kept (#174). A Steam or Epic ID can be linked
// to every game that asks for that account in one save, and, once it is linked on more than one game, removed from
// all of them after a confirmation naming each game. Each identity says how it was made.
const props = defineProps({
    // `[{ value, label, idKinds, idHints, accounts, retired }]` — one per game an Admin keeps; `idKinds` lists its ID kinds, the
    // first being the default, `idHints` the shape of each kind the server checks, by kind, and `accounts` the shared
    // account (`steam` or `epic`) each kind is, by kind.
    platforms: { type: Array, required: true },
    // `[{ id, displayName, billet, section, editable, game, identities: { [platform]: { platformId, idKind, source } } }]`
    // — the troopers in the viewer's scope, by name. `editable` is false for one the viewer only sees
    // through a staff grant. `game` is the slug of their unit's usual game (the game the unit plays, else the one most of
    // the unit has linked), or null.
    troopers: { type: Array, required: true },
    // Whether the viewer may change any trooper here, so Import identities is offered.
    canImport: { type: Boolean, default: false },
    // Kept identities for Cav names with no trooper in the portal: a list for Admins, null for everyone else.
    kept: { type: Array, default: null },
});

const page = usePage();
const importOpen = ref(false);

// A view-as preview is read-only (Story 1.13), and so is a trooper the viewer only sees through a
// staff grant (`editable` false): the server refuses those writes, so say so up front.
const viewAs = computed(() => page.props.viewAs ?? null);

// The queue opens on the troopers missing the game their unit plays: the one link a leader is asked for. A scope where
// no unit plays a game (a headquarters, say) opens on everyone missing any game instead.
const view = ref(props.troopers.some((trooper) => trooper.mainGame) ? 'main' : 'needs');
const selectedId = ref(null);
// The games a trooper can be newly linked on.
const active = computed(() => props.platforms.filter((p) => !p.retired));
const platform = ref(active.value[0]?.value ?? '');
const removing = ref(null);
const removeProcessing = ref(false);
const notice = ref(null);

const form = useForm({ platform_id: '', id_kind: '', gamertag: '', gamertag_from_server: false });

// The kinds whose ID means nothing to a leader, so the form offers a gamertag: the player's in-game name, shown only.
const GAMERTAG_KINDS = ['Xbox ID', 'PlayStation ID', 'Epic ID'];
const LOOKUP_SHAPE = /^[0-9a-f]{32}$/i;
const lookingUp = ref(false);
const lookupNote = ref(null);
// Link the ID to every game asking for the same Steam or Epic account (#174), not only this one.
const everyGame = ref(false);

const missingOf = (trooper) => active.value.filter((p) => !trooper.identities[p.value]);
const linkedOf = (trooper) => props.platforms.filter((p) => trooper.identities[p.value]);
const platformOf = (value) => props.platforms.find((p) => p.value === value);

const needsLink = computed(() => props.troopers.filter((trooper) => wantsLink(trooper)));
// The game the trooper's unit plays (the one the roll call warns about), linked or not; null when their unit plays none.
const mainOf = (trooper) => (trooper.mainGame ? platformOf(trooper.mainGame) : null) ?? null;
// Linked the way the roll call's warning reads it: any kind counts, except on a game that names one (EOS on HLL Vietnam).
const mainLinked = (trooper) => {
    const held = trooper.mainGame ? trooper.identities[trooper.mainGame] : null;
    const required = held ? platformOf(trooper.mainGame)?.requiredKind : null;
    return Boolean(held && (!required || held.idKind === required));
};
const mainMissing = computed(() => props.troopers.filter((trooper) => mainOf(trooper) && !mainLinked(trooper)));
// The games a row shows as small chips after the main game's tab: every other game they are linked on.
const otherLinked = (trooper) => linkedOf(trooper).filter((p) => !p.retired && p.value !== trooper.mainGame);
const short = (p) => p.abbreviation || p.label;
const queue = computed(() => ({ needs: needsLink.value, main: mainMissing.value })[view.value] ?? props.troopers);

// Coverage counts troopers, not game slots: each one whose unit plays a game, and whether they are linked on it. Other games
// are optional, so a trooper missing only those is not counted against the leader (C/ACD feedback, 59 of 576).
const slots = computed(() => props.troopers.filter((trooper) => mainOf(trooper)).length);
const linked = computed(() => props.troopers.filter((trooper) => mainOf(trooper) && mainLinked(trooper)).length);
const percent = computed(() => (slots.value ? Math.round((linked.value / slots.value) * 100) : 0));
// Whether the trooper still needs something here: a missing game, or a unit game linked by a kind that does not count.
const wantsLink = (trooper) => missingOf(trooper).length > 0 || Boolean(mainOf(trooper) && !mainLinked(trooper));
// The row's note: the unit game when it is missing, then every other missing game, marked optional.
function missingText(trooper) {
    const main = mainOf(trooper);
    const required = main && !mainLinked(trooper) ? main : null;
    const optional = missingOf(trooper).filter((p) => p.value !== trooper.mainGame);
    const parts = [];
    if (required) {
        const kind = required.requiredKind && trooper.identities[required.value] ? ` (needs ${required.requiredKind})` : '';
        parts.push(`Missing ${required.label}${kind}`);
    }
    if (optional.length) parts.push(main ? `Optional: ${joinNames(optional)}` : `Missing ${joinNames(optional)}`);
    return parts.join(' · ');
}

// Whether the panel shows the add or edit form: Add identity and Edit open it; the trooper's name shows their identities only.
const formOpen = ref(false);
const selected = computed(() => props.troopers.find((trooper) => trooper.id === selectedId.value) ?? null);
const platformMeta = computed(() => platformOf(platform.value));
const existing = computed(() => selected.value?.identities[platform.value] ?? null);
const kinds = computed(() => platformMeta.value?.idKinds ?? []);
// The shape the server checks the chosen kind's ID against, or nothing for a kind it does not check.
const idHint = computed(() => platformMeta.value?.idHints?.[form.id_kind || kinds.value[0]] ?? null);
// A game with one kind shows no kind picker and behaves as it always did.
const hasKinds = (p) => p.idKinds.length > 1;
const editable = computed(() => !viewAs.value && Boolean(selected.value?.editable));
const wantsGamertag = computed(() => GAMERTAG_KINDS.includes(form.id_kind || kinds.value[0]));
// "Fill in from game server" on the form: a game read through CRCON and a 32-character ID.
const canLookUp = computed(() => Boolean(platformMeta.value?.lookup) && LOOKUP_SHAPE.test(form.platform_id.trim()));
// The same on a saved identity, when its kind is not one the game asks for, its ID does not fit a 32-character kind, or a
// console or Epic identity has no gamertag yet.
const canFill = (p, identity) =>
    Boolean(p.lookup) &&
    !p.retired &&
    (!p.idKinds.includes(identity.idKind) || (!identity.gamertag && identity.idKind !== 'Steam ID') || (identity.idKind === 'Steam ID' && LOOKUP_SHAPE.test(identity.platformId)));
const gamertagLabel = (identity) => (identity.gamertagFromServer ? 'Gamertag (from game server)' : 'Gamertag');

// How each identity was made (#174).
const SOURCES = { typed: 'Typed', from_account: 'From account', from_rollcall: 'From rollcall', imported: 'Imported' };
const sourceLabel = (source) => SOURCES[source] ?? SOURCES.typed;

// The shared account (`steam` or `epic`) the chosen kind is, or null for a kind entered per game.
const account = computed(() => platformMeta.value?.accounts?.[form.id_kind || kinds.value[0]] ?? null);
const ACCOUNT_LABELS = { steam: 'Steam', epic: 'Epic' };
// The active games a link to every game would cover: each asks for the same account.
const coveredGames = computed(() => (account.value ? active.value.filter((p) => Object.values(p.accounts ?? {}).includes(account.value)) : []));
const otherCovered = computed(() => coveredGames.value.filter((p) => p.value !== platform.value));
// The games the trooper's Steam or Epic ID on `value` is linked on: the ones its Remove everywhere takes it from.
const accountGames = (trooper, value) => {
    const held = trooper.identities[value];
    if (!held || !platformOf(value)?.accounts?.[held.idKind]) return [];
    const account = platformOf(value).accounts[held.idKind];
    return props.platforms.filter((p) => {
        const row = trooper.identities[p.value];
        return row?.platformId === held.platformId && p.accounts?.[row.idKind] === account;
    });
};
const removingAccount = ref(null);

function joinNames(list) {
    const names = list.map((p) => p.label);
    return names.length > 1 ? `${names.slice(0, -1).join(', ')} and ${names.at(-1)}` : (names[0] ?? '');
}

function fill(trooper, value) {
    platform.value = value;
    removing.value = null;
    removingAccount.value = null;
    everyGame.value = false;
    form.clearErrors();
    form.platform_id = trooper.identities[value]?.platformId ?? '';
    form.id_kind = trooper.identities[value]?.idKind ?? platformOf(value)?.idKinds[0] ?? '';
    form.gamertag = trooper.identities[value]?.gamertag ?? '';
    form.gamertag_from_server = Boolean(trooper.identities[value]?.gamertagFromServer);
    lookupNote.value = null;
}

// Ask the game's servers which kind the typed ID is and the player's current name, and fill both in. Saves nothing.
async function lookUp() {
    const trooper = selected.value;
    if (!trooper || !canLookUp.value || lookingUp.value) return;
    lookingUp.value = true;
    lookupNote.value = null;
    try {
        const { ok, data } = await postJson(`/game-identities/${trooper.id}/${platform.value}/lookup`, { platform_id: form.platform_id.trim() });
        if (!ok) {
            lookupNote.value = data?.message || 'The game server could not be asked. Try again later.';
        } else if (data.status === 'not_seen') {
            lookupNote.value = 'Not seen on our servers. Choose the kind yourself.';
        } else if (data.status !== 'found') {
            lookupNote.value = 'The game server could not be asked. Choose the kind yourself.';
        } else {
            if (data.kind) form.id_kind = data.kind;
            if (data.name) {
                form.gamertag = data.name;
                form.gamertag_from_server = true;
            }
            lookupNote.value = data.kind
                ? `${data.kind} (from game server)${data.name ? `, gamertag ${data.name}` : ''}.`
                : `Seen on our servers, but on a platform this game has no ID kind for. Choose the kind yourself.`;
        }
    } catch {
        lookupNote.value = 'The game server could not be asked. Check your connection and try again.';
    } finally {
        lookingUp.value = false;
    }
}

// "Fill in from game server" on a saved identity: the server's kind and gamertag, saved and audited when they differ.
function fillFromServer(value) {
    const trooper = selected.value;
    if (!trooper || !editable.value) return;
    router.post(`/game-identities/${trooper.id}/${value}/fill`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            const fresh = props.troopers.find((t) => t.id === trooper.id);
            if (fresh) fill(fresh, value);
            notice.value = null;
        },
        onError: (errors) => (notice.value = errors.platform_id ?? 'Could not fill in from the game server. Reload the page and try again.'),
        onHttpException: onHttpException('Could not fill in from the game server', (message) => (notice.value = message)),
    });
}

const panel = ref(null);
const queueList = ref(null);

// The panel sits beside the list from the `lg` breakpoint (sticky), and under it below that.
const sideBySide = () => window.matchMedia?.('(min-width: 1024px)').matches ?? false;

// The game Add identity opens on: the game their unit plays while it does not count as linked, else their unit's usual
// game while it is still missing, else the first game they are
// missing, else their first game when every one is filled in.
const startingGame = (trooper) => {
    if (mainOf(trooper) && !mainLinked(trooper)) return trooper.mainGame;
    const missing = missingOf(trooper);
    return (missing.find((p) => p.value === trooper.game) ?? missing[0] ?? active.value[0])?.value ?? '';
};

// Open the panel on a trooper, on their starting game.
// Then bring it into view: below `lg` it is under the whole list, so scroll to it; beside the list
// it is sticky and already there. Focus goes to the first field (the panel when there is no form).
function open(trooper) {
    selectedId.value = trooper.id;
    formOpen.value = true;
    fill(trooper, startingGame(trooper));

    nextTick(() => {
        const el = panel.value;
        if (!el) return;
        // A panel left scrolled down for the last trooper starts from its top again, so the field is in sight.
        el.scrollTop = 0;
        const wide = sideBySide();
        (el.querySelector('form select, form input, form textarea') ?? el).focus({ preventScroll: !wide });
        if (!wide) el.scrollIntoView({ block: 'start' });
    });
}

// The trooper's name: their identities, with Edit, Remove and Fill in from game server, and no form until one is asked for.
function show(trooper) {
    selectedId.value = trooper.id;
    formOpen.value = false;
    fill(trooper, startingGame(trooper));

    nextTick(() => {
        const el = panel.value;
        if (!el) return;
        el.scrollTop = 0;
        const wide = sideBySide();
        el.focus({ preventScroll: !wide });
        if (!wide) el.scrollIntoView({ block: 'start' });
    });
}

// Edit on a linked identity, or Add identity in the panel: the form on that game.
function edit(trooper, value) {
    formOpen.value = true;
    fill(trooper, value);
    nextTick(() => panel.value?.querySelector('form select, form input')?.focus({ preventScroll: true }));
}

const rowIndex = (id) => queue.value.findIndex((trooper) => trooper.id === id);

// Back to the trooper's row after the panel closes, so the next one is a step away. A trooper who
// just left the "needs a link" queue has no row any more: land on whoever took their place.
function returnTo(index) {
    if (index < 0) return;

    nextTick(() => {
        const rows = queueList.value?.querySelectorAll('[data-testid^="row-"]') ?? [];
        const row = rows[Math.min(index, rows.length - 1)];
        if (!row) return;
        (row.querySelector('[data-testid^="open-"]') ?? row.querySelector('button'))?.focus({ preventScroll: true });
        row.scrollIntoView({ block: 'nearest' });
    });
}

function close(index = rowIndex(selectedId.value)) {
    notice.value = null;
    selectedId.value = null;
    formOpen.value = false;
    removing.value = null;
    form.reset();
    form.clearErrors();
    returnTo(index);
}

function setView(value) {
    view.value = value;
}

// The trooper left the list while the panel was open (moved or departed since the page loaded).
function gone(index) {
    close(index);
    notice.value = 'That trooper is no longer in your scope.';
}

function save() {
    const trooper = selected.value;
    if (!trooper || !editable.value) return;

    // Where the row sits now, before a save changes the queue.
    const index = rowIndex(trooper.id);

    // With every game ticked, the ID goes to each game that asks for the same account, in one action.
    const toEvery = everyGame.value && account.value !== null;
    // The gamertag goes with a console or Epic kind only; for any other kind the stored one is left as it is.
    form.transform((data) => (toEvery || !wantsGamertag.value ? { platform_id: data.platform_id, id_kind: data.id_kind } : data));
    form[toEvery ? 'post' : 'put'](`/game-identities/${trooper.id}/${platform.value}${toEvery ? '/account' : ''}`, {
        preserveScroll: true,
        onSuccess: () => {
            // The props are fresh: carry on to the next missing game, or finish with this trooper.
            notice.value = null;
            const fresh = props.troopers.find((t) => t.id === trooper.id);
            if (!fresh) return gone(index);
            const next = missingOf(fresh)[0];
            // The unit-game queue is done with a trooper once that game is linked: the optional games wait for another visit.
            if (view.value === 'main' && mainLinked(fresh)) close(index);
            else if (next) fill(fresh, next.value);
            else if (view.value === 'needs') close(index);
            else fill(fresh, platform.value);
        },
        onError: (errors) => {
            // Validation and collisions show on their fields; anything else (a refused or expired
            // request) gets a message of its own rather than a silent form.
            if (!errors.platform_id && !errors.id_kind) notice.value = 'Could not save the game identity. Reload the page and try again.';
        },
        // A refused or expired request is an HTTP exception, not a validation error: it says why in the same notice.
        onHttpException: onHttpException('Could not save the game identity', (message) => (notice.value = message)),
    });
}

function remove(value) {
    const trooper = selected.value;
    if (!trooper || !editable.value) return;

    if (removeProcessing.value) return;
    removeProcessing.value = true;
    const index = rowIndex(trooper.id);

    router.delete(`/game-identities/${trooper.id}/${value}`, {
        preserveScroll: true,
        onSuccess: () => {
            notice.value = null;
            removing.value = null;
            const fresh = props.troopers.find((t) => t.id === trooper.id);
            if (fresh) fill(fresh, value);
            else gone(index);
        },
        onError: () => (notice.value = 'Could not remove the game identity. Reload the page and try again.'),
        onFinish: () => (removeProcessing.value = false),
    });
}

// Remove the trooper's Steam or Epic ID on `value` from every game, once the leader has confirmed the list.
function removeAccount(value) {
    const trooper = selected.value;
    if (!trooper || !editable.value || removeProcessing.value) return;

    removeProcessing.value = true;
    const index = rowIndex(trooper.id);

    router.delete(`/game-identities/${trooper.id}/${value}/account`, {
        preserveScroll: true,
        onSuccess: () => {
            notice.value = null;
            removingAccount.value = null;
            const fresh = props.troopers.find((t) => t.id === trooper.id);
            if (fresh) fill(fresh, value);
            else gone(index);
        },
        onError: () => (notice.value = 'Could not remove the game identities. Reload the page and try again.'),
        onFinish: () => (removeProcessing.value = false),
    });
}
</script>

<template>
    <Head title="Game identities · 7Cav Leadership Portal" />

    <div class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight">Game identities</h1>
                <p class="mt-1 text-[13px] text-muted-foreground">
                    Linked once, used to pre-mark attendance from the game servers. Troopers without a link are marked by hand on that game.
                    Only the game each trooper's unit plays is needed; other games are optional.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Badge variant="neutral" class="gap-1" data-testid="scope-count">
                    <PhUsersThree aria-hidden="true" />{{ troopers.length }} {{ troopers.length === 1 ? 'trooper' : 'troopers' }} in your scope
                </Badge>
                <Button v-if="canImport && !viewAs" variant="secondary" size="sm" data-testid="identity-import-open" @click="importOpen = true">
                    <PhUploadSimple aria-hidden="true" />Import identities
                </Button>
            </div>
        </div>

        <IdentityImportDialog v-if="canImport && !viewAs" v-model:open="importOpen" :platforms="platforms" />

        <p v-if="notice" role="alert" class="rounded-md bg-destructive/10 px-3 py-2 text-[13px] text-destructive" data-testid="notice">{{ notice }}</p>

        <EmptyState v-if="!troopers.length" :icon="PhGameController" title="No troopers in your scope" class="rounded-lg border border-border py-10">
            Troopers placed in the units you command appear here, ready to link to their game identities.
        </EmptyState>

        <!-- overflow-clip, not -hidden: hidden makes the card a scroll container and the panel could not stick to the page. -->
        <Card v-else class="min-w-0 gap-0 overflow-clip py-0">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-3 border-b border-border px-4 py-3.5" data-testid="coverage">
                <p v-if="slots" class="text-[13px] text-muted-foreground">
                    <b class="text-xl font-semibold text-foreground" data-testid="coverage-linked">{{ linked }}</b>
                    of <span data-testid="coverage-slots">{{ slots }}</span> {{ slots === 1 ? 'trooper' : 'troopers' }} linked on their unit's game
                </p>
                <p v-else class="text-[13px] text-muted-foreground" data-testid="coverage-none">No unit here plays a game, so every link is optional.</p>
                <div
                    v-if="slots"
                    class="h-2 min-w-[140px] flex-1 basis-56 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label="Troopers linked on their unit's game"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-valuenow="percent"
                >
                    <div class="h-full bg-success transition-all" :style="{ width: `${percent}%` }" />
                </div>
                <div class="flex flex-wrap gap-1" role="group" aria-label="View">
                    <Button
                        v-for="option in [
                            { value: 'main', label: 'Unit game missing', count: mainMissing.length },
                            { value: 'needs', label: 'Any game missing', count: needsLink.length },
                            { value: 'everyone', label: 'Everyone', count: troopers.length },
                        ]"
                        :key="option.value"
                        variant="secondary"
                        size="sm"
                        :data-testid="`view-${option.value}`"
                        :aria-pressed="view === option.value"
                        :class="view === option.value ? 'bg-accent text-accent-foreground' : 'text-muted-foreground'"
                        @click="setView(option.value)"
                    >
                        {{ option.label }} <span class="tabular-nums">{{ option.count }}</span>
                    </Button>
                </div>
            </div>

            <div class="grid lg:grid-cols-[minmax(0,1fr)_340px]">
                <div ref="queueList" class="min-w-0 py-1" data-testid="queue">
                    <EmptyState v-if="!queue.length" :icon="PhGameController" title="Everyone is linked" class="py-10" data-testid="queue-empty">
                        <template v-if="view === 'main'">Every trooper in your scope is linked on their unit's game. Other games are optional: see Any game missing.</template>
                        <template v-else>Every trooper in your scope has an identity on every game.</template>
                    </EmptyState>
                    <ul v-else class="divide-y divide-border">
                        <li
                            v-for="trooper in queue"
                            :key="trooper.id"
                            :data-testid="`row-${trooper.id}`"
                            :class="cn('flex scroll-mt-[calc(var(--shell-top,3rem)+0.5rem)] items-center justify-between gap-3 px-4 py-2.5',selectedId === trooper.id && 'bg-muted shadow-[inset_3px_0_0_var(--primary)]')"
                        >
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <button
                                        type="button"
                                        class="truncate rounded-sm text-left text-[13px] font-medium hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        :data-testid="`name-${trooper.id}`"
                                        :aria-label="`Show game identities of ${trooper.displayName}`"
                                        @click="show(trooper)"
                                    >
                                        {{ trooper.displayName }}
                                    </button>
                                    <span
                                        v-if="mainOf(trooper)"
                                        :class="cn('rounded px-1.5 py-px text-[11px] font-medium', mainLinked(trooper) ? 'bg-success/15 text-success' : 'bg-warning/15 text-warning')"
                                        :data-testid="`main-${trooper.id}`"
                                    >
                                        {{ short(mainOf(trooper)) }} {{ mainLinked(trooper) ? 'linked' : 'not linked' }}
                                    </span>
                                    <span
                                        v-for="p in otherLinked(trooper)"
                                        :key="p.value"
                                        class="rounded border border-border px-1 text-[10px] text-muted-foreground"
                                        :data-testid="`chip-${trooper.id}-${p.value}`"
                                        :title="`Linked on ${p.label}`"
                                    >
                                        {{ short(p) }}
                                    </span>
                                </div>
                                <p class="truncate text-xs text-muted-foreground">
                                    <template v-if="view !== 'everyone'">{{ missingText(trooper) }}</template>
                                    <template v-else-if="linkedOf(trooper).length">
                                        <span v-for="(p, index) in linkedOf(trooper)" :key="p.value">
                                            <template v-if="index">, </template>{{ p.label }}: <bdi class="font-mono">{{ trooper.identities[p.value].platformId }}</bdi><template v-if="hasKinds(p)"> ({{ trooper.identities[p.value].idKind }})</template>
                                        </span>
                                        <template v-if="missingText(trooper)"> · {{ missingText(trooper) }}</template>
                                    </template>
                                    <template v-else>{{ missingText(trooper) }}</template>
                                    <template v-if="trooper.section"> · {{ trooper.section }}</template>
                                </p>
                            </div>
                            <Badge v-if="selectedId === trooper.id" variant="neutral">Editing</Badge>
                            <Button v-else-if="wantsLink(trooper)" variant="secondary" size="sm" :data-testid="`open-${trooper.id}`" @click="open(trooper)">
                                Add identity
                            </Button>
                        </li>
                    </ul>
                </div>

                <!-- The column carries the divider and runs the list's full height; the aside inside it sticks below the
                     shell bar (--shell-top) while the list scrolls, and scrolls inside itself when taller than the screen.
                     Below `lg` it sits under the list and open() scrolls to it, clear of the sticky bar. -->
                <div class="border-t border-border lg:border-t-0 lg:border-l">
                    <aside
                        ref="panel"
                        tabindex="-1"
                        class="scroll-mt-[calc(var(--shell-top,3rem)+0.5rem)] bg-background p-4 outline-none lg:sticky lg:top-[calc(var(--shell-top,3rem)+0.5rem)] lg:max-h-[calc(100dvh-var(--shell-top,3rem)-1rem)] lg:overflow-y-auto lg:overscroll-contain"
                        data-testid="panel"
                        :aria-label="selected ? `Game identities for ${selected.displayName}` : 'Game identity details'"
                    >
                    <EmptyState v-if="!selected" :icon="PhGameController" title="Choose a trooper" class="py-8">
                        Choose one from the list to add or change their game identities.
                    </EmptyState>

                    <div v-else class="grid content-start gap-3.5">
                        <div>
                            <h2 class="text-[15px] font-semibold" data-testid="panel-name">{{ selected.displayName }}</h2>
                            <p class="font-mono text-xs text-muted-foreground">{{ [selected.billet, selected.section].filter(Boolean).join(', ') }}</p>
                        </div>

                        <p v-if="viewAs" class="flex items-center gap-1.5 text-xs text-muted-foreground" data-testid="read-only">
                            <PhLockSimple aria-hidden="true" />Read-only while viewing as {{ viewAs.label }}
                        </p>
                        <p v-else-if="!editable" class="flex items-center gap-1.5 text-xs text-muted-foreground" data-testid="read-only">
                            <PhLockSimple aria-hidden="true" />Read-only: a staff grant lets you view this trooper, not change their links
                        </p>

                        <ul v-if="linkedOf(selected).length" class="grid gap-2" data-testid="identities">
                            <li
                                v-for="p in linkedOf(selected)"
                                :key="p.value"
                                :data-testid="`identity-${p.value}`"
                                class="rounded-md border border-border bg-card px-2.5 py-2"
                            >
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <!-- Wraps, never truncates: the full ID must be checkable against the game. flex-wrap drops Edit/Remove below the text when it is too narrow. -->
                                    <div class="min-w-0 flex-1 basis-32">
                                        <p class="text-xs text-muted-foreground">
                                            {{ p.label }}<template v-if="p.retired"> (retired)</template> ·
                                            <span :data-testid="`source-${p.value}`">{{ sourceLabel(selected.identities[p.value].source) }}</span>
                                        </p>
                                        <p v-if="hasKinds(p)" class="text-xs text-muted-foreground" :data-testid="`kind-${p.value}`">{{ selected.identities[p.value].idKind }}</p>
                                        <p class="font-mono text-[13px] font-medium break-all" :data-testid="`id-${p.value}`">{{ selected.identities[p.value].platformId }}</p>
                                        <p v-if="selected.identities[p.value].gamertag" class="text-xs text-muted-foreground" :data-testid="`gamertag-${p.value}`">
                                            {{ gamertagLabel(selected.identities[p.value]) }}: <bdi class="text-foreground">{{ selected.identities[p.value].gamertag }}</bdi>
                                        </p>
                                    </div>
                                    <div v-if="removing !== p.value && removingAccount !== p.value" class="flex shrink-0 flex-wrap gap-1">
                                        <Button v-if="!p.retired" variant="secondary" size="xs" :data-testid="`edit-${p.value}`" @click="edit(selected, p.value)">Edit</Button>
                                        <Button
                                            v-if="canFill(p, selected.identities[p.value])"
                                            variant="secondary"
                                            size="xs"
                                            :data-testid="`fill-${p.value}`"
                                            :disabled="!editable"
                                            @click="fillFromServer(p.value)"
                                        >
                                            Fill in from game server
                                        </Button>
                                        <Button
                                            variant="secondary"
                                            size="xs"
                                            class="text-destructive hover:text-destructive"
                                            :data-testid="`remove-${p.value}`"
                                            :disabled="!editable"
                                            @click="removing = p.value"
                                        >
                                            Remove
                                        </Button>
                                        <Button
                                            v-if="accountGames(selected, p.value).length > 1"
                                            variant="secondary"
                                            size="xs"
                                            class="text-destructive hover:text-destructive"
                                            :data-testid="`remove-account-${p.value}`"
                                            :disabled="!editable"
                                            @click="removingAccount = p.value"
                                        >
                                            Remove {{ selected.identities[p.value].idKind }} everywhere
                                        </Button>
                                    </div>
                                </div>
                                <div v-if="removing === p.value" class="mt-2 flex flex-wrap items-center gap-2 text-xs" data-testid="remove-confirm">
                                    <span class="text-muted-foreground">Remove this link? Past attendance is unchanged.</span>
                                    <Button variant="danger" size="xs" :data-testid="`confirm-remove-${p.value}`" :disabled="removeProcessing" @click="remove(p.value)">Remove</Button>
                                    <Button variant="secondary" size="xs" @click="removing = null">Keep</Button>
                                </div>
                                <div v-if="removingAccount === p.value" class="mt-2 grid gap-2 text-xs" data-testid="remove-account-confirm">
                                    <span class="text-muted-foreground">
                                        Remove this ID from {{ joinNames(accountGames(selected, p.value)) }}? Past attendance is unchanged.
                                    </span>
                                    <div class="flex gap-2">
                                        <Button variant="danger" size="xs" :data-testid="`confirm-remove-account-${p.value}`" :disabled="removeProcessing" @click="removeAccount(p.value)">
                                            Remove {{ selected.identities[p.value].idKind }} everywhere
                                        </Button>
                                        <Button variant="secondary" size="xs" @click="removingAccount = null">Keep</Button>
                                    </div>
                                </div>
                            </li>
                        </ul>

                        <p v-if="!active.length" class="text-xs text-muted-foreground" data-testid="no-active-games">
                            Every game is retired, so no identity can be linked. An Admin can add or bring back a game under Settings, Games.
                        </p>
                        <template v-else-if="!formOpen">
                            <p v-if="!linkedOf(selected).length" class="text-xs text-muted-foreground" data-testid="no-identities">No game identities yet.</p>
                            <Button
                                v-if="missingOf(selected).length && editable"
                                variant="secondary"
                                size="sm"
                                class="justify-self-start"
                                data-testid="panel-add"
                                @click="edit(selected, startingGame(selected))"
                            >
                                Add identity
                            </Button>
                        </template>
                        <form v-else class="grid gap-3" data-testid="identity-form" @submit.prevent="save">
                            <div class="grid gap-1.5">
                                <Label for="identity-game">Game</Label>
                                <NativeSelect id="identity-game" :model-value="platform" data-testid="identity-game" @update:model-value="fill(selected, $event)">
                                    <option v-for="p in active" :key="p.value" :value="p.value">{{ p.label }}{{ selected.identities[p.value] ? ' (linked)' : '' }}</option>
                                </NativeSelect>
                            </div>
                            <div v-if="kinds.length > 1" class="grid gap-1.5">
                                <Label for="identity-kind">ID kind</Label>
                                <NativeSelect id="identity-kind" v-model="form.id_kind" data-testid="identity-kind" :aria-invalid="!!form.errors.id_kind">
                                    <option v-for="kind in kinds" :key="kind" :value="kind">{{ kind }}</option>
                                </NativeSelect>
                                <p v-if="form.errors.id_kind" class="text-xs text-destructive" data-testid="error-id_kind">{{ form.errors.id_kind }}</p>
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="identity-id">{{ form.id_kind || kinds[0] }}</Label>
                                <Input
                                    id="identity-id"
                                    v-model="form.platform_id"
                                    data-testid="identity-id"
                                    :placeholder="`Paste the ${form.id_kind || kinds[0]}`"
                                    autocomplete="off"
                                    class="font-mono"
                                    :aria-invalid="!!form.errors.platform_id"
                                    :aria-describedby="form.errors.platform_id ? 'identity-id-error' : idHint ? 'identity-id-hint' : undefined"
                                />
                                <p v-if="idHint && !form.errors.platform_id" id="identity-id-hint" class="text-xs text-muted-foreground" data-testid="identity-id-hint">{{ idHint }}</p>
                                <p
                                    v-if="form.errors.platform_id"
                                    id="identity-id-error"
                                    role="alert"
                                    class="rounded-md bg-destructive/10 px-2.5 py-1.5 text-[13px] text-destructive"
                                    data-testid="error-platform_id"
                                >
                                    {{ form.errors.platform_id }}
                                </p>
                            </div>
                            <div v-if="canLookUp" class="grid gap-1.5">
                                <Button type="button" variant="secondary" size="sm" class="justify-self-start" data-testid="identity-lookup" :disabled="lookingUp || !editable" @click="lookUp">
                                    Fill in from game server
                                </Button>
                            </div>
                            <p v-if="lookupNote" class="text-xs text-muted-foreground" role="status" data-testid="identity-lookup-note">{{ lookupNote }}</p>
                            <div v-if="wantsGamertag" class="grid gap-1.5">
                                <Label for="identity-gamertag">Gamertag (optional)</Label>
                                <Input
                                    id="identity-gamertag"
                                    v-model="form.gamertag"
                                    data-testid="identity-gamertag"
                                    autocomplete="off"
                                    maxlength="100"
                                    :aria-invalid="!!form.errors.gamertag"
                                    @input="form.gamertag_from_server = false"
                                />
                                <p class="text-xs text-muted-foreground">Shown beside the ID only. It can change, so the ID is what attendance is matched on.</p>
                                <p v-if="form.errors.gamertag" class="text-xs text-destructive" data-testid="error-gamertag">{{ form.errors.gamertag }}</p>
                            </div>
                            <label v-if="account && otherCovered.length" for="every-game-input" class="flex items-start gap-2 text-[13px]" data-testid="every-game">
                                <Checkbox id="every-game-input" v-model="everyGame" class="mt-0.5" data-testid="every-game-input" />
                                <span>
                                    Link to every game
                                    <span class="block text-xs text-muted-foreground" data-testid="every-game-hint">
                                        Also links this {{ ACCOUNT_LABELS[account] }} ID on {{ joinNames(otherCovered) }}.
                                    </span>
                                </span>
                            </label>
                            <div class="flex gap-2">
                                <Button variant="primary" type="submit" data-testid="identity-save" :disabled="form.processing || !editable">{{ existing ? 'Save changes' : 'Save identity' }}</Button>
                                <Button type="button" variant="secondary" data-testid="identity-cancel" @click="close()">Cancel</Button>
                            </div>
                        </form>
                    </div>
                    </aside>
                </div>
            </div>
        </Card>

        <KeptIdentitiesList v-if="kept && !viewAs" :kept="kept" />
    </div>
</template>
