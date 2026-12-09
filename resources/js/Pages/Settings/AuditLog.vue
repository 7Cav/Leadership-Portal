<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PhCaretLeft, PhCaretRight, PhListMagnifyingGlass, PhLockSimple } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import UserFilterPicker from '@/components/UserFilterPicker.vue';
import { forumZulu } from '@/lib/forumDate';

// Flat entries + option lists (mirrors `StaffGrants.vue`'s flat-props pattern). `entries` is a
// Laravel paginator serialized as-is — `data` plus the standard pagination metadata — so no
// reshaping happens here. Each entry's `subject` (or null) names what it is about, `changes` (`[{ field, from, to }]`) lists
// what it changed, `link` (`{ href, label }`, or null) is where to see it, and `page` (the same shape, or null) the page
// the change was made on, all resolved
// by the server for the whole page at once.
const props = defineProps({
    entries: { type: Object, required: true },
    filters: { type: Object, required: true },
    actorOptions: { type: Array, required: true },
    actionOptions: { type: Array, required: true },
    // Every unit in tree order, `[{ id, label, depth }]`: the unit filter keeps the entries about a unit or anything under it.
    unitOptions: { type: Array, default: () => [] },
});

// The unit filter's rows, each indented under its parent.
const unitRows = computed(() => props.unitOptions.map((unit) => ({ value: unit.id, label: unit.label, depth: unit.depth })));
const actionRows = computed(() => props.actionOptions.map((action) => ({ value: action, label: action })));

const filters = reactive({
    actor_id: props.filters.actor_id ?? null,
    action: props.filters.action ?? null,
    unit_id: props.filters.unit_id ?? null,
    target_type: props.filters.target_type ?? '',
    target_id: props.filters.target_id ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
});

function applyFilters() {
    router.get('/settings/audit-log', filters, { preserveState: true, preserveScroll: true });
}

function clearFilters() {
    filters.actor_id = null;
    filters.action = null;
    filters.unit_id = null;
    filters.target_type = '';
    filters.target_id = '';
    filters.date_from = '';
    filters.date_to = '';
    applyFilters();
}

function goTo(url) {
    if (url === null) {
        return;
    }
    router.get(url, {}, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <Head title="Settings · Audit log · 7Cav Leadership Portal" />

    <div class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight">Audit log</h1>
            </div>
            <Badge variant="neutral" class="gap-1"><PhLockSimple aria-hidden="true" />Admin only</Badge>
        </div>

        <Card class="min-w-0 gap-0 py-0">
            <form
                data-testid="filter-form"
                class="grid gap-3 border-b border-border p-4 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-7"
                @submit.prevent="applyFilters"
            >
                <div class="grid gap-1.5">
                    <Label for="filter-user">User</Label>
                    <UserFilterPicker id="filter-user" v-model="filters.actor_id" :users="actorOptions" testid="filter-actor_id" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-action">Action</Label>
                    <SearchSelect
                        id="filter-action"
                        v-model="filters.action"
                        :options="actionRows"
                        any-label="Any action"
                        search-placeholder="Search actions"
                        empty-text="No action matches that search."
                        testid="filter-action"
                    />
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-unit">Unit</Label>
                    <SearchSelect
                        id="filter-unit"
                        v-model="filters.unit_id"
                        :options="unitRows"
                        any-label="Any unit"
                        search-placeholder="Search units"
                        empty-text="No unit matches that search."
                        testid="filter-unit_id"
                        aria-describedby="filter-unit-help"
                        content-class="w-96 max-w-[calc(100vw-2rem)]"
                    />
                    <span id="filter-unit-help" class="sr-only">Includes every unit under the one chosen.</span>
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-target-type">Target type</Label>
                    <Input id="filter-target-type" v-model="filters.target_type" data-testid="filter-target_type" type="text" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-target-id">Target ID</Label>
                    <Input id="filter-target-id" v-model="filters.target_id" data-testid="filter-target_id" type="text" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-from">From</Label>
                    <Input id="filter-from" v-model="filters.date_from" data-testid="filter-date_from" type="date" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="filter-to">To</Label>
                    <Input id="filter-to" v-model="filters.date_to" data-testid="filter-date_to" type="date" />
                </div>

                <div class="col-span-full flex gap-2">
                    <Button variant="primary" type="submit" data-testid="apply-filters">Apply filters</Button>
                    <Button type="button" variant="secondary" data-testid="clear-filters" @click="clearFilters">Clear</Button>
                </div>
            </form>

            <Table v-if="entries.data.length" sticky-header class="text-[13px]">
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="h-8 px-4 text-xs font-medium text-muted-foreground">User</TableHead>
                        <TableHead class="h-8 text-xs font-medium text-muted-foreground">Action</TableHead>
                        <TableHead class="h-8 text-xs font-medium text-muted-foreground">Target</TableHead>
                        <TableHead class="h-8 text-xs font-medium text-muted-foreground">Reason</TableHead>
                        <TableHead class="h-8 text-xs font-medium text-muted-foreground">Digest</TableHead>
                        <TableHead class="h-8 px-4 text-xs font-medium text-muted-foreground">Time (Zulu)</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="entry in entries.data" :key="entry.id" :data-testid="`entry-row-${entry.id}`" class="align-top">
                        <TableCell class="px-4 font-medium">
                            {{ entry.actor }}
                            <span v-if="entry.onBehalfOf" class="block text-xs font-normal text-destructive" data-testid="on-behalf-of">
                                acting as {{ entry.onBehalfOf }}
                            </span>
                        </TableCell>
                        <TableCell class="font-mono text-xs">{{ entry.action }}</TableCell>
                        <TableCell class="max-w-[48ch] whitespace-normal text-xs">
                            <div v-if="entry.subject" class="font-medium text-foreground" :data-testid="`subject-${entry.id}`">{{ entry.subject }}</div>
                            <ul v-if="entry.changes?.length" class="mt-0.5 space-y-0.5 text-muted-foreground" :data-testid="`changes-${entry.id}`">
                                <li v-for="(change, index) in entry.changes" :key="index">
                                    {{ change.field }}<template v-if="change.from !== null || change.to !== null">: {{ change.from ?? 'none' }} → {{ change.to ?? 'none' }}</template>
                                </li>
                            </ul>
                            <Link
                                v-if="entry.link"
                                :href="entry.link.href"
                                class="mt-0.5 inline-block text-foreground underline underline-offset-2 hover:decoration-2"
                                :class="{ 'font-medium': !entry.subject }"
                                :data-testid="`target-link-${entry.id}`"
                                >{{ entry.link.label }}</Link
                            >
                            <div class="font-mono text-muted-foreground" :class="{ 'mt-0.5': entry.link }">{{ entry.target_type }}#{{ entry.target_id }}</div>
                            <p v-if="entry.page" class="mt-0.5 text-muted-foreground" :data-testid="`page-link-${entry.id}`">
                                Made on
                                <Link :href="entry.page.href" class="text-foreground underline underline-offset-2 hover:decoration-2" :title="entry.page.href">{{
                                    entry.page.label
                                }}</Link>
                            </p>
                        </TableCell>
                        <TableCell class="max-w-[28ch] whitespace-normal">
                            <template v-if="entry.reason">{{ entry.reason }}</template>
                            <span v-else class="text-muted-foreground">None given</span>
                        </TableCell>
                        <TableCell class="font-mono text-xs text-muted-foreground" :title="entry.content_digest">{{ entry.content_digest.slice(0, 12) }}</TableCell>
                        <TableCell class="px-4 tabular-nums">{{ forumZulu(entry.created_at) }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <EmptyState v-else :icon="PhListMagnifyingGlass" title="No audit entries match these filters" class="py-10">
                Widen the date range or clear a filter to see more.
            </EmptyState>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-2.5 text-xs text-muted-foreground">
                <span class="tabular-nums">{{ entries.total }} total, page {{ entries.current_page }} of {{ entries.last_page }}</span>
                <div class="flex gap-2">
                    <Button variant="secondary" size="sm" data-testid="prev-page" :disabled="!entries.prev_page_url" @click="goTo(entries.prev_page_url)">
                        <PhCaretLeft aria-hidden="true" />Previous
                    </Button>
                    <Button variant="secondary" size="sm" data-testid="next-page" :disabled="!entries.next_page_url" @click="goTo(entries.next_page_url)">
                        Next<PhCaretRight aria-hidden="true" />
                    </Button>
                </div>
            </div>
        </Card>
    </div>
</template>
