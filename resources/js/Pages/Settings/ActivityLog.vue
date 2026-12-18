<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PhCaretDown, PhEye } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import UserFilterPicker from '@/components/UserFilterPicker.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import Pagination from '@/components/patterns/Pagination.vue';
import { byDay } from '@/lib/auditActions';
import { forumDate, zuluTime } from '@/lib/forumDate';
import { locate } from '@/Layouts/navigation';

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

// Every chip applies at once, as the story's do: a user picked, a span picked, a date picked in the fold.
function pickUser(value) {
    filters.user_id = value;
    applyFilters();
}

function applyFilters() {
    router.get('/settings/activity-log', filters, { preserveState: true, preserveScroll: true });
}

// One chip for when: a span from its menu, or From and To in a fold under the chips ("Pick dates…").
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
// A span names itself; dates that are no span name the dates as applied.
const spanChip = computed(() => SPANS.find((option) => option.value === span.value)?.label ?? datesChip.value);

function pickSpan(value) {
    const option = SPANS.find((candidate) => candidate.value === value);
    filters.date_from = option.days ? daysBack(option.days) : '';
    filters.date_to = '';
    applyFilters();
}

// An address broken only after a "/", "?", "&" or "=" (a <wbr> after each), never mid-word as break-all did on a phone
// ("/settings/audi t-log", 13DEC26). A single part longer than the cell still wraps anywhere, so nothing overflows.
const segments = (url) => url.split(/(?<=[/?&=])/);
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
// The page's name, as the sidebar and breadcrumb call it ("Roster", "Roster › Trooper"), so the list reads as pages
// rather than addresses. The address stays beside it for retracing the exact view. An address the sidebar does not
// know (an old route, an outside one) has no name and shows as the address alone.
const CHILD_NAMES = {
    '/troopers/': 'Trooper', '/readiness/': 'Training readiness', '/docs/': 'Guide', '/settings/placement-changes': 'Placement changes',
    '/settings/who-can-sign-in': 'Who can sign in',
    '/settings/makeup-checks': 'Make-up checks',
};
function pageName(url) {
    if (!local(url)) return null;
    const found = locate(url);
    if (!found) return null;
    if (!found.nested) return found.item.label;
    const path = url.split(/[?#]/)[0];
    const child = Object.entries(CHILD_NAMES).find(([prefix]) => path.startsWith(prefix));

    return child ? `${found.item.label} › ${child[1]}` : found.item.label;
}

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
    <Head title="Activity log · 7Cav Leadership Portal" />

    <div data-testid="activity-log-page">
        <PageHeader title="Activity log" class="mb-5! border-b-0! pb-0!">
            <template #meta>
                <span data-testid="retention">The pages each person opened, to retrace a bug report. Kept for {{ retentionDays }} days.</span>
            </template>
        </PageHeader>

        <form data-testid="filter-form" class="mb-4" @submit.prevent="applyFilters">
            <div class="flex flex-wrap items-center gap-2">
                <UserFilterPicker id="filter-user" :model-value="filters.user_id" :users="userOptions" testid="filter-user_id" prefix="User" @update:model-value="pickUser" any-label="Anyone" button-class="w-auto max-w-64" />
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button type="button" class="h-8 bg-card px-2.5 text-compact font-normal" data-testid="span-chip">
                            {{ spanChip }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start">
                        <DropdownMenuRadioGroup :model-value="span ?? ''" @update:model-value="pickSpan">
                            <DropdownMenuRadioItem v-for="option in SPANS" :key="option.value" :value="option.value" :data-testid="`span-${option.value}`">{{ option.label }}</DropdownMenuRadioItem>
                        </DropdownMenuRadioGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem data-testid="span-dates" @select="datesOpen = true">Pick dates…</DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
            <div v-show="datesOpen" id="activity-dates" class="mt-2 flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3" data-testid="dates-fold">
                <div class="grid gap-1.5">
                    <Label for="filter-from">From</Label>
                    <Input id="filter-from" v-model="filters.date_from" data-testid="filter-date_from" @change="applyFilters" type="date" class="h-8" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="filter-to">To</Label>
                    <Input id="filter-to" v-model="filters.date_to" data-testid="filter-date_to" @change="applyFilters" type="date" class="h-8" />
                </div>
            </div>
        </form>

        <EmptyState v-if="!visits.data.length" :title="emptyTitle" class="py-12 [&>p]:max-w-none" data-testid="activity-empty">
            Visits older than {{ retentionDays }} days are gone. Try a longer span, or check they signed in.
        </EmptyState>

        <div v-else class="max-w-[860px] overflow-clip rounded-md border border-border bg-card">
            <Table class="text-body">
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="w-[76px] text-caption max-sm:w-[60px] max-sm:pr-0">Time</TableHead>
                        <TableHead class="text-caption">Page</TableHead>
                        <TableHead class="hidden text-caption sm:table-cell"><span class="sr-only">Address</span></TableHead>
                        <TableHead v-if="allUsers" class="text-caption max-sm:hidden">User</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody v-for="group in groups" :key="group.day" :data-testid="`day-${group.day}`">
                    <TableRow class="h-auto hover:bg-transparent">
                        <th scope="rowgroup" :colspan="allUsers ? 4 : 3" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-caption font-semibold">{{ group.label }}</th>
                    </TableRow>
                    <TableRow v-for="visit in group.rows" :key="visit.id" :data-testid="`visit-row-${visit.id}`">
                        <TableCell class="px-4 font-mono text-caption text-muted-foreground max-sm:pr-0 max-sm:align-top">{{ zuluTime(visit.visited_at) }}</TableCell>
                        <TableCell class="px-4 whitespace-normal">
                            <Link v-if="pageName(visit.url)" :href="visit.url" class="hover:underline" data-testid="visit-page">{{ pageName(visit.url) }}</Link>
                            <Link v-else-if="local(visit.url)" :href="visit.url" class="font-mono text-compact [overflow-wrap:anywhere] hover:underline" data-testid="visit-page"
                                ><template v-for="(part, i) in segments(visit.url)" :key="i">{{ part }}<wbr /></template
                            ></Link>
                            <span v-else class="font-mono text-compact [overflow-wrap:anywhere]" data-testid="visit-page"
                                ><template v-for="(part, i) in segments(visit.url)" :key="i">{{ part }}<wbr /></template
                            ></span>
                            <!-- On a phone the address goes under the page's name: a column of its own left both a few
                                 characters wide. -->
                            <span v-if="pageName(visit.url)" class="block font-mono text-caption [overflow-wrap:anywhere] text-muted-foreground sm:hidden"
                                ><template v-for="(part, i) in segments(visit.url)" :key="i">{{ part }}<wbr /></template
                            ></span>
                            <!-- On a phone the person goes under the page too, in place of the User column. -->
                            <span v-if="allUsers" class="block text-caption font-medium sm:hidden">{{ visit.user }}</span>
                            <span v-if="visit.viewingAs" class="ml-2 inline-flex items-center gap-1 text-caption text-muted-foreground" data-testid="viewing-as">
                                <PhEye class="size-3.5" aria-hidden="true" />Viewing as {{ visit.viewingAs }}
                            </span>
                            <span v-if="visit.actingAs" class="ml-2 text-caption text-destructive" data-testid="acting-as">Acting as {{ visit.actingAs }}</span>
                        </TableCell>
                        <TableCell class="hidden px-4 text-right font-mono text-caption [overflow-wrap:anywhere] whitespace-normal text-muted-foreground sm:table-cell" data-testid="visit-url"
                            ><template v-if="pageName(visit.url)"><template v-for="(part, i) in segments(visit.url)" :key="i">{{ part }}<wbr /></template></template
                        ></TableCell>
                        <TableCell v-if="allUsers" class="px-4 py-2 font-medium max-sm:hidden" data-testid="visit-user">{{ visit.user }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <Pagination v-if="visits.last_page > 1" v-model:page="page" :per-page="visits.per_page" :sizes="[visits.per_page]" :total="visits.total" />
        </div>
    </div>
</template>
