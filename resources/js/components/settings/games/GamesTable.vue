<script setup>
import { PhGameController, PhWarningCircle } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import RowMenu from '@/components/patterns/RowMenu.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { forumDateTime } from '@/lib/forumDate';
import { fallbackInterface, READING } from '@/lib/gameReading';

// The Games tab of Games and servers (Story 10.19): one row per game with its short name, how many identities and
// sections it has, its calendar tags and forum calendars, its player ID kinds, what reads its attendance and, for an
// Admin, how that reading stands. Edit opens the flyout; Retire, Bring back and Delete sit in the row's ⋯ menu, Delete
// only for a game nothing uses. The Reading status opens the game's connections. Under the table, the identities to
// check (#450), Admin only.
const props = defineProps({
    games: { type: Array, required: true },
    isAdmin: { type: Boolean, required: true },
    // Each game's `readingOf()`, by game id; null for anyone but an Admin, who sees no Reading column.
    readings: { type: Object, default: null },
    // Each game's row from the servers data, by game id, for the env and no-server notes.
    readingRows: { type: Object, default: () => ({}) },
    interfaceLabel: { type: Function, required: true },
    identitiesToCheck: { type: Array, default: () => [] },
    // The game whose flyout is open, marked in the table.
    selectedId: { type: Number, default: null },
});
const emit = defineEmits(['edit', 'connections', 'retire', 'reinstate', 'remove', 'apply-links']);

const CALENDAR_KINDS = [
    { value: 'operation', label: 'Operations' },
    { value: 'class', label: 'Classes' },
    { value: 'ftx', label: 'FTX' },
];
// "Operations 46, Classes 38" for a game's row, or null when it names no calendar.
function calendarsLine(game) {
    const parts = CALENDAR_KINDS.filter((kind) => game.eventCalendars?.[kind.value]?.length).map((kind) => `${kind.label} ${game.eventCalendars[kind.value].join(', ')}`);
    return parts.length ? parts.join(' · ') : null;
}
// "Forum calendar 19 not read at the last sync", for an Admin, when a calendar the game names could not be read.
function unreadLine(game) {
    const ids = (game.unreadCalendars ?? []).map((calendar) => calendar.id);
    if (!ids.length) return null;

    return `${ids.length === 1 ? 'Forum calendar' : 'Forum calendars'} ${ids.join(', ')} not read at the last sync`;
}
const unreadReasons = (game) => (game.unreadCalendars ?? []).map((calendar) => `${calendar.id}: ${calendar.reason}`).join('\n');
const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;
const zulu = (at) => `${forumDateTime(at)}Z`;
// The calendar tags and forum calendars, kept out of the row's two lines: a tooltip on the usage line.
const tagsLine = (game) => `${game.eventTags?.length ? `Calendar tags: ${game.eventTags.join(', ')}` : 'No calendar tags'} · ${calendarsLine(game) ? `Forum calendars: ${calendarsLine(game)}` : 'No forum calendars'}`;
const accountLabel = (game) => `Apply ${game.pendingAccountLinks} ${(game.accounts ?? []).join(' and ')} ${game.pendingAccountLinks === 1 ? 'link' : 'links'}`;

// The line under a game's Reading status.
function readingLine(game) {
    const reading = props.readings?.[game.id];
    if (!reading) return null;
    if (reading.state === 'stale') return `Last read ${zulu(reading.lastRead)}`;
    if (reading.state === 'ok') return reading.lastRead ? `Last read ${zulu(reading.lastRead)}` : 'Never read yet';
    if (reading.state === 'failing') {
        const standIn = fallbackInterface(props.readingRows?.[game.id]);

        return standIn ? `On ${props.interfaceLabel(standIn)} meanwhile` : `Since ${zulu(reading.failingSince)}`;
    }
    if (reading.state === 'not_set_up') return reading.missingCredentials ? 'Credentials not set' : 'Leaders mark it by hand';
    if (reading.state === 'impossible') return 'Leaders mark it by hand';

    return null;
}

// A game read by no interface has no connections to show, so its status is plain text, not a button.
const opensConnections = (game) => !['none', 'impossible'].includes(game.interface);

// The note for a game with no server of its own picked that reads the one in env. One with nothing to read says so in
// its status, "No server selected".
function serverNote(game) {
    const row = props.readingRows?.[game.id];
    if (!row || ['none', 'impossible'].includes(game.interface)) return null;
    if (row.readsEnvServer) return `No training server selected: reads the default ${props.interfaceLabel(game.interface)} server.`;

    return null;
}
// The phone card (see the template): the game and its actions on top, each other value on a line of its own under them.
const PHONE_ROW = 'max-sm:grid max-sm:h-auto max-sm:grid-cols-[minmax(0,1fr)_auto] max-sm:items-start max-sm:gap-y-1 max-sm:py-3';
const PHONE_CELL =
    'max-sm:order-3 max-sm:col-span-2 max-sm:flex max-sm:flex-wrap max-sm:items-baseline max-sm:gap-x-2 max-sm:px-4 max-sm:py-0 max-sm:before:text-caption max-sm:before:text-muted-foreground max-sm:before:content-[attr(data-label)]';
</script>

<template>
    <section class="overflow-clip rounded-md border border-border bg-card" aria-label="Games">
        <Table v-if="games.length" class="text-body">
            <!-- On a phone each game is a small card (the header row hidden, each value naming itself): as a table the words
                 wrapped one per line and Edit sat past the right edge (13DEC26). -->
            <TableHeader class="max-sm:hidden">
                <TableRow class="hover:bg-transparent">
                    <TableHead class="h-10 px-4 text-caption font-semibold text-muted-foreground">Game</TableHead>
                    <TableHead class="h-10 text-caption font-semibold text-muted-foreground">Player IDs</TableHead>
                    <TableHead class="h-10 text-caption font-semibold text-muted-foreground">Attendance read by</TableHead>
                    <TableHead v-if="readings" class="h-10 text-caption font-semibold text-muted-foreground">Reading</TableHead>
                    <TableHead v-if="isAdmin" class="h-10 w-24 px-4"><span class="sr-only">Actions</span></TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow
                    v-for="game in games"
                    :key="game.id"
                    :data-testid="`game-row-${game.slug}`"
                    :class="[PHONE_ROW, game.retired ? 'text-muted-foreground' : '', game.id === selectedId || readings?.[game.id]?.state === 'failing' ? 'bg-muted/60' : '']"
                >
                    <TableCell class="px-4 py-2.5 whitespace-normal max-sm:order-1 max-sm:py-0">
                        <p class="flex flex-wrap items-center gap-2 font-semibold">
                            {{ game.name }}
                            <span v-if="game.abbreviation" :data-testid="`abbreviation-${game.slug}`" class="font-mono text-micro font-semibold text-muted-foreground">{{ game.abbreviation }}</span>
                            <Badge v-if="game.retired" variant="neutral" :data-testid="`retired-${game.slug}`">Retired</Badge>
                        </p>
                        <p class="text-caption text-muted-foreground" :title="tagsLine(game)">
                            <span v-if="game.identities != null" :data-testid="`usage-${game.slug}`">{{ plural(game.identities ?? 0, 'identity', 'identities') }} · {{ plural(game.sections ?? 0, 'section', 'sections') }}</span>
                            <span class="sr-only">
                                <span :data-testid="`event-tags-${game.slug}`">{{ game.eventTags?.length ? `Calendar tags: ${game.eventTags.join(', ')}` : 'No calendar tags' }}</span>
                                · <span :data-testid="`event-calendars-${game.slug}`">{{ calendarsLine(game) ? `Forum calendars: ${calendarsLine(game)}` : 'No forum calendars' }}</span>
                            </span>
                        </p>
                        <p v-if="unreadLine(game)" class="flex items-center gap-1 text-caption text-warning" :title="unreadReasons(game)" :data-testid="`unread-calendars-${game.slug}`">
                            <PhWarningCircle class="size-3.5 shrink-0" aria-hidden="true" />
                            {{ unreadLine(game) }}
                            <span class="sr-only">: {{ unreadReasons(game) }}</span>
                        </p>
                    </TableCell>
                    <TableCell :class="['py-2.5 whitespace-normal', PHONE_CELL]" data-label="Player IDs" :title="[game.idKinds.join(', '), game.checkedKinds?.length ? `Shape checked: ${game.checkedKinds.join(', ')}` : null].filter(Boolean).join('. ')">
                        <span :data-testid="`kinds-${game.slug}`">{{ game.idKinds[0] }}<span v-if="game.idKinds.length > 1" class="text-muted-foreground"> +{{ game.idKinds.length - 1 }}<span class="sr-only">: {{ game.idKinds.slice(1).join(', ') }}</span></span></span>
                        <span v-if="game.checkedKinds?.length" class="sr-only" :data-testid="`checked-kinds-${game.slug}`">Shape checked: {{ game.checkedKinds.join(', ') }}</span>
                        <button
                            v-if="isAdmin && !game.retired && game.pendingAccountLinks > 0"
                            type="button"
                            class="block text-left text-caption underline underline-offset-2 hover:text-foreground"
                            :data-testid="`apply-account-links-${game.slug}`"
                            @click="emit('apply-links', game)"
                        >
                            {{ accountLabel(game) }}
                        </button>
                    </TableCell>
                    <TableCell :class="['py-2.5 whitespace-normal', PHONE_CELL]" data-label="Attendance read by" :data-testid="`interface-${game.slug}`">{{ interfaceLabel(game.interface) }}</TableCell>
                    <TableCell v-if="readings" :class="['py-2.5 whitespace-normal', PHONE_CELL]" data-label="Reading">
                        <button v-if="opensConnections(game)" type="button" class="rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="`${game.name} connections: ${READING[readings[game.id].state].label}`" :title="serverNote(game) ?? undefined" :data-testid="`reading-${game.slug}`" @click="emit('connections', game)">
                            <StatusLabel :tone="READING[readings[game.id].state].tone" :dashed="!!READING[readings[game.id].state].dashed" class="cursor-pointer">{{ READING[readings[game.id].state].label }}</StatusLabel>
                        </button>
                        <StatusLabel v-else :tone="READING[readings[game.id].state].tone" :dashed="!!READING[readings[game.id].state].dashed" :data-testid="`reading-${game.slug}`">{{ READING[readings[game.id].state].label }}</StatusLabel>
                        <p v-if="readingLine(game)" class="mt-0.5 text-caption whitespace-nowrap text-muted-foreground" :data-testid="`reading-line-${game.slug}`">{{ readingLine(game) }}</p>
                        <span v-if="serverNote(game)" class="sr-only" :data-testid="`env-${game.id}`">{{ serverNote(game) }}</span>
                    </TableCell>
                    <TableCell v-if="isAdmin" class="px-4 py-2 text-right max-sm:order-2 max-sm:row-span-1 max-sm:py-0">
                        <span class="inline-flex items-center gap-1">
                            <Button variant="ghost" size="sm" :data-testid="`edit-${game.slug}`" @click="emit('edit', game)">Edit</Button>
                            <RowMenu :label="`More for ${game.name}`">
                                <DropdownMenuItem v-if="game.retired" :data-testid="`reinstate-${game.slug}`" @select="emit('reinstate', game)">Bring back</DropdownMenuItem>
                                <DropdownMenuItem v-else :data-testid="`retire-${game.slug}`" @select="emit('retire', game)">Retire</DropdownMenuItem>
                                <DropdownMenuItem v-if="!game.inUse" variant="destructive" :data-testid="`delete-${game.slug}`" @select="emit('remove', game)">Delete</DropdownMenuItem>
                            </RowMenu>
                        </span>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
        <EmptyState v-else :icon="PhGameController" title="No games yet" class="py-10">An Admin can add the games here.</EmptyState>
    </section>

    <section v-if="isAdmin && identitiesToCheck.length" class="mt-8" aria-labelledby="identities-to-check" data-testid="identities-to-check">
        <h2 id="identities-to-check" class="text-section font-semibold">Identities to check <span class="font-normal text-muted-foreground">{{ identitiesToCheck.length }}</span></h2>
        <p class="mb-3 text-compact text-muted-foreground">Saved before the ID checks existed. Nothing was changed; fix each one on Game identities.</p>
        <div class="overflow-clip rounded-md border border-border bg-card">
            <Table class="text-body">
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="h-10 px-4 text-caption font-semibold text-muted-foreground">Trooper</TableHead>
                        <TableHead class="h-10 text-caption font-semibold text-muted-foreground">Game</TableHead>
                        <TableHead class="h-10 text-caption font-semibold text-muted-foreground">ID as saved</TableHead>
                        <TableHead class="h-10 px-4 text-caption font-semibold text-muted-foreground">What is wrong</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="row in identitiesToCheck" :key="row.id" :data-testid="`check-${row.id}`">
                        <TableCell class="px-4 font-medium">{{ row.trooper ?? 'Unknown trooper' }}</TableCell>
                        <TableCell>{{ row.game }}<span class="block text-caption text-muted-foreground">{{ row.idKind }}</span></TableCell>
                        <TableCell class="whitespace-normal"><bdi class="block font-mono text-caption break-all">{{ row.platformId }}</bdi></TableCell>
                        <TableCell class="px-4 whitespace-normal">
                            <ul class="grid gap-0.5">
                                <li v-for="problem in row.problems" :key="problem">{{ problem }}</li>
                            </ul>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </section>
</template>
