<script setup>
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import MakeupSourceForm from '@/components/rollcall/MakeupSourceForm.vue';
import { emptyBasis, missing, payload } from '@/lib/makeups';

// Marking Make-up complete by hand (#661): the leader says what the make-up was before the mark is saved. Cancelling
// leaves the trooper's mark as it was. `preset` starts the form on a kind (an S7 class the servers saw them at, #891).
const props = defineProps({
    open: { type: Boolean, required: true },
    // The trooper being marked, or null while closed.
    trooper: { type: Object, default: null },
    name: { type: String, default: '' },
    choices: { type: Object, default: null },
    preset: { type: Object, default: null },
});

const emit = defineEmits(['update:open', 'confirm']);

const basis = ref(emptyBasis());
const tried = ref(false);

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) return;
        basis.value = { ...emptyBasis(), ...(props.preset ?? {}) };
        tried.value = false;
    },
);

const gap = computed(() => missing(basis.value));

function confirm() {
    tried.value = true;
    if (gap.value) return;
    emit('confirm', payload(basis.value));
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-md" data-testid="makeup-source-dialog">
            <DialogHeader>
                <DialogTitle>Make-up complete</DialogTitle>
                <DialogDescription>The make-up counts once you say what it was. Only what this section counts is on offer.</DialogDescription>
            </DialogHeader>

            <MakeupSourceForm v-if="choices && trooper" v-model="basis" :choices="choices" :name="name" :id-prefix="`makeup-${trooper.id}`" />
            <p v-else class="text-compact text-muted-foreground">The make-up choices did not load. Reload the page and try again.</p>

            <p v-if="tried && gap" class="text-compact text-destructive" role="alert" data-testid="makeup-source-missing">{{ gap }}</p>

            <DialogFooter class="gap-2">
                <Button variant="secondary" data-testid="makeup-source-cancel" @click="emit('update:open', false)">Cancel</Button>
                <Button variant="primary" :disabled="!choices" data-testid="makeup-source-confirm" @click="confirm">Mark make-up complete</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
