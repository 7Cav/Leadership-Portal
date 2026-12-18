<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PhArrowRight, PhCaretDown, PhCopy, PhFunnel } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import UserFilterPicker from '@/components/UserFilterPicker.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import RecordFlyout from '@/components/patterns/RecordFlyout.vue';
import AuditLogTabs from '@/components/settings/AuditLogTabs.vue';
import { actionLabel, actionPhrase, byDay, dayHeading } from '@/lib/auditActions';
import { copyText } from '@/lib/clipboard';
import { forumDate, zuluTime } from '@/lib/forumDate';

// Story 10.22, the audit log as recommended (Rework/Audit log/Recommended: List, Entry, Empty): filter chips (user,
// action, unit, dates, and target type and ID under More), the entries by day, each one line that reads as a sentence
// with its reason, and the rest of an entry (its changes, the page it was done on, the digest) in the record flyout.
//
// `entries` is a Laravel paginator as-is. Each entry is `{ id, actor, onBehalfOf, action, target_type, target_id,
// subject, changes, link, page, reason, content_digest, created_at }`: `subject` (or null) names what it is about,
// `changes` (`[{ field, from, to }]`) what it changed, `link` (`{ href, label }`, or null) where to see it and `page`
// (the same shape, or null) the page the change was made on, all resolved by the server for the whole page at once.
const props = defineProps({
    entries: { type: Object, required: true },
    filters: { type: Object, required: true },
    actorOptions: { type: Array, required: true },
    actionOptions: { type: Array, required: true },
    // Every unit in tree order, `[{ id, label, depth }]`: the unit filter keeps the entries about a unit or anything under it.
    unitOptions: { type: Array, default: () => [] },
});

const unitRows = computed(() => props.unitOptions.map((unit) => ({ value: unit.id, label: unit.label, depth: unit.depth })));
// The actions in words, alphabetical; the key stays searchable.
const actionRows = computed(() =>
    props.actionOptions.map((action) => ({ value: action, label: actionLabel(action), keywords: [action] })).sort((a, b) => a.label.localeCompare(b.label)),
);

const filters = reactive({
    actor_id: props.filters.actor_id ?? null,
    action: props.filters.action ?? null,
    unit_id: props.filters.unit_id ?? null,
    target_type: props.filters.target_type ?? '',
    target_id: props.filters.target_id ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
});

// Every chip applies at once, as the story's do: a pick from a menu, a date picked, a target typed and left (or Enter).
const pick = (key) => (value) => {
    filters[key] = value;
    applyFilters();
};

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
    if (url === null) return;
    router.get(url, {}, { preserveState: true, preserveScroll: true });
}

// The dates and More chips each open a fold of fields under the chips.
const fold = ref(null);
const toggle = (name) => (fold.value = fold.value === name ? null : name);

const day = (value) => forumDate(`${value}T00:00:00Z`);
const datesChip = computed(() => {
    // The chip says what the list is filtered by: the applied dates, not ones typed in the fold and not yet applied.
    const { date_from: from, date_to: to } = props.filters;
    if (from && to) return `${day(from)} – ${day(to)}`;
    if (from) return `From ${day(from)}`;
    if (to) return `To ${day(to)}`;
    return 'Any date';
});
const moreChip = computed(() => {
    const target = [props.filters.target_type, props.filters.target_id ? `#${props.filters.target_id}` : ''].filter(Boolean).join(' ');
    return target ? `More: ${target}` : 'More';
});

const groups = computed(() => byDay(props.entries.data, (entry) => entry.created_at));
const count = (n) => n.toLocaleString('en-US');
const range = computed(() => {
    const { from, to, total } = props.entries;
    return from ? `Showing ${count(from)}–${count(to)} of ${count(total)}` : `${count(total)} entries`;
});

// What an entry is about: its subject, else the page that shows it, else its type and ID.
const target = (entry) => entry.subject ?? entry.link?.label ?? `${entry.target_type} #${entry.target_id}`;
const stamp = (value) => `${dayHeading(value)} ${zuluTime(value)}`;

// The empty list says which filters found nothing.
const hasFilters = computed(() => Object.values(props.filters).some((value) => value !== null && value !== undefined && value !== ''));
const emptyLine = computed(() => {
    const f = props.filters;
    const user = props.actorOptions.find((option) => String(option.id) === String(f.actor_id))?.username;
    const unit = props.unitOptions.find((option) => String(option.id) === String(f.unit_id))?.label;
    const parts = [
        user && `by ${user}`,
        f.action && `for “${actionLabel(f.action)}”`,
        unit && `in ${unit}`,
        (f.target_type || f.target_id) && `on ${[f.target_type, f.target_id && `#${f.target_id}`].filter(Boolean).join(' ')}`,
        f.date_from && f.date_to && `between ${day(f.date_from)} and ${day(f.date_to)}`,
        f.date_from && !f.date_to && `from ${day(f.date_from)}`,
        f.date_to && !f.date_from && `up to ${day(f.date_to)}`,
    ].filter(Boolean);
    return `No entries ${parts.join(' ')}.`;
});

const selected = ref(null);
const flyoutOpen = computed({
    get: () => selected.value !== null,
    set: (open) => {
        if (!open) selected.value = null;
    },
});
const open = (entry) => (selected.value = entry);

const copyDigest = () => copyText(selected.value.content_digest, 'Digest copied');

const chip = 'h-8 bg-card px-2.5 text-compact font-normal';
</script>

<template>
    <Head title="Audit log · 7Cav Leadership Portal" />

    <div data-testid="audit-log-page">
        <PageHeader title="Audit log" class="mb-5! border-b-0! pb-0!">
            <template #meta>Every change made in the portal: who, what, to what, and why.</template>
            <template #tabs>
                <AuditLogTabs current="log" />
            </template>
        </PageHeader>

        <!-- Filters: one row of chips; the dates and target type and ID open as a fold under them. -->
        <form data-testid="filter-form" class="mb-4" @submit.prevent="applyFilters">
            <div class="flex flex-wrap items-center gap-2">
                <UserFilterPicker id="filter-user" :model-value="filters.actor_id" :users="actorOptions" testid="filter-actor_id" prefix="User" @update:model-value="pick('actor_id')($event)" any-label="Anyone" button-class="w-auto max-w-64" />
                <SearchSelect
                    id="filter-action"
                    :model-value="filters.action"
                    @update:model-value="pick('action')($event)"
                    :options="actionRows"
                    prefix="Action"
                    any-label="Any action"
                    search-placeholder="Search actions"
                    empty-text="No action matches that search."
                    testid="filter-action"
                    button-class="w-auto max-w-80"
                />
                <SearchSelect
                    id="filter-unit"
                    :model-value="filters.unit_id"
                    @update:model-value="pick('unit_id')($event)"
                    :options="unitRows"
                    prefix="Unit"
                    any-label="Any unit"
                    search-placeholder="Search units"
                    empty-text="No unit matches that search."
                    testid="filter-unit_id"
                    aria-describedby="filter-unit-help"
                    button-class="w-auto max-w-72"
                    content-class="w-96 max-w-[calc(100vw-2rem)]"
                />
                <span id="filter-unit-help" class="sr-only">Includes every unit under the one chosen.</span>
                <Button type="button" :class="chip" :aria-expanded="fold === 'dates'" aria-controls="audit-dates" data-testid="dates-chip" @click="toggle('dates')">
                    {{ datesChip }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                </Button>
                <Button type="button" :class="[chip, moreChip === 'More' && 'text-muted-foreground']" :aria-expanded="fold === 'more'" aria-controls="audit-more" data-testid="more-chip" @click="toggle('more')">
                    <PhFunnel class="size-3.5" aria-hidden="true" />{{ moreChip }}
                </Button>
                <button v-if="hasFilters && !entries.data.length" type="button" class="ml-1 text-compact underline underline-offset-2 hover:decoration-2" data-testid="clear-filters" @click="clearFilters">Clear filters</button>
                <span class="ml-auto text-compact text-muted-foreground tabular-nums" data-testid="entry-count">{{ entries.total ? `${count(entries.total)} entries` : 'No entries' }}</span>
            </div>

            <div v-show="fold === 'dates'" id="audit-dates" class="mt-2 flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3" data-testid="dates-fold">
                <div class="grid gap-1.5">
                    <Label for="filter-from">From</Label>
                    <Input id="filter-from" v-model="filters.date_from" data-testid="filter-date_from" @change="applyFilters" type="date" class="h-8" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="filter-to">To</Label>
                    <Input id="filter-to" v-model="filters.date_to" data-testid="filter-date_to" @change="applyFilters" type="date" class="h-8" />
                </div>
            </div>
            <div v-show="fold === 'more'" id="audit-more" class="mt-2 flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3" data-testid="more-fold">
                <div class="grid gap-1.5">
                    <Label for="filter-target-type">Target type</Label>
                    <Input id="filter-target-type" v-model="filters.target_type" data-testid="filter-target_type" @change="applyFilters" type="text" class="h-8" placeholder="Unit" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="filter-target-id">Target ID</Label>
                    <Input id="filter-target-id" v-model="filters.target_id" data-testid="filter-target_id" @change="applyFilters" type="text" class="h-8 w-28" />
                </div>
            </div>
        </form>

        <EmptyState v-if="!entries.data.length" :title="hasFilters ? 'Nothing matches these filters' : 'Nothing recorded yet'" class="py-12 [&>p]:max-w-none" data-testid="audit-empty">
            <template v-if="hasFilters">{{ emptyLine }}</template>
            <template v-else>Every change made in the portal is written here as it happens.</template>
        </EmptyState>

        <template v-else>
            <div class="overflow-clip rounded-md border border-border bg-card">
                <Table class="text-body">
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="w-[76px] text-caption max-sm:w-[60px] max-sm:pr-0">Time</TableHead>
                            <TableHead class="text-caption">What happened</TableHead>
                            <TableHead class="w-[34%] text-caption max-sm:hidden">Reason</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody v-for="group in groups" :key="group.day" :data-testid="`day-${group.day}`">
                        <TableRow class="h-auto hover:bg-transparent">
                            <th scope="rowgroup" colspan="3" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-caption font-semibold">{{ group.label }}</th>
                        </TableRow>
                        <TableRow
                            v-for="entry in group.rows"
                            :key="entry.id"
                            class="cursor-pointer"
                            :class="selected?.id === entry.id ? 'bg-primary/8 shadow-[inset_3px_0_0_var(--primary)]' : ''"
                            :data-testid="`entry-row-${entry.id}`"
                            @click="open(entry)"
                        >
                            <TableCell class="px-4 py-2.5 align-top font-mono text-caption text-muted-foreground max-sm:pr-0">{{ zuluTime(entry.created_at) }}</TableCell>
                            <TableCell class="px-4 py-2.5 whitespace-normal">
                                <button type="button" class="rounded-sm text-left outline-none focus-visible:ring-2 focus-visible:ring-ring" :data-testid="`open-entry-${entry.id}`" @click.stop="open(entry)">
                                    <span :class="entry.actor === 'System' ? 'text-muted-foreground' : 'font-medium'">{{ entry.actor }}</span>
                                    {{ actionPhrase(entry.action) }}
                                </button>
                                <span v-if="entry.onBehalfOf" class="ml-1.5 text-caption text-destructive" data-testid="on-behalf-of">acting as {{ entry.onBehalfOf }}</span>
                                <span class="block text-compact text-muted-foreground" :data-testid="`subject-${entry.id}`">{{ target(entry) }}</span>
                                <!-- On a phone the reason goes under the entry, in place of its own column. -->
                                <span v-if="entry.reason" class="mt-0.5 block text-compact sm:hidden">Reason: {{ entry.reason }}</span>
                            </TableCell>
                            <TableCell class="px-4 py-2.5 text-compact whitespace-normal max-sm:hidden">
                                <template v-if="entry.reason">{{ entry.reason }}</template>
                                <span v-else class="text-muted-foreground"><span aria-hidden="true">–</span><span class="sr-only">None given</span></span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <nav aria-label="Pages" class="mt-3 flex flex-wrap items-center justify-between gap-2 text-compact text-muted-foreground">
                <span class="tabular-nums" data-testid="page-range">{{ range }}</span>
                <span class="flex gap-2">
                    <Button size="sm" data-testid="prev-page" :disabled="!entries.prev_page_url" @click="goTo(entries.prev_page_url)">Newer</Button>
                    <Button size="sm" data-testid="next-page" :disabled="!entries.next_page_url" @click="goTo(entries.next_page_url)">Older</Button>
                </span>
            </nav>
        </template>

        <RecordFlyout v-if="selected" v-model:open="flyoutOpen" :title="actionLabel(selected.action)" :kind="selected.actor" :path="stamp(selected.created_at)">
            <dl class="grid grid-cols-[88px_minmax(0,1fr)] gap-x-3 gap-y-2 text-body">
                <dt class="text-muted-foreground">Target</dt>
                <dd data-testid="flyout-target">
                    {{ target(selected) }}<span class="block font-mono text-caption text-muted-foreground">{{ selected.target_type }} #{{ selected.target_id }}</span>
                </dd>
                <template v-if="selected.onBehalfOf">
                    <dt class="text-muted-foreground">Acting as</dt>
                    <dd class="text-destructive" data-testid="flyout-on-behalf-of">{{ selected.onBehalfOf }}</dd>
                </template>
                <dt class="text-muted-foreground">Reason</dt>
                <dd :class="selected.reason ? '' : 'text-muted-foreground'">{{ selected.reason ?? 'None given' }}</dd>
            </dl>

            <section v-if="selected.changes?.length" class="mt-5" aria-labelledby="audit-changes">
                <h3 id="audit-changes" class="mb-1.5 text-body font-semibold">What changed</h3>
                <ul class="divide-y divide-border rounded-md border border-border text-body" data-testid="flyout-changes">
                    <li v-for="(change, index) in selected.changes" :key="index" class="grid grid-cols-[88px_minmax(0,1fr)] items-center gap-3 px-3 py-2">
                        <span class="text-compact text-muted-foreground">{{ change.field }}</span>
                        <span v-if="change.from !== null || change.to !== null" class="flex flex-wrap items-center gap-x-2">
                            <span class="text-muted-foreground line-through decoration-muted-foreground/50">{{ change.from ?? 'none' }}</span>
                            <PhArrowRight class="size-3.5 text-muted-foreground" aria-label="to" />
                            <span class="font-medium">{{ change.to ?? 'none' }}</span>
                        </span>
                        <span v-else class="text-muted-foreground">Changed</span>
                    </li>
                </ul>
            </section>

            <dl class="mt-5 grid grid-cols-[88px_minmax(0,1fr)] gap-x-3 gap-y-2 border-t border-border pt-4 text-compact">
                <template v-if="selected.link">
                    <dt class="text-muted-foreground">See it on</dt>
                    <dd><Link :href="selected.link.href" class="underline underline-offset-2 hover:decoration-2" data-testid="target-link">{{ selected.link.label }}</Link></dd>
                </template>
                <template v-if="selected.page">
                    <dt class="text-muted-foreground">Done on</dt>
                    <dd>
                        <Link :href="selected.page.href" :title="selected.page.href" class="underline underline-offset-2 hover:decoration-2" data-testid="page-link">{{ selected.page.label }}</Link>
                    </dd>
                </template>
                <dt class="text-muted-foreground">Digest</dt>
                <dd class="flex min-w-0 items-center gap-1.5">
                    <span class="truncate font-mono text-caption" :title="selected.content_digest" data-testid="flyout-digest">{{ selected.content_digest.slice(0, 16) }}…</span>
                    <Button variant="ghost" size="icon-sm" aria-label="Copy the digest" data-testid="copy-digest" @click="copyDigest"><PhCopy aria-hidden="true" /></Button>
                </dd>
            </dl>
            <p class="mt-4 text-caption text-muted-foreground">Entries cannot be edited or deleted. The digest proves this one was not changed after it was written.</p>
        </RecordFlyout>
    </div>
</template>
