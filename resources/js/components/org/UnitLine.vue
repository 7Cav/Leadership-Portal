<script setup>
import { PhPencilSimple, PhX } from '@phosphor-icons/vue';

// One line of the selected unit on Org structure (Story 10.20, the picked workspace): a label, its value, and a pencil
// that opens the line's editor in place under it (the `editor` slot), or that runs `edit` instead when the line edits
// in a dialog (Under, the move). Without `editable` the line is read-only. The editor stays in the page while closed
// (v-show), so its form keeps what was typed.
defineProps({
    label: { type: String, required: true },
    editable: { type: Boolean, default: false },
    testid: { type: String, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });
const emit = defineEmits(['edit']);
</script>

<template>
    <div :data-testid="`line-${testid}`" :class="open && $slots.editor ? 'bg-muted/40' : ''">
        <dl class="grid grid-cols-[120px_minmax(0,1fr)_auto] items-start gap-4 px-6 py-2.5 sm:grid-cols-[150px_minmax(0,1fr)_auto]">
            <dt class="pt-0.5 text-muted-foreground">{{ label }}</dt>
            <dd class="min-w-0 pt-0.5"><slot /></dd>
            <dd class="-my-1">
                <button
                    v-if="editable"
                    type="button"
                    class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                    :aria-label="open ? `Close ${label}` : `Edit ${label}`"
                    :aria-expanded="$slots.editor ? open : undefined"
                    :data-testid="`edit-line-${testid}`"
                    @click="$slots.editor ? (open = !open) : emit('edit')"
                >
                    <PhX v-if="open && $slots.editor" class="size-4" aria-hidden="true" />
                    <PhPencilSimple v-else class="size-4" aria-hidden="true" />
                </button>
            </dd>
        </dl>
        <div v-if="$slots.editor && editable" v-show="open" class="px-6 pb-4 sm:pl-[calc(150px+2.5rem)]" :data-testid="`editor-${testid}`"><slot name="editor" /></div>
    </div>
</template>
