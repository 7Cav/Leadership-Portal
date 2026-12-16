<script setup>
import { PhArrowRight, PhX } from '@phosphor-icons/vue';
import FButton from '../foundation/FButton.vue';
import { floating, input, select } from '../foundation/foundation.js';
import { move } from './data.js';

// Moving a unit (variant A's dialog, also the picked one): where it goes, the designation before and after, what
// changes, and a reason, before anything moves.
</script>

<template>
    <div class="fixed inset-0 z-40 grid place-items-center bg-[hsl(75_20%_10%/0.35)]">
        <div :class="[floating, 'w-[560px] p-6']" role="dialog" aria-labelledby="a-move">
            <div class="flex items-start justify-between gap-3">
                <div><h2 id="a-move" class="text-heading font-semibold">Move {{ move.unit.name }} {{ move.unit.callsign }}</h2><p class="text-muted-foreground">From {{ move.from }}</p></div>
                <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
            </div>
            <label class="mt-4 block"><span class="mb-1.5 block text-compact font-semibold">Move under</span><select :class="select"><option>{{ move.to }}</option></select></label>
            <p class="mt-3 flex items-center gap-2 rounded-md bg-muted px-3 py-2">
                <span class="font-mono">{{ move.unit.callsign }}</span><PhArrowRight class="size-4 text-muted-foreground" aria-hidden="true" /><span class="font-mono font-semibold">{{ move.newCallsign }}</span>
                <span class="ml-auto text-caption text-muted-foreground">{{ move.newName }}, the next free number</span>
            </p>
            <h3 class="mt-4 text-compact font-semibold">What changes</h3>
            <ul class="mt-1 list-disc space-y-1 pl-5 text-compact"><li v-for="line in move.outcome" :key="line">{{ line }}</li></ul>
            <label class="mt-4 block"><span class="mb-1.5 block text-compact font-semibold">Reason</span><input :class="input" placeholder="Who asked for it" /></label>
            <div class="mt-5 flex justify-end gap-2"><FButton variant="ghost">Cancel</FButton><FButton variant="primary" disabled>Move unit</FButton></div>
        </div>
    </div>
</template>
