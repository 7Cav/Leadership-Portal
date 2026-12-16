<script setup>
import { Link } from '@inertiajs/vue3';
import { PhArrowRight } from '@phosphor-icons/vue';
import BilletNotices from './BilletNotices.vue';

// Org structure's "Needs a look" inbox (Story 10.20), on the right when it is chosen above the tree: the billets that
// wait on an Admin (renamed in the Cav, in two units, new and unplaced; `BilletNotices` with its own buttons), the
// troopers still placed in an inactive unit, and how many troopers the roster sync could not place, which are placed
// on the roster's Unplaced view (Story 10.7). Admin only: the server sends none of it to anyone else.
defineProps({
    // `{ renamed, conflicts, new }`, or null for anyone but an Admin.
    billets: { type: Object, default: null },
    unitOptions: { type: Array, default: () => [] },
    // `[{ id, displayName, billet, unitId, unitName }]`.
    placedInactive: { type: Array, default: () => [] },
    // Troopers the sync could not place, or null when the server withholds the list.
    unplacedCount: { type: Number, default: null },
    // True while the chain of command is empty, so nobody can be placed yet.
    noUnits: { type: Boolean, default: false },
    total: { type: Number, required: true },
});
const emit = defineEmits(['select-unit']);
</script>

<template>
    <section class="overflow-clip rounded-md border border-border bg-card" aria-labelledby="org-inbox-heading" data-testid="org-inbox">
        <header class="border-b border-border px-6 py-4">
            <h2 id="org-inbox-heading" class="text-section font-semibold">Needs a look</h2>
            <p class="text-compact text-muted-foreground">Billets that change where a trooper counts, and troopers the sync could not place.</p>
        </header>

        <div class="divide-y divide-border">
            <BilletNotices
                v-if="billets"
                :renamed="billets.renamed"
                :conflicts="billets.conflicts"
                :new-billets="billets.new"
                :unit-options="unitOptions"
                @select-unit="(id) => emit('select-unit', id)"
            />

            <!-- People still placed in an inactive unit: they count nowhere until an Admin moves them. -->
            <section v-if="placedInactive.length" data-testid="inactive-placed-panel" class="px-6 py-3.5">
                <h3 class="font-medium">
                    {{ placedInactive.length }} {{ placedInactive.length === 1 ? 'person is' : 'people are' }} placed in an inactive unit
                </h3>
                <p class="text-compact text-muted-foreground">They count nowhere and read as unplaced. Move each one, or reactivate the unit.</p>
                <ul class="mt-2 space-y-1 text-compact" aria-label="People placed in an inactive unit">
                    <li v-for="trooper in placedInactive" :key="trooper.id" data-testid="inactive-placed-trooper">
                        {{ trooper.displayName }}<span v-if="trooper.billet" class="text-muted-foreground">, {{ trooper.billet }}</span>
                        <span class="text-muted-foreground"> in </span>
                        <button type="button" class="underline-offset-2 hover:underline" @click="emit('select-unit', trooper.unitId)">{{ trooper.unitName }}</button>
                    </li>
                </ul>
            </section>

            <!-- Troopers the sync could not place (Story 2.6): placed by hand on the roster's Unplaced view (Story 10.7). With
                 nobody waiting it is a quiet footer line, not a row that reads like one more thing to do. -->
            <section v-if="unplacedCount" data-testid="unplaced-panel" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-6 py-3.5">
                <div>
                    <p class="font-medium" data-testid="unplaced-count">{{ unplacedCount }} {{ unplacedCount === 1 ? 'trooper' : 'troopers' }} the roster sync could not place</p>
                    <p v-if="noUnits" data-testid="unplaced-hint" class="text-compact text-muted-foreground">
                        The chain of command is empty, so no trooper can be mapped yet. Import it from the Cav roster first.
                    </p>
                    <p v-else class="text-compact text-muted-foreground">Their Cav position names no section the portal knows.</p>
                </div>
                <Link href="/roster?show=unplaced" class="flex items-center gap-1 text-compact underline underline-offset-2" data-testid="unplaced-link">
                    Place them on the roster<PhArrowRight class="size-3.5" aria-hidden="true" />
                </Link>
            </section>
            <p v-else-if="unplacedCount === 0" data-testid="unplaced-count" class="px-6 py-2.5 text-caption text-muted-foreground">Every trooper is placed.</p>

            <p v-if="!total" class="px-6 py-6 text-compact text-muted-foreground" data-testid="inbox-empty">Nothing needs a look.</p>
        </div>
    </section>
</template>
