<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PhSealQuestion } from '@phosphor-icons/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import AuditLogTabs from '@/components/settings/AuditLogTabs.vue';
import { forumDate, weekLabel } from '@/lib/forumDate';

// Audit log > Make-up checks (#661, Admins only; S2 and JAG may follow): every make-up a leader marked by hand over the last weeks,
// set against what the game servers saw (`Rollcall\MakeupDiscrepancies`). Counted per trooper who got the make-up and
// per leader who marked it, most "not seen" first. A leader's word is enough to mark one: this only shows a pattern,
// and nothing here is shown to leaders. Rows: `{ id, name, total, notSeen, seen, unknown, share }`; checks:
// `{ id, week, trooperId, trooper, section, what, markedById, markedBy, at, evidence }`.
const props = defineProps({
    byTrooper: { type: Array, required: true },
    byLeader: { type: Array, required: true },
    checks: { type: Array, required: true },
    from: { type: String, required: true },
    weeks: { type: Number, required: true },
    spans: { type: Array, required: true },
});

const EVIDENCE = {
    seen: { label: 'Seen', tone: 'good' },
    listed: { label: 'Listed by host', tone: 'neutral' },
    not_seen: { label: 'Not seen', tone: 'warn' },
    unknown: { label: 'Not read', tone: 'neutral' },
};

// The list below the two tallies, narrowed to one trooper or leader when a row is picked.
const filter = ref(null);
const shown = computed(() =>
    filter.value === null ? props.checks : props.checks.filter((check) => (filter.value.by === 'trooper' ? check.trooperId === filter.value.id : check.markedById === filter.value.id)),
);

const pick = (by, row) => (filter.value = filter.value?.by === by && filter.value.id === row.id ? null : { by, id: row.id, name: row.name });
const show = (weeks) => router.get('/settings/makeup-checks', { weeks }, { preserveScroll: true });
const tables = computed(() => [
    { by: 'trooper', title: 'By trooper', rows: props.byTrooper, testid: 'by-trooper' },
    { by: 'leader', title: 'By leader who marked it', rows: props.byLeader, testid: 'by-leader' },
]);
</script>

<template>
    <Head title="Audit log · Make-up checks · 7Cav Leadership Portal" />

    <PageHeader title="Audit log">
        <template #tabs>
            <AuditLogTabs current="makeups">
                <div class="flex items-center gap-1 text-compact" role="group" aria-label="How far back">
                    <span class="mr-1 text-muted-foreground">Last</span>
                    <button
                        v-for="span in [...spans].sort((a, b) => a - b)"
                        :key="span"
                        type="button"
                        class="h-7 rounded-md px-2.5 tabular-nums"
                        :class="span === weeks ? 'bg-muted font-semibold text-foreground' : 'text-muted-foreground hover:bg-muted'"
                        :aria-pressed="span === weeks"
                        :data-testid="`span-${span}`"
                        @click="show(span)"
                    >
                        {{ span }} weeks
                    </button>
                </div>
            </AuditLogTabs>
        </template>
    </PageHeader>

    <p class="mb-4 max-w-[75ch] text-compact text-muted-foreground" data-testid="makeup-checks-intro">
        Make-ups leaders marked by hand since {{ forumDate(`${from}T00:00:00Z`) }}, against what the game servers saw. A leader's word is enough to mark one, so a
        make-up the servers did not show still counts. Only Admins see this page.
    </p>

    <EmptyState v-if="!checks.length" :icon="PhSealQuestion" :title="`No make-ups marked by hand in the last ${weeks} weeks`" class="max-w-[960px] py-10" />

    <template v-else>
        <div class="grid max-w-[1100px] gap-4 lg:grid-cols-2">
            <section v-for="table in tables" :key="table.by" class="overflow-hidden rounded-md border border-border bg-card" :data-testid="table.testid">
                <h2 class="border-b border-border bg-muted px-4 py-2 text-compact font-semibold">{{ table.title }}</h2>
                <table class="w-full border-collapse text-left text-body">
                    <thead>
                        <tr class="text-caption text-muted-foreground">
                            <th scope="col" class="h-9 px-4 font-semibold">Name</th>
                            <th scope="col" class="h-9 w-[70px] px-2 text-right font-semibold">Marked</th>
                            <th scope="col" class="h-9 w-[80px] px-2 text-right font-semibold">Not seen</th>
                            <th scope="col" class="h-9 w-[70px] px-4 text-right font-semibold" title="Of the make-ups the servers could have shown">Share</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in table.rows"
                            :key="row.id ?? 'none'"
                            class="h-10 cursor-pointer border-t border-border hover:bg-muted/50"
                            :class="filter?.by === table.by && filter.id === row.id && 'bg-muted'"
                            :data-row="row.id"
                            @click="pick(table.by, row)"
                        >
                            <td class="px-4 font-medium">{{ row.name }}</td>
                            <td class="px-2 text-right tabular-nums">{{ row.total }}</td>
                            <td class="px-2 text-right tabular-nums" :class="row.notSeen && 'font-semibold text-warning'">{{ row.notSeen }}</td>
                            <td class="px-4 text-right text-muted-foreground tabular-nums">{{ row.notSeen + row.seen ? `${row.share}%` : '–' }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>

        <section class="mt-6 max-w-[1100px] overflow-hidden rounded-md border border-border bg-card" data-testid="makeup-checks-list">
            <h2 class="flex items-center justify-between border-b border-border bg-muted px-4 py-2 text-compact font-semibold">
                <span>{{ filter ? `Make-ups for ${filter.by === 'trooper' ? '' : 'marked by '}${filter.name}` : 'Every make-up marked by hand' }}</span>
                <button v-if="filter" type="button" class="text-caption font-normal underline underline-offset-2" data-testid="makeup-checks-clear" @click="filter = null">Show all</button>
            </h2>
            <table class="w-full border-collapse text-left text-body">
                <thead>
                    <tr class="text-caption text-muted-foreground">
                        <th scope="col" class="h-9 px-4 font-semibold">Week</th>
                        <th scope="col" class="h-9 px-4 font-semibold">Trooper</th>
                        <th scope="col" class="h-9 px-4 font-semibold">Make-up</th>
                        <th scope="col" class="h-9 px-4 font-semibold">Marked by</th>
                        <th scope="col" class="h-9 px-4 font-semibold">Servers</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="check in shown" :key="check.id" class="h-10 border-t border-border" data-testid="makeup-check">
                        <td class="px-4 whitespace-nowrap tabular-nums">{{ weekLabel(check.week) }}</td>
                        <td class="px-4">
                            <Link :href="`/troopers/${check.trooperId}`" class="font-medium underline-offset-2 hover:underline">{{ check.trooper }}</Link>
                            <span class="block text-caption text-muted-foreground">{{ check.section }}</span>
                        </td>
                        <td class="px-4">{{ check.what }}</td>
                        <td class="px-4">{{ check.markedBy }}</td>
                        <td class="px-4">
                            <StatusLabel :tone="EVIDENCE[check.evidence]?.tone ?? 'neutral'" :data-evidence="check.evidence">{{ EVIDENCE[check.evidence]?.label ?? check.evidence }}</StatusLabel>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </template>
</template>
