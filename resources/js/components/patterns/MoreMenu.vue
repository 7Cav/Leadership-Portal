<script setup>
import { onBeforeUnmount, ref, useId, watch } from 'vue';
import { PhDotsThree } from '@phosphor-icons/vue';

// A page's or a step's "More" (⋯) fold (Story 10.12 story match): what the story leaves off the screen but the page
// still does, behind one DotsThree button. A button and a v-show panel rather than a portalled menu, so what is in it
// stays in the page (a fold, as the brief asks). Clicking a link or button inside closes it, as do Escape and a click
// outside. The default slot gets `item`, the class for a row, and `close`.
defineProps({
    // Names the button for a screen reader ("More for this roll call").
    label: { type: String, required: true },
    testid: { type: String, default: null },
    // Which edge the panel lines up with.
    align: { type: String, default: 'end' },
});

const open = ref(false);
const root = ref(null);
const trigger = ref(null);
const id = `more-${useId()}`;
const item =
    'flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-left text-compact text-foreground outline-none hover:bg-muted focus-visible:bg-muted disabled:pointer-events-none disabled:opacity-50';

function close() {
    open.value = false;
}
function onDocument(event) {
    if (!root.value?.contains(event.target)) close();
}
function onKeydown(event) {
    if (event.key !== 'Escape' || !open.value) return;
    event.stopPropagation();
    close();
    trigger.value?.focus();
}
function onPanelClick(event) {
    if (event.target.closest?.('a, button')) close();
}
watch(open, (value) => (value ? document.addEventListener('pointerdown', onDocument) : document.removeEventListener('pointerdown', onDocument)));
onBeforeUnmount(() => document.removeEventListener('pointerdown', onDocument));
defineExpose({ close });
</script>

<template>
    <div ref="root" class="relative" data-slot="more-menu" @keydown="onKeydown">
        <button
            ref="trigger"
            type="button"
            class="grid size-8 place-items-center rounded-md text-muted-foreground outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
            :aria-label="label"
            :aria-expanded="open"
            :aria-controls="id"
            :data-testid="testid ?? undefined"
            @click="open = !open"
        >
            <PhDotsThree class="size-5" weight="bold" aria-hidden="true" />
        </button>
        <div
            v-show="open"
            :id="id"
            :class="['absolute top-full z-50 mt-1 w-max max-w-[22rem] min-w-56 rounded-md border border-border bg-popover p-1 text-popover-foreground shadow-floating', align === 'end' ? 'right-0' : 'left-0']"
            @click="onPanelClick"
        >
            <slot :item="item" :close="close" />
        </div>
    </div>
</template>
