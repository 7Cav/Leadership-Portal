<script setup>
import { computed, nextTick, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { PhCheckCircle } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import EmptyState from '@/components/EmptyState.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import GridToolbar from '@/components/patterns/GridToolbar.vue';
import RecordFlyout from '@/components/patterns/RecordFlyout.vue';

// The roster's Unplaced view (Story 10.7, rework/epic2 Variant A "Unplaced · placing a trooper"): the troopers the sync
// could not place (2.6), each with "Place…", which opens the record flyout to place them by hand (2.7). It moved here from
// Org structure. Admin only: the server sends `unplaced` to an Admin and null to everyone else, and refuses the write
// to anyone but an Admin. Since 2026-10-24 any unit takes a trooper, not only a section.
const props = defineProps({
    // `{ rows: [{ id, cav_id, username, rank, mos, billet, position_id }], total, units: [{ id, label }] }`.
    unplaced: { type: Object, required: true },
});

const search = ref('');
const rows = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.unplaced.rows;

    return props.unplaced.rows.filter((trooper) => [trooper.username, trooper.rank, trooper.billet, String(trooper.cav_id)].filter(Boolean).some((field) => field.toLowerCase().includes(q)));
});
const capped = computed(() => props.unplaced.total > props.unplaced.rows.length);

const name = (trooper) => [trooper.rank, trooper.username ?? `Unknown (Cav #${trooper.cav_id})`].filter(Boolean).join(' ');
// What the Cav roster says about the trooper, and why that put them nowhere: the sync places by billet, so a trooper
// with no billet has nothing to place by, and a billet no unit is mapped to has nowhere to go.
const position = (trooper) => trooper.billet ?? (trooper.position_id !== null ? `Billet not mapped (position ${trooper.position_id})` : 'No billet on record');
function why(trooper) {
    if (trooper.billet === null && trooper.position_id === null) return 'The Cav roster gives no billet';
    if (trooper.billet === null) return 'The Cav position is not mapped to a unit';

    return 'No unit is mapped to this billet';
}

// ── Placement flyout ────────────────────────────────────────────────────────────────────────────────────────────
const placing = ref(null);
const open = computed({
    get: () => placing.value !== null,
    set: (value) => {
        if (!value) placing.value = null;
    },
});
const unitId = ref(null);
const reason = ref('');
const error = ref(null);
const saving = ref(false);
const options = computed(() => props.unplaced.units.map((unit) => ({ value: unit.id, label: unit.label })));

function place(trooper) {
    placing.value = trooper;
    unitId.value = null;
    reason.value = '';
    error.value = null;
}

function submit() {
    const trooper = placing.value;
    error.value = null;
    saving.value = true;
    router.post(
        `/settings/org-structure/troopers/${trooper.id}/placement`,
        { section_id: unitId.value, reason: reason.value.trim() },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                placing.value = null;
                toast.success(`${name(trooper)} placed`);
                nextTick(() => document.querySelector('[data-testid="roster-unplaced"]')?.focus());
            },
            // A 403 or an expired session is an HTTP exception, not a validation error: say so here instead of Inertia's
            // raw error dialog (returning false).
            onHttpException: (response) => {
                error.value =
                    response.status === 403
                        ? 'Only an Admin can place a trooper.'
                        : response.status === 419
                          ? 'Your session expired; reload the page and try again.'
                          : `The placement failed (error ${response.status}). Try again.`;

                return false;
            },
            onError: (errors) => {
                error.value = errors.placement ?? errors.section_id ?? errors.reason ?? Object.values(errors)[0] ?? 'The placement failed. Reload the page and try again.';
            },
            onFinish: () => (saving.value = false),
        },
    );
}
</script>

<template>
    <section class="overflow-clip rounded-md border border-border bg-card" aria-label="Unplaced troopers" tabindex="-1" data-testid="roster-unplaced">
        <GridToolbar v-if="unplaced.rows.length" v-model:search="search" placeholder="Search unplaced troopers" />

        <EmptyState v-if="!unplaced.rows.length" :icon="PhCheckCircle" title="All synced troopers are placed" class="py-14" data-testid="unplaced-none">
            Anyone the roster sync cannot place shows up here.
        </EmptyState>

        <template v-else>
            <div class="overflow-x-auto">
                <table class="w-full text-body">
                    <thead>
                        <tr class="border-b border-border text-left text-caption text-muted-foreground">
                            <th scope="col" class="h-9 px-3 font-medium">Trooper</th>
                            <th scope="col" class="h-9 px-3 font-medium">Position on the Cav roster</th>
                            <th scope="col" class="h-9 px-3 font-medium">Why it was not placed</th>
                            <th scope="col" class="h-9 px-3"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="trooper in rows" :key="trooper.id" class="border-b border-border/60 last:border-0" :class="placing?.id === trooper.id && 'bg-muted'" data-testid="unplaced-trooper">
                            <td class="px-3 py-2">
                                <span class="font-semibold">{{ name(trooper) }}</span>
                                <span class="block text-caption text-muted-foreground">Cav ID {{ trooper.cav_id }}</span>
                            </td>
                            <td class="px-3 py-2"><span v-if="trooper.mos" class="font-mono text-compact text-muted-foreground">{{ trooper.mos }} · </span>{{ position(trooper) }}</td>
                            <td class="px-3 py-2 text-muted-foreground">{{ why(trooper) }}</td>
                            <td class="px-3 py-2 text-right">
                                <Button variant="secondary" size="sm" :disabled="!options.length" :title="options.length ? undefined : 'There are no units to place into yet'" data-testid="assign-trooper" @click="place(trooper)">
                                    Place…
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td colspan="4" class="px-3 py-8 text-center text-muted-foreground" data-testid="unplaced-no-match">
                                <!-- Only the first rows are sent, so the search cannot say a trooper further down is not there. -->
                                <template v-if="capped">None of the first {{ unplaced.rows.length }} of {{ unplaced.total }} unplaced troopers matches "{{ search.trim() }}". Place some to bring the rest in.</template>
                                <template v-else>No unplaced trooper matches "{{ search.trim() }}".</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="capped" class="border-t border-border px-4 py-2.5 text-caption text-muted-foreground tabular-nums" data-testid="unplaced-capped">
                Showing the first {{ unplaced.rows.length }} of {{ unplaced.total }}.
            </p>
        </template>

        <RecordFlyout v-model:open="open" kind="Place in a unit" :title="placing ? name(placing) : ''">
            <form v-if="placing" id="place-form" class="space-y-5" data-testid="assign-form" @submit.prevent="submit">
                <dl class="space-y-3 text-body">
                    <div>
                        <dt class="text-caption text-muted-foreground">Cav roster says</dt>
                        <dd><span v-if="placing.mos" class="font-mono text-compact">{{ placing.mos }} · </span>{{ position(placing) }}</dd>
                    </div>
                    <div>
                        <dt class="text-caption text-muted-foreground">Why it was not placed</dt>
                        <dd>{{ why(placing) }}</dd>
                    </div>
                </dl>
                <!-- A long unit name truncates in the field rather than widening the flyout. -->
                <div class="grid grid-cols-[minmax(0,1fr)] gap-1.5">
                    <Label for="place-unit">Unit</Label>
                    <SearchSelect
                        id="place-unit"
                        v-model="unitId"
                        :options="options"
                        placeholder="Select a unit"
                        search-placeholder="Search units"
                        empty-text="No unit matches that search."
                        testid="assign-section"
                        content-class="w-96 max-w-[calc(100vw-2rem)]"
                    />
                </div>
                <div class="grid gap-1.5">
                    <Label for="place-reason">Reason <span class="font-normal text-muted-foreground">(required)</span></Label>
                    <Textarea id="place-reason" v-model="reason" maxlength="500" rows="3" placeholder="Why this unit, such as who confirmed it" data-testid="assign-reason" />
                    <span class="text-caption text-muted-foreground">Kept in the audit log with your name.</span>
                </div>
                <p class="rounded-md bg-muted px-3 py-2.5 text-caption text-muted-foreground">
                    This placement stays when the roster syncs. Once the Cav roster gives {{ name(placing) }} a section that exists, that one wins and this placement is cleared.
                </p>
                <p v-if="error" role="alert" class="text-compact text-destructive" data-testid="assign-error">{{ error }}</p>
            </form>
            <template #footer>
                <Button variant="ghost" data-testid="assign-cancel" @click="open = false">Cancel</Button>
                <Button variant="primary" type="submit" form="place-form" :disabled="saving || unitId === null || !reason.trim()" data-testid="assign-submit">{{ saving ? 'Placing' : 'Place trooper' }}</Button>
            </template>
        </RecordFlyout>
    </section>
</template>
