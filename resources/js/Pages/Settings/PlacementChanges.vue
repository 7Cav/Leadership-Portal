<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PhArrowRight, PhArrowsLeftRight, PhArrowUUpLeft, PhLockSimple } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import OrgStructureTabs from '@/components/settings/OrgStructureTabs.vue';
import { forumDate, zuluTime } from '@/lib/forumDate';

// Placement changes, Org structure's second tab (Story 10.20, the recommended design): every move between units the
// roster sync or an Admin wrote over the last days, newest first and grouped by day, so a wrong milpac edit is caught
// the day it happens. Each change is `{ at, trooperId, trooper, from, to, source, by, reversedAt, reverses }`
// (`Milpac\PlacementHistory::changesSince()`): `reversedAt` is when the move was undone (struck through), and `reverses`
// marks the move that undid one. Both keep the warning tint: a move undone at once is likely a wrong milpac edit.
const props = defineProps({
    changes: { type: Array, required: true },
    days: { type: Number, required: true },
    spans: { type: Array, required: true },
});

const SOURCES = { sync: 'Roster sync', manual: 'Admin' };

// Who made the move: the Admin by name where it was recorded (`by`, from 15NOV26), else the source.
const byLabel = (change) => (change.source === 'manual' && change.by ? change.by : (SOURCES[change.source] ?? 'Unknown'));

function move(change) {
    if (change.from && change.to) return `${change.from} to ${change.to}`;
    if (change.to) return `Placed in ${change.to}`;

    return `Left ${change.from}`;
}

function note(change) {
    if (change.reversedAt) return `Moved back ${forumDate(change.reversedAt)}. Likely a wrong milpac edit`;
    if (change.reverses) return 'Undoes the move before. Likely a milpac correction';

    return null;
}

// The changes by day (Zulu), newest first, as the server sends them.
const groups = computed(() => {
    const byDay = [];
    for (const change of props.changes) {
        const day = forumDate(change.at);
        const last = byDay.at(-1);
        if (last?.day === day) last.changes.push(change);
        else byDay.push({ day, changes: [change] });
    }
    return byDay;
});

const show = (days) => router.get('/settings/placement-changes', { days }, { preserveScroll: true });
</script>

<template>
    <Head title="Settings · Org structure · Placement changes · 7Cav Leadership Portal" />

    <PageHeader title="Org structure">
        <template #title-suffix>
            <Badge variant="neutral" class="ml-3 gap-1 align-middle" data-testid="admin-only"><PhLockSimple aria-hidden="true" />Admin only</Badge>
        </template>
        <template #meta>Every move between units, by the roster sync or an Admin. A trooper moved and put straight back is likely a wrong milpac edit, worth reporting to S1.</template>
        <template #tabs>
            <OrgStructureTabs current="changes">
                <div class="flex items-center gap-1 text-[13px]" role="group" aria-label="How far back">
                    <span class="mr-1 text-muted-foreground">Last</span>
                    <button
                        v-for="span in [...spans].sort((a, b) => a - b)"
                        :key="span"
                        type="button"
                        class="h-7 rounded-md px-2.5 tabular-nums"
                        :class="span === days ? 'bg-muted font-semibold text-foreground' : 'text-muted-foreground hover:bg-muted'"
                        :aria-pressed="span === days"
                        :data-testid="`span-${span}`"
                        @click="show(span)"
                    >
                        {{ span }} days
                    </button>
                </div>
            </OrgStructureTabs>
        </template>
    </PageHeader>

    <div v-if="changes.length" class="max-w-[960px] overflow-clip rounded-md border border-border bg-card">
        <table class="w-full text-[14px]">
            <thead>
                <tr class="border-b border-border text-left text-[12px] text-muted-foreground">
                    <th scope="col" class="h-9 w-24 px-3 font-medium">Time (Zulu)</th>
                    <th scope="col" class="h-9 px-3 font-medium">Trooper</th>
                    <th scope="col" class="h-9 px-3 font-medium">Move</th>
                    <th scope="col" class="h-9 w-44 px-3 font-medium">By</th>
                </tr>
            </thead>
            <tbody v-for="group in groups" :key="group.day" data-testid="placement-day">
                <tr>
                    <th scope="rowgroup" colspan="4" class="border-b border-border bg-muted/40 px-3 py-1 text-left text-[12px] font-semibold" data-testid="placement-day-heading">{{ group.day }}</th>
                </tr>
                <tr
                    v-for="(change, index) in group.changes"
                    :key="`${change.trooperId}-${change.at}-${index}`"
                    class="border-b border-border align-top last:border-b-0"
                    :class="(change.reversedAt || change.reverses) && 'bg-warning/8'"
                    data-testid="placement-change"
                >
                    <td class="px-3 py-2 font-mono text-[12px] text-muted-foreground tabular-nums">{{ zuluTime(change.at) }}</td>
                    <td class="px-3 py-2 font-medium">
                        <Link :href="`/troopers/${change.trooperId}`" class="underline-offset-2 hover:underline">{{ change.trooper }}</Link>
                    </td>
                    <td class="px-3 py-2">
                        <span class="flex flex-wrap items-center gap-x-2" :class="change.reversedAt && 'text-muted-foreground line-through decoration-muted-foreground/60'" data-testid="change-move">
                            <PhArrowUUpLeft v-if="change.reverses" class="size-4 text-info" aria-label="Undid an earlier move" />
                            <template v-if="change.from && change.to"
                                ><span class="font-mono text-[13px]">{{ change.from }}</span><PhArrowRight class="size-3.5 text-muted-foreground" aria-hidden="true" /><span class="font-mono text-[13px]">{{ change.to }}</span></template
                            >
                            <template v-else>{{ move(change) }}</template>
                            <span v-if="change.from && change.to" class="sr-only">{{ move(change) }}</span>
                        </span>
                        <span v-if="note(change)" class="block text-[12px] text-muted-foreground" data-testid="change-note">{{ note(change) }}</span>
                    </td>
                    <td class="px-3 py-2" :class="change.source === 'sync' && 'text-muted-foreground'" data-testid="change-by">{{ byLabel(change) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <EmptyState v-else :icon="PhArrowsLeftRight" :title="`No placement changes in the last ${days} days`" class="max-w-[960px] py-10">
        Nobody changed unit. Moves made before then are on each trooper's page.
    </EmptyState>
</template>
