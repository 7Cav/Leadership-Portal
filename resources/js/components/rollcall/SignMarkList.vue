<script setup>
import { computed, ref, watch } from 'vue';
import { PhCaretRight, PhCheck, PhClockCounterClockwise, PhHandSwipeRight, PhX } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import SignMarkRow from '@/components/rollcall/SignMarkRow.vue';
import { keyLabel, SHORTCUTS } from '@/lib/shortcuts';
import { isLocked, needsChoice } from '@/lib/rollcall';

// The list of the Sign and mark step (Story 10.12, the picked Epic 3 flow): every trooper still needing a choice in an
// open list, the ones with both chosen folded into "Both chosen (N)". A row chosen on this visit stays where it is until
// the step is opened again, so it does not jump away under the pointer. Above the list the bulk actions, each held for
// an Undo by the page; below it, the keyboard card.
const props = defineProps({
    // The section in its post order (`orderTroopers`).
    troopers: { type: Array, required: true },
    editable: { type: Boolean, default: false },
    disabledReason: { type: String, default: null },
    loaSync: { type: Object, default: null },
    spotlight: { type: Number, default: null },
    // `Map` of trooper id to its place in the attended wave.
    waveOrder: { type: Map, default: () => new Map() },
    // How many "Use last week's marks" would set, and how many the "rest" actions would.
    prefillable: { type: Number, default: 0 },
    unmarked: { type: Number, default: 0 },
});

const emit = defineEmits(['set', 'use-last-week', 'mark-all-present', 'mark-rest-missed']);

// "Needs a look" shows the open list only; "All" opens the folded list as well.
const filter = ref('open');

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
// The count goes down as rows are settled, though a settled row stays in the open list on this visit (Story 10.12 review findings).
const stillOpen = computed(() => open.value.filter(needsChoice).length);
const settled = computed(() => props.troopers.filter((trooper) => isLocked(trooper) || !kept.value.has(trooper.id)));
const foldOpen = ref(false);
watch(filter, (value) => (foldOpen.value = value === 'all'));
watch(
    () => open.value.length,
    (count) => {
        if (!count) foldOpen.value = true;
    },
    { immediate: true },
);

const keys = computed(() => ({
    next: keyLabel(SHORTCUTS['rollcall.next'].keys[0]),
    previous: keyLabel(SHORTCUTS['rollcall.previous'].keys[0]),
    help: keyLabel(SHORTCUTS.help.keys[0]),
}));
</script>

<template>
    <div data-testid="sign-mark">
        <div v-if="editable" class="mt-4 flex flex-wrap items-center gap-2" data-testid="sign-mark-toolbar">
            <ToggleGroup :model-value="filter" type="single" variant="segment" aria-label="Show" data-testid="sign-mark-filter" @update:model-value="(value) => value && (filter = value)">
                <ToggleGroupItem value="open" data-testid="filter-open">Needs a look <span class="ml-1 text-muted-foreground tabular-nums" data-testid="needs-look-count">{{ stillOpen }}</span></ToggleGroupItem>
                <ToggleGroupItem value="all" data-testid="filter-all">All <span class="ml-1 text-muted-foreground tabular-nums">{{ troopers.length }}</span></ToggleGroupItem>
            </ToggleGroup>
            <div class="flex flex-wrap gap-2 sm:ml-auto">
                <Button v-if="prefillable" variant="secondary" size="sm" data-testid="use-last-week" @click="emit('use-last-week')">
                    <PhClockCounterClockwise />Use last week's marks ({{ prefillable }})
                </Button>
                <Button v-if="unmarked" variant="secondary" size="sm" data-testid="mark-all-present" @click="emit('mark-all-present')">
                    <PhCheck />Mark the rest attended at SP
                </Button>
                <Button v-if="unmarked" variant="secondary" size="sm" data-testid="mark-rest-missed" @click="emit('mark-rest-missed')">
                    <PhX />Mark the rest not attended
                </Button>
            </div>
        </div>
        <p v-if="editable" class="mt-2 hidden items-center gap-2 text-xs text-muted-foreground pointer-coarse:flex">
            <PhHandSwipeRight class="size-4" aria-hidden="true" />Swipe a trooper right for attended at SP, left for not attended.
        </p>

        <div class="mt-4 grid grid-cols-1 lg:grid-cols-[minmax(10rem,1fr)_max-content_max-content] lg:gap-x-5">
            <div class="col-span-full hidden grid-cols-subgrid px-5 pb-2 text-[12px] font-semibold text-muted-foreground lg:grid" aria-hidden="true">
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
                    @set="(kind, value) => emit('set', trooper, kind, value)"
                />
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
                        compact
                        @set="(kind, value) => emit('set', trooper, kind, value)"
                    />
                </ul>
            </template>
        </div>

        <slot name="after" />

        <p v-if="editable" class="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground pointer-coarse:hidden" data-testid="keyboard-card">
            <span data-testid="keyboard-move"><kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-[11px]">{{ keys.next }}</kbd> <kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-[11px]">{{ keys.previous }}</kbd> next or previous choice</span>
            <span data-testid="keyboard-mark"><kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-[11px]">1</kbd> to <kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-[11px]">4</kbd> set the focused choice</span>
            <span><kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-[11px]">{{ keys.help }}</kbd> all keyboard shortcuts</span>
        </p>
    </div>
</template>
