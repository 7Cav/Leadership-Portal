<script setup>
import { Sheet, SheetBody, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';

// The right-hand record flyout (Story 10.4, Epic 1), on Sheet (Story 10.2): a kind and path line ("Platoon · 1-7 / A"),
// the record's title and close, optional `tabs`, then its `fields` as a definition list and anything else in the default
// slot, with a sticky `footer` for its actions. Esc and the close button shut it, and focus goes back to where it was.
defineProps({
    title: { type: String, required: true },
    kind: { type: String, default: null },
    path: { type: String, default: null },
    // `[{ label, value }]`; a field with no value is left out.
    fields: { type: Array, default: () => [] },
});
const open = defineModel('open', { type: Boolean, default: false });
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent side="right" class="gap-0 sm:max-w-[420px] sm:min-w-[352px]" data-slot="record-flyout">
            <SheetHeader>
                <SheetDescription v-if="kind || path" class="text-caption text-muted-foreground">{{ [kind, path].filter(Boolean).join(' · ') }}</SheetDescription>
                <SheetTitle class="text-heading font-semibold">{{ title }}</SheetTitle>
            </SheetHeader>
            <div v-if="$slots.tabs" class="border-b border-border px-4"><slot name="tabs" /></div>
            <SheetBody class="pt-4">
                <dl v-if="fields.length" class="space-y-3 text-body">
                    <div v-for="field in fields.filter((f) => f.value !== null && f.value !== undefined && f.value !== '')" :key="field.label">
                        <dt class="text-caption text-muted-foreground">{{ field.label }}</dt>
                        <dd>{{ field.value }}</dd>
                    </div>
                </dl>
                <div v-if="$slots.default" :class="fields.length ? 'mt-4' : ''"><slot /></div>
            </SheetBody>
            <SheetFooter v-if="$slots.footer"><slot name="footer" /></SheetFooter>
        </SheetContent>
    </Sheet>
</template>
