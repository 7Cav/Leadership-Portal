<script setup>
import { shownCallsign } from '@/lib/callsign';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import RankInsignia from '@/components/RankInsignia.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { PhArrowRight, PhCloudArrowDown, PhMagnifyingGlass, PhPlus, PhTray } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { toast } from 'vue-sonner';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import ReasonDialog from '@/components/ReasonDialog.vue';
import { onHttpException } from '@/lib/httpError';
import { MAX_CHARS } from '@/composables/useTrooperSearch';
import { useRemoteSearch } from '@/composables/useRemoteSearch';
import { ancestorIds, searchUnits } from '@/lib/orgSearch';
import { moveOutcome, movePreview, ordinalOptions, ordinalWord } from '@/lib/unitDesignation';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import OrgTreeNode from './OrgTreeNode.vue';
import { Checkbox } from '@/components/ui/checkbox';
import AccountabilityPanel from '@/components/roster/AccountabilityPanel.vue';
import AccountabilityUnderBattalion from '@/components/roster/AccountabilityUnderBattalion.vue';
import AddStaffGroup from '@/components/org/AddStaffGroup.vue';
import OrgInbox from '@/components/org/OrgInbox.vue';
import UnitBillets from '@/components/org/UnitBillets.vue';
import UnitLine from '@/components/org/UnitLine.vue';

// Administration › Org structure, the Units tab (Story 10.20, the picked "C with A move dialog"): the units as an
// explorer on the left, with the "Needs a look" inbox above the trees, and the selected unit on the right as lines, each
// edited in place behind its pencil; a move goes through one dialog that says what changes. A first run shows the
// import. Flat units array with `path` (AD-18), nested here for rendering; the server keeps the authoritative shape flat
// so subtree scoping elsewhere never depends on this tree walk.
const props = defineProps({
    units: { type: Array, required: true },
    isAdmin: { type: Boolean, required: true },
    // Flashed once by the import action (Story 2.9):
    // `{ unitsCreated, mappingsCreated, mappingsRepointed, mappingsDiffering, skippedTitles }`.
    importResult: { type: Object, default: null },
    // Troopers the roster sync could not place into a section (Story 2.6), as
    // `{ id, cav_id, username, rank, mos, billet, position_id }`. Null when the server withholds
    // the list (anyone but an Admin), which is different from an empty array (nobody unplaced).
    unplacedTroopers: { type: Array, default: null },
    // The true count of unplaced troopers; the list above is capped, so this can be larger.
    unplacedTotal: { type: Number, default: null },
    // The billets (2026-11-13), for an Admin only: `{ byUnit, conflicts, conflictsByUnit, catalog, renamed, new }`;
    // null for everyone else.
    billets: { type: Object, default: null },
    // Who is in each group the viewer may see, by unit id: `{ id, displayName, billet, was }`. `was` is the line
    // unit an ELOA trooper left, or null.
    groupMembers: { type: Object, default: () => ({}) },
    // The Games list, for the game picker: `{ id, name, retired }`.
    games: { type: Array, default: () => [] },
    // Units shown again under a node that is not their parent, as `{ parent_id, unit_id }`: ACD and DEVCOM under RDC in
    // the staff card, DEVCOM's staff under DEVCOM in the chain of command. Nothing moves.
    references: { type: Array, default: () => [] },
    // Each battalion's accountability options by unit id (`AccountabilityRules::props()`), editable by Admins and
    // Regimental HQ staff.
    battalionAccountability: { type: Object, default: () => ({}) },
    // Serving troopers still placed in an inactive unit, `{ id, displayName, billet, unitId }`, for an Admin to move.
    // Null for anyone else.
    inactivePlaced: { type: Array, default: null },
});

// New Recruits are hidden until asked for: they are not yet part of any unit, and never in an ancestor's count.
const showRecruits = ref(false);
const hasRecruits = computed(() => props.units.some((unit) => unit.kind === 'recruit'));
// Line units with nobody serving in them or under them are hidden too, as on the roster, until an Admin asks for them
// to rename, move or delete one. Everything under an empty unit is empty as well.
const showEmpty = ref(false);
const hasEmpty = computed(() => props.units.some((unit) => unit.empty));
// Inactive units (an Admin deactivated them, or a unit above them) are hidden everywhere else, and here until asked for:
// Show inactive lists them greyed, to reactivate one.
const showInactive = ref(false);
const hasInactive = computed(() => props.units.some((unit) => unit.inactive));
const recruitIds = computed(() => {
    const recruitPaths = props.units.filter((unit) => unit.kind === 'recruit').map((unit) => unit.path);
    return new Set(props.units.filter((unit) => recruitPaths.some((path) => unit.path.startsWith(path))).map((unit) => unit.id));
});
const hiddenIds = computed(() => {
    const hidden = new Set(showRecruits.value ? [] : recruitIds.value);
    if (!showInactive.value) {
        props.units.filter((unit) => unit.inactive).forEach((unit) => hidden.add(unit.id));
    }
    if (!showEmpty.value) {
        // The selected unit and the units above it stay, empty or not, so a selection never vanishes from the tree.
        const selected = selectedUnit.value;
        const kept = new Set(selected ? [selected.id, ...ancestorIds(selected)] : []);
        // An inactive unit counts nobody, so it is always empty: Show inactive alone lists it.
        props.units.filter((unit) => unit.empty && !unit.inactive && !kept.has(unit.id)).forEach((unit) => hidden.add(unit.id));
    }
    return hidden;
});
const shownUnits = computed(() => props.units.filter((unit) => !hiddenIds.value.has(unit.id)));

const unplacedCount = computed(() => props.unplacedTotal ?? props.unplacedTroopers?.length ?? 0);

// Two trees from the one list: the chain of command (the line units, regiment down to section) and the regimental
// staff (the groups: portfolios, departments and holding groups), each group rooted where its parent is a line unit.
const isLine = (unit) => (unit.kind ?? 'line') === 'line';

const trees = computed(() => {
    const byId = new Map(shownUnits.value.map((unit) => [unit.id, { ...unit, children: [] }]));
    const line = [];
    const staff = [];

    for (const unit of byId.values()) {
        const parent = unit.parent_id !== null ? byId.get(unit.parent_id) : undefined;
        if (parent && isLine(parent) === isLine(unit)) {
            parent.children.push(unit);
        } else {
            (isLine(unit) ? line : staff).push(unit);
        }
    }

    for (const { parent_id: parentId, unit_id: unitId } of props.references) {
        const parent = byId.get(parentId);
        const unit = byId.get(unitId);
        if (!parent || !unit) continue;
        const realParent = props.units.find((candidate) => candidate.id === unit.parent_id);
        parent.children.push({
            ...unit,
            children: [],
            ref: true,
            refParentId: parentId,
            refNote: isLine(unit) ? 'in the chain of command' : `under ${realParent?.callsign ?? realParent?.name ?? 'the regiment'}`,
        });
    }

    return { line, staff };
});

// Which node ids are collapsed — a plain reactive Set so a caret toggle updates just that
// branch's `v-if` without re-deriving the whole tree.
const collapsed = reactive(new Set());

// Every unit starts open (11DEC26): an Admin reads the whole chain of command at a glance, and Collapse all folds it
// back when it is too long. The viewer's own unit (the top of their scope; for a scope at battalion or regiment, the
// first company under it) is scrolled into view once the tree is drawn, so their part is still where the page opens.
const ownUnitId = (() => {
    const line = props.units.filter(isLine);
    const byId = new Map(line.map((unit) => [unit.id, unit]));
    const tops = (usePage()?.props?.scopeTop ?? []).map((top) => byId.get(top.id)).filter(Boolean);
    let focus = tops[0] ?? null;
    while (focus && ['regiment', 'battalion'].includes(focus.type)) {
        const next = line.find((unit) => unit.parent_id === focus.id && !unit.empty && !unit.inactive);
        if (!next) break;
        focus = next;
    }
    // At the regiment's own scope the top of the tree is already in view: nothing to scroll to.
    return focus && focus.parent_id !== null ? focus.id : null;
})();
onMounted(() => {
    if (ownUnitId === null) return;
    nextTick(() => document.querySelector(`[data-testid="unit-row-${ownUnitId}"]`)?.scrollIntoView?.({ block: 'nearest' }));
});

// The ids of every shown node with units under it, in both trees: what Collapse all folds.
const parentIds = computed(() => {
    const ids = [];
    const walk = (nodes) => {
        for (const node of nodes) {
            if (node.children?.length && !node.ref) {
                ids.push(node.id);
                walk(node.children);
            }
        }
    };
    walk(trees.value.line);
    walk(trees.value.staff);
    return ids;
});
const allOpen = computed(() => parentIds.value.every((id) => !collapsed.has(id)));
function expandAll() {
    collapsed.clear();
}
function collapseAll() {
    // The roots stay open so the tree still shows the battalions and the staff portfolios.
    const roots = new Set([...trees.value.line, ...trees.value.staff].map((node) => node.id));
    parentIds.value.filter((id) => !roots.has(id)).forEach((id) => collapsed.add(id));
}

function toggleCollapsed(id) {
    if (collapsed.has(id)) {
        collapsed.delete(id);
    } else {
        collapsed.add(id);
    }
}

const selectedId = ref(null);
const selectedUnit = computed(() => props.units.find((unit) => unit.id === selectedId.value) ?? null);

// The details sit beside the tree from the `lg` breakpoint and stay in view as the tree scrolls (sticky, scrolling on
// their own when taller than the screen), so choosing a unit far down the tree never means scrolling back up. A newly
// chosen unit starts its details from the top; below `lg` the details are under the whole tree, so bring them into view.
const detailCard = ref(null);
watch(selectedId, (id) => {
    if (id === null) return;
    nextTick(() => {
        const el = detailCard.value?.$el ?? detailCard.value;
        if (!el) return;
        el.scrollTop = 0;
        if (!(window.matchMedia?.('(min-width: 1024px)').matches ?? false)) el.scrollIntoView?.({ block: 'start', behavior: 'smooth' });
    });
});
// The right-hand side shows the "Needs a look" inbox or the selected unit. The inbox opens from its row above the tree,
// and on its own while no unit is chosen and something waits.
const inboxOpen = ref(false);
function selectUnit(id) {
    selectedId.value = id;
    inboxOpen.value = false;
}
function openInbox() {
    inboxOpen.value = true;
    selectedId.value = null;
}

// Each line of the selected unit opens its editor in place; choosing another unit closes them all.
const lineOpen = reactive({ name: false, lead: false, oversight: false, game: false });
watch(selectedId, () => Object.keys(lineOpen).forEach((key) => (lineOpen[key] = false)));

const selectedMembers = computed(() => (selectedUnit.value ? (props.groupMembers[selectedUnit.value.id] ?? null) : null));

// Nickname (Admin), stored as the unit's `label`: its own small form, audited on the server.
const labelForm = useForm({ label: '' });
// The game the unit plays, picked from the Games list by an Admin, Regimental HQ, the unit's overseer or DEVCOM's command
// team (`can_set_game`); null inherits the game of the nearest unit above. A unit picks one only while no unit above it
// has one (`sets_game`): under one that does (`game_locked_by`) the picker is locked to the inherited game, and a game
// set there before can only be cleared.
const gameForm = useForm({ game_id: null });
watch(
    selectedUnit,
    (unit) => {
        labelForm.label = unit?.label ?? '';
        labelForm.clearErrors();
        gameForm.game_id = unit?.game_id ?? null;
        gameForm.clearErrors();
    },
    { immediate: true },
);

// Games that are not retired, plus the retired one the selected unit still has, so the picker can show it.
const gameOptions = computed(() =>
    props.games.filter((game) => !game.retired || game.id === selectedUnit.value?.game_id),
);

// Serving troopers whose name matches, for the acting lead and oversight pickers: the shell's search, so it waits for
// a pause in typing and keeps only the newest answer (a late answer for "sm" cannot put the wrong trooper in front of
// an audited grant), and says so when the search limit is hit or the search fails. A departed trooper cannot lead or
// oversee, so is not offered.
const trooperPicker = () => useRemoteSearch((q) => `/troopers/search?q=${q}`, { map: (body) => (body.troopers ?? []).filter((trooper) => !trooper.departed) });

// Acting lead (Admin): a serving trooper who leads a unit the roster names no lead for, such as a DEVCOM starter
// platoon run by a DEVCOM Lead. One per unit; audited with a required reason on the server.
const { query: actingQuery, status: actingStatus, results: actingResults, more: actingMore, retry: retryActing, fill: fillActing } = trooperPicker();
const actingPick = ref(null);
const actingReason = ref('');
const actingError = ref(null);
const actingBusy = ref(false);
// The server says which units take one (`acting_lead_allowed`): a line unit below the regiment, or a staff portfolio.
const canTakeActingLead = computed(() => selectedUnit.value !== null && selectedUnit.value.type !== 'regiment');

// Oversight (Admin): the regimental staff officer who oversees a battalion or the Reservists. Read-only scope over it
// for them while they serve; audited with a required reason on the server.
const { query: oversightQuery, status: oversightStatus, results: oversightResults, more: oversightMore, retry: retryOversight, fill: fillOversight } = trooperPicker();
const oversightPick = ref(null);
const oversightReason = ref('');
const oversightError = ref(null);
const oversightBusy = ref(false);

watch(selectedUnit, () => {
    oversightQuery.value = '';
    oversightPick.value = null;
    oversightReason.value = '';
    oversightError.value = null;
});

// Picking a match puts its name in the box, as a combobox does, so the choice shows; typing again drops it.
function pickOversight(result) {
    oversightPick.value = result;
    fillOversight(result.displayName);
}

function oversightOptions(onError) {
    return {
        preserveScroll: true,
        onError: (errors) => (oversightError.value = errors.oversight ?? errors.reason ?? errors.trooper_id ?? Object.values(errors)[0] ?? onError),
        onFinish: () => (oversightBusy.value = false),
        onSuccess: () => {
            oversightPick.value = null;
            oversightReason.value = '';
            oversightQuery.value = '';
        },
    };
}

function setOversight() {
    oversightError.value = null;
    oversightBusy.value = true;
    router.post(
        `/settings/org-structure/${selectedUnit.value.id}/oversight`,
        { trooper_id: oversightPick.value.id, reason: oversightReason.value.trim() },
        oversightOptions('The overseer was not saved.'),
    );
}

function clearOversight() {
    oversightError.value = null;
    oversightBusy.value = true;
    router.delete(`/settings/org-structure/${selectedUnit.value.id}/oversight`, {
        data: { reason: oversightReason.value.trim() },
        ...oversightOptions('The overseer was not cleared.'),
    });
}

watch(selectedUnit, () => {
    actingQuery.value = '';
    actingPick.value = null;
    actingReason.value = '';
    actingError.value = null;
});

function pickActing(result) {
    actingPick.value = result;
    fillActing(result.displayName);
}

function actingOptions(onError) {
    return {
        preserveScroll: true,
        onError: (errors) => (actingError.value = errors.acting_lead ?? errors.reason ?? errors.trooper_id ?? Object.values(errors)[0] ?? onError),
        onFinish: () => (actingBusy.value = false),
        onSuccess: () => {
            actingPick.value = null;
            actingReason.value = '';
            actingQuery.value = '';
        },
    };
}

function assignActing() {
    actingError.value = null;
    actingBusy.value = true;
    router.post(
        `/settings/org-structure/${selectedUnit.value.id}/acting-lead`,
        { trooper_id: actingPick.value.id, reason: actingReason.value.trim() },
        actingOptions('The acting lead was not saved.'),
    );
}

function removeActing() {
    actingError.value = null;
    actingBusy.value = true;
    router.delete(`/settings/org-structure/${selectedUnit.value.id}/acting-lead`, {
        data: { reason: actingReason.value.trim() },
        ...actingOptions('The acting lead was not removed.'),
    });
}

// What the "inherit" choice reads: the inherited game's name when the unit inherits one now.
const inheritLabel = computed(() => {
    const unit = selectedUnit.value;
    if (unit?.game_id === null && unit.game) return `${unit.game.name} (from ${unit.game.from})`;
    return unit?.game_id === null ? 'None' : 'Inherit from the unit above';
});

function clearGame() {
    gameForm.game_id = null;
    submitGame();
}

function submitGame() {
    gameForm.patch(`/settings/org-structure/${selectedUnit.value.id}/game`, {
        preserveScroll: true,
        onHttpException: onHttpException('The game was not saved', (message) => toast.error(message)),
    });
}

function submitLabel() {
    labelForm.patch(`/settings/org-structure/${selectedUnit.value.id}/label`, {
        preserveScroll: true,
        onHttpException: onHttpException('The label was not saved', (message) => toast.error(message)),
    });
}

// Find a unit by name or callsign. Picking a match opens the branches above it, selects it,
// scrolls it into view and moves focus to its row, which glows for a moment so the eye finds it.
const unitQuery = ref('');
const searchOpen = ref(false);
const activeIndex = ref(0);
const highlightId = ref(null);
let highlightTimer = null;

const search = computed(() => searchUnits(shownUnits.value, unitQuery.value));
const listOpen = computed(() => searchOpen.value && unitQuery.value.trim() !== '');
const activeOption = computed(() => (listOpen.value ? (search.value.results[activeIndex.value] ?? null) : null));
const searchAnnouncement = computed(() => {
    if (!unitQuery.value.trim()) return '';
    const { total } = search.value;
    return total === 0 ? 'No units match' : `${total} ${total === 1 ? 'unit matches' : 'units match'}`;
});

watch(unitQuery, () => {
    activeIndex.value = 0;
    searchOpen.value = true;
});

watch(activeOption, (option) => {
    if (option) nextTick(() => document.getElementById(`unit-search-option-${option.id}`)?.scrollIntoView?.({ block: 'nearest' }));
});

function moveActive(step) {
    const count = search.value.results.length;
    if (!count) return;
    if (!searchOpen.value) {
        searchOpen.value = true;
        return;
    }
    activeIndex.value = (activeIndex.value + step + count) % count;
}

function onSearchKeydown(event) {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        moveActive(event.key === 'ArrowDown' ? 1 : -1);
    } else if (event.key === 'Enter') {
        if (activeOption.value) {
            event.preventDefault();
            pickUnit(activeOption.value.id);
        }
    } else if (event.key === 'Escape') {
        if (listOpen.value) {
            searchOpen.value = false;
        } else if (unitQuery.value) {
            unitQuery.value = '';
        }
    }
}

function pickUnit(id) {
    const unit = props.units.find((candidate) => candidate.id === id);
    if (!unit) return;
    // A unit picked from a reference row may be one the toggles hide: show its kind so its row is there to land on.
    if (unit.empty) showEmpty.value = true;
    if (recruitIds.value.has(id)) showRecruits.value = true;
    if (unit.inactive) showInactive.value = true;

    for (const ancestorId of ancestorIds(unit)) {
        collapsed.delete(ancestorId);
    }
    selectedId.value = id;
    inboxOpen.value = false;
    searchOpen.value = false;

    highlightId.value = id;
    clearTimeout(highlightTimer);
    highlightTimer = setTimeout(() => (highlightId.value = null), 1600);

    nextTick(() => {
        const row = document.querySelector(`[data-testid="unit-row-${id}"]`);
        const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        row?.scrollIntoView?.({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
        row?.focus({ preventScroll: true });
    });
}

onBeforeUnmount(() => clearTimeout(highlightTimer));

// `?unit=<id>` opens that unit, as the template preview's "no nickname found" note links here to where a section's
// nickname is set. For an Admin it also unfolds the Name line, where the nickname form sits, and puts the cursor in it.
onMounted(async () => {
    const id = Number(new URLSearchParams(window.location.search).get('unit'));
    if (!Number.isInteger(id) || id <= 0) return;
    pickUnit(id);
    if (!props.isAdmin) return;
    // After the watcher that folds every line on a new unit has run.
    await nextTick();
    lineOpen.name = true;
    await nextTick();
    document.getElementById('edit-label')?.focus();
});

// Mirrors `UnitType::rank()` (app/Models/UnitType.php) — Regiment first, one rank per echelon.
// `CreateUnit` enforces the real invariant server-side.
const RANK = { regiment: 0, battalion: 1, company: 2, platoon: 3, section: 4 };
const ECHELONS = Object.keys(RANK);

// Add unit picks where the new unit goes, shown read-only: under the selected unit, one echelon down, when it can have
// units under it (a line unit above a section); otherwise a battalion under the regiment; with no tree yet, the regiment.
const addTarget = computed(() => {
    const selected = selectedUnit.value;
    const below = selected ? ECHELONS[RANK[selected.type] + 1] : undefined;
    if (selected && selected.type !== 'group' && below) return { parent: selected, type: below };
    const regiment = props.units.find((unit) => unit.type === 'regiment' && unit.parent_id === null);
    return regiment ? { parent: regiment, type: 'battalion' } : { parent: null, type: 'regiment' };
});

// Only where the unit goes and which one it is: the server derives the name and callsign from these (CreateUnit).
const form = useForm({
    type: 'battalion',
    parent_id: null,
    ordinal: '',
});

watch(
    addTarget,
    (target) => {
        form.type = target.type;
        form.parent_id = target.parent?.id ?? null;
        form.ordinal = '';
    },
    { immediate: true },
);

// The ordinals still free under the parent, gaps included; the regiment, as the root, has its one fixed designation.
// Admins add anywhere. For now nobody else does: `can_add_child` is false for everyone else while `portal.unit_add_scope`
// is 'admin' (the default); with 'leaders' it is true where a leader may add (inside the unit they command or oversee,
// at least two echelons below it). The button and dialog hide otherwise; `store` checks again.
const canAdd = computed(() => props.isAdmin || addTarget.value.parent?.can_add_child === true);

const addOptions = computed(() => ordinalOptions(addTarget.value.type, addTarget.value.parent, props.units));
const addPreview = computed(() =>
    addTarget.value.type === 'regiment'
        ? { name: '7th Cavalry Regiment', callsign: '7CAV' }
        : (addOptions.value.find((option) => option.value === form.ordinal) ?? null),
);
const addReady = computed(() => addPreview.value !== null);

// Add unit opens in its own dialog so it never reads as part of the selected unit's edit form.
const addOpen = ref(false);
const addButtonLabel = computed(() =>
    addTarget.value.parent ? `Add a ${addTarget.value.type} under ${addTarget.value.parent.name}` : `Add a ${addTarget.value.type}`,
);

function closeAdd() {
    addOpen.value = false;
    form.ordinal = '';
    form.clearErrors();
}

// A new unit has nobody in it yet, so it is empty and Show empty units would hide it the moment it is added: after the
// reload, find it under its parent by the callsign it was given, turn empty units on and select it in the tree.
function submitAdd() {
    const parentId = form.parent_id;
    // Read fresh rather than through `addPreview`: the pick is what is being sent now.
    const preview = addTarget.value.type === 'regiment' ? addPreview.value : addOptions.value.find((option) => option.value === form.ordinal);
    form.post('/settings/org-structure', {
        onSuccess: () => {
            closeAdd();
            const added = props.units.find(
                (unit) => preview && unit.parent_id === parentId && (preview.callsign ? unit.callsign === preview.callsign : unit.name === preview.name),
            );
            if (!added) return;
            const revealed = added.empty && !showEmpty.value;
            pickUnit(added.id);
            const label = added.callsign ? `${added.name} (${added.callsign})` : added.name;
            const message = `Added ${label}.${revealed ? ' Empty units are now shown.' : ''}`;
            // The leader who added it may take it back within the hour (`undo_add_until`); an Admin deletes it instead.
            if (added.undo_add_until) toast.success(message, { action: { label: 'Undo', onClick: () => undoAdd(added) } });
            else toast.success(message);
        },
        onHttpException: onHttpException('The unit was not added', (message) => toast.error(message)),
    });
}

// Undo add: the leader who added a unit may remove it again for an hour while it is still empty. The minutes left tick
// down on the page; the server checks the window, the creator and the emptiness again on the undo itself.
const now = ref(Date.now());
const nowTimer = setInterval(() => {
    now.value = Date.now();
}, 15000);
onBeforeUnmount(() => clearInterval(nowTimer));
const undoProcessing = ref(false);

function undoMinutesLeft(unit) {
    if (!unit?.undo_add_until) return null;
    const left = Math.ceil((Date.parse(unit.undo_add_until) - now.value) / 60000);
    return left > 0 ? left : null;
}

function undoAdd(unit) {
    if (undoProcessing.value) return;
    const label = unit.callsign ? `${unit.name} (${unit.callsign})` : unit.name;
    router.delete(`/settings/org-structure/${unit.id}`, {
        preserveScroll: true,
        onStart: () => {
            undoProcessing.value = true;
        },
        onSuccess: () => {
            if (selectedId.value === unit.id) selectedId.value = unit.parent_id;
            toast.success(`Removed ${label}.`);
        },
        onError: (errors) => toast.error(errors.delete ?? Object.values(errors)[0] ?? 'The unit was not removed. Try again.'),
        onHttpException: onHttpException('The unit was not removed', (message) => toast.error(message)),
        onFinish: () => {
            undoProcessing.value = false;
        },
    });
}

const editForm = useForm({ name: '', callsign: '', parent_id: null, clash: null, clash_ordinal: '' });

watch(
    selectedUnit,
    (unit) => {
        if (unit) {
            editForm.name = unit.name;
            editForm.callsign = unit.callsign ?? '';
            editForm.parent_id = unit.parent_id;
            editForm.clearErrors();
        }
    },
    { immediate: true },
);

// A descendant always has strictly higher rank than its ancestor, and the unit itself has equal
// rank — neither can ever equal `rank - 1`, so this rank filter alone already excludes both a
// cycle and a self-reparent without a separate path check.
const editLegalParents = computed(() => {
    if (!selectedUnit.value) {
        return [];
    }

    // A group sits under the regiment or a staff group (a department under its portfolio), never under itself or
    // anything below it; a line unit never sits under a group (`UnitType::canSitUnder()`).
    if (selectedUnit.value.type === 'group') {
        const own = selectedUnit.value.path;
        return props.units.filter(
            (unit) =>
                (unit.type === 'regiment' || (unit.type === 'group' && unit.kind === 'staff')) &&
                !unit.path.startsWith(own) &&
                (!unit.inactive || unit.id === selectedUnit.value.parent_id),
        );
    }

    // Never under an inactive unit, where it would vanish with it; the server refuses it too.
    return props.units.filter(
        (unit) => RANK[unit.type] === RANK[selectedUnit.value.type] - 1 && (!unit.inactive || unit.id === selectedUnit.value.parent_id),
    );
});

// A move rebuilds the unit's designation from the new parent, and everything under it with it. Before it saves, the
// Move dialog shows the designation before and after and, when a unit there already holds it, how to settle that. The
// server works all of it out again and refuses what is taken by then.
const moveOpen = ref(false);
// Which "Its N sections" lists under a What changes line are unfolded, by unit id.
const belowOpen = reactive({});
const moveParent = computed(() => props.units.find((unit) => unit.id === editForm.parent_id) ?? null);
const movePlan = computed(() =>
    selectedUnit.value && moveParent.value && editForm.parent_id !== selectedUnit.value.parent_id
        ? movePreview(selectedUnit.value, moveParent.value, props.units)
        : null,
);
const clashRenumberable = computed(() => !!movePlan.value?.clash?.can_renumber);
// The Now and After rows for the option picked, rebuilt as the option or the free number changes.
const moveRows = computed(() =>
    moveOutcome(movePlan.value, selectedUnit.value, moveParent.value, props.units, editForm.clash, editForm.clash_ordinal),
);
const ordinalLabel = computed(() => {
    const unit = selectedUnit.value;
    const whose = editForm.clash === 'renumber_existing' ? `the ${movePlan.value?.clash?.name} already in ${moveParent.value?.name}` : `the moved ${unit?.type}`;
    return `New ${ordinalWord(unit?.type)} for ${whose}`;
});

/** "Its 4 sections", or "Its 5 units" when the units under it are of more than one echelon. */
function belowSummary(row) {
    const types = new Set(row.below.map((item) => item.type));
    const count = row.below.length;
    const word = types.size === 1 ? [...types][0] : 'unit';
    return `Its ${count} ${count === 1 ? word : `${word}s`}`;
}
const moveReady = computed(() => {
    const plan = movePlan.value;
    if (!plan?.clash) return true;
    if (editForm.clash === 'swap') return plan.swap && clashRenumberable.value;
    if (editForm.clash === 'renumber_existing') return clashRenumberable.value && !!editForm.clash_ordinal;
    if (editForm.clash === 'renumber_moved') return !!editForm.clash_ordinal;
    return false;
});

function pickClash(option) {
    editForm.clash = option;
    editForm.clash_ordinal = '';
}

function saveEdit() {
    editForm.patch(`/settings/org-structure/${selectedUnit.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            moveOpen.value = false;
            editForm.clash = null;
            editForm.clash_ordinal = '';
        },
        onHttpException: onHttpException('The unit was not saved', (message) => toast.error(message)),
    });
}

function submitEdit() {
    if (movePlan.value?.to) {
        editForm.clash = null;
        editForm.clash_ordinal = '';
        moveOpen.value = true;
        return;
    }
    saveEdit();
}

// The Under line's pencil opens the Move dialog, which picks the new parent itself; closing it puts the parent back.
// The dialog shares the Name line's form, so a rename typed there and left unsaved is put back first: a move saves
// the move alone (Story 10.20 review findings).
function openMove() {
    editForm.name = selectedUnit.value?.name ?? '';
    editForm.callsign = selectedUnit.value?.callsign ?? '';
    editForm.parent_id = selectedUnit.value?.parent_id ?? null;
    editForm.clash = null;
    editForm.clash_ordinal = '';
    editForm.clearErrors();
    moveOpen.value = true;
}

function closeMove() {
    if (editForm.processing) return;
    moveOpen.value = false;
    editForm.parent_id = selectedUnit.value?.parent_id ?? null;
    editForm.clash = null;
    editForm.clash_ordinal = '';
}

function cancelEdit() {
    if (!selectedUnit.value) {
        return;
    }
    editForm.name = selectedUnit.value.name;
    editForm.callsign = selectedUnit.value.callsign ?? '';
    editForm.parent_id = selectedUnit.value.parent_id;
    editForm.clearErrors();
    lineOpen.name = false;
}

// What waits on an Admin, counted for the inbox row: billets, people in an inactive unit and unplaced troopers.
const inboxTotal = computed(
    () =>
        (props.billets ? props.billets.renamed.length + props.billets.conflicts.length + props.billets.new.length : 0) +
        (props.inactivePlaced?.length ?? 0) +
        (props.unplacedTroopers !== null ? unplacedCount.value : 0),
);
const hasInbox = computed(() => props.billets !== null || props.inactivePlaced !== null || props.unplacedTroopers !== null);
const showInbox = computed(() => hasInbox.value && (inboxOpen.value || (selectedUnit.value === null && inboxTotal.value > 0)));

// The tree's footer: what the three toggles hide, and the toggles themselves behind Show.
const hiddenOpen = ref(false);
const emptyCount = computed(() => props.units.filter((unit) => unit.empty && !unit.inactive).length);
const inactiveCount = computed(() => props.units.filter((unit) => unit.deactivated_at).length);
const hiddenLine = computed(() => {
    const parts = [];
    if (hasEmpty.value) parts.push(showEmpty.value ? 'empty shown' : `${emptyCount.value} empty`);
    if (hasInactive.value) parts.push(showInactive.value ? 'inactive shown' : `${inactiveCount.value} inactive`);
    if (hasRecruits.value) parts.push(showRecruits.value ? 'New Recruits shown' : 'New Recruits');
    return parts.join(', ');
});

const regiment = computed(() => props.units.find((unit) => unit.type === 'regiment' && unit.parent_id === null) ?? null);
const plural = (count, one, many = `${one}s`) => `${count} ${count === 1 ? one : many}`;
// "2nd Platoon, Alpha Company": a unit named with the one above it, as the Move dialog lists where a unit can go.
const withParent = (unit) => {
    const above = unit.parent_id ? unitsById.value.get(unit.parent_id) : null;
    return above && above.type !== 'regiment' ? `${unit.name}, ${above.name}` : unit.name;
};
// "1st Battalion" for "1-7": a game's `from` is the callsign of the unit that sets it.
const unitNameByCallsign = (callsign) => props.units.find((unit) => unit.callsign === callsign)?.name ?? callsign;
const parentOf = (unit) => (unit?.parent_id ? (unitsById.value.get(unit.parent_id) ?? null) : null);

// Exposed so a test can assert the ＋ tool actually pre-filled this form, without depending on
// a re-render to observe it through the DOM (the mocked `useForm` in tests isn't reactive).
defineExpose({ form });

// Manual placement of an unplaced trooper (Story 2.7). One chip is open at a time. Since 2026-10-24 any unit can take
// a trooper: a section, an HQ node for its staff, or a group (a staff department, ELOA, Reservists, New Recruits).
// Listed by `path` so they read in chain-of-command order.
const sections = computed(() =>
    props.units
        .filter((unit) => !unit.inactive)
        .sort((a, b) => a.path.localeCompare(b.path, undefined, { numeric: true }))
        .map((unit) => ({ id: unit.id, label: sectionLabel(unit) })),
);

// Squads and sections share names across platoons ("1st Squad"), and this is an audited personnel
// action, so each option names the units above it (the root regiment left out as noise).
function sectionLabel(unit) {
    const own = unit.callsign ? `${unit.callsign} · ${unit.name}` : unit.name;
    const above = unit.path
        .split('/')
        .filter(Boolean)
        .slice(1, -1)
        .map((id) => props.units.find((candidate) => candidate.id === Number(id))?.name)
        .filter(Boolean);

    return above.length ? `${own} (${above.join(' / ')})` : own;
}
// Every unit as a `{ value, label }` option, for placing a billet.
const unitOptions = computed(() => sections.value.map((section) => ({ value: section.id, label: section.label })));
// Import from the Cav position groups (Story 2.9). A plain `router.post()`: there is no form state to carry, so a
// refused import's `errors.import` is caught here, as a refused delete's is.
const importing = ref(false);
const importError = ref(null);

function runImport() {
    importError.value = null;
    importing.value = true;
    router.post(
        '/settings/org-structure/import',
        {},
        {
            preserveScroll: true,
            onError: (errors) => {
                importError.value = errors.import ?? Object.values(errors)[0] ?? 'The import did not run. Try again.';
            },
            // A 403, an expired session, the shared sync limit (429) or a server error: said in plain words here, not
            // in Inertia's raw error dialog.
            onHttpException: onHttpException('The import did not run', (message) => {
                importError.value = message;
            }),
            onFinish: () => {
                importing.value = false;
            },
        },
    );
}

// Deactivating a unit hides it and everything under it everywhere but here; reactivating brings it back. Both are asked
// for in the app's own dialog, with an optional reason for the audit log, and a refusal shows inside it.
const activating = ref(null);
const activateError = ref(null);
const activateProcessing = ref(false);
const unitsById = computed(() => new Map(props.units.map((unit) => [unit.id, unit])));
// The deactivated unit an inactive one is inactive through: itself, or the nearest one above it.
function inactiveThrough(unit) {
    for (let at = unit; at; at = unitsById.value.get(at.parent_id)) {
        if (at.deactivated_at) return at;
    }
    return null;
}
const placedInactive = computed(() =>
    (props.inactivePlaced ?? []).map((trooper) => {
        const unit = unitsById.value.get(trooper.unitId);
        return { ...trooper, unitName: unit ? `${unit.name}${unit.callsign ? ` (${unit.callsign})` : ''}` : 'an inactive unit' };
    }),
);
const activateDescription = computed(() => {
    const unit = activating.value;
    if (!unit) return null;
    if (unit.deactivated_at) {
        return 'It comes back on every page, with everything under it and the people placed there.';
    }
    const placed = unit.placed_count ?? 0;
    const people =
        placed === 0
            ? 'Nobody is placed in it or under it.'
            : `${placed} ${placed === 1 ? 'person is' : 'people are'} placed in it or under it. They count nowhere until you move them or reactivate it.`;
    return `It and everything under it are hidden from every page but this one. Nothing is deleted. ${people}`;
});

function requestActivate(unit) {
    activateError.value = null;
    activating.value = unit;
}

function confirmActivate(reason) {
    const unit = activating.value;
    if (!unit || activateProcessing.value) return;
    const reactivating = Boolean(unit.deactivated_at);

    activateError.value = null;
    router.patch(
        `/settings/org-structure/${unit.id}/active`,
        { active: reactivating, reason },
        {
            preserveScroll: true,
            onStart: () => {
                activateProcessing.value = true;
            },
            onSuccess: () => {
                activating.value = null;
                toast.success(reactivating ? `Reactivated ${unit.name}.` : `Deactivated ${unit.name}.`);
                // A unit just deactivated is hidden unless Show inactive is on, so it is no longer selected.
                if (!reactivating && !showInactive.value && selectedId.value === unit.id) {
                    selectedId.value = null;
                }
            },
            onError: (errors) => {
                activateError.value = errors.active ?? Object.values(errors)[0] ?? 'Nothing changed. Try again.';
            },
            onHttpException: onHttpException(reactivating ? 'The unit was not reactivated' : 'The unit was not deactivated', (message) => {
                activateError.value = message;
            }),
            onFinish: () => {
                activateProcessing.value = false;
            },
        },
    );
}

// Deleting a unit is asked for in the app's own dialog, not the browser's confirm box. A blocked delete (e.g. remaining
// children) 422s with an `errors.delete` message, and an HTTP refusal (403, 419, 429, 5xx) is put in plain words; both
// show inside the dialog, so a refused delete never fails silently or behind Inertia's raw error page.
const deleting = ref(null);
const deleteError = ref(null);
const deleteProcessing = ref(false);

function requestDelete(id) {
    const unit = props.units.find((candidate) => candidate.id === id);
    if (!unit) {
        return;
    }

    deleteError.value = null;
    deleting.value = unit;
}

function closeDelete() {
    if (!deleteProcessing.value) deleting.value = null;
}

function confirmDelete() {
    const unit = deleting.value;
    if (!unit || deleteProcessing.value) return;

    deleteError.value = null;
    router.delete(`/settings/org-structure/${unit.id}`, {
        preserveScroll: true,
        onStart: () => {
            deleteProcessing.value = true;
        },
        onSuccess: () => {
            deleting.value = null;
            if (selectedId.value === unit.id) {
                selectedId.value = null;
            }
        },
        onError: (errors) => {
            deleteError.value = errors.delete ?? Object.values(errors)[0] ?? 'The unit was not deleted. Try again.';
        },
        onHttpException: onHttpException('The unit was not deleted', (message) => {
            deleteError.value = message;
        }),
        onFinish: () => {
            deleteProcessing.value = false;
        },
    });
}
</script>

<template>
    <Head title="Org structure · 7Cav Leadership Portal" />

    <PageHeader title="Org structure">
        <template #meta>
            <template v-if="!units.length">Nothing imported yet.</template>
            <template v-else>
                {{ plural(regiment?.trooper_count ?? 0, 'trooper') }} in {{ plural(shownUnits.length, 'unit') }} shown<template v-if="units.length > shownUnits.length">
                    · {{ units.length - shownUnits.length }} hidden</template
                >
            </template>
            <!-- Placement changes (Admin only) has its own page; the overview links to it rather than carry tabs. -->
            <template v-if="isAdmin && units.length">
                · <Link href="/settings/placement-changes" class="underline underline-offset-2 hover:text-foreground" data-testid="placement-changes-link">Placement changes</Link></template
            >
        </template>
        <!--
          Admin-only (Story 2.9). Hidden for everyone else; the server refuses a non-Admin import regardless (AD-6). This
          is convenience, not the boundary.
        -->
        <template v-if="isAdmin" #actions>
            <Button variant="secondary" data-testid="import-from-cav" :disabled="importing" @click="runImport">
                <PhCloudArrowDown aria-hidden="true" />
                {{ importing ? 'Importing' : 'Import from Cav roster' }}
            </Button>
        </template>
        <template v-if="importError || importResult" #notice>
            <Notice v-if="importError" tone="critical" data-testid="import-error">{{ importError }}</Notice>
            <!-- What the import just did. The import's run and its earlier runs are on Roster sync (Story 10.8). -->
            <Notice v-else tone="success" data-testid="import-result">
                Imported from the Cav roster: {{ plural(importResult.unitsCreated, 'node') }} and {{ plural(importResult.mappingsCreated, 'placement mapping') }} created.
                <template v-if="importResult.mappingsRepointed">
                    {{ importResult.mappingsRepointed }} {{ importResult.mappingsRepointed === 1 ? 'mapping' : 'mappings' }} moved to the unit the Cav now lists.
                </template>
                <template v-if="importResult.mappingsDiffering">
                    {{ importResult.mappingsDiffering }} existing {{ importResult.mappingsDiffering === 1 ? 'mapping points' : 'mappings point' }} at a different unit than the
                    Cav now lists but {{ importResult.mappingsDiffering === 1 ? 'was' : 'were' }} not set by the import, kept as they are.
                </template>
                <!-- Story 1.16's command-billet counts: shown only when the server sends them. -->
                <template v-if="importResult.commandMappingsCreated !== undefined">
                    {{ importResult.commandMappingsCreated }} command {{ importResult.commandMappingsCreated === 1 ? 'mapping' : 'mappings' }} created,
                    {{ importResult.commandMappingsRepointed ?? 0 }} repointed and {{ importResult.commandMappingsRemoved ?? 0 }} removed.
                </template>
                <template v-if="importResult.skippedTitles?.length">
                    {{ plural(importResult.skippedTitles.length, 'position title') }} skipped (designation not recognized):
                    <span class="font-mono text-caption text-muted-foreground">{{ importResult.skippedTitles.join(', ') }}</span>
                </template>
                <Link href="/settings/roster-sync" class="underline underline-offset-2" data-testid="import-details-link">Roster sync</Link> keeps the import runs.
            </Notice>
        </template>
    </PageHeader>

    <div class="grid items-start gap-5 lg:grid-cols-[340px_minmax(0,780px)]">
        <!-- The explorer: find a unit, the inbox, the two trees, and what the toggles hide. -->
        <nav class="min-w-0 overflow-clip rounded-md border border-border bg-card" aria-label="Units" data-testid="org-explorer">
            <div class="relative border-b border-border p-2" data-testid="unit-search">
                <label for="unit-search" class="sr-only">Find a unit by name or callsign</label>
                <PhMagnifyingGlass class="pointer-events-none absolute top-1/2 left-4.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                <Input
                    id="unit-search"
                    v-model="unitQuery"
                    data-testid="unit-search-input"
                    type="text"
                    role="combobox"
                    autocomplete="off"
                    aria-autocomplete="list"
                    aria-controls="unit-search-results"
                    :aria-expanded="listOpen"
                    :aria-activedescendant="activeOption ? `unit-search-option-${activeOption.id}` : undefined"
                    placeholder="Find a unit"
                    class="h-8 pl-7.5"
                    @keydown="onSearchKeydown"
                    @focus="searchOpen = true"
                    @blur="searchOpen = false"
                />
                <div v-show="listOpen" class="absolute inset-x-2 top-full z-20 -mt-1 rounded-lg border border-border bg-popover p-1 text-popover-foreground shadow-floating">
                    <ul id="unit-search-results" role="listbox" aria-label="Matching units" class="max-h-72 overflow-y-auto">
                        <li
                            v-for="(result, index) in search.results"
                            :id="`unit-search-option-${result.id}`"
                            :key="result.id"
                            role="option"
                            :aria-selected="activeOption?.id === result.id"
                            :data-testid="`unit-search-option-${result.id}`"
                            class="cursor-pointer rounded-md px-2 py-1.5 text-compact"
                            :class="activeOption?.id === result.id && 'bg-accent'"
                            @mousedown.prevent
                            @mousemove="activeIndex = index"
                            @click="pickUnit(result.id)"
                        >
                            <span class="block truncate">
                                {{ result.name }}
                                <span v-if="result.callsign" class="ml-1.5 font-mono text-micro text-muted-foreground">{{ shownCallsign(result.callsign) }}</span>
                            </span>
                            <span class="block truncate text-caption text-muted-foreground">
                                <span class="capitalize">{{ result.type }}</span><template v-if="result.trail"> in {{ result.trail }}</template>
                            </span>
                        </li>
                    </ul>
                    <p v-if="!search.total" data-testid="unit-search-empty" class="px-2 py-1.5 text-compact text-muted-foreground">No unit matches that name or callsign.</p>
                    <p v-else-if="search.total > search.results.length" data-testid="unit-search-more" class="px-2 pt-1 pb-0.5 text-caption text-muted-foreground">
                        Showing {{ search.results.length }} of {{ search.total }}. Keep typing to narrow it down.
                    </p>
                </div>
                <p class="sr-only" aria-live="polite" data-testid="unit-search-status">{{ searchAnnouncement }}</p>
            </div>

            <button
                v-if="hasInbox && units.length"
                type="button"
                class="relative flex w-full items-center gap-2.5 border-b border-border px-3 py-2.5 text-left hover:bg-muted/50"
                :class="showInbox && 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary'"
                :aria-pressed="showInbox"
                data-testid="needs-a-look"
                @click="openInbox"
            >
                <PhTray class="size-4 text-muted-foreground" aria-hidden="true" />
                <span class="flex-1 font-medium">Needs a look</span>
                <span
                    class="rounded-full px-2 text-caption font-semibold tabular-nums"
                    :class="inboxTotal ? 'bg-warning/15 text-warning' : 'text-muted-foreground'"
                    data-testid="needs-a-look-count"
                    >{{ inboxTotal }}</span
                >
            </button>

            <div v-if="units.length" data-testid="line-card">
                <p class="flex items-center justify-between gap-2 bg-muted/60 px-3 py-1 text-caption font-semibold text-muted-foreground">
                    <span>Chain of command</span>
                    <button
                        v-if="parentIds.length"
                        type="button"
                        class="font-normal underline-offset-2 hover:text-foreground hover:underline"
                        data-testid="tree-fold-all"
                        @click="allOpen ? collapseAll() : expandAll()"
                    >
                        {{ allOpen ? 'Collapse all' : 'Expand all' }}
                    </button>
                </p>
                <ul v-if="trees.line.length" role="tree" aria-label="Chain of command" class="py-1">
                    <OrgTreeNode
                        v-for="node in trees.line"
                        :key="node.id"
                        :node="node"
                        :selected-id="selectedId"
                        :highlight-id="highlightId"
                        :collapsed="collapsed"
                        @select="selectUnit"
                        @toggle="toggleCollapsed"
                        @reference="pickUnit"
                    />
                </ul>
            </div>
            <p v-else class="px-3 py-6 text-center text-compact text-muted-foreground" data-testid="no-units">
                {{ isAdmin ? 'No units yet' : 'An Admin has not set up the chain of command yet.' }}
            </p>

            <!-- The regimental staff: portfolios, their departments and the holding groups, apart from the line. -->
            <div v-if="trees.staff.length" data-testid="staff-card">
                <p class="bg-muted/60 px-3 py-1 text-caption font-semibold text-muted-foreground">
                    Regimental staff
                </p>
                <ul role="tree" aria-label="Regimental staff" class="py-1">
                    <OrgTreeNode
                        v-for="node in trees.staff"
                        :key="node.id"
                        :node="node"
                        :selected-id="selectedId"
                        :highlight-id="highlightId"
                        :collapsed="collapsed"
                        @select="selectUnit"
                        @toggle="toggleCollapsed"
                        @reference="pickUnit"
                    />
                </ul>
            </div>

            <!-- What the toggles hide, and the toggles themselves behind Show. -->
            <div v-if="hiddenLine" class="border-t border-border px-3 py-2 text-caption text-muted-foreground" data-testid="hidden-footer">
                <p>
                    Hidden: {{ hiddenLine }}.
                    <button type="button" class="underline underline-offset-2 hover:text-foreground" :aria-expanded="hiddenOpen" aria-controls="org-hidden-toggles" data-testid="hidden-toggle" @click="hiddenOpen = !hiddenOpen">
                        {{ hiddenOpen ? 'Done' : 'Show' }}
                    </button>
                </p>
                <div v-show="hiddenOpen" id="org-hidden-toggles" class="mt-2 grid gap-1.5">
                    <label v-if="hasEmpty" for="org-show-empty" class="flex items-center gap-1.5">
                        <Checkbox id="org-show-empty" v-model="showEmpty" data-testid="show-empty" />
                        Show empty units
                    </label>
                    <label v-if="hasInactive" for="org-show-inactive" class="flex items-center gap-1.5">
                        <Checkbox id="org-show-inactive" v-model="showInactive" data-testid="show-inactive" />
                        Show inactive
                    </label>
                    <label v-if="hasRecruits" for="org-show-recruits" class="flex items-center gap-1.5">
                        <Checkbox id="org-show-recruits" v-model="showRecruits" data-testid="show-recruits" />
                        Show New Recruits
                    </label>
                </div>
            </div>
        </nav>

        <!-- First run: nothing imported yet. -->
        <section v-if="!units.length && isAdmin" class="rounded-md border border-border bg-card px-6 py-6" aria-labelledby="org-import-heading" data-testid="first-run">
            <h2 id="org-import-heading" class="text-section font-semibold">Import the regiment</h2>
            <p class="mt-1 max-w-[560px] text-muted-foreground">
                Builds the units from regiment down to section from the Cav roster and maps each position to its unit. Running it again later only adds what is new
                and says what it could not read.
            </p>
            <div class="mt-4 flex flex-wrap gap-2">
                <Button variant="primary" data-testid="first-run-import" :disabled="importing" @click="runImport">
                    <PhCloudArrowDown aria-hidden="true" />{{ importing ? 'Importing' : 'Import from Cav roster' }}
                </Button>
                <Button v-if="canAdd" type="button" variant="ghost" data-testid="add-unit-open" @click="addOpen = true"><PhPlus aria-hidden="true" />Add the regiment by hand</Button>
            </div>
            <p v-if="unplacedTroopers?.length" data-testid="unplaced-hint" class="mt-4 text-compact text-muted-foreground">
                {{ plural(unplacedCount, 'trooper') }} wait to be placed. The chain of command is empty, so no trooper can be mapped yet. Import it from the Cav roster first.
            </p>
        </section>

        <!-- Needs a look -->
        <OrgInbox
            v-else-if="showInbox"
            :billets="billets"
            :unit-options="unitOptions"
            :placed-inactive="placedInactive"
            :unplaced-count="unplacedTroopers === null ? null : unplacedCount"
            :no-units="!units.length"
            :total="inboxTotal"
            @select-unit="pickUnit"
        />

        <!-- A unit: its header and actions, then its lines, each edited in place. -->
        <section
            v-else-if="selectedUnit"
            ref="detailCard"
            data-testid="detail-panel"
            class="min-w-0 scroll-mt-[calc(var(--shell-top,3rem)+1rem)] overflow-clip rounded-md border border-border bg-card lg:sticky lg:top-[calc(var(--shell-top,3rem)+1rem)] lg:max-h-[calc(100dvh-var(--shell-top,3rem)-2rem)] lg:overflow-y-auto"
            aria-labelledby="org-unit-heading"
        >
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-border px-6 py-4">
                <div class="min-w-0">
                    <h2 id="org-unit-heading" class="text-heading font-semibold">
                        {{ selectedUnit.name }}
                        <span v-if="selectedUnit.callsign" class="font-mono text-caption font-normal text-muted-foreground" data-testid="detail-callsign">{{ shownCallsign(selectedUnit.callsign) }}</span>
                    </h2>
                    <p class="text-compact text-muted-foreground">
                        {{ plural(selectedUnit.trooper_count ?? 0, 'trooper') }}<template v-if="selectedUnit.label">
                            · <span data-testid="detail-label">“{{ selectedUnit.label }}”</span></template
                        >
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Add a unit one echelon below this one; a section has nothing under it, so it has no Add. -->
                    <Button
                        v-if="canAdd && addTarget.parent?.id === selectedUnit.id"
                        size="sm"
                        variant="secondary"
                        :title="`Add a ${addTarget.type} under ${selectedUnit.name}`"
                        data-testid="add-unit-open"
                        @click="addOpen = true"
                        >Add under it</Button
                    >
                    <Button v-if="undoMinutesLeft(selectedUnit) !== null" size="sm" variant="secondary" data-testid="undo-add" :disabled="undoProcessing" @click="undoAdd(selectedUnit)">
                        Undo add, {{ undoMinutesLeft(selectedUnit) }} min left
                    </Button>
                    <Button
                        v-if="isAdmin && selectedUnit.parent_id !== null && (selectedUnit.deactivated_at || !selectedUnit.inactive)"
                        size="sm"
                        variant="ghost"
                        :data-testid="selectedUnit.deactivated_at ? 'reactivate-unit' : 'deactivate-unit'"
                        @click="requestActivate(selectedUnit)"
                    >
                        {{ selectedUnit.deactivated_at ? 'Reactivate' : 'Deactivate' }}
                    </Button>
                    <!-- The root cannot be removed, as the server says too. -->
                    <Button
                        v-if="isAdmin && selectedUnit.parent_id !== null"
                        size="sm"
                        variant="ghost"
                        class="text-destructive hover:text-destructive"
                        data-testid="delete-unit"
                        @click="requestDelete(selectedUnit.id)"
                    >
                        Delete
                    </Button>
                </div>
            </header>

            <Notice v-if="selectedUnit.inactive" tone="info" quiet class="mx-6 mt-4" data-testid="inactive-note">
                Inactive{{ selectedUnit.deactivated_at ? '' : ` with ${inactiveThrough(selectedUnit)?.name ?? 'the unit above it'}` }}. Hidden from every other page, and
                nobody placed here counts.
            </Notice>

            <div class="divide-y divide-border">
                <!-- Under: a move rebuilds the designation, so it goes through the Move dialog. -->
                <UnitLine label="Under" testid="under" :editable="isAdmin && selectedUnit.type !== 'regiment'" @edit="openMove">
                    <span data-testid="detail-parent">{{ parentOf(selectedUnit)?.name ?? 'None, this is the root' }}</span>
                </UnitLine>

                <UnitLine v-model:open="lineOpen.name" label="Name" testid="name" :editable="isAdmin">
                    <span data-testid="detail-name">{{ selectedUnit.name }}</span><template v-if="selectedUnit.label"> · nickname {{ selectedUnit.label }}</template>
                    <template #editor>
                        <!--
                          Echelon isn't editable: see `UpdateUnit`'s docblock for why re-parenting is kept separate from a
                          rank change.
                        -->
                        <form data-testid="edit-unit-form" class="grid max-w-[480px] gap-3 sm:grid-cols-[minmax(0,1fr)_160px]" @submit.prevent="submitEdit">
                            <div class="grid gap-1.5">
                                <Label for="edit-name">Name</Label>
                                <Input id="edit-name" v-model="editForm.name" data-testid="edit-name" type="text" :aria-invalid="!!editForm.errors.name" />
                                <p v-if="editForm.errors.name" class="text-caption text-destructive" data-testid="edit-error-name">{{ editForm.errors.name }}</p>
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="edit-callsign">Callsign</Label>
                                <Input id="edit-callsign" v-model="editForm.callsign" data-testid="edit-callsign" type="text" class="font-mono" :aria-invalid="!!editForm.errors.callsign" />
                                <p v-if="editForm.errors.callsign" class="text-caption text-destructive" data-testid="edit-error-callsign">{{ editForm.errors.callsign }}</p>
                            </div>
                            <p v-if="editForm.errors.parent_id" class="text-caption text-destructive sm:col-span-2" data-testid="edit-error-parent_id">{{ editForm.errors.parent_id }}</p>
                            <div class="flex gap-2 sm:col-span-2">
                                <Button variant="primary" size="sm" type="submit" data-testid="save-unit" :disabled="editForm.processing">Save unit</Button>
                                <Button type="button" size="sm" variant="ghost" data-testid="cancel-edit" @click="cancelEdit">Cancel</Button>
                            </div>
                        </form>
                        <form data-testid="label-form" class="mt-4 flex max-w-[480px] items-start gap-2 border-t border-border pt-4" @submit.prevent="submitLabel">
                            <div class="grid flex-1 gap-1.5">
                                <Label for="edit-label">Nickname</Label>
                                <Input
                                    id="edit-label"
                                    v-model="labelForm.label"
                                    data-testid="edit-label"
                                    type="text"
                                    maxlength="40"
                                    aria-describedby="edit-label-hint"
                                    :aria-invalid="!!labelForm.errors.label"
                                />
                                <p id="edit-label-hint" class="text-caption text-muted-foreground">Shown next to the unit's name, for example Jaegers.</p>
                                <p v-if="labelForm.errors.label" class="text-caption text-destructive" data-testid="edit-error-label">{{ labelForm.errors.label }}</p>
                            </div>
                            <Button type="submit" size="sm" variant="secondary" data-testid="save-label" :disabled="labelForm.processing" class="mt-[22px]">Save nickname</Button>
                        </form>
                    </template>
                </UnitLine>

                <UnitLine
                    v-model:open="lineOpen.lead"
                    label="Lead"
                    testid="lead"
                    :editable="isAdmin && canTakeActingLead && !!(selectedUnit.acting_lead || selectedUnit.acting_lead_allowed)"
                >
                    <span data-testid="detail-lead">
                        <template v-if="selectedUnit.lead"
                            ><RankInsignia :rank="selectedUnit.lead.rank ?? null" class="mr-1" />{{ selectedUnit.lead.displayName }}<template v-if="selectedUnit.lead.source === 'acting'"> (acting)</template></template
                        >
                        <template v-else-if="selectedUnit.lead_standin"
                            ><RankInsignia :rank="selectedUnit.lead_standin.rank ?? null" class="mr-1" />{{ selectedUnit.lead_standin.displayName }} ({{ selectedUnit.lead_standin.billetShort }}, acting
                            {{ selectedUnit.lead_standin.actingFor }})</template
                        >
                        <template v-else-if="selectedUnit.lead_from_above"
                            ><RankInsignia :rank="selectedUnit.lead_from_above.rank ?? null" class="mr-1" />{{ selectedUnit.lead_from_above.displayName }} (acting {{ selectedUnit.lead_from_above.actingFor }}, via
                            {{ selectedUnit.lead_from_above.via }})</template
                        >
                        <span v-else-if="selectedUnit.lead_vacant" class="text-warning">{{ selectedUnit.vacancy_label ?? selectedUnit.lead_vacant_label ?? 'Vacant' }}</span>
                        <span v-else class="text-muted-foreground">None</span>
                    </span>
                    <template #editor>
                        <section data-testid="acting-lead" aria-label="Acting lead" class="max-w-[480px]">
                            <h3 class="text-compact font-semibold">Acting lead</h3>
                            <p class="mt-0.5 text-caption text-muted-foreground">
                                For a unit whose lead is not in the roster data, such as a DEVCOM starter platoon run by a DEVCOM Lead, or a Deputy Chief of Staff's
                                portfolio. They command this unit while they serve.
                            </p>
                            <p v-if="selectedUnit.acting_lead" data-testid="acting-lead-current" class="mt-2 text-compact">{{ selectedUnit.acting_lead.displayName }}</p>
                            <div v-else class="mt-2 grid gap-1.5">
                                <Label for="acting-search">Trooper</Label>
                                <Input
                                    id="acting-search"
                                    v-model="actingQuery"
                                    data-testid="acting-search"
                                    type="text"
                                    autocomplete="off"
                                    spellcheck="false"
                                    :maxlength="MAX_CHARS"
                                    placeholder="Search by username"
                                    @input="actingPick = null"
                                />
                                <p v-if="actingStatus === 'loading'" class="text-caption text-muted-foreground" aria-busy="true" data-testid="acting-search-loading">Searching</p>
                                <p v-else-if="actingStatus === 'error'" role="alert" class="text-caption text-destructive" data-testid="acting-search-error">
                                    The search did not load.
                                    <Button type="button" variant="link" size="sm" class="h-auto p-0 text-caption" data-testid="acting-search-retry" @click="retryActing">Try again</Button>
                                </p>
                                <p v-else-if="actingStatus === 'throttled'" role="alert" class="text-caption text-muted-foreground" data-testid="acting-search-throttled">
                                    Too many searches in a short time. Wait a moment, then keep typing.
                                </p>
                                <p v-else-if="actingStatus === 'tooLong'" class="text-caption text-muted-foreground" data-testid="acting-search-too-long">
                                    That is longer than any name. Search with at most {{ MAX_CHARS }} characters.
                                </p>
                                <p v-else-if="actingStatus === 'ready' && !actingResults.length" class="text-caption text-muted-foreground" data-testid="acting-search-empty">
                                    No serving trooper matches "{{ actingQuery.trim() }}".
                                </p>
                                <ul v-else-if="actingResults.length" class="max-h-40 overflow-y-auto text-compact">
                                    <li v-for="result in actingResults" :key="result.id">
                                        <button
                                            type="button"
                                            data-testid="acting-result"
                                            class="w-full rounded-sm px-1.5 py-1 text-left hover:bg-accent"
                                            :class="actingPick?.id === result.id && 'bg-accent font-medium'"
                                            @click="pickActing(result)"
                                        >
                                            {{ result.displayName }}
                                        </button>
                                    </li>
                                </ul>
                                <p v-if="actingStatus === 'ready' && actingMore && actingResults.length" class="text-caption text-muted-foreground" data-testid="acting-search-more">
                                    Showing the first {{ actingResults.length }}. Type more of the name to narrow it down.
                                </p>
                            </div>
                            <div class="mt-2 grid gap-1.5">
                                <Label for="acting-reason">Reason</Label>
                                <Input id="acting-reason" v-model="actingReason" data-testid="acting-reason" type="text" maxlength="500" placeholder="Who confirmed it" />
                            </div>
                            <p v-if="actingError" data-testid="acting-error" role="alert" class="mt-1.5 text-caption text-destructive">{{ actingError }}</p>
                            <div class="mt-2 flex gap-2">
                                <Button
                                    v-if="selectedUnit.acting_lead"
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    data-testid="acting-remove"
                                    :disabled="actingBusy || !actingReason.trim()"
                                    @click="removeActing"
                                    >Remove acting lead</Button
                                >
                                <Button
                                    v-else
                                    variant="primary"
                                    type="button"
                                    size="sm"
                                    data-testid="acting-assign"
                                    :disabled="actingBusy || !actingPick || !actingReason.trim()"
                                    @click="assignActing"
                                    >Make acting lead</Button
                                >
                            </div>
                        </section>
                    </template>
                </UnitLine>

                <UnitLine
                    v-if="selectedUnit.overseeable || selectedUnit.oversight || (selectedUnit.oversight_vacant && (selectedUnit.lead_standin || !selectedUnit.vacancy_label))"
                    v-model:open="lineOpen.oversight"
                    label="Oversight"
                    testid="oversight"
                    :editable="isAdmin && !!selectedUnit.overseeable"
                >
                    <span data-testid="detail-oversight">
                        <template v-if="selectedUnit.oversight"
                            ><RankInsignia :rank="selectedUnit.oversight.rank ?? null" class="mr-1" />{{ selectedUnit.oversight.displayName }}<template v-if="!selectedUnit.oversight.serving"> (not serving)</template></template>
                        <span v-else class="text-warning">Vacant</span>
                    </span>
                    <template #editor>
                        <section data-testid="oversight" aria-label="Oversight" class="max-w-[480px]">
                            <p class="text-caption text-muted-foreground">The officer who oversees this unit.</p>
                            <p v-if="selectedUnit.oversight" data-testid="oversight-current" class="mt-2 text-compact">
                                {{ selectedUnit.oversight.displayName }}<template v-if="!selectedUnit.oversight.serving"> (not serving)</template>
                            </p>
                            <div class="mt-2 grid gap-1.5">
                                <Label for="oversight-search">{{ selectedUnit.oversight ? 'Change to' : 'Trooper' }}</Label>
                                <Input
                                    id="oversight-search"
                                    v-model="oversightQuery"
                                    data-testid="oversight-search"
                                    type="text"
                                    autocomplete="off"
                                    spellcheck="false"
                                    :maxlength="MAX_CHARS"
                                    placeholder="Search by username"
                                    @input="oversightPick = null"
                                />
                                <p v-if="oversightStatus === 'loading'" class="text-caption text-muted-foreground" aria-busy="true" data-testid="oversight-search-loading">Searching</p>
                                <p v-else-if="oversightStatus === 'error'" role="alert" class="text-caption text-destructive" data-testid="oversight-search-error">
                                    The search did not load.
                                    <Button type="button" variant="link" size="sm" class="h-auto p-0 text-caption" data-testid="oversight-search-retry" @click="retryOversight">Try again</Button>
                                </p>
                                <p v-else-if="oversightStatus === 'throttled'" role="alert" class="text-caption text-muted-foreground" data-testid="oversight-search-throttled">
                                    Too many searches in a short time. Wait a moment, then keep typing.
                                </p>
                                <p v-else-if="oversightStatus === 'tooLong'" class="text-caption text-muted-foreground" data-testid="oversight-search-too-long">
                                    That is longer than any name. Search with at most {{ MAX_CHARS }} characters.
                                </p>
                                <p v-else-if="oversightStatus === 'ready' && !oversightResults.length" class="text-caption text-muted-foreground" data-testid="oversight-search-empty">
                                    No serving trooper matches "{{ oversightQuery.trim() }}".
                                </p>
                                <ul v-else-if="oversightResults.length" class="max-h-40 overflow-y-auto text-compact">
                                    <li v-for="result in oversightResults" :key="result.id">
                                        <button
                                            type="button"
                                            data-testid="oversight-result"
                                            class="w-full rounded-sm px-1.5 py-1 text-left hover:bg-accent"
                                            :class="oversightPick?.id === result.id && 'bg-accent font-medium'"
                                            @click="pickOversight(result)"
                                        >
                                            {{ result.displayName }}
                                        </button>
                                    </li>
                                </ul>
                                <p v-if="oversightStatus === 'ready' && oversightMore && oversightResults.length" class="text-caption text-muted-foreground" data-testid="oversight-search-more">
                                    Showing the first {{ oversightResults.length }}. Type more of the name to narrow it down.
                                </p>
                            </div>
                            <div class="mt-2 grid gap-1.5">
                                <Label for="oversight-reason">Reason</Label>
                                <Input id="oversight-reason" v-model="oversightReason" data-testid="oversight-reason" type="text" maxlength="500" placeholder="Who confirmed it" />
                            </div>
                            <p v-if="oversightError" data-testid="oversight-error" role="alert" class="mt-1.5 text-caption text-destructive">{{ oversightError }}</p>
                            <div class="mt-2 flex gap-2">
                                <Button
                                    variant="primary"
                                    type="button"
                                    size="sm"
                                    data-testid="oversight-set"
                                    :disabled="oversightBusy || !oversightPick || !oversightReason.trim()"
                                    @click="setOversight"
                                    >Set overseer</Button
                                >
                                <Button
                                    v-if="selectedUnit.oversight"
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    data-testid="oversight-clear"
                                    :disabled="oversightBusy || !oversightReason.trim()"
                                    @click="clearOversight"
                                    >Clear overseer</Button
                                >
                            </div>
                        </section>
                    </template>
                </UnitLine>

                <UnitLine v-model:open="lineOpen.game" label="Game" testid="game" :editable="!!selectedUnit.can_set_game">
                    <span v-if="selectedUnit.game" data-testid="detail-game"
                        >{{ selectedUnit.game.name }}<template v-if="selectedUnit.game.retired"> (retired)</template
                        ><template v-if="selectedUnit.game.from">, from {{ unitNameByCallsign(selectedUnit.game.from) }}</template></span
                    >
                    <span v-else class="text-muted-foreground">None</span>
                    <template #editor>
                        <form v-if="selectedUnit.sets_game" data-testid="game-form" class="flex max-w-[480px] items-end gap-2" @submit.prevent="submitGame">
                            <div class="grid flex-1 gap-1.5">
                                <Label for="edit-game">Game</Label>
                                <NativeSelect id="edit-game" v-model="gameForm.game_id" data-testid="edit-game" :aria-invalid="!!gameForm.errors.game_id">
                                    <option :value="null">{{ inheritLabel }}</option>
                                    <option v-for="game in gameOptions" :key="game.id" :value="game.id">
                                        {{ game.name }}<template v-if="game.retired"> (retired)</template>
                                    </option>
                                </NativeSelect>
                                <p v-if="gameForm.errors.game_id" class="text-caption text-destructive" data-testid="edit-error-game">{{ gameForm.errors.game_id }}</p>
                            </div>
                            <Button type="submit" size="sm" variant="secondary" data-testid="save-game" :disabled="gameForm.processing">Save game</Button>
                        </form>
                        <!-- Under a unit with a game, the game is that unit's: shown locked. A game set here before stays until cleared. -->
                        <div v-else data-testid="game-locked" class="grid max-w-[480px] gap-1.5">
                            <Label for="edit-game">Game</Label>
                            <div class="flex items-end gap-2">
                                <NativeSelect id="edit-game" :model-value="selectedUnit.game_id" data-testid="edit-game" disabled class="flex-1">
                                    <option :value="selectedUnit.game_id">
                                        <template v-if="selectedUnit.game"
                                            >{{ selectedUnit.game.name }}<template v-if="selectedUnit.game.retired"> (retired)</template
                                            ><template v-if="selectedUnit.game.from"> (from {{ selectedUnit.game.from }})</template></template
                                        ><template v-else>None</template>
                                    </option>
                                </NativeSelect>
                                <Button
                                    v-if="selectedUnit.game_id !== null"
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    data-testid="clear-game"
                                    :disabled="gameForm.processing"
                                    @click="clearGame"
                                    >Clear game</Button
                                >
                            </div>
                            <p class="text-caption text-muted-foreground">
                                <template v-if="selectedUnit.game_id !== null">{{ selectedUnit.game_locked_by }} has a game too. Clear this one to play the game of {{ selectedUnit.game_locked_by }}.</template>
                                <template v-else>Set by {{ selectedUnit.game_locked_by }}. Clear the game there to pick one here.</template>
                            </p>
                            <p v-if="gameForm.errors.game_id" class="text-caption text-destructive" data-testid="edit-error-game">{{ gameForm.errors.game_id }}</p>
                        </div>
                    </template>
                </UnitLine>
            </div>

            <!-- Who is in this group: staff department, ELOA (with where each trooper was), Reservists, New Recruits. -->
            <section v-if="selectedMembers" data-testid="group-members" aria-label="Troopers in this group" class="border-t border-border px-6 py-4">
                <h3 class="font-semibold">{{ plural(selectedMembers.length, 'trooper') }}</h3>
                <ul class="mt-1.5 max-h-60 space-y-1 overflow-y-auto text-compact">
                    <li v-for="member in selectedMembers" :key="member.id" data-testid="group-member" class="flex flex-wrap items-baseline gap-x-2">
                        <span class="font-medium">{{ member.displayName }}</span>
                        <span v-if="member.billet" class="text-caption text-muted-foreground">{{ member.billet }}<template v-if="member.was">,</template></span>
                        <span v-if="member.was" data-testid="member-was" class="font-mono text-micro text-muted-foreground">was: {{ member.was }}</span>
                    </li>
                </ul>
            </section>

            <!-- A battalion's accountability: Admins and Regimental HQ staff set it here; its roster shows it. -->
            <div v-if="battalionAccountability[selectedUnit.id]" class="border-t border-border px-6 py-4">
                <AccountabilityPanel nested columns :accountability="battalionAccountability[selectedUnit.id]" :unit-id="selectedUnit.id" />
                <AccountabilityUnderBattalion
                    v-if="battalionAccountability[selectedUnit.id]?.units"
                    :units="battalionAccountability[selectedUnit.id].units"
                    :choices="battalionAccountability[selectedUnit.id].choices"
                />
            </div>

            <div v-if="billets" class="border-t border-border px-6 py-4">
                <UnitBillets
                    :unit-id="selectedUnit.id"
                    :unit-callsign="selectedUnit.callsign ?? null"
                    :billets="billets.byUnit[selectedUnit.id] ?? []"
                    :conflicts="billets.conflictsByUnit[selectedUnit.id] ?? []"
                    :catalog="billets.catalog"
                    :unit-options="unitOptions"
                />
            </div>

            <!-- A staff group goes under the regiment or another staff group, never under a holding group, and never
                 under an inactive unit, where it would vanish with it (the server refuses it too). -->
            <div
                v-if="isAdmin && !selectedUnit.inactive && (selectedUnit.type === 'regiment' || (selectedUnit.type === 'group' && selectedUnit.kind === 'staff'))"
                class="border-t border-border px-6 py-4"
            >
                <AddStaffGroup :parent="selectedUnit" />
            </div>
        </section>

        <div v-else class="rounded-md border border-dashed border-border px-6 py-10 text-center text-compact text-muted-foreground" data-testid="detail-empty">
            <p>Select a unit to see its details.</p>
            <Button v-if="canAdd" type="button" variant="secondary" size="sm" class="mt-3" data-testid="add-unit-open" @click="addOpen = true">
                <PhPlus aria-hidden="true" />{{ addButtonLabel }}
            </Button>
        </div>
    </div>

    <!-- Moving a unit (the picked dialog): where it goes, its callsign before and after, how a clash is settled, and what
         changes, before anything moves. The server works it all out again and refuses what is taken by then. -->
    <Dialog v-if="isAdmin && selectedUnit" :open="moveOpen" @update:open="(open) => !open && closeMove()">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-[560px]" data-testid="move-dialog">
            <DialogHeader>
                <DialogTitle>Move {{ selectedUnit.callsign ? `${selectedUnit.name} ${selectedUnit.callsign}` : selectedUnit.name }}</DialogTitle>
                <DialogDescription>From {{ parentOf(selectedUnit) ? withParent(parentOf(selectedUnit)) : 'the top of the tree' }}</DialogDescription>
            </DialogHeader>

            <div class="grid gap-1.5">
                <Label for="edit-parent" class="text-compact font-semibold">Move under</Label>
                <SearchSelect
                    id="edit-parent"
                    v-model="editForm.parent_id"
                    :options="editLegalParents.map((unit) => ({ value: unit.id, label: withParent(unit) }))"
                    placeholder="Choose a parent"
                    search-placeholder="Search units"
                    empty-text="No unit matches that search."
                    testid="edit-parent_id"
                    :invalid="!!editForm.errors.parent_id"
                />
            </div>

            <template v-if="movePlan">
                <p class="sr-only" data-testid="move-summary">
                    {{ selectedUnit.name }} moves from {{ movePlan?.oldParent?.name ?? 'its parent' }} to {{ moveParent?.name }}, so its callsign
                    changes<template v-if="movePlan?.below">, and so do those of the {{ movePlan.below === 1 ? 'unit' : `${movePlan.below} units` }} under it</template>.
                </p>
                <p v-if="moveRows[0]" class="flex flex-wrap items-center gap-2 rounded-md bg-muted px-3 py-2" data-testid="move-callsign">
                    <span class="font-mono">{{ moveRows[0].before.callsign }}</span><PhArrowRight class="size-4 text-muted-foreground" aria-hidden="true" /><span class="font-mono font-semibold">{{
                        moveRows[0].after.callsign ?? `pick a ${ordinalWord(moveRows[0].type)}`
                    }}</span>
                    <span class="ml-auto text-caption text-muted-foreground">{{ moveRows[0].after.name }}</span>
                </p>

                <div v-if="movePlan?.clash" class="space-y-3 text-compact" data-testid="move-clash">
                <fieldset class="space-y-2">
                    <legend class="mb-2 font-medium" data-testid="move-clash-message">
                        {{ moveParent?.name }} already has a {{ movePlan.clash.name }} ({{ movePlan.clash.callsign }}). Choose what happens:
                    </legend>
                    <p v-if="!clashRenumberable" class="text-caption text-muted-foreground" data-testid="move-clash-out-of-scope">
                        That {{ selectedUnit.type }} ({{ movePlan.clash.callsign }}) is outside your write scope, so you may not swap or renumber it.
                    </p>
                    <label v-if="clashRenumberable" class="flex items-start gap-2" :class="{ 'opacity-60': !movePlan.swap }">
                        <input
                            type="radio"
                            name="clash"
                            value="swap"
                            class="mt-1"
                            data-testid="clash-swap"
                            :disabled="!movePlan.swap"
                            :checked="editForm.clash === 'swap'"
                            @change="pickClash('swap')"
                        />
                        <span>
                            <span data-testid="clash-swap-label">Swap the two {{ selectedUnit.type }}s</span>
                            <span class="block text-caption text-muted-foreground">
                                The {{ movePlan.clash.name }} of {{ moveParent?.name }} takes the old place in {{ movePlan.oldParent?.name }}.
                            </span>
                            <span v-if="movePlan.swapBlocked" class="block text-caption text-muted-foreground" data-testid="clash-swap-blocked">{{
                                movePlan.swapBlocked
                            }}</span>
                        </span>
                    </label>
                    <label v-if="clashRenumberable" class="flex items-start gap-2">
                        <input
                            type="radio"
                            name="clash"
                            value="renumber_existing"
                            class="mt-1"
                            data-testid="clash-renumber-existing"
                            :checked="editForm.clash === 'renumber_existing'"
                            @change="pickClash('renumber_existing')"
                        />
                        <span data-testid="clash-renumber-existing-label">Renumber the {{ selectedUnit.type }} already in {{ moveParent?.name }}</span>
                    </label>
                    <label class="flex items-start gap-2">
                        <input
                            type="radio"
                            name="clash"
                            value="renumber_moved"
                            class="mt-1"
                            data-testid="clash-renumber-moved"
                            :checked="editForm.clash === 'renumber_moved'"
                            @change="pickClash('renumber_moved')"
                        />
                        <span data-testid="clash-renumber-moved-label">Give the moved {{ selectedUnit.type }} a different {{ ordinalWord(selectedUnit.type) }}</span>
                    </label>
                </fieldset>

                <div v-if="editForm.clash === 'renumber_existing' || editForm.clash === 'renumber_moved'" class="grid gap-1.5">
                    <Label for="clash-ordinal" data-testid="clash-ordinal-label">{{ ordinalLabel }}</Label>
                    <NativeSelect id="clash-ordinal" v-model="editForm.clash_ordinal" data-testid="clash-ordinal" :disabled="movePlan.options.length === 0">
                        <option value="" disabled>{{ movePlan.options.length ? 'Choose one' : 'None free' }}</option>
                        <option v-for="option in movePlan.options" :key="option.value" :value="option.value">
                            {{ option.name }}, {{ option.callsign }}
                        </option>
                    </NativeSelect>
                </div>
            </div>

            <section aria-labelledby="move-outcome-heading" aria-live="polite" class="text-compact" data-testid="move-outcome">
                <h3 id="move-outcome-heading" class="font-semibold">What changes</h3>
                <p v-if="movePlan?.clash && !editForm.clash" class="mt-1 text-muted-foreground" data-testid="move-outcome-pending">
                    Choose an option above to see what happens to the {{ selectedUnit.type }} already there.
                </p>
                <ul class="mt-1 list-disc space-y-1 pl-5">
                    <li v-if="selectedUnit.trooper_count" data-testid="move-troopers">
                        {{ plural(selectedUnit.trooper_count, 'trooper') }} {{ selectedUnit.trooper_count === 1 ? 'moves' : 'move' }} with it and show on {{ moveParent?.name }}’s roster from now on.
                    </li>
                    <li v-for="row in moveRows" :key="row.id" :data-testid="`move-row-${row.id}`">
                        <span data-testid="move-row-before">{{ row.before.name }}, {{ row.before.parent }} <span class="font-mono">{{ row.before.callsign }}</span></span>
                        <span class="text-muted-foreground"> becomes </span>
                        <span data-testid="move-row-after">{{ row.after.name }}, {{ row.after.parent }} <span class="font-mono">{{ row.after.callsign ?? `pick a ${ordinalWord(row.type)}` }}</span></span>.
                        <template v-if="row.below.length">
                            <button
                                type="button"
                                class="ml-1 text-muted-foreground underline underline-offset-2 hover:text-foreground"
                                :aria-expanded="!!belowOpen[row.id]"
                                :data-testid="`move-row-below-toggle-${row.id}`"
                                @click="belowOpen[row.id] = !belowOpen[row.id]"
                            >
                                {{ belowSummary(row) }}
                            </button>
                            <ul v-show="belowOpen[row.id]" class="mt-1 space-y-0.5 text-caption" :data-testid="`move-row-below-${row.id}`">
                                <li v-for="item in row.below" :key="item.id">
                                    {{ item.name }} <span class="font-mono">{{ item.from }}</span> →
                                    <span class="font-mono">{{ item.to ?? '?' }}</span>
                                </li>
                            </ul>
                        </template>
                    </li>
                </ul>
            </section>
            </template>

            <p v-if="editForm.errors.clash" class="text-caption text-destructive" data-testid="move-error-clash">{{ editForm.errors.clash }}</p>
            <p v-if="editForm.errors.clash_ordinal" class="text-caption text-destructive" data-testid="move-error-clash_ordinal">
                {{ editForm.errors.clash_ordinal }}
            </p>
            <p v-if="editForm.errors.parent_id" class="text-caption text-destructive" data-testid="move-error-parent_id">{{ editForm.errors.parent_id }}</p>

            <DialogFooter class="flex-row justify-end gap-2">
                <Button type="button" variant="ghost" data-testid="move-cancel" @click="closeMove">Cancel</Button>
                <Button variant="primary" type="button" data-testid="move-confirm" :disabled="editForm.processing || !movePlan || !moveReady" @click="saveEdit">Move unit</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- Add unit: its own dialog, apart from the unit's lines. -->
    <Dialog v-if="canAdd" :open="addOpen" @update:open="(open) => !open && !form.processing && closeAdd()">
        <DialogContent class="sm:max-w-md" data-testid="add-unit-dialog">
            <DialogHeader>
                <DialogTitle>Add a unit</DialogTitle>
                <DialogDescription>The name and callsign follow from the parent and the number you pick.</DialogDescription>
            </DialogHeader>
            <form data-testid="add-unit-form" class="space-y-4" @submit.prevent="submitAdd">
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-compact" data-testid="add-placement">
                    <dt class="text-muted-foreground">Echelon</dt>
                    <dd class="capitalize" data-testid="add-type">{{ form.type }}</dd>
                    <dt class="text-muted-foreground">Parent</dt>
                    <dd data-testid="add-parent">{{ addTarget.parent ? addTarget.parent.name : 'None, this is the root' }}</dd>
                </dl>
                <p v-if="form.errors.type" class="text-caption text-destructive" data-testid="error-type">{{ form.errors.type }}</p>
                <p v-if="form.errors.parent_id" class="text-caption text-destructive" data-testid="error-parent_id">{{ form.errors.parent_id }}</p>

                <div v-if="form.type !== 'regiment'" class="grid gap-1.5">
                    <Label for="add-ordinal" class="capitalize">{{ form.type }}</Label>
                    <NativeSelect
                        id="add-ordinal"
                        v-model="form.ordinal"
                        data-testid="add-ordinal"
                        :disabled="addOptions.length === 0"
                        :aria-invalid="!!form.errors.ordinal"
                    >
                        <option value="" disabled>{{ addOptions.length ? `Choose a ${form.type}` : 'None free' }}</option>
                        <option v-for="option in addOptions" :key="option.value" :value="option.value">{{ option.name }}</option>
                    </NativeSelect>
                    <p v-if="addOptions.length === 0" class="text-caption text-muted-foreground" data-testid="add-ordinal-none">
                        {{ addTarget.parent?.callsign ? `Every ${form.type} this parent can hold is already there.` : 'The parent has no callsign to build on. Give it one first.' }}
                    </p>
                    <p v-if="form.errors.ordinal" class="text-caption text-destructive" data-testid="error-ordinal">{{ form.errors.ordinal }}</p>
                </div>

                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 rounded-md bg-muted/50 px-3 py-2 text-compact" data-testid="add-result">
                    <dt class="text-muted-foreground">Name</dt>
                    <dd data-testid="add-name">{{ addPreview?.name ?? 'Pick one above' }}</dd>
                    <dt class="text-muted-foreground">Callsign</dt>
                    <dd class="font-mono" data-testid="add-callsign">{{ addPreview?.callsign ?? '' }}</dd>
                </dl>

                <DialogFooter class="flex-row justify-end gap-2">
                    <Button type="button" variant="ghost" data-testid="add-unit-cancel" @click="closeAdd">Cancel</Button>
                    <Button variant="primary" type="submit" data-testid="add-unit-save" :disabled="form.processing || !addReady">Add unit</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ReasonDialog
        :open="activating !== null"
        :title="activating?.deactivated_at ? `Reactivate ${activating?.name}?` : `Deactivate ${activating?.name ?? 'this unit'}?`"
        :description="activateDescription"
        :confirm-label="activating?.deactivated_at ? 'Reactivate' : 'Deactivate'"
        :pending-label="activating?.deactivated_at ? 'Reactivating' : 'Deactivating'"
        :require-reason="false"
        optional-reason
        :processing="activateProcessing"
        :error="activateError"
        testid="activate-dialog"
        @update:open="(open) => !open && !activateProcessing && (activating = null)"
        @confirm="confirmActivate"
    />

    <ReasonDialog
        :open="deleting !== null"
        :title="`Delete ${deleting?.name ?? 'this unit'}?`"
        description="This cannot be undone. A unit with troopers, reports or anything else attached cannot be deleted."
        confirm-label="Delete unit"
        pending-label="Deleting"
        :require-reason="false"
        destructive
        :processing="deleteProcessing"
        :error="deleteError"
        testid="delete-dialog"
        @update:open="(open) => !open && closeDelete()"
        @confirm="confirmDelete"
    />
</template>
