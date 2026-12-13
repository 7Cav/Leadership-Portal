<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhEye } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import { table } from '../foundation/foundation.js';
import { activity } from './data.js';

// Activity log, built as recommended: the same frame as the audit log (a slim filter bar, entries by day), for the one
// job it has: retracing what someone opened before they reported a bug. Starts on a person, since that is how it is used;
// a view-as or act-as in effect is a quiet tag on the visit.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['list', 'empty'].includes(value) },
});

const empty = computed(() => props.screen === 'empty');
const chip = 'inline-flex h-8 items-center gap-1.5 rounded-md border border-input bg-card px-2.5 text-compact hover:bg-muted';
</script>

<template>
    <AppShell active="activity" :crumbs="['Administration', 'Activity log']" title="Activity log" :description="`The pages each person opened, to retrace a bug report. Kept for ${activity.retentionDays} days.`">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <button type="button" :class="chip">User: <span class="font-medium">{{ empty ? 'PFC H. Nakamura' : activity.user }}</span><PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" /></button>
            <button type="button" :class="chip">Last 7 days<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" /></button>
        </div>

        <div v-if="empty" class="rounded-md border border-dashed border-border px-6 py-12 text-center">
            <p class="font-semibold">PFC H. Nakamura opened no pages in the last 7 days</p>
            <p class="mt-1 text-muted-foreground">Visits older than {{ activity.retentionDays }} days are gone. Try a longer span, or check they signed in.</p>
        </div>

        <div v-else :class="[table.wrap, 'max-w-[860px]']">
            <table :class="table.table">
                <thead><tr :class="table.headRow"><th :class="[table.th, 'w-[76px]']" scope="col">Time</th><th :class="table.th" scope="col">Page</th><th :class="table.th" scope="col"><span class="sr-only">Address</span></th></tr></thead>
                <tbody v-for="group in activity.days" :key="group.day">
                    <tr><th scope="rowgroup" colspan="3" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-caption font-semibold">{{ group.day }}</th></tr>
                    <tr v-for="visit in group.visits" :key="visit.at" :class="table.row">
                        <td :class="[table.td, 'font-mono text-caption text-muted-foreground']">{{ visit.at }}</td>
                        <td :class="table.td">
                            <a href="#" class="hover:underline">{{ visit.page }}</a>
                            <span v-if="visit.viewingAs" class="ml-2 inline-flex items-center gap-1 text-caption text-muted-foreground"><PhEye class="size-3.5" aria-hidden="true" />{{ visit.viewingAs }}</span>
                        </td>
                        <td :class="[table.td, 'text-right font-mono text-caption text-muted-foreground']">{{ visit.url }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppShell>
</template>
