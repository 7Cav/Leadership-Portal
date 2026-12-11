<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { PhCaretDown } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import UserFilterPicker from '@/components/UserFilterPicker.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import RecordFlyout from '@/components/patterns/RecordFlyout.vue';
import { byDay, dayHeading } from '@/lib/auditActions';
import { readKeys, visibleControls } from '@/lib/console';
import { forumDate, zuluTime } from '@/lib/forumDate';

// Administration › Console history (#834, the mockup in rework/console): every developer console session, for every
// Admin, so oversight never depends on the people who hold console access. Built like the Audit log: filters for who
// and when, the sessions by day, and one session's lines in the record flyout (the `session` query names it). What the
// commands printed is never kept, so it is not here.
const props = defineProps({
    filters: { type: Object, required: true },
    people: { type: Array, required: true },
    // `{ data: [{ id, who, reason, tab, openedAt, lasted, lines, ended, endedLabel }], page, lastPage, total, from, to }`
    sessions: { type: Object, required: true },
    // The open session: a row, plus `ip`, `userAgent`, `signIn` and `commands: [{ id, at, line, keys }]`; or null. `keys` is
    // what was typed for a line where it differs from what the screen showed (edited, recalled, or typed with echo off).
    selected: { type: Object, default: null },
});

const filters = reactive({ user_id: props.filters.user_id ?? null, from: props.filters.from ?? '', to: props.filters.to ?? '' });
const users = computed(() => props.people.map((person) => ({ id: person.id, username: person.name })));

function visit(extra = {}) {
    const query = Object.fromEntries(Object.entries({ ...filters, ...extra }).filter(([, value]) => value !== null && value !== ''));
    router.get('/settings/console-history', query, { preserveState: true, preserveScroll: true });
}

const apply = () => visit();
// The keys typed for a line, read back (Backspace strikes out what it erased, other keys show as chips). When plain
// typing and erasing left exactly the line, the keys add nothing but the edits: they fold behind an "edited" toggle.
const keysOf = (command) => {
    const read = readKeys(command.keys);
    return { ...read, onlyEdits: read.final !== null && read.final === command.line };
};
const keysOpen = ref(new Set());
const toggleKeys = (id) => {
    const open = new Set(keysOpen.value);
    open.has(id) ? open.delete(id) : open.add(id);
    keysOpen.value = open;
};
const pickUser = (id) => {
    filters.user_id = id;
    apply();
};
// One chip for when, as on the Activity log: a span from its menu, or From and To in a fold ("Pick dates…"). The chip
// names the applied dates the portal's way (24OCT26), whatever the browser shows in its own date boxes.
const datesOpen = ref(false);
const day = (value) => forumDate(`${value}T00:00:00Z`);
const datesChip = computed(() => {
    const { from, to } = props.filters;
    if (from && to) return `${day(from)} to ${day(to)}`;
    if (from) return `From ${day(from)}`;
    if (to) return `To ${day(to)}`;
    return 'Any date';
});
const SPANS = [
    { value: '1', label: 'Today', days: 1 },
    { value: '7', label: 'Last 7 days', days: 7 },
    { value: '30', label: 'Last 30 days', days: 30 },
    { value: 'any', label: 'Any date', days: null },
];
const daysBack = (days) => new Date(Date.now() - (days - 1) * 86_400_000).toISOString().slice(0, 10);
const span = computed(() => {
    if (!props.filters.from && !props.filters.to) return 'any';
    if (props.filters.to) return null;
    return SPANS.find((option) => option.days && daysBack(option.days) === props.filters.from)?.value ?? null;
});
const spanChip = computed(() => SPANS.find((option) => option.value === span.value)?.label ?? datesChip.value);
function pickSpan(value) {
    const option = SPANS.find((candidate) => candidate.value === value);
    filters.from = option?.days ? daysBack(option.days) : '';
    filters.to = '';
    apply();
}
const goTo = (page) => visit({ page, session: props.selected?.id });
const open = (session) => visit({ page: props.sessions.page > 1 ? props.sessions.page : null, session: session.id });

const flyoutOpen = computed({
    get: () => props.selected !== null,
    set: (isOpen) => {
        if (!isOpen) visit({ page: props.sessions.page > 1 ? props.sessions.page : null });
    },
});

const groups = computed(() => byDay(props.sessions.data, (session) => session.openedAt));
const hasFilters = computed(() => Boolean(props.filters.user_id || props.filters.from || props.filters.to));

// Open now in green; the 4-hour limit, revoked access and a dropped connection in amber; an error in red; every other
// close quiet.
const STATUS = {
    null: { word: 'Open now', variant: 'good' },
    'by-user': { word: 'Ended', variant: 'neutral' },
    idle: { word: 'Closed, idle', variant: 'neutral' },
    exited: { word: 'Shell exited', variant: 'neutral' },
    'signed-out': { word: 'Signed out', variant: 'neutral' },
    limit: { word: 'Closed, 4 h limit', variant: 'warn' },
    revoked: { word: 'Access revoked', variant: 'warn' },
    dropped: { word: 'Connection dropped', variant: 'warn' },
    unclaimed: { word: 'Never connected', variant: 'neutral' },
    error: { word: 'Closed, error', variant: 'bad' },
};
const status = (session) => STATUS[session.ended] ?? STATUS.null;
const stamp = (value) => `${dayHeading(value)} ${zuluTime(value)}`;
const count = (n) => n.toLocaleString('en-US');
</script>

<template>
    <Head title="Console history · 7Cav Leadership Portal" />
    <div data-testid="console-history-page">
        <PageHeader title="Console history" class="mb-5! border-b-0! pb-0!">
            <template #meta>Every console session: who opened it, why, and each line they entered.</template>
        </PageHeader>

        <form class="mb-4 flex flex-wrap items-end gap-2" data-testid="console-history-filters" @submit.prevent="apply">
            <UserFilterPicker id="history-user" :model-value="filters.user_id" :users="users" testid="history-user" prefix="Who" any-label="Anyone" button-class="w-auto max-w-64" @update:model-value="pickUser" />
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button type="button" class="h-8 bg-card px-2.5 text-[13px] font-normal" data-testid="history-span">
                        {{ spanChip }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuRadioGroup :model-value="span ?? ''" @update:model-value="pickSpan">
                        <DropdownMenuRadioItem v-for="option in SPANS" :key="option.value" :value="option.value" :data-testid="`history-span-${option.value}`">{{ option.label }}</DropdownMenuRadioItem>
                    </DropdownMenuRadioGroup>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem data-testid="history-span-dates" @select="datesOpen = true">Pick dates…</DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <span class="ml-auto text-[13px] text-muted-foreground tabular-nums" data-testid="history-count">{{ sessions.total ? `${count(sessions.total)} ${sessions.total === 1 ? 'session' : 'sessions'}` : 'No sessions' }}</span>
            <div v-show="datesOpen" class="flex basis-full flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3" data-testid="history-dates">
                <div class="grid gap-1.5">
                    <Label for="history-from" class="text-[13px] text-muted-foreground">From</Label>
                    <Input id="history-from" v-model="filters.from" type="date" class="h-8 w-auto" data-testid="history-from" @change="apply" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="history-to" class="text-[13px] text-muted-foreground">To</Label>
                    <Input id="history-to" v-model="filters.to" type="date" class="h-8 w-auto" data-testid="history-to" @change="apply" />
                </div>
            </div>
        </form>

        <EmptyState v-if="!sessions.data.length" :title="hasFilters ? 'Nothing matches these filters' : 'No console session yet'" class="py-12" data-testid="history-empty">
            <template v-if="hasFilters">No session was opened by that person or between those dates.</template>
            <template v-else>Sessions show here as soon as someone with console access opens one.</template>
        </EmptyState>

        <template v-else>
            <div class="overflow-clip rounded-md border border-border bg-card">
                <Table class="text-[14px]">
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="w-[76px] text-[12px]">Opened</TableHead>
                            <TableHead class="text-[12px]">Who and why</TableHead>
                            <TableHead class="w-[120px] text-[12px]">Lasted</TableHead>
                            <TableHead class="w-[72px] text-right text-[12px]">Lines</TableHead>
                            <TableHead class="w-[170px] text-[12px]">Status</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody v-for="group in groups" :key="group.day">
                        <TableRow class="h-auto hover:bg-transparent">
                            <th scope="rowgroup" colspan="5" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-[12px] font-semibold">{{ group.label }}</th>
                        </TableRow>
                        <TableRow
                            v-for="session in group.rows"
                            :key="session.id"
                            class="cursor-pointer"
                            :class="selected?.id === session.id ? 'bg-primary/8 shadow-[inset_3px_0_0_var(--primary)]' : ''"
                            :data-testid="`history-row-${session.id}`"
                            @click="open(session)"
                        >
                            <TableCell class="px-4 py-2.5 align-top font-mono text-[12px] text-muted-foreground">{{ zuluTime(session.openedAt) }}</TableCell>
                            <TableCell class="px-4 py-2.5 whitespace-normal">
                                <button type="button" class="rounded-sm text-left font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring" @click.stop="open(session)">{{ session.who ?? 'Unknown' }}</button>
                                <span class="block text-[13px] text-muted-foreground">{{ session.reason }}</span>
                            </TableCell>
                            <TableCell class="px-4 py-2.5 text-[13px]">{{ session.lasted }}</TableCell>
                            <TableCell class="px-4 py-2.5 text-right tabular-nums">{{ session.lines }}</TableCell>
                            <TableCell class="px-4 py-2.5"><Badge :variant="status(session).variant" :title="session.endedLabel ?? undefined">{{ status(session).word }}</Badge></TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <nav aria-label="Pages" class="mt-3 flex flex-wrap items-center justify-between gap-2 text-[13px] text-muted-foreground">
                <span class="tabular-nums">Showing {{ count(sessions.from) }}–{{ count(sessions.to) }} of {{ count(sessions.total) }}</span>
                <span class="flex gap-2">
                    <Button size="sm" :disabled="sessions.page <= 1" data-testid="history-newer" @click="goTo(sessions.page - 1)">Newer</Button>
                    <Button size="sm" :disabled="sessions.page >= sessions.lastPage" data-testid="history-older" @click="goTo(sessions.page + 1)">Older</Button>
                </span>
            </nav>
        </template>

        <RecordFlyout v-if="selected" v-model:open="flyoutOpen" :title="`Session ${selected.id}`" :kind="selected.who" :path="stamp(selected.openedAt)">
            <dl class="grid grid-cols-[88px_minmax(0,1fr)] gap-x-3 gap-y-2 text-[14px]" data-testid="history-detail">
                <dt class="text-muted-foreground">Reason</dt>
                <dd>{{ selected.reason }}</dd>
                <dt class="text-muted-foreground">Sign-in</dt>
                <dd>7cav.us, {{ stamp(selected.signIn) }}</dd>
                <dt class="text-muted-foreground">From</dt>
                <dd class="font-mono text-[13px]">{{ selected.ip ?? 'Unknown' }}</dd>
                <dt class="text-muted-foreground">Browser</dt>
                <dd class="text-[13px] break-words">{{ selected.userAgent ?? 'Unknown' }}</dd>
                <dt class="text-muted-foreground">Tab</dt>
                <dd>{{ selected.tab }}</dd>
                <dt class="text-muted-foreground">Status</dt>
                <dd>
                    <Badge :variant="status(selected).variant">{{ status(selected).word }}</Badge>
                    <span v-if="selected.endedLabel" class="mt-0.5 block text-[13px] text-muted-foreground">{{ selected.endedLabel }}, after {{ selected.lasted }}</span>
                </dd>
            </dl>
            <section class="mt-5" aria-labelledby="console-lines">
                <h3 id="console-lines" class="mb-1.5 text-[14px] font-semibold">Lines entered</h3>
                <ol v-if="selected.commands.length" class="divide-y divide-border rounded-md border border-border" data-testid="history-lines">
                    <li v-for="command in selected.commands" :key="command.id" class="px-3 py-2">
                        <p class="font-mono text-[12px] text-muted-foreground">{{ zuluTime(command.at) }}</p>
                        <p class="font-mono text-[13px] break-all whitespace-pre-wrap">{{ command.line ? visibleControls(command.line) : '(an empty line)' }}</p>
                        <template v-if="command.keys">
                            <button
                                v-if="keysOf(command).onlyEdits"
                                type="button"
                                class="mt-0.5 text-[12px] text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
                                :aria-expanded="keysOpen.has(command.id)"
                                :data-testid="`history-keys-toggle-${command.id}`"
                                @click="toggleKeys(command.id)"
                            >
                                Edited while typing
                            </button>
                            <p
                                v-if="!keysOf(command).onlyEdits || keysOpen.has(command.id)"
                                class="mt-0.5 font-mono text-[12px] break-all whitespace-pre-wrap text-muted-foreground"
                                :title="command.keys"
                                :data-testid="`history-keys-${command.id}`"
                            >
                                <span class="font-sans">Keys typed: </span>
                                <template v-for="(part, i) in keysOf(command).parts" :key="i">
                                    <kbd v-if="part.kind === 'key'" class="mx-0.5 rounded border border-border px-1 font-sans text-[11px]">{{ part.label }}</kbd>
                                    <s v-else-if="part.deleted" class="opacity-60" data-deleted>{{ visibleControls(part.text) }}</s>
                                    <span v-else>{{ visibleControls(part.text) }}</span>
                                </template>
                            </p>
                        </template>
                    </li>
                </ol>
                <p v-else class="text-[13px] text-muted-foreground">No line was entered.</p>
            </section>
            <p class="mt-4 text-[12px] text-muted-foreground">What the commands printed is not kept. Lines cannot be edited or deleted; each is an entry in the audit log.</p>
        </RecordFlyout>
    </div>
</template>
