<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { PhArrowSquareOut, PhPencilSimple, PhPlus, PhTent, PhTrash } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import EmptyState from '@/components/EmptyState.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import PlatoonFtxDialog from '@/components/reports/PlatoonFtxDialog.vue';
import { onHttpException } from '@/lib/httpError';
import { emptyForm, formOf, payload, readLabel, replacesLine, whenLine } from '@/lib/platoonFtx';

// A platoon's FTXs for the month on its training plan page (13DEC26). A platoon FTX is posted in the platoon's forum
// and never on the 7Cav calendar, so its PL or PSG (or anyone commanding above it) schedules it here: the portal then
// reads the game servers over it, and it can stand in for some of the platoon's section practices that week. Once its
// servers were read it can no longer change.
const props = defineProps({
    unitId: { type: Number, required: true },
    platoonName: { type: String, default: '' },
    ftxes: { type: Array, default: () => [] },
    // Each Cav week of the month's sections, for a new FTX.
    weeks: { type: Object, default: () => ({}) },
    game: { type: String, default: null },
    canEdit: { type: Boolean, default: false },
});

const dialogOpen = ref(false);
const form = ref(null);
const editing = ref(null);
const busy = ref(false);
const error = ref(null);
const deleting = ref(null);
// The confirm's own open state: its Delete button closes it before its click runs, so `deleting` must outlive the close.
const deleteOpen = ref(false);

const firstWeek = computed(() => Object.keys(props.weeks)[0] ?? '');

function schedule() {
    editing.value = null;
    form.value = emptyForm(props.platoonName ? `${props.platoonName} FTX` : 'Platoon FTX', firstWeek.value);
    error.value = null;
    dialogOpen.value = true;
}

function change(ftx) {
    editing.value = ftx;
    form.value = formOf(ftx);
    error.value = null;
    dialogOpen.value = true;
}

const handlers = (done, failed, after = () => {}) => ({
    preserveScroll: true,
    onSuccess: () => {
        toast.success(done);
        after();
    },
    onError: (errors) => (error.value = errors.ftx ?? Object.values(errors)[0]),
    onHttpException: onHttpException(failed, (message) => (error.value = message)),
    onNetworkError: () => {
        error.value = 'Could not reach the portal. Try again.';

        return false;
    },
    onFinish: () => (busy.value = false),
});

function save(draft) {
    busy.value = true;
    error.value = null;
    const data = payload(draft);
    const close = () => (dialogOpen.value = false);
    draft.id
        ? router.put(`/reports/${props.unitId}/ftxes/${draft.id}`, data, handlers('FTX saved', 'The FTX was not saved', close))
        : router.post(`/reports/${props.unitId}/ftxes`, data, handlers('FTX scheduled', 'The FTX was not scheduled', close));
}

function remove() {
    const ftx = deleting.value;
    if (!ftx) return;
    busy.value = true;
    error.value = null;
    router.delete(`/reports/${props.unitId}/ftxes/${ftx.id}`, {
        ...handlers('FTX deleted', 'The FTX was not deleted'),
        onError: (errors) => toast.error(errors.ftx ?? Object.values(errors)[0]),
    });
    deleteOpen.value = false;
}

function askDelete(ftx) {
    deleting.value = ftx;
    deleteOpen.value = true;
}
</script>

<template>
    <section class="mt-8 min-w-0" aria-labelledby="ftx-title-heading" data-testid="platoon-ftxes">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 id="ftx-title-heading" class="text-section leading-6 font-semibold">Platoon FTXs</h2>
            <Button v-if="canEdit" variant="secondary" size="sm" data-testid="ftx-schedule" @click="schedule"><PhPlus aria-hidden="true" />Schedule FTX</Button>
        </div>

        <div class="overflow-clip rounded-md border border-border bg-card">
            <EmptyState v-if="!ftxes.length" :icon="PhTent" title="No platoon FTX this month" class="border-0 py-8">
                A platoon FTX is posted in the platoon's forum, not on the 7Cav calendar. Schedule it here so the portal reads it from the game servers.
            </EmptyState>
            <table v-else class="w-full border-collapse text-left text-body">
                <thead>
                    <tr class="bg-muted text-caption text-muted-foreground">
                        <th scope="col" class="h-10 border-b border-border px-4 font-semibold">FTX</th>
                        <th scope="col" class="h-10 border-b border-border px-4 font-semibold whitespace-nowrap">Server read</th>
                        <th v-if="canEdit" scope="col" class="h-10 w-24 border-b border-border px-4"><span class="sr-only">Change</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="ftx in ftxes" :key="ftx.id" class="border-b border-border align-top last:border-b-0" :data-testid="`ftx-${ftx.id}`">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-1.5 font-semibold">
                                {{ ftx.title }}
                                <a v-if="ftx.threadUrl" :href="ftx.threadUrl" target="_blank" rel="noopener noreferrer" class="text-muted-foreground hover:text-foreground" :aria-label="`Open ${ftx.title} on the forum`">
                                    <PhArrowSquareOut class="size-3.5" aria-hidden="true" />
                                </a>
                            </div>
                            <div class="text-compact text-muted-foreground tabular-nums">{{ whenLine(ftx) }}</div>
                            <div class="text-compact text-muted-foreground" data-testid="ftx-replaces-line">{{ replacesLine(ftx.sections) }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <StatusLabel :tone="readLabel(ftx.read).tone" data-testid="ftx-read">{{ readLabel(ftx.read).label }}</StatusLabel>
                        </td>
                        <td v-if="canEdit" class="px-4 py-2 text-right whitespace-nowrap">
                            <template v-if="ftx.read.state === 'scheduled'">
                                <Button variant="ghost" size="icon-sm" :aria-label="`Change ${ftx.title}`" data-testid="ftx-change" @click="change(ftx)"><PhPencilSimple /></Button>
                                <Button variant="ghost" size="icon-sm" :aria-label="`Delete ${ftx.title}`" data-testid="ftx-delete" @click="askDelete(ftx)"><PhTrash /></Button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="!game" class="mt-2 text-caption text-muted-foreground" data-testid="ftx-no-game">This platoon has no game set, so an FTX cannot be read from the game servers yet.</p>

        <PlatoonFtxDialog
            v-model:open="dialogOpen"
            :form="form"
            :weeks="weeks"
            :own-sections="editing?.sections ?? null"
            :own-week="editing?.week ?? null"
            :game="game"
            :busy="busy"
            :error="error"
            @save="save"
        />

        <AlertDialog v-model:open="deleteOpen">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Delete {{ deleting?.title }}?</AlertDialogTitle>
                    <AlertDialogDescription>Every section practice it stood in for goes back to its slot's hour.</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Keep it</AlertDialogCancel>
                    <AlertDialogAction data-testid="ftx-delete-confirm" @click="remove">Delete FTX</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </section>
</template>
