<script setup>
import { computed } from 'vue';
import { PhFlask, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { floating, input, panel, select, table } from '../foundation/foundation.js';
import { demo } from './data.js';

// Demo data, built as recommended: one plain form (a unit and how many weeks, then Generate or Purge) and what is in the
// portal now, as a small table. The last run is a success notice; purging asks first, in a dialog that names exactly
// what goes. Only reachable while DEMO_TOOLS is on, which the page says up front.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['ready', 'generated', 'purge'].includes(value) },
});

const generated = computed(() => props.screen !== 'ready');
</script>

<template>
    <AppShell active="demo" :crumbs="['Administration', 'Demo data']" title="Demo data" description="Plausible past weeks of roll calls, SP marks and staff reports for a unit’s real troopers, for a demo. Demo tools are on in this environment.">
        <div class="max-w-[760px] space-y-6">
            <FNotice v-if="generated" tone="success" title="Generated">{{ demo.result.summary }} <span class="text-muted-foreground">{{ demo.result.at }}</span></FNotice>

            <section :class="[panel, 'px-6 py-5']" aria-labelledby="d-form">
                <h2 id="d-form" class="font-semibold">Generate or purge</h2>
                <p class="mb-4 text-compact text-muted-foreground">Covers the unit and everything under it.</p>
                <div class="grid grid-cols-[minmax(0,1fr)_140px] gap-3">
                    <label class="block"><span class="mb-1.5 block text-compact font-semibold">Unit</span><select :class="select"><option>{{ demo.unit }}</option></select><span class="mt-1 block text-caption text-muted-foreground">{{ demo.covers }}</span></label>
                    <label class="block"><span class="mb-1.5 block text-compact font-semibold">Weeks back</span><input :class="input" type="number" :value="demo.weeks" min="1" :max="demo.maxWeeks" /><span class="mt-1 block text-caption text-muted-foreground">Up to {{ demo.maxWeeks }}</span></label>
                </div>
                <div class="mt-4 flex gap-2"><FButton variant="primary"><PhFlask class="size-4" aria-hidden="true" />Generate</FButton><FButton variant="ghost">Purge this unit’s demo data</FButton></div>
            </section>

            <section aria-labelledby="d-now">
                <h2 id="d-now" class="mb-2 font-semibold">In the portal now</h2>
                <div :class="table.wrap">
                    <table :class="table.table">
                        <thead><tr :class="table.headRow"><th :class="table.th" scope="col">Unit</th><th :class="table.th" scope="col">Weeks</th><th :class="[table.th, 'text-right']" scope="col">Roll calls</th><th :class="[table.th, 'text-right']" scope="col">SP marks</th><th :class="[table.th, 'text-right']" scope="col">Reports</th></tr></thead>
                        <tbody>
                            <tr v-for="row in demo.existing" :key="row.unit" :class="table.row">
                                <td :class="[table.td, 'font-medium']">{{ row.unit }}</td>
                                <td :class="[table.td, 'text-compact']">{{ generated && row.unit === 'Alpha Company' ? '24Oct26 – 5Dec26' : row.weeks }}</td>
                                <td :class="[table.td, 'text-right tabular-nums']">{{ generated && row.unit === 'Alpha Company' ? 96 : row.rollcalls }}</td>
                                <td :class="[table.td, 'text-right tabular-nums']">{{ (generated && row.unit === 'Alpha Company' ? 6240 : row.marks).toLocaleString('en-US') }}</td>
                                <td :class="[table.td, 'text-right tabular-nums']">{{ generated && row.unit === 'Alpha Company' ? 104 : row.reports }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-caption text-muted-foreground">Demo data is marked as such everywhere it shows, and never sent to the forum or the sheet.</p>
            </section>
        </div>

        <!-- Purge: names exactly what goes -->
        <div v-if="screen === 'purge'" class="fixed inset-0 z-40 grid place-items-center bg-[hsl(75_20%_10%/0.35)]">
            <div :class="[floating, 'w-[480px] p-6']" role="dialog" aria-labelledby="d-purge">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="d-purge" class="text-heading font-semibold">Purge Alpha Company’s demo data?</h2>
                    <button type="button" class="grid size-8 shrink-0 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </div>
                <p class="mt-1">96 roll calls, 6,240 SP marks and 104 staff reports go, from 24Oct26 to 5Dec26. Real roll calls, marks and reports stay.</p>
                <div class="mt-5 flex justify-end gap-2"><FButton variant="ghost">Cancel</FButton><FButton variant="danger">Purge demo data</FButton></div>
            </div>
        </div>
    </AppShell>
</template>
