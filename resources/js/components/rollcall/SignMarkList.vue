<script setup>
import { computed, ref, watch } from 'vue';
import { PhCaretRight, PhHandSwipeRight } from '@phosphor-icons/vue';
import SignMarkRow from '@/components/rollcall/SignMarkRow.vue';
import { isLocked, needsChoice } from '@/lib/rollcall';

// The list of the Sign and mark step (Story 10.12, the picked Epic 3 flow): every trooper still needing a choice in an
// open list, the ones with both chosen folded into "Both chosen (N)". A row chosen on this visit stays where it is until
// the step is opened again, so it does not jump away under the pointer. The bulk actions, the counts and the keyboard
// keys are the page's, beside the heading and in its folds, as the story keeps the list to three columns (Story 10.12
// story match).
const props = defineProps({
    // The section in its post order (`orderTroopers`).
    troopers: { type: Array, required: true },
    editable: { type: Boolean, default: false },
    disabledReason: { type: String, default: null },
    loaSync: { type: Object, default: null },
    spotlight: { type: Number, default: null },
    // `Map` of trooper id to its place in the attended wave.
    waveOrder: { type: Map, default: () => new Map() },
    // Each row shows its recent weeks and last week's mark (the page's More menu turns it on).
    history: { type: Boolean, default: false },
    // Trooper ids whose Count this week / Excuse again is on its way.
    excusing: { type: Set, default: () => new Set() },
});

const emit = defineEmits(['set', 'count', 'accept-class']);

// Rows shown in the open list on this visit: they stay there once both are chosen.
const kept = ref(new Set());
watch(
    () => props.troopers,
    (troopers) => {
        const next = new Set(kept.value);
        for (const trooper of troopers) if (needsChoice(trooper)) next.add(trooper.id);
        kept.value = next;
    },
    { immediate: true, deep: true },
);

const open = computed(() => props.troopers.filter((trooper) => !isLocked(trooper) && kept.value.has(trooper.id)));
const settled = computed(() => props.troopers.filter((trooper) => isLocked(trooper) || !kept.value.has(trooper.id)));
const foldOpen = ref(false);
watch(
    () => open.value.length,
    (count) => {
        if (!count) foldOpen.value = true;
    },
    { immediate: true },
);
</script>

<template>
    <div data-testid="sign-mark">
        <p v-if="editable" class="mt-2 hidden items-center gap-2 text-caption text-muted-foreground pointer-coarse:flex">
            <PhHandSwipeRight class="size-4" aria-hidden="true" />Swipe a trooper right for attended at SP, left for not attended.
        </p>

        <slot name="capture" />

        <div class="mt-4 grid grid-cols-1 lg:grid-cols-[minmax(10rem,1fr)_max-content_max-content] lg:gap-x-5">
            <div class="col-span-full hidden grid-cols-subgrid px-5 pb-2 text-caption font-semibold text-muted-foreground lg:grid" aria-hidden="true">
                <span>Trooper</span><span>Roll call signing</span><span>Attendance (SP)</span>
            </div>
            <ul
                v-if="open.length"
                class="col-span-full grid grid-cols-subgrid divide-y divide-border overflow-hidden rounded-md border border-border"
                aria-label="Still need a choice"
                data-testid="open-list"
            >
                <SignMarkRow
                    v-for="trooper in open"
                    :key="trooper.id"
                    :trooper="trooper"
                    :editable="editable"
                    :disabled-reason="disabledReason"
                    :loa-sync="loaSync"
                    :spotlight="spotlight === trooper.id"
                    :wave="waveOrder.get(trooper.id) ?? null"
                    :history="history"
                    :excusing="excusing.has(trooper.id)"
                    @set="(kind, value) => emit('set', trooper, kind, value)"
                    @count="(count) => emit('count', trooper, count)"
                    @accept-class="(eventId) => emit('accept-class', trooper, eventId)"
                >
                    <template v-if="$slots['after-name']" #after-name="slotProps"><slot name="after-name" v-bind="slotProps" /></template>
                </SignMarkRow>
            </ul>

            <!-- A button rather than <details>: the rows line up with the open list through the grid's subgrid, which a
                 <details> breaks (its contents sit in their own box, so each row shrinks to its widest choice). -->
            <template v-if="settled.length">
                <button
                    type="button"
                    class="col-span-full mt-5 flex cursor-pointer items-center gap-2 justify-self-start rounded-sm font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :aria-expanded="foldOpen"
                    aria-controls="settled-list"
                    data-testid="settled"
                    @click="foldOpen = !foldOpen"
                >
                    <PhCaretRight :class="['size-4 text-muted-foreground transition-transform', foldOpen && 'rotate-90']" aria-hidden="true" />Both chosen
                    <span class="font-normal text-muted-foreground tabular-nums" data-testid="settled-count">{{ settled.length }}</span>
                </button>
                <ul v-show="foldOpen" id="settled-list" class="col-span-full mt-2 grid grid-cols-subgrid divide-y divide-border overflow-hidden rounded-md border border-border" aria-label="Both chosen">
                    <SignMarkRow
                        v-for="trooper in settled"
                        :key="trooper.id"
                        :trooper="trooper"
                        :editable="editable"
                        :disabled-reason="disabledReason"
                        :loa-sync="loaSync"
                        :spotlight="spotlight === trooper.id"
                        :wave="waveOrder.get(trooper.id) ?? null"
                        :history="history"
                        compact
                        :excusing="excusing.has(trooper.id)"
                        @set="(kind, value) => emit('set', trooper, kind, value)"
                        @count="(count) => emit('count', trooper, count)"
                        @accept-class="(eventId) => emit('accept-class', trooper, eventId)"
                    >
                        <template v-if="$slots['after-name']" #after-name="slotProps"><slot name="after-name" v-bind="slotProps" /></template>
                    </SignMarkRow>
                </ul>
            </template>
        </div>

        <slot name="after" />
    </div>
</template>
