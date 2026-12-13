<script setup>
import { computed, ref, watch } from 'vue';
import { PhWarning } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import ReasonDialog from '@/components/ReasonDialog.vue';
import BilletAssignForm from './BilletAssignForm.vue';
import { conflictHeading, joinAnd, otherUnitsLabel, placementUnits, postBillet, sameNameSentence, shortBilletTitle, sourceLabel } from '@/lib/billets';

// The selected unit's billets on Org structure, for an Admin (2026-11-13): every billet whose holders land in this
// unit, how many hold it now, and why (a rule, an Admin's placement, or the unit it commands). An Admin adds a billet
// to the unit, moves one elsewhere or removes their own placement; a rule's placement is shown but follows the Cav. A
// billet in two units at once is warned about here, on every unit involved; what to do about it sits on the card at the
// top of the page. One an Admin marked fine reads "Also in DCOS2 · marked fine" instead, with Flag again.
const props = defineProps({
    unitId: { type: Number, required: true },
    // The unit's callsign, dropped from billet names that repeat it ("Trooper 1/1/A/1-7" reads "Trooper" here).
    unitCallsign: { type: String, default: null },
    billets: { type: Array, default: () => [] },
    conflicts: { type: Array, default: () => [] },
    // Every billet the Cav lists, `{ positionId, title, group, unitId }`, for Add billet.
    catalog: { type: Array, default: () => [] },
    // `{ value, label }` for every unit, for Move.
    unitOptions: { type: Array, default: () => [] },
});

const moving = ref(null);
const adding = ref(false);
const removing = ref(null);
const removeError = ref(null);
const removeProcessing = ref(false);
const confirming = ref(null);
const undoing = ref(null);
const undoError = ref(null);
const undoProcessing = ref(false);

const activeConflicts = computed(() => props.conflicts.filter((conflict) => !conflict.acknowledged));
const acknowledgedConflicts = computed(() => props.conflicts.filter((conflict) => conflict.acknowledged));

// A fresh state for every unit selected.
watch(
    () => props.unitId,
    () => {
        moving.value = null;
        adding.value = false;
    },
);

const otherUnits = computed(() => props.unitOptions.filter((option) => option.value !== props.unitId));
const addOptions = computed(() =>
    props.catalog
        .filter((billet) => billet.unitId !== props.unitId)
        .map((billet) => ({ value: billet.positionId, label: billet.group ? `${billet.title} (${billet.group})` : billet.title })),
);

function done(message) {
    moving.value = null;
    adding.value = false;
    toast.success(message);
}

function confirmName(billet) {
    confirming.value = billet.positionId;
    postBillet(`/settings/org-structure/billets/${billet.positionId}/confirm-name`, {}, {
        failed: 'The name was not confirmed',
        onDone: () => toast.success('New name confirmed'),
        onError: (message) => toast.error(message),
        onFinish: () => {
            confirming.value = null;
        },
    });
}

function undo(reason) {
    const conflict = undoing.value;
    if (!conflict) return;
    undoError.value = null;
    undoProcessing.value = true;
    postBillet(`/settings/org-structure/billets/${conflict.positionId}/unacknowledge`, { kind: conflict.kind, reason }, {
        failed: 'The billet was not flagged again',
        onDone: () => {
            undoing.value = null;
            toast.success('Flagged again');
        },
        onError: (message) => {
            undoError.value = message;
        },
        onFinish: () => {
            undoProcessing.value = false;
        },
    });
}

// What a billet in two units is, in a line: the shared name, or the units it is set up in and where its holder sits.
function conflictSummary(conflict) {
    if (conflict.kind === 'title') return sameNameSentence(conflict);
    const units = placementUnits(conflict);
    return `${conflict.title} is set up in ${units.length === 2 ? 'both ' : ''}${joinAnd(units.map((at) => at.label))}. Its holder is in ${units[0].label} now.`;
}

function remove(reason) {
    const billet = removing.value;
    if (!billet) return;
    removeError.value = null;
    removeProcessing.value = true;
    postBillet(`/settings/org-structure/billets/${billet.positionId}/unassign`, { reason }, {
        failed: 'The placement was not removed',
        onDone: () => {
            removing.value = null;
            toast.success('Placement removed');
        },
        onError: (message) => {
            removeError.value = message;
        },
        onFinish: () => {
            removeProcessing.value = false;
        },
    });
}
</script>

<template>
    <section data-testid="unit-billets" aria-labelledby="unit-billets-heading">
        <div class="mb-2 flex items-center justify-between gap-4">
            <h3 id="unit-billets-heading" class="flex items-center gap-1.5 font-semibold">
                Billets
                <PhWarning v-if="activeConflicts.length" class="size-3.5 text-warning" aria-label="A billet here is in two units" data-testid="unit-billets-conflict-icon" />
            </h3>
            <Button v-if="!adding" type="button" variant="link" size="sm" class="h-auto p-0" data-testid="unit-billet-add" @click="adding = true">Place a billet here</Button>
        </div>

        <div v-if="adding" class="mb-3 rounded-md bg-muted/40 px-3 py-2.5">
            <BilletAssignForm :unit-id="unitId" :options="addOptions" pick-label="Billet" submit-label="Add billet" testid="unit-billet-add-form" @done="done('Billet added')" @cancel="adding = false" />
            <p class="mt-1.5 text-caption text-muted-foreground" data-testid="unit-billets-footer">
                A billet you place here stays here, even if the Cav would put it elsewhere. People move on the next roster sync.
            </p>
        </div>

        <ul v-if="activeConflicts.length" class="mb-2 space-y-1.5" aria-label="Billets in two units">
            <li
                v-for="(conflict, index) in activeConflicts"
                :key="index"
                data-testid="unit-billet-conflict"
                role="alert"
                class="rounded-md border border-warning/40 bg-warning/8 px-2.5 py-1.5 text-caption"
            >
                <span class="font-medium">{{ conflictHeading(conflict) }}.</span> {{ conflictSummary(conflict) }} Sort it out under Needs a look.
            </li>
        </ul>
        <ul v-if="acknowledgedConflicts.length" class="mb-2 space-y-1" aria-label="Billets in two units, marked fine">
            <li v-for="(conflict, index) in acknowledgedConflicts" :key="index" data-testid="unit-billet-acknowledged" class="flex flex-wrap items-baseline gap-x-2 text-caption text-muted-foreground">
                <span>{{ conflict.title }}: also in {{ otherUnitsLabel(conflict, unitId) }} · marked fine</span>
                <Button type="button" variant="link" size="sm" class="h-auto p-0 text-caption" data-testid="unit-billet-acknowledged-undo" @click="undoing = conflict">Flag again</Button>
            </li>
        </ul>

        <p v-if="!billets.length" class="text-compact text-muted-foreground" data-testid="unit-billets-empty">No billet lands its holders in this unit.</p>
        <table v-else class="w-full text-body">
            <tbody>
                <template v-for="billet in billets" :key="billet.positionId">
                    <tr data-testid="unit-billet" class="border-b border-border last:border-b-0">
                        <td class="py-2 pr-3 font-medium" :title="billet.title" data-testid="unit-billet-title">{{ shortBilletTitle(billet.title, unitCallsign) }}</td>
                        <td class="py-2 pr-3 text-compact text-muted-foreground" data-testid="unit-billet-source">{{ sourceLabel(billet) }}</td>
                        <td class="py-2 text-right text-compact whitespace-nowrap">
                            <button
                                v-if="billet.renamedFrom"
                                type="button"
                                class="text-warning underline underline-offset-2 disabled:opacity-60"
                                :title="`Renamed in the Cav: ${billet.renamedFrom} → ${billet.title}. Confirm the unit still fits.`"
                                :disabled="confirming === billet.positionId"
                                data-testid="unit-billet-confirm"
                                @click="confirmName(billet)"
                            >
                                <span data-testid="unit-billet-renamed"><span class="sr-only">Renamed in the Cav: {{ billet.renamedFrom }} → {{ billet.title }}. </span>Renamed: check</span>
                            </button>
                            <span v-else class="text-muted-foreground">{{ billet.holders ? `${billet.holders} ${billet.holders === 1 ? 'holds' : 'hold'} it` : 'vacant' }}</span>
                            <template v-if="moving !== billet.positionId">
                                <button
                                    v-if="billet.movable"
                                    type="button"
                                    class="ml-3 text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
                                    data-testid="unit-billet-move"
                                    @click="moving = billet.positionId"
                                >
                                    Move
                                </button>
                                <button
                                    v-if="billet.removable"
                                    type="button"
                                    class="ml-3 text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
                                    data-testid="unit-billet-remove"
                                    @click="removing = billet"
                                >
                                    Remove
                                </button>
                            </template>
                        </td>
                    </tr>
                    <tr v-if="moving === billet.positionId" class="border-b border-border last:border-b-0">
                        <td colspan="3" class="pb-2.5">
                            <BilletAssignForm
                                :position-id="billet.positionId"
                                :options="otherUnits"
                                pick-label="Unit"
                                submit-label="Move billet"
                                testid="unit-billet-move-form"
                                @done="done('Billet moved')"
                                @cancel="moving = null"
                            />
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>

        <ReasonDialog
            :open="undoing !== null"
            title="Flag again?"
            :description="undoing ? `${undoing.title} shows again among the billets that need an Admin.` : null"
            confirm-label="Flag again"
            pending-label="Saving"
            :processing="undoProcessing"
            :error="undoError"
            testid="unit-billet-undo-dialog"
            @update:open="(value) => !value && (undoing = null)"
            @confirm="undo"
        />

        <ReasonDialog
            :open="removing !== null"
            title="Remove this placement?"
            :description="removing ? `${removing.title} goes back to where the import rules put it, or to no unit if no rule places it.` : null"
            confirm-label="Remove placement"
            pending-label="Removing"
            :processing="removeProcessing"
            :error="removeError"
            testid="unit-billet-remove-dialog"
            @update:open="(value) => !value && (removing = null)"
            @confirm="remove"
        />
    </section>
</template>
