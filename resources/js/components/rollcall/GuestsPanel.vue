<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { PhBroadcast, PhCircleNotch, PhUserPlus, PhUsers, PhX } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { rankStatus } from '@/lib/roster';
import { DEBOUNCE_MS, MAX_CHARS, MIN_CHARS } from '@/composables/useTrooperSearch';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { postJson, reloadPage, sessionEnded } from '@/lib/postJson';

// The practice step's "Guests" area (JSAM evidence, decided 2026-10-23): troopers from other sections who attended
// this section's practice, as the leader adds them by hand (the game server records guests again once practices have
// set times; its older sightings still show, marked as such). A hand-added guest gets an automatic makeup on their own
// section's rollcall; only a hand-added one can be undone. The server decides who may add (the section's write
// scope), finds the guests (outside the leader's scope, name, rank and section only) and refuses a locked or confirmed
// week; this only shows its answers. Staff who said they attended are listed too, as a staff guest
// when the section is under their own platoon or company and as a guest otherwise. They are shown only: they never count
// here, and nobody removes them from this list.
const props = defineProps({
    sectionId: { type: Number, required: true },
    // The practice's week (`YYYY-MM-DD`).
    week: { type: String, required: true },
    // `[{ trooperId, name, displayName, rank, section, source: 'capture' | 'manual' | 'staff', recordedBy, makeupMissing, staffGuest }]`.
    // `makeupMissing` is set on a hand-added guest whose automatic makeup is missing, for "Retry makeup". `staffGuest`
    // marks a staff entry from the section's own platoon or company.
    guests: { type: Array, default: () => [] },
    editable: { type: Boolean, default: true },
    // Why nothing here can be changed (a preview, a staff grant, a locked or confirmed week), shown with the controls.
    disabledReason: { type: String, default: null },
});

const list = ref([...props.guests]);
watch(
    () => props.guests,
    (guests) => (list.value = [...guests]),
);

const MAKEUP_ADDED = {
    marked: 'Their own section\'s roll call shows Make-up complete for this week.',
    kept: 'Their own roll call already had a mark for this week, so it stayed.',
    locked: 'Their own section\'s week is locked, so no make-up was recorded there.',
    pending: 'Their own section\'s roll call gets Make-up complete once this practice is over.',
    staff: 'HQ staff have no roll call of their own, so no make-up is needed. Their staff report is still theirs to send.',
    none: 'They have no section roll call this week, so no make-up is needed.',
};
const MAKEUP_REMOVED = {
    withdrawn: 'The Make-up complete it put on their own roll call was taken back.',
    kept: 'Their own roll call mark stays as it is.',
    locked: 'Their own section\'s week is locked, so its mark stays.',
};

// The picker: closed until "Add guest", then a username search with a pause before each request, as the shell's.
const adding = ref(false);
const query = ref('');
const status = ref('idle'); // idle | loading | ready | error | throttled | tooLong
const results = ref([]);
const more = ref(false);
const busy = ref(null); // the trooper id being added or removed
let timer = null;
let controller = null;
let latest = 0;

// Characters as the server counts them (`mb_strlen`, one per code point), not as `String.length` does (UTF-16 units),
// so the picker sends exactly the searches the server accepts, as the shell's search does.
const charCount = (text) => [...text].length;

function clearResults(next) {
    results.value = [];
    more.value = false;
    status.value = next;
}

function cancel() {
    clearTimeout(timer);
    controller?.abort();
    controller = null;
}
onBeforeUnmount(cancel);

async function search(q) {
    const id = ++latest;
    controller = new AbortController();
    try {
        const response = await fetch(`/rollcall/${props.sectionId}/guests/search?q=${encodeURIComponent(q)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: controller.signal,
        });
        if (id !== latest) return;
        if (sessionEnded(response.status)) {
            reloadPage();
            return;
        }
        if (response.status === 429) {
            status.value = 'throttled';
            return;
        }
        // The server's length check (2 to 64 characters) is not a broken connection. Only a search counted in range is
        // sent, so a refusal means the server counted more (a space PHP's trim keeps): say too long.
        if (response.status === 422) {
            clearResults(charCount(q) < MIN_CHARS ? 'idle' : 'tooLong');
            return;
        }
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const body = await response.json();
        if (id !== latest) return;
        const listed = new Set(list.value.map((guest) => guest.trooperId));
        results.value = body.troopers.map((trooper) => ({ ...trooper, listed: listed.has(trooper.id) }));
        more.value = body.more;
        status.value = 'ready';
    } catch (error) {
        if (error?.name === 'AbortError' || id !== latest) return;
        status.value = 'error';
    }
}

watch(query, (value) => {
    cancel();
    const q = value.trim();
    const length = charCount(q);
    if (length < MIN_CHARS || length > MAX_CHARS) {
        latest++;
        clearResults(length > MAX_CHARS ? 'tooLong' : 'idle');
        return;
    }
    status.value = 'loading';
    timer = setTimeout(() => search(q), DEBOUNCE_MS);
});

function closePicker() {
    cancel();
    adding.value = false;
    query.value = '';
}

const label = (guest) => guest.displayName ?? guest.name;

async function add(trooper) {
    if (!props.editable || busy.value !== null || trooper.listed) return;
    busy.value = trooper.id;
    try {
        const result = await postJson(`/rollcall/${props.sectionId}/guests`, { week: props.week, trooper_id: trooper.id }).catch(unreachable);
        if (!result.ok) {
            toast.error(`Could not add ${trooper.name}`, { description: messageFor(result) });
            return;
        }
        const guest = result.data.guest;
        list.value = [...list.value.filter((g) => g.trooperId !== guest.trooperId), guest].sort((a, b) => (a.name ?? '').localeCompare(b.name ?? '', undefined, { sensitivity: 'base' }));
        toast.success(`Added ${label(guest)} as a ${guest.staffGuest ? 'staff guest' : 'guest'}`,{ description: MAKEUP_ADDED[result.data.makeup] ?? MAKEUP_ADDED.marked });
        closePicker();
    } finally {
        busy.value = null;
    }
}

// A hand-added guest whose makeup step failed after the entry was saved: adding them again is the server's retry (no
// second entry, the same audited makeup path). The answer says whether a makeup is still missing.
async function retry(guest) {
    if (!props.editable || busy.value !== null || guest.source !== 'manual' || !guest.makeupMissing) return;
    busy.value = guest.trooperId;
    try {
        const result = await postJson(`/rollcall/${props.sectionId}/guests`, { week: props.week, trooper_id: guest.trooperId }).catch(unreachable);
        if (!result.ok) {
            toast.error(`Could not retry the make-up for ${label(guest)}`, { description: messageFor(result) });
            return;
        }
        const updated = result.data.guest;
        list.value = list.value.map((g) => (g.trooperId === updated.trooperId ? updated : g));
        if (result.data.makeup === 'marked') toast.success(`Make-up recorded for ${label(updated)}`, { description: MAKEUP_ADDED.marked });
        else toast.warning(`No make-up recorded for ${label(updated)}`, { description: MAKEUP_ADDED[result.data.makeup] ?? MAKEUP_ADDED.kept });
    } finally {
        busy.value = null;
    }
}

async function undo(guest) {
    if (!props.editable || busy.value !== null || guest.source !== 'manual') return;
    busy.value = guest.trooperId;
    try {
        const result = await postJson(`/rollcall/${props.sectionId}/guests/remove`, { week: props.week, trooper_id: guest.trooperId }).catch(unreachable);
        if (!result.ok) {
            toast.error(`Could not remove ${label(guest)}`, { description: messageFor(result) });
            return;
        }
        list.value = list.value.filter((g) => g.trooperId !== guest.trooperId);
        toast.success(`Removed ${label(guest)}`, { description: MAKEUP_REMOVED[result.data.makeup] ?? MAKEUP_REMOVED.kept });
    } finally {
        busy.value = null;
    }
}
</script>

<template>
    <Card class="mt-5 gap-0 overflow-hidden py-0 text-[13px]" data-testid="guests-panel" aria-labelledby="guests-title">
        <div class="flex flex-wrap items-start gap-x-3 gap-y-2 border-b border-border px-4 py-3">
            <!-- basis-72: on a phone the explanation takes the whole line and Add guest wraps under it, rather than the
                 text running as a narrow block beside the button (13DEC26). -->
            <div class="min-w-0 flex-1 basis-72">
                <h3 id="guests-title" class="flex items-center gap-2 text-sm font-semibold">
                    <PhUsers class="size-4 text-muted-foreground" aria-hidden="true" />Guests at this practice
                    <span class="text-xs font-normal text-muted-foreground tabular-nums">{{ list.length }}</span>
                </h3>
                <p class="mt-0.5 max-w-[62ch] text-xs text-muted-foreground">
                    Add anyone from outside this section who attended. A trooper from another section counts as Make-up complete on their own roll call. The
                    game server does not add guests yet; it will once practices have set times. Staff who attended are listed from their
                    own entries and never count here.{{
                        disabledReason ? ` ${disabledReason}.` : ''
                    }}
                </p>
            </div>
            <Button
                v-if="!adding"
                variant="secondary"
                size="sm"
                data-testid="guest-add"
                :disabled="!editable"
                :title="disabledReason ?? undefined"
                @click="adding = true"
            >
                <PhUserPlus />Add guest
            </Button>
        </div>

        <div v-if="adding && editable" class="border-b border-border px-4 py-3" data-testid="guest-picker">
            <div class="flex items-center gap-2">
                <Input
                    v-model="query"
                    autofocus
                    autocomplete="off"
                    spellcheck="false"
                    :maxlength="MAX_CHARS"
                    placeholder="Find a trooper by name"
                    aria-label="Find a guest by name"
                    data-testid="guest-search"
                />
                <Button variant="ghost" size="icon-sm" aria-label="Close the guest search" @click="closePicker"><PhX /></Button>
            </div>
            <p v-if="status === 'idle'" class="mt-2 text-xs text-muted-foreground">Type at least {{ MIN_CHARS }} letters of a name.</p>
            <p v-else-if="status === 'loading'" class="mt-2 inline-flex items-center gap-1.5 text-xs text-muted-foreground" aria-busy="true">
                <PhCircleNotch class="size-3.5 animate-spin" aria-hidden="true" />Searching
            </p>
            <p v-else-if="status === 'error'" role="alert" class="mt-2 text-xs text-destructive" data-testid="guest-search-error">
                The search did not load. Check your connection, then type again.
            </p>
            <p v-else-if="status === 'tooLong'" class="mt-2 text-xs text-muted-foreground" data-testid="guest-search-too-long">
                That is longer than any name. Search with at most {{ MAX_CHARS }} characters.
            </p>
            <p v-else-if="status === 'throttled'" role="alert" class="mt-2 text-xs text-muted-foreground">Too many searches in a short time. Wait a moment, then keep typing.</p>
            <p v-else-if="!results.length" class="mt-2 text-xs text-muted-foreground" data-testid="guest-search-empty">
                No trooper outside this section matches "{{ query.trim() }}".
            </p>
            <ul v-else class="mt-2 divide-y divide-border rounded-md border border-border" data-testid="guest-results">
                <li v-for="trooper in results" :key="trooper.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-2.5 px-2.5 py-2 text-left hover:bg-accent/70 disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="busy !== null || trooper.listed"
                        :data-testid="`guest-result-${trooper.id}`"
                        @click="add(trooper)"
                    >
                        <StatusLabel v-bind="rankStatus(trooper.rank)" class="w-12 justify-center tabular-nums">{{ trooper.rank || '?' }}</StatusLabel>
                        <span class="min-w-0 truncate font-medium">{{ trooper.name }}</span>
                        <span class="ml-auto shrink-0 font-mono text-xs text-muted-foreground">
                            <template v-if="trooper.listed">Already listed</template>
                            <template v-else>{{ trooper.section ?? 'No section' }}<template v-if="trooper.serving === false"> · not serving</template></template>
                        </span>
                        <PhCircleNotch v-if="busy === trooper.id" class="size-3.5 animate-spin" aria-hidden="true" />
                    </button>
                </li>
            </ul>
            <p v-if="status === 'ready' && more" class="mt-1.5 text-xs text-muted-foreground">Showing the first {{ results.length }}. Type more of the name to narrow it down.</p>
        </div>

        <ul v-if="list.length" class="divide-y divide-border" data-testid="guest-list">
            <li v-for="guest in list" :key="guest.trooperId" class="flex flex-wrap items-center gap-x-2.5 gap-y-1 px-4 py-2.5" :data-testid="`guest-${guest.trooperId}`">
                <StatusLabel v-bind="rankStatus(guest.rank)" class="w-12 justify-center tabular-nums">{{ guest.rank || '?' }}</StatusLabel>
                <span class="min-w-0 truncate font-medium">{{ guest.name }}</span>
                <span class="font-mono text-xs text-muted-foreground">{{ guest.section ?? 'No section' }}</span>
                <Badge v-if="guest.source === 'capture'" variant="neutral" class="font-normal" data-testid="guest-source">
                    <PhBroadcast aria-hidden="true" />Seen on the game server
                </Badge>
                <template v-else-if="guest.source === 'staff'">
                    <Badge variant="neutral" class="font-normal" data-testid="guest-source">{{ guest.staffGuest ? 'Staff guest' : 'Guest' }}</Badge>
                    <span class="text-xs text-muted-foreground" data-testid="guest-staff-note">Staff, not counted here</span>
                </template>
                <template v-else>
                    <Badge v-if="guest.staffGuest" variant="neutral" class="font-normal" data-testid="guest-staff-guest">Staff guest</Badge>
                    <Badge variant="neutral" class="font-normal" data-testid="guest-source">
                        <template v-if="guest.recordedBy">Added by {{ guest.recordedBy }}</template><template v-else>Added by hand</template>
                    </Badge>
                </template>
                <span v-if="guest.source === 'manual' && guest.makeupMissing" class="text-xs text-muted-foreground" data-testid="guest-makeup-missing">
                    No make-up on their own roll call yet
                </span>
                <Button
                    v-if="guest.source === 'manual' && guest.makeupMissing && editable"
                    variant="secondary"
                    size="xs"
                    class="ml-auto"
                    data-testid="guest-retry"
                    :disabled="busy !== null"
                    :aria-label="`Retry the make-up for ${guest.name}`"
                    @click="retry(guest)"
                >
                    <PhCircleNotch v-if="busy === guest.trooperId" class="animate-spin" aria-hidden="true" />Retry make-up
                </Button>
                <Button
                    v-if="guest.source === 'manual' && editable"
                    variant="secondary"
                    size="xs"
                    :class="guest.makeupMissing ? '' : 'ml-auto'"
                    data-testid="guest-undo"
                    :disabled="busy !== null"
                    :aria-label="`Undo adding ${guest.name}`"
                    @click="undo(guest)"
                >
                    <PhCircleNotch v-if="busy === guest.trooperId" class="animate-spin" aria-hidden="true" />Undo
                </Button>
            </li>
        </ul>
        <p v-else class="px-4 py-3 text-xs text-muted-foreground" data-testid="guest-empty">No guests recorded for this practice.</p>
    </Card>
</template>
