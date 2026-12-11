<script setup>
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import ReasonDialog from '@/components/ReasonDialog.vue';
import BilletAssignForm from './BilletAssignForm.vue';
import { conflictHeading, holdersLabel, placementUnits, postBillet, sameNameSentence } from '@/lib/billets';

// The billets waiting for an Admin in Org structure's Needs a look inbox (2026-11-13, Story 10.20), the ones the sidebar counts: placed
// billets the Cav renamed (confirm the unit still fits), billets in two units at once, and new billets nothing places
// (assign a unit, or leave unplaced). Hidden when nothing waits.
//
// A billet in two units comes in two kinds, worded apart. Two Cav billets sharing one name (`title`): nobody is placed
// wrong, only the name may confuse, so the Admin marks it fine or renames or moves one. One billet placed in two units
// (`rule`): an Admin's placement against the automatic one. Keep in the Admin's unit marks it fine as it is; Keep in
// the automatic unit removes the Admin's placement, so the holder moves there on the next roster sync.
const props = defineProps({
    renamed: { type: Array, default: () => [] },
    conflicts: { type: Array, default: () => [] },
    newBillets: { type: Array, default: () => [] },
    // `{ value, label }` for every unit, for Assign.
    unitOptions: { type: Array, default: () => [] },
});

const emit = defineEmits(['select-unit']);

const total = computed(() => props.renamed.length + props.conflicts.length + props.newBillets.length);
const assigning = ref(null);
const confirming = ref(null);
const leaving = ref(null);
const leaveError = ref(null);
const leaveProcessing = ref(false);
// `{ conflict, keep }`: keep is null for Fine as it is, or the unit `{ unitId, label, source }` to keep the billet in.
const resolving = ref(null);
const resolveError = ref(null);
const resolveProcessing = ref(false);

// Keep a billet placed in two units where its holder sits (the Admin's unit), or where the automatic placement puts it
// when removing the Admin's placement lands it there: the import's rule, or the unit it commands when no rule places it.
function keepOptions(conflict) {
    const units = placementUnits(conflict);
    const admin = units.find((at) => at.source === 'admin');
    const fallback = units.find((at) => at.source === 'rule') ?? units.find((at) => at.source === 'command');
    return [admin, fallback].filter(Boolean);
}

// "An Admin placed it in S1; the rule places it in A/1-7. Its holder is in S1 now."
function placedSentence(conflict) {
    const units = placementUnits(conflict);
    const parts = units.map((at) =>
        at.source === 'admin' ? `an Admin placed it in ${at.label}` : at.source === 'rule' ? `the rule places it in ${at.label}` : `it commands ${at.label}`,
    );
    const said = parts.join('; ');
    return `${said.charAt(0).toUpperCase()}${said.slice(1)}. Its holder is in ${units[0].label} now.`;
}

const dialog = computed(() => {
    const open = resolving.value;
    if (!open) return null;
    const { conflict, keep } = open;
    if (!keep) {
        return {
            title: 'Mark as fine?',
            description: `"${conflict.title}" stops being flagged until the units its billets are in change.`,
            confirm: 'Mark as fine',
            reasonLabel: 'Why is this fine?',
            placeholder: 'Two deputies hold this title, one in each group',
            reason: '',
        };
    }
    const admin = placementUnits(conflict).find((at) => at.source === 'admin');
    return {
        title: `Keep in ${keep.label}?`,
        description:
            keep.source === 'admin'
                ? `${conflict.title} stays in ${keep.label} and stops being flagged until its units change.`
                : `This removes the Admin's placement in ${admin?.label ?? 'the other unit'}. The holder moves to ${keep.label} on the next roster sync.`,
        confirm: `Keep in ${keep.label}`,
        reasonLabel: 'Reason for the record',
        placeholder: null,
        reason: `Kept in ${keep.label}`,
    };
});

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

function leave(reason) {
    const billet = leaving.value;
    if (!billet) return;
    leaveError.value = null;
    leaveProcessing.value = true;
    postBillet(`/settings/org-structure/billets/${billet.positionId}/leave-unplaced`, { reason }, {
        failed: 'The billet was not left unplaced',
        onDone: () => {
            leaving.value = null;
            toast.success('Billet left unplaced');
        },
        onError: (message) => {
            leaveError.value = message;
        },
        onFinish: () => {
            leaveProcessing.value = false;
        },
    });
}

function resolve(reason) {
    const open = resolving.value;
    if (!open) return;
    const { conflict, keep } = open;
    // Keeping it in the automatic unit removes the Admin's placement; anything else marks the conflict fine as it is.
    const unassign = keep && keep.source !== 'admin';
    const path = unassign ? 'unassign' : 'acknowledge';
    const data = unassign ? { reason } : { kind: conflict.kind, reason };
    resolveError.value = null;
    resolveProcessing.value = true;
    postBillet(`/settings/org-structure/billets/${conflict.positionId}/${path}`, data, {
        failed: keep ? 'The billet was not kept there' : 'The billet was not marked fine',
        onDone: () => {
            resolving.value = null;
            toast.success(keep ? `Kept in ${keep.label}` : 'Marked fine');
        },
        onError: (message) => {
            resolveError.value = message;
        },
        onFinish: () => {
            resolveProcessing.value = false;
        },
    });
}

function assigned() {
    assigning.value = null;
    toast.success('Billet placed');
}
</script>

<template>
    <div v-if="total" data-testid="billet-notices">
        <!-- One row each, as the inbox lists them: what happened and a chip on the left, its buttons on the right. -->
        <ul class="divide-y divide-border">
            <li
                v-for="billet in renamed"
                :key="`renamed-${billet.positionId}`"
                data-testid="billet-renamed"
                class="grid items-start gap-x-4 gap-y-2 px-6 py-3.5 sm:grid-cols-[minmax(0,1fr)_auto]"
            >
                <div>
                    <p class="flex flex-wrap items-center gap-x-2 font-medium">{{ billet.renamedFrom }} is now {{ billet.title }}<Badge variant="warn">Renamed</Badge></p>
                    <p class="text-[13px] text-muted-foreground">
                        The Cav renamed a billet placed in
                        <button type="button" class="underline-offset-2 hover:underline" @click="emit('select-unit', billet.unitId)">{{ billet.unitLabel }}</button>. Check the unit still
                        fits.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button type="button" variant="secondary" size="sm" :disabled="confirming === billet.positionId" data-testid="billet-renamed-confirm" @click="confirmName(billet)">
                        Still fits
                    </Button>
                    <Button type="button" variant="ghost" size="sm" data-testid="billet-renamed-move" @click="emit('select-unit', billet.unitId)">Move it</Button>
                </div>
            </li>

            <li
                v-for="conflict in conflicts"
                :key="conflict.key ?? conflict.positionId"
                data-testid="billet-conflict"
                class="grid items-start gap-x-4 gap-y-2 px-6 py-3.5 sm:grid-cols-[minmax(0,1fr)_auto]"
            >
                <template v-if="conflict.kind === 'title'">
                    <div>
                        <p class="flex flex-wrap items-center gap-x-2 font-medium" data-testid="billet-conflict-heading">
                            {{ conflictHeading(conflict) }}<Badge variant="warn">Same name</Badge>
                        </p>
                        <p
                            class="text-[13px] text-muted-foreground"
                            title="Nobody is placed wrong, but rosters and reports show only the name, so people may mix them up. To tell them apart, rename one in the Cav or move it."
                            data-testid="billet-conflict-text"
                        >
                            {{ sameNameSentence(conflict) }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2 sm:justify-end">
                        <Button type="button" variant="secondary" size="sm" data-testid="billet-conflict-fine" @click="resolving = { conflict, keep: null }">Fine as it is</Button>
                        <Button
                            v-for="at in placementUnits(conflict)"
                            :key="at.unitId"
                            type="button"
                            variant="ghost"
                            size="sm"
                            data-testid="billet-conflict-open"
                            @click="emit('select-unit', at.unitId)"
                        >
                            Open {{ at.label }}
                        </Button>
                    </div>
                </template>

                <template v-else>
                    <div>
                        <p class="flex flex-wrap items-center gap-x-2 font-medium" data-testid="billet-conflict-heading">
                            {{ conflict.title }} is in {{ placementUnits(conflict).length === 2 ? 'two' : 'several' }} units<Badge variant="warn">{{
                                placementUnits(conflict).length === 2 ? 'Two units' : 'Several units'
                            }}</Badge>
                        </p>
                        <p class="text-[13px] text-muted-foreground" data-testid="billet-conflict-text">{{ placedSentence(conflict) }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2 sm:justify-end">
                        <Button
                            v-for="(at, index) in keepOptions(conflict)"
                            :key="at.unitId"
                            type="button"
                            :variant="index === 0 ? 'secondary' : 'ghost'"
                            size="sm"
                            data-testid="billet-conflict-keep"
                            @click="resolving = { conflict, keep: at }"
                        >
                            Keep in {{ at.label }}
                        </Button>
                    </div>
                </template>
            </li>

            <li
                v-for="billet in newBillets"
                :key="`new-${billet.positionId}`"
                data-testid="billet-new"
                class="grid items-start gap-x-4 gap-y-2 px-6 py-3.5 sm:grid-cols-[minmax(0,1fr)_auto]"
            >
                <div class="min-w-0">
                    <p class="flex flex-wrap items-center gap-x-2 font-medium">{{ billet.title }}, new<Badge variant="info">Unplaced</Badge></p>
                    <p class="text-[13px] text-muted-foreground">
                        A new Cav billet nothing places<template v-if="billet.group">, listed under {{ billet.group }}</template>.
                        <template v-if="billet.holders">{{ holdersLabel(billet.holders) }} {{ billet.holders === 1 ? 'counts' : 'count' }} nowhere until it is placed.</template>
                        <template v-else>Nobody holds it yet: vacant.</template>
                    </p>
                    <BilletAssignForm
                        v-if="assigning === billet.positionId"
                        class="mt-2"
                        :position-id="billet.positionId"
                        :options="unitOptions"
                        pick-label="Unit"
                        testid="billet-new-form"
                        @done="assigned"
                        @cancel="assigning = null"
                    />
                </div>
                <div v-if="assigning !== billet.positionId" class="flex flex-wrap gap-2">
                    <Button type="button" variant="secondary" size="sm" data-testid="billet-new-assign" @click="assigning = billet.positionId">Place it</Button>
                    <Button type="button" variant="ghost" size="sm" data-testid="billet-new-leave" @click="leaving = billet">Leave unplaced</Button>
                </div>
            </li>
        </ul>

        <ReasonDialog
            :open="resolving !== null"
            :title="dialog?.title ?? ''"
            :description="dialog?.description ?? null"
            :confirm-label="dialog?.confirm ?? ''"
            pending-label="Saving"
            :reason-label="dialog?.reasonLabel"
            :placeholder="dialog?.placeholder"
            :initial-reason="dialog?.reason ?? ''"
            :processing="resolveProcessing"
            :error="resolveError"
            testid="billet-resolve-dialog"
            @update:open="(value) => !value && (resolving = null)"
            @confirm="resolve"
        />

        <ReasonDialog
            :open="leaving !== null"
            title="Leave this billet unplaced?"
            :description="leaving ? `${leaving.title} stops asking for a unit until the Cav renames it or lists it in another group.` : null"
            confirm-label="Leave unplaced"
            pending-label="Saving"
            :processing="leaveProcessing"
            :error="leaveError"
            testid="billet-leave-dialog"
            @update:open="(value) => !value && (leaving = null)"
            @confirm="leave"
        />
    </div>
</template>
