<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PhCaretDown, PhEye } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import UserFilterPicker from '@/components/UserFilterPicker.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import Pagination from '@/components/patterns/Pagination.vue';
import { byDay } from '@/lib/auditActions';
import { forumDate, zuluTime } from '@/lib/forumDate';

// Story 10.22, the activity log as recommended (Rework/Activity log/Recommended: List, Empty): the audit log's frame
// (filter chips, entries by day) for its one job, retracing what someone opened before they reported a bug. Every user
// until one is picked; a view-as is a quiet tag on the visit, an act-as a red one.
//
// The pages each user opened (#382), newest first. `visits` is a Laravel paginator as-is. Each visit is
// `{ id, user, url, actingAs, viewingAs, visited_at }`; `actingAs` / `viewingAs` are what the shell named for an act as
// or a view as in effect on that visit, or null.
const props = defineProps({
    visits: { type: Object, required: true },
    filters: { type: Object, required: true },
    userOptions: { type: Array, required: true },
    retentionDays: { type: Number, required: true },
});

const filters = reactive({
    user_id: props.filters.user_id ?? null,
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
});

function applyFilters() {
    router.get('/settings/activity-log', filters, { preserveState: true, preserveScroll: true });
}

function clearFilters() {
    filters.user_id = null;
    filters.date_from = '';
    filters.date_to = '';
    applyFilters();
}

// The dates chip opens a fold with From and To.
const datesOpen = ref(false);
const day = (value) => forumDate(`${value}T00:00:00Z`);
const datesChip = computed(() => {
    // The chip says what the list is filtered by: the applied dates, not ones typed in the fold and not yet applied.
    const { date_from: from, date_to: to } = props.filters;
    if (from && to) return `${day(from)} – ${day(to)}`;
    if (from) return `From ${day(from)}`;
    if (to) return `To ${day(to)}`;
    return 'Any date';
});

// A span sets From to that many days back, today included, and clears To; it applies at once. Days are UTC (AD-11).
const SPANS = [
    { value: '1', label: 'Today', days: 1 },
    { value: '7', label: 'Last 7 days', days: 7 },
    { value: '30', label: 'Last 30 days', days: 30 },
    { value: 'any', label: 'Any time', days: null },
];
const daysBack = (days) => new Date(Date.now() - (days - 1) * 86_400_000).toISOString().slice(0, 10);
const span = computed(() => {
    const applied = props.filters;
    if (!applied.date_from && !applied.date_to) return 'any';
    if (applied.date_to) return null;
    return SPANS.find((option) => option.days && daysBack(option.days) === applied.date_from)?.value ?? null;
});
const spanChip = computed(() => SPANS.find((option) => option.value === span.value)?.label ?? 'Custom span');

function pickSpan(value) {
    const option = SPANS.find((candidate) => candidate.value === value);
    filters.date_from = option.days ? daysBack(option.days) : '';
    filters.date_to = '';
    applyFilters();
}

const groups = computed(() => byDay(props.visits.data, (visit) => visit.visited_at));
const allUsers = computed(() => !props.filters.user_id);

// Pages go through the server with the filters as applied, as its own paging links do.
const page = computed({
    get: () => props.visits.current_page,
    set: (value) => {
        const applied = Object.fromEntries(Object.entries(props.filters).filter(([, v]) => v !== null && v !== undefined && v !== ''));
        router.get('/settings/activity-log', { ...applied, page: value }, { preserveState: true, preserveScroll: true });
    },
});

// A portal address opens as a link; anything else stays text. A backslash or control character, which a browser may
// read as `/` or drop, keeps it text, as `AuditLogController::pageLink()` does (Story 10.22 review findings).
// eslint-disable-next-line no-control-regex
const local = (url) => url.startsWith('/') && !url.startsWith('//') && !/[\u0000-\u001F\u007F\\]/.test(url);

const pickedUser = computed(() => props.userOptions.find((user) => String(user.id) === String(props.filters.user_id))?.username ?? null);
const emptyTitle = computed(() => {
    const who = pickedUser.value;
    const did = who ? `${who} opened no pages` : 'No pages were opened';
    if (span.value === '1') return `${did} today`;
    if (span.value && span.value !== 'any') return `${did} in the ${spanChip.value.toLowerCase()}`;
    if (span.value === null) return `${did} in these dates`;
    return did;
});
</script>

<template>
    <Head title="Settings · Activity log · 7Cav Leadership Portal" />

    <div class="max-w-[960px]" data-testid="activity-log-page">
        <PageHeader title="Activity log">
            <template #meta>
                <span data-testid="retention">The pages each person opened, to retrace a bug report. Kept for {{ retentionDays }} days, addresses and times only.</span>
            </template>
        </PageHeader>

        <form data-testid="filter-form" class="mb-4" @submit.prevent="applyFilters">
            <div class="flex flex-wrap items-center gap-2">
                <UserFilterPicker id="filter-user" v-model="filters.user_id" :users="userOptions" testid="filter-user_id" prefix="User" button-class="w-auto max-w-64" />
                <Button type="button" class="h-8 bg-card px-2.5 text-[13px] font-normal" :aria-expanded="datesOpen" aria-controls="activity-dates" data-testid="dates-chip" @click="datesOpen = !datesOpen">
                    {{ datesChip }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                </Button>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button type="button" class="h-8 bg-card px-2.5 text-[13px] font-normal" data-testid="span-chip">
                            {{ spanChip }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start">
                        <DropdownMenuRadioGroup :model-value="span ?? ''" @update:model-value="pickSpan">
                            <DropdownMenuRadioItem v-for="option in SPANS" :key="option.value" :value="option.value" :data-testid="`span-${option.value}`">{{ option.label }}</DropdownMenuRadioItem>
                        </DropdownMenuRadioGroup>
                    </DropdownMenuContent>
                </DropdownMenu>
                <Button variant="primary" size="sm" type="submit" data-testid="apply-filters">Apply</Button>
                <Button variant="ghost" size="sm" type="button" data-testid="clear-filters" @click="clearFilters">Clear</Button>
            </div>
            <div v-show="datesOpen" id="activity-dates" class="mt-2 flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3" data-testid="dates-fold">
                <div class="grid gap-1.5">
                    <Label for="filter-from">From</Label>
                    <Input id="filter-from" v-model="filters.date_from" data-testid="filter-date_from" type="date" class="h-8" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="filter-to">To</Label>
                    <Input id="filter-to" v-model="filters.date_to" data-testid="filter-date_to" type="date" class="h-8" />
                </div>
            </div>
        </form>

        <EmptyState v-if="!visits.data.length" :title="emptyTitle" class="py-12" data-testid="activity-empty">
            Visits older than {{ retentionDays }} days are gone. Try a longer span, or check they signed in.
        </EmptyState>

        <div v-else class="overflow-clip rounded-md border border-border bg-card">
            <Table class="text-[14px]">
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="h-9 w-[84px] px-4 text-[12px] font-medium text-muted-foreground">Time</TableHead>
                        <TableHead class="h-9 px-4 text-[12px] font-medium text-muted-foreground">Address</TableHead>
                        <TableHead v-if="allUsers" class="h-9 px-4 text-[12px] font-medium text-muted-foreground">User</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody v-for="group in groups" :key="group.day" :data-testid="`day-${group.day}`">
                    <TableRow class="hover:bg-transparent">
                        <th scope="rowgroup" :colspan="allUsers ? 3 : 2" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-[12px] font-semibold">{{ group.label }}</th>
                    </TableRow>
                    <TableRow v-for="visit in group.rows" :key="visit.id" class="align-top" :data-testid="`visit-row-${visit.id}`">
                        <TableCell class="px-4 py-2 font-mono text-[12px] text-muted-foreground">{{ zuluTime(visit.visited_at) }}</TableCell>
                        <TableCell class="px-4 py-2 whitespace-normal">
                            <Link v-if="local(visit.url)" :href="visit.url" class="font-mono text-[13px] break-all hover:underline" data-testid="visit-url">{{ visit.url }}</Link>
                            <span v-else class="font-mono text-[13px] break-all" data-testid="visit-url">{{ visit.url }}</span>
                            <span v-if="visit.viewingAs" class="ml-2 inline-flex items-center gap-1 text-[12px] text-muted-foreground" data-testid="viewing-as">
                                <PhEye class="size-3.5" aria-hidden="true" />Viewing as {{ visit.viewingAs }}
                            </span>
                            <span v-if="visit.actingAs" class="ml-2 text-[12px] text-destructive" data-testid="acting-as">Acting as {{ visit.actingAs }}</span>
                        </TableCell>
                        <TableCell v-if="allUsers" class="px-4 py-2 font-medium" data-testid="visit-user">{{ visit.user }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <Pagination v-if="visits.last_page > 1" v-model:page="page" :per-page="visits.per_page" :sizes="[visits.per_page]" :total="visits.total" />
        </div>
    </div>
</template>
