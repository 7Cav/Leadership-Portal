<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { PhGameController, PhLockSimple, PhMagnifyingGlass, PhPlus, PhUploadSimple } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import EmptyState from '@/components/EmptyState.vue';
import IdentityImportDialog from '@/components/IdentityImportDialog.vue';
import KeptIdentitiesList from '@/components/KeptIdentitiesList.vue';
import NoValue from '@/components/NoValue.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import RecordFlyout from '@/components/patterns/RecordFlyout.vue';
import SavedViews from '@/components/patterns/SavedViews.vue';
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
    // The latest Find missing IDs run the viewer started in the last day (#1002): `{ status: 'queued' | 'done' | 'failed', at,
    // summary, linked: [{ trooper, game, platformId, sessions }], doubtful: [{ trooper, game, reason }], failures }`, or null.
    autoLink: { type: Object, default: null },
    // Whether the page offers the game filter: for Admins, who see every unit and so every game at once.
    gameFilter: { type: Boolean, default: false },
});

const page = usePage();
const importOpen = ref(false);

// A view-as preview is read-only (Story 1.13), and so is a trooper the viewer only sees through a
// staff grant (`editable` false): the server refuses those writes, so say so up front.
const viewAs = computed(() => page.props.viewAs ?? null);

// The queue opens on the troopers missing the game their unit plays: the one link a leader is asked for. A scope where
// no unit plays a game (a headquarters, say) opens on everyone missing any game instead.
// The game filter (Admins): the troopers whose unit plays the picked game, or those whose unit plays none (NO_GAME). Empty
// shows everyone. It is kept in the URL (`?game=squad`), like the view, so a reload or a shared link opens the same list.
const ALL_GAMES = '';
const NO_GAME = 'none';
const gameOptions = computed(() => {
    if (!props.gameFilter) return [];
    const played = props.platforms
        .map((game) => ({ game, players: props.troopers.filter((trooper) => trooper.mainGame === game.value).length }))
        .filter((row) => row.players > 0)
        .sort((a, b) => b.players - a.players || a.game.label.localeCompare(b.game.label))
        .map((row) => ({ value: row.game.value, label: row.game.label }));
    const unplayed = props.troopers.some((trooper) => !trooper.mainGame) ? [{ value: NO_GAME, label: 'No unit game' }] : [];
    return [...played, ...unplayed];
});
const fromUrl = typeof window === 'undefined' ? null : new URL(window.location.href).searchParams.get('game');
const game = ref(fromUrl && gameOptions.value.some((option) => option.value === fromUrl) ? fromUrl : ALL_GAMES);
const pickedGame = computed(() => (game.value && game.value !== NO_GAME ? (props.platforms.find((p) => p.value === game.value) ?? null) : null));
// Every list, count and tile below reads this, so the page behaves as if only these troopers were in scope.
const listed = computed(() => {
    if (!game.value) return props.troopers;
    if (game.value === NO_GAME) return props.troopers.filter((trooper) => !trooper.mainGame);
    return props.troopers.filter((trooper) => trooper.mainGame === game.value);
});
// Kept identities follow the same filter, by the game's name.
const keptShown = computed(() => (props.kept && pickedGame.value ? props.kept.filter((row) => row.game === pickedGame.value.label) : props.kept));
watch(game, (value) => {
    const url = new URL(window.location.href);
    if (value) url.searchParams.set('game', value);
    else url.searchParams.delete('game');
    if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
});

const view = ref(props.troopers.some((trooper) => trooper.mainGame) ? 'main' : 'needs');
const selectedId = ref(null);
// The games a trooper can be newly linked on.
const active = computed(() => props.platforms.filter((p) => !p.retired));
const platform = ref(active.value[0]?.value ?? '');
const removing = ref(null);
const removeProcessing = ref(false);
const notice = ref(null);

const form = useForm({ platform_id: '', id_kind: '', gamertag: '', gamertag_from_server: false });
// The ID the server last refused (one ID belongs to one trooper): Link stays off until it is changed.
const refusedId = ref(null);
const collision = computed(() => Boolean(form.errors.platform_id) && refusedId.value !== null && form.platform_id === refusedId.value);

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

const needsLink = computed(() => listed.value.filter((trooper) => wantsLink(trooper)));
// Troopers with no identity on any game in use: nothing can be read for them at all.
const noIdentity = computed(() => listed.value.filter((trooper) => !linkedOf(trooper).some((p) => !p.retired)));
// Missing any game says nothing once it holds everyone, as it does when nobody plays every game (live review 11DEC26):
// where the page opens on the unit game, the view is left out then. A scope with no unit game keeps it, as its queue.
// While one game is picked, Missing any game is left out: it would list games whose columns are not shown.
const needsTellsApart = computed(() => needsLink.value.length < listed.value.length || !listed.value.some((trooper) => trooper.mainGame));
// The game the trooper's unit plays (the one the roll call warns about), linked or not; null when their unit plays none.
const mainOf = (trooper) => (trooper.mainGame ? platformOf(trooper.mainGame) : null) ?? null;
// Linked the way the roll call's warning reads it: any kind counts, except on a game that names one (EOS on HLL Vietnam).
const mainLinked = (trooper) => {
    const held = trooper.mainGame ? trooper.identities[trooper.mainGame] : null;
    const required = held ? platformOf(trooper.mainGame)?.requiredKind : null;
    return Boolean(held && (!required || held.idKind === required));
};
const mainMissing = computed(() => listed.value.filter((trooper) => mainOf(trooper) && !mainLinked(trooper)));
// The games a row shows as small chips after the main game's tab: every other game they are linked on.
const otherLinked = (trooper) => linkedOf(trooper).filter((p) => !p.retired && p.value !== trooper.mainGame);
const short = (p) => p.abbreviation || p.label;
const queue = computed(() => ({ needs: needsLink.value, main: mainMissing.value, none: noIdentity.value })[view.value] ?? listed.value);

// The table draws the queue a page at a time (13DEC26): a regiment's few hundred troopers times every game's column drew
// some 25,000 elements at once. The counts and coverage still read every trooper; only the rows on screen are capped.
const PAGE = 100;
const shownRows = ref(PAGE);
watch([view, game], () => (shownRows.value = PAGE));
// A view the filter takes away (Missing any game, or the unit game where the picked troopers play none) falls back to
// the first one left.
watch(game, () => nextTick(() => {
    if (!views.value.some((option) => option.key === view.value)) view.value = views.value[0]?.key ?? 'everyone';
}));
const visibleQueue = computed(() => queue.value.slice(0, shownRows.value));
const hiddenRows = computed(() => Math.max(0, queue.value.length - shownRows.value));

// Coverage counts troopers, not game slots: each one whose unit plays a game, and whether they are linked on it. Other games
// are optional, so a trooper missing only those is not counted against the leader (C/ACD feedback, 59 of 576).
const slots = computed(() => listed.value.filter((trooper) => mainOf(trooper)).length);
const linked = computed(() => listed.value.filter((trooper) => mainOf(trooper) && mainLinked(trooper)).length);
const percent = computed(() => (slots.value ? Math.round((linked.value / slots.value) * 100) : 0));

// The games the page shows as tiles and columns (Story 10.14): the ones the viewer's units play, the most played first,
// then any other game someone here has linked. A scope where no unit plays a game shows every active game. The rest stay
// reachable in the flyout (its game select and Not linked list).
const shown = computed(() => {
    if (pickedGame.value) return [pickedGame.value];
    const played = active.value
        .map((game) => ({ game, players: listed.value.filter((trooper) => trooper.mainGame === game.value).length }))
        .filter((row) => row.players > 0)
        .sort((a, b) => b.players - a.players)
        .map((row) => row.game);
    if (!played.length) return active.value;
    const used = active.value.filter((game) => !played.includes(game) && listed.value.some((trooper) => trooper.identities[game.value]));
    return [...played, ...used];
});

// One coverage tile per shown game: of the troopers whose unit plays it, linked the way the roll call reads it; a game no
// unit here plays counts everyone.
const coverage = computed(() =>
    shown.value.map((game) => {
        const players = listed.value.filter((trooper) => trooper.mainGame === game.value);
        const played = players.length > 0;
        const pool = played ? players : listed.value;
        const count = pool.filter((trooper) => (played ? mainLinked(trooper) : Boolean(trooper.identities[game.value]))).length;

        // The tile names the game alone: which unit plays it is not repeated there.
        return { game, played, linked: count, total: pool.length, percent: pool.length ? Math.round((count * 100) / pool.length) : 0 };
    }),
);
// The unit game the first view is named after: the one most troopers here play, or a plain "unit game" for a mix.
const mainGames = computed(() => [...new Set(listed.value.map((trooper) => trooper.mainGame).filter(Boolean))]);
const mainLabel = computed(() => (mainGames.value.length === 1 ? short(platformOf(mainGames.value[0]) ?? { label: 'unit game' }) : 'unit game'));
const views = computed(() => [
    ...(listed.value.some((trooper) => trooper.mainGame) ? [{ key: 'main', label: `Missing ${mainLabel.value}`, count: mainMissing.value.length, tone: mainMissing.value.length ? 'bad' : null }] : []),
    ...(needsTellsApart.value && !pickedGame.value ? [{ key: 'needs', label: 'Missing any game', count: needsLink.value.length }] : []),
    { key: 'none', label: 'No ID on any game', count: noIdentity.value.length },
    { key: 'everyone', label: 'Everyone', count: listed.value.length },
    ...(props.kept && !viewAs.value ? [{ key: 'kept', label: 'Kept identities', count: keptShown.value.length }] : []),
]);
// A long number, hex string or UUID (a Steam, EOS, Epic or Reforger ID) shows its end, enough to tell two apart at a glance; the full ID
// is in the cell's title and the flyout. A name-like ID (an RSI handle, a gamertag) is shown whole: cutting it only hid
// a readable name (18DEC26).
const OPAQUE = /^[0-9a-f-]+$/i;
const tail = (id) => {
    const text = String(id);
    return text.length > 12 && OPAQUE.test(text) ? `…${text.slice(-6)}` : text;
};
// The kind after the ID, only where it tells something: a game that takes more than one kind, or an ID held under a kind
// other than the game's own. A one-kind game (RSI ID on Star Citizen) does not repeat it on every row.
const kindShown = (p, identity) => {
    const kind = identity.idKind ?? p.idKinds[0];
    return p.idKinds.length > 1 || kind !== p.idKinds[0] ? kind : null;
};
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
const TH = 'h-10 border-b border-border px-4 text-caption font-semibold whitespace-nowrap text-muted-foreground';
// On a phone the trooper stays pinned on the left while the game columns scroll past, with their section under the name
// instead of in a column of its own: the games were off the right edge, with nothing on screen saying whose row it was
// once scrolled (13DEC26).
const PIN = 'max-sm:sticky max-sm:left-0 max-sm:z-[1] max-sm:max-w-[11rem] max-sm:bg-card max-sm:shadow-[1px_0_0_var(--border)]';
const SOURCES = { typed: 'Typed', from_account: 'From account', from_rollcall: 'From rollcall', imported: 'Imported', auto: 'Auto' };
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
    undoing.value = null;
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

// The game Add identity opens on: the game their unit plays while it does not count as linked, else their unit's usual
// game while it is still missing, else the first game they are
// missing, else their first game when every one is filled in.
const startingGame = (trooper) => {
    if (mainOf(trooper) && !mainLinked(trooper)) return trooper.mainGame;
    const missing = missingOf(trooper);
    return (missing.find((p) => p.value === trooper.game) ?? missing[0] ?? active.value[0])?.value ?? '';
};

// Add on a cell (or the trooper's first missing game): the flyout opens on the form for that game, its first field focused.
function open(trooper, value = startingGame(trooper)) {
    selectedId.value = trooper.id;
    formOpen.value = true;
    fill(trooper, value);
    nextTick(() => panel.value?.querySelector('form select, form input, form textarea')?.focus());
}

// The trooper's name or a linked cell: their identities, with Edit, Remove and Fill in from game server, no form until
// one is asked for.
function show(trooper, value = startingGame(trooper)) {
    selectedId.value = trooper.id;
    formOpen.value = false;
    fill(trooper, value);
    nextTick(() => panel.value?.focus());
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
    refusedId.value = null;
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
            refusedId.value = errors.platform_id ? form.platform_id : null;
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


// Find missing IDs (#1002): queue the link of the troopers in scope to the IDs their training server sessions name beyond
// doubt. It runs for minutes, so the page only says it is queued; the result waits here on the next visit.
const autoLinkProcessing = ref(false);
function findMissing() {
    if (autoLinkProcessing.value) return;
    autoLinkProcessing.value = true;
    router.post('/game-identities/auto-link', {}, {
        preserveScroll: true,
        onSuccess: () => (notice.value = null),
        onHttpException: onHttpException('Could not start the search', (message) => (notice.value = message)),
        onFinish: () => (autoLinkProcessing.value = false),
    });
}

// Undo an automatic link (#1002): the link goes, and the automatic search never makes it again. A leader can still link
// the same ID by hand.
const undoing = ref(null);
function undoAuto(value) {
    const trooper = selected.value;
    if (!trooper || !editable.value || removeProcessing.value) return;
    removeProcessing.value = true;
    const index = rowIndex(trooper.id);

    router.delete(`/game-identities/${trooper.id}/${value}/auto`, {
        preserveScroll: true,
        onSuccess: () => {
            notice.value = null;
            undoing.value = null;
            const fresh = props.troopers.find((t) => t.id === trooper.id);
            if (fresh) fill(fresh, value);
            else gone(index);
        },
        onError: (errors) => (notice.value = errors.undo ?? 'Could not undo the automatic link. Reload the page and try again.'),
        onFinish: () => (removeProcessing.value = false),
    });
}
</script>

<template>
    <div>
    <Head title="Game identities · 7Cav Leadership Portal" />

    <PageHeader title="Game identities">
        <template #meta>Link each trooper's in-game ID once, so attendance at practice can be read from the server.</template>
        <template #actions>
            <Button v-if="canImport && !viewAs" variant="secondary" data-testid="find-missing" :disabled="autoLinkProcessing || autoLink?.status === 'queued'" @click="findMissing">
                <PhMagnifyingGlass aria-hidden="true" />Find missing IDs
            </Button>
            <Button v-if="canImport && !viewAs" variant="secondary" data-testid="identity-import-open" @click="importOpen = true">
                <PhUploadSimple aria-hidden="true" />Import identities
            </Button>
        </template>
    </PageHeader>

    <!-- The latest Find missing IDs run the viewer started (#1002). -->
    <section v-if="autoLink" class="mb-4 rounded-md border border-border bg-card px-3 py-2.5 text-compact" data-testid="auto-link-result" aria-live="polite">
        <p v-if="autoLink.status === 'queued'" class="text-muted-foreground">
            Looking for missing IDs on the training servers. This takes a few minutes: reload the page to see what was found.
        </p>
        <p v-else-if="autoLink.status === 'failed'" class="text-destructive">The search for missing IDs failed. Try again later.</p>
        <template v-else>
            <p class="font-medium" data-testid="auto-link-summary">{{ autoLink.summary }}</p>
            <details v-if="autoLink.linked?.length" class="mt-1.5" data-testid="auto-link-linked">
                <summary class="cursor-pointer text-muted-foreground">Linked</summary>
                <ul class="mt-1 grid gap-0.5">
                    <li v-for="row in autoLink.linked" :key="`${row.trooperId}-${row.game}`">
                        {{ row.trooper }} on {{ row.game }}: <span class="font-mono break-all">{{ row.platformId }}</span>
                    </li>
                </ul>
            </details>
            <details v-if="autoLink.doubtful?.length" class="mt-1.5" data-testid="auto-link-doubtful">
                <summary class="cursor-pointer text-muted-foreground">Left for you to check</summary>
                <ul class="mt-1 grid gap-0.5">
                    <li v-for="row in autoLink.doubtful" :key="`${row.trooperId}-${row.game}`">{{ row.trooper }} on {{ row.game }}: {{ row.reason }}</li>
                </ul>
            </details>
        </template>
    </section>

    <IdentityImportDialog v-if="canImport && !viewAs" v-model:open="importOpen" :platforms="platforms" />

    <div>
        <p v-if="notice && !selected" role="alert" class="mb-4 rounded-md bg-destructive/10 px-3 py-2 text-compact text-destructive" data-testid="notice">{{ notice }}</p>

        <EmptyState v-if="!troopers.length" :icon="PhGameController" title="No troopers in your scope" class="rounded-lg border border-border py-10">
            Troopers placed in the units you command appear here, ready to link to their game identities.
        </EmptyState>

        <template v-else>
            <div v-if="gameOptions.length > 1" class="mb-3 flex flex-wrap items-center gap-2" data-testid="identity-toolbar">
                <!-- The select fills its wrapper, so the width sits here to keep the chevron inside the box. -->
                <div class="w-[220px]">
                    <NativeSelect v-model="game" class="h-8" aria-label="Game" data-testid="filter-game">
                        <option :value="ALL_GAMES">All games</option>
                        <option v-for="option in gameOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </NativeSelect>
                </div>
                <span v-if="game" class="text-compact text-muted-foreground" data-testid="filter-game-count">{{ listed.length }} of {{ troopers.length }} troopers</span>
            </div>

            <!-- Coverage per game (Story 10.14): of the troopers whose unit plays it, or of everyone where no unit does. -->
            <!-- Any number of games: compact tiles that wrap, each a fixed height, so nine games read as two tidy rows. -->
            <div class="mb-4 grid gap-2 sm:grid-cols-[repeat(auto-fill,minmax(12rem,1fr))]" data-testid="coverage">
                <div v-for="tile in coverage" :key="tile.game.value" class="min-w-0 rounded-md border border-border bg-card px-3 py-2.5" :data-testid="`coverage-${tile.game.value}`">
                    <p class="truncate text-caption text-muted-foreground" :title="tile.game.label">{{ tile.game.label }}</p>
                    <p class="mt-0.5 truncate text-section leading-6 font-semibold tabular-nums">
                        {{ tile.percent }}%
                        <span class="text-compact font-normal text-muted-foreground" :data-testid="`coverage-${tile.game.value}-count`">{{ tile.linked }} of {{ tile.total }} linked</span>
                    </p>
                    <span class="mt-2 block h-1 overflow-hidden rounded-full bg-border" aria-hidden="true"><span class="block h-full bg-foreground/60" :style="{ width: `${tile.percent}%` }" /></span>
                </div>
            </div>

            <SavedViews v-model="view" :views="views" label="Show" class="mb-3" />

            <KeptIdentitiesList v-if="view === 'kept'" :kept="keptShown ?? []" />
            <EmptyState v-else-if="!queue.length" :icon="PhGameController" title="Everyone is linked" class="rounded-lg border border-border py-10" data-testid="queue-empty">
                <template v-if="view === 'main'">Every trooper in your scope is linked on their unit's game. Other games are optional: see Missing any game.</template>
                <template v-else-if="view === 'none'">Every trooper in your scope has an identity on at least one game.</template>
                <template v-else>Every trooper in your scope has an identity on every game.</template>
            </EmptyState>
            <div v-else ref="queueList" class="overflow-x-auto rounded-md border border-border bg-card" data-testid="queue">
                <table class="w-full border-collapse text-left text-body">
                    <thead>
                        <tr class="bg-muted">
                            <th scope="col" :class="[TH, PIN, 'max-sm:bg-muted']">Trooper</th>
                            <th scope="col" :class="[TH, 'max-sm:hidden']">Section</th>
                            <th v-for="p in shown" :key="p.value" scope="col" :class="TH" :data-testid="`column-${p.value}`">{{ p.label }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="trooper in visibleQueue"
                            :key="trooper.id"
                            :data-testid="`row-${trooper.id}`"
                            :class="cn('h-11 border-b border-border last:border-b-0 hover:bg-muted/50', selectedId === trooper.id && 'bg-primary/8 hover:bg-primary/8')"
                        >
                            <td :class="['px-4 align-middle max-sm:py-2', PIN]">
                                <button
                                    type="button"
                                    class="rounded-sm text-left font-medium hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :data-testid="`name-${trooper.id}`"
                                    :aria-label="`Show game identities of ${trooper.displayName}`"
                                    @click="show(trooper)"
                                >
                                    {{ trooper.displayName }}
                                </button>
                                <span v-if="trooper.billet" class="ml-1.5 text-caption text-muted-foreground max-sm:ml-0 max-sm:block max-sm:truncate">{{ trooper.billet }}</span>
                                <span class="block truncate font-mono text-caption text-muted-foreground sm:hidden" aria-hidden="true">{{ trooper.section ?? trooper.sectionName }}</span>
                            </td>
                            <td class="px-4 align-middle text-muted-foreground max-sm:hidden" data-testid="section-cell">
                                <template v-if="trooper.sectionName && trooper.section && trooper.section !== trooper.sectionName">{{ trooper.sectionName }} <span class="font-mono text-caption">{{ trooper.section }}</span></template>
                                <template v-else>{{ trooper.sectionName ?? trooper.section }}</template>
                            </td>
                            <td v-for="p in shown" :key="p.value" class="px-4 align-middle" :data-testid="`cell-${trooper.id}-${p.value}`">
                                <button
                                    v-if="trooper.identities[p.value]"
                                    type="button"
                                    class="flex items-center gap-2 rounded-sm text-left hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :title="trooper.identities[p.value].platformId"
                                    :aria-label="`${p.label} identity of ${trooper.displayName}`"
                                    @click="show(trooper, p.value)"
                                >
                                    <span class="font-mono text-caption whitespace-nowrap">{{ tail(trooper.identities[p.value].platformId) }}</span>
                                    <span v-if="kindShown(p, trooper.identities[p.value])" class="text-caption whitespace-nowrap text-muted-foreground">{{ kindShown(p, trooper.identities[p.value]) }}</span>
                                    <span v-if="p.value === trooper.mainGame && !mainLinked(trooper)" class="text-caption text-warning">needs {{ p.requiredKind }}</span>
                                </button>
                                <button
                                    v-else-if="trooper.editable && !viewAs"
                                    type="button"
                                    :class="cn('inline-flex items-center gap-1 rounded-sm text-compact focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none', p.value === trooper.mainGame ? 'text-destructive underline underline-offset-2' : 'text-muted-foreground hover:text-foreground')"
                                    :data-testid="p.value === startingGame(trooper) ? `open-${trooper.id}` : `add-${trooper.id}-${p.value}`"
                                    :aria-label="`Add a ${p.label} identity for ${trooper.displayName}`"
                                    @click="open(trooper, p.value)"
                                >
                                    <PhPlus class="size-3.5" aria-hidden="true" />Add
                                </button>
                                <NoValue v-else />
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div v-if="hiddenRows" class="flex items-center gap-3 border-t border-border px-4 py-2.5 text-compact text-muted-foreground" data-testid="queue-more">
                    Showing {{ visibleQueue.length }} of {{ queue.length }}.
                    <Button variant="secondary" size="sm" data-testid="queue-show-more" @click="shownRows += PAGE">Show {{ Math.min(PAGE, hiddenRows) }} more</Button>
                    <Button v-if="hiddenRows > PAGE" variant="ghost" size="sm" data-testid="queue-show-all" @click="shownRows = queue.length">Show all</Button>
                </div>
            </div>
        </template>
    </div>

    <RecordFlyout
        :open="Boolean(selected)"
        :title="selected?.displayName ?? 'Game identities'"
        :kind="selected ? [selected.billet, selected.sectionName ?? selected.section].filter(Boolean).join(' · ') : null"
        @update:open="(value) => !value && close()"
    >
        <p v-if="notice" role="alert" class="mb-3 rounded-md bg-destructive/10 px-3 py-2 text-compact text-destructive" data-testid="notice">{{ notice }}</p>
            <div v-if="selected" ref="panel" tabindex="-1" class="grid content-start gap-4 outline-none" data-testid="panel">
                <p class="sr-only" data-testid="panel-name">{{ selected.displayName }}</p>

                <p v-if="viewAs" class="flex items-center gap-1.5 text-caption text-muted-foreground" data-testid="read-only">
                    <PhLockSimple aria-hidden="true" />Read-only while viewing as {{ viewAs.label }}
                </p>
                <p v-else-if="!editable" class="flex items-center gap-1.5 text-caption text-muted-foreground" data-testid="read-only">
                    <PhLockSimple aria-hidden="true" />Read-only: a staff grant lets you view this trooper, not change their links
                </p>

                <form v-if="active.length && formOpen" class="grid gap-4" data-testid="identity-form" @submit.prevent="save">
                    <p class="font-semibold" data-testid="identity-form-title">{{ existing ? `Edit the ${platformMeta?.label} identity` : `Add a ${platformMeta?.label} identity` }}</p>
                    <div class="grid gap-1.5">
                        <Label for="identity-game" class="text-compact font-semibold">Game</Label>
                        <NativeSelect id="identity-game" :model-value="platform" data-testid="identity-game" @update:model-value="fill(selected, $event)">
                            <option v-for="p in active" :key="p.value" :value="p.value">{{ p.label }}{{ selected.identities[p.value] ? ' (linked)' : '' }}</option>
                        </NativeSelect>
                    </div>
                    <div v-if="kinds.length > 1" class="grid gap-1.5">
                        <Label for="identity-kind" class="text-compact font-semibold">Kind of ID</Label>
                        <NativeSelect id="identity-kind" v-model="form.id_kind" data-testid="identity-kind" :aria-invalid="!!form.errors.id_kind">
                            <option v-for="kind in kinds" :key="kind" :value="kind">{{ kind }}</option>
                        </NativeSelect>
                        <p v-if="form.errors.id_kind" class="text-caption text-destructive" data-testid="error-id_kind">{{ form.errors.id_kind }}</p>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="identity-id" class="text-compact font-semibold">{{ form.id_kind || kinds[0] }}</Label>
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
                        <p v-if="idHint && !form.errors.platform_id" id="identity-id-hint" class="text-caption text-muted-foreground" data-testid="identity-id-hint">{{ idHint }}</p>
                        <p
                            v-if="form.errors.platform_id"
                            id="identity-id-error"
                            role="alert"
                            class="text-compact text-destructive"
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
                    <p v-if="lookupNote" class="text-caption text-muted-foreground" role="status" data-testid="identity-lookup-note">{{ lookupNote }}</p>
                    <div v-if="wantsGamertag" class="grid gap-1.5">
                        <Label for="identity-gamertag" class="text-compact font-semibold">Gamertag (optional)</Label>
                        <Input
                            id="identity-gamertag"
                            v-model="form.gamertag"
                            data-testid="identity-gamertag"
                            autocomplete="off"
                            maxlength="100"
                            :aria-invalid="!!form.errors.gamertag"
                            @input="form.gamertag_from_server = false"
                        />
                        <p class="text-caption text-muted-foreground">Shown beside the ID only. It can change, so the ID is what attendance is matched on.</p>
                        <p v-if="form.errors.gamertag" class="text-caption text-destructive" data-testid="error-gamertag">{{ form.errors.gamertag }}</p>
                    </div>
                    <label v-if="account && otherCovered.length" for="every-game-input" class="flex items-start gap-2" data-testid="every-game">
                        <Checkbox id="every-game-input" v-model="everyGame" class="mt-0.5" data-testid="every-game-input" />
                        <span>
                            Also link it on every game that uses this {{ ACCOUNT_LABELS[account] }} account
                            <span class="block text-caption text-muted-foreground" data-testid="every-game-hint">
                                Also links this {{ ACCOUNT_LABELS[account] }} ID on {{ joinNames(otherCovered) }}.
                            </span>
                        </span>
                    </label>
                    <div class="flex gap-2 border-t border-border pt-4">
                        <Button variant="primary" type="submit" data-testid="identity-save" :disabled="form.processing || !editable || collision">{{ existing ? 'Save changes' : 'Link identity' }}</Button>
                        <Button type="button" variant="ghost" data-testid="identity-cancel" @click="close()">Cancel</Button>
                    </div>
                </form>
                <ul v-if="linkedOf(selected).length" class="grid gap-2" :class="formOpen && active.length ? 'border-t border-border pt-4' : ''" data-testid="identities">
                    <li
                        v-for="p in linkedOf(selected)"
                        :key="p.value"
                        :data-testid="`identity-${p.value}`"
                        class="rounded-md border border-border bg-card px-2.5 py-2"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <!-- Wraps, never truncates: the full ID must be checkable against the game. flex-wrap drops Edit/Remove below the text when it is too narrow. -->
                            <div class="min-w-0 flex-1 basis-32">
                                <p class="text-caption text-muted-foreground">
                                    {{ p.label }}<template v-if="p.retired"> (retired)</template> ·
                                    <span :data-testid="`source-${p.value}`">{{ sourceLabel(selected.identities[p.value].source) }}</span>
                                </p>
                                <p v-if="hasKinds(p)" class="text-caption text-muted-foreground" :data-testid="`kind-${p.value}`">{{ selected.identities[p.value].idKind }}</p>
                                <p class="font-mono text-compact font-medium break-all" :data-testid="`id-${p.value}`">{{ selected.identities[p.value].platformId }}</p>
                                <p v-if="selected.identities[p.value].gamertag" class="text-caption text-muted-foreground" :data-testid="`gamertag-${p.value}`">
                                    {{ gamertagLabel(selected.identities[p.value]) }}: <bdi class="text-foreground">{{ selected.identities[p.value].gamertag }}</bdi>
                                </p>
                            </div>
                            <div v-if="removing !== p.value && removingAccount !== p.value && undoing !== p.value" class="flex shrink-0 flex-wrap gap-1">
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
                                    v-if="selected.identities[p.value].source === 'auto'"
                                    variant="secondary"
                                    size="xs"
                                    class="text-destructive hover:text-destructive"
                                    :data-testid="`undo-auto-${p.value}`"
                                    :disabled="!editable"
                                    @click="undoing = p.value"
                                >
                                    Undo automatic link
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
                        <div v-if="removing === p.value" class="mt-2 flex flex-wrap items-center gap-2 text-caption" data-testid="remove-confirm">
                            <span class="text-muted-foreground">Remove this link? Past attendance is unchanged.</span>
                            <Button variant="danger" size="xs" :data-testid="`confirm-remove-${p.value}`" :disabled="removeProcessing" @click="remove(p.value)">Remove</Button>
                            <Button variant="secondary" size="xs" @click="removing = null">Keep</Button>
                        </div>
                        <div v-if="undoing === p.value" class="mt-2 flex flex-wrap items-center gap-2 text-caption" data-testid="undo-auto-confirm">
                            <span class="text-muted-foreground">Undo this automatic link? It will not be made automatically again; you can still link it by hand.</span>
                            <Button variant="danger" size="xs" :data-testid="`confirm-undo-auto-${p.value}`" :disabled="removeProcessing" @click="undoAuto(p.value)">Undo</Button>
                            <Button variant="secondary" size="xs" @click="undoing = null">Keep</Button>
                        </div>
                        <div v-if="removingAccount === p.value" class="mt-2 grid gap-2 text-caption" data-testid="remove-account-confirm">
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
                <div v-for="p in missingOf(selected).filter((game) => !formOpen || game.value !== platform)" :key="`missing-${p.value}`" class="border-t border-border pt-4" :data-testid="`not-linked-${p.value}`">
                    <p class="mb-1 flex items-center justify-between gap-2 text-compact font-semibold">
                        {{ p.label }}
                        <Button v-if="editable" variant="ghost" size="xs" :data-testid="`panel-add-${p.value}`" @click="edit(selected, p.value)"><PhPlus aria-hidden="true" />Add</Button>
                    </p>
                    <p class="text-muted-foreground">Not linked.{{ p.value === selected.mainGame ? " Their unit plays it, so the roll call needs it." : selected.mainGame ? " Their unit does not play it, so it is optional." : "" }}</p>
                </div>

                <p v-if="!active.length" class="text-caption text-muted-foreground" data-testid="no-active-games">
                    Every game is retired, so no identity can be linked. An Admin can add or bring back a game under Settings, Games.
                </p>
                <template v-else-if="!formOpen">
                    <p v-if="!linkedOf(selected).length" class="text-caption text-muted-foreground" data-testid="no-identities">No game identities yet.</p>
                    <Button
                        v-if="wantsLink(selected) && editable"
                        variant="secondary"
                        size="sm"
                        class="justify-self-start"
                        data-testid="panel-add"
                        @click="edit(selected, startingGame(selected))"
                    >
                        Add identity
                    </Button>
                </template>
                <p class="text-caption text-muted-foreground" data-testid="audit-note">Every link, edit and removal is written to the audit log. Sources: {{ Object.values(SOURCES).join(', ') }}.</p>
            </div>
    </RecordFlyout>
    </div>
</template>
