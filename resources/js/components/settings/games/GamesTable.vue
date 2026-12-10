<script setup>
import { PhGameController } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import RowMenu from '@/components/patterns/RowMenu.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { forumDateTime } from '@/lib/forumDate';
import { READING } from '@/lib/gameReading';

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
const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;
const zulu = (at) => `${forumDateTime(at)}Z`;
const accountLabel = (game) => `Apply ${game.pendingAccountLinks} ${(game.accounts ?? []).join(' and ')} ${game.pendingAccountLinks === 1 ? 'link' : 'links'}`;

// The line under a game's Reading status.
function readingLine(game) {
    const reading = props.readings?.[game.id];
    if (!reading) return null;
    if (reading.state === 'ok') return reading.lastRead ? `Last read ${zulu(reading.lastRead)}` : 'Never read yet';
    if (reading.state === 'failing') return reading.fallingBack ? 'On the fallback meanwhile' : `Since ${zulu(reading.failingSince)}`;
    if (reading.state === 'not_set_up') return reading.missingCredentials ? 'Credentials not set' : 'Leaders mark it by hand';
    if (reading.state === 'impossible') return 'Reports say self-reported';

    return null;
}

// The note for a game with no server of its own picked: it reads the one in env, or nothing until one is picked.
function serverNote(game) {
    const row = props.readingRows?.[game.id];
    if (!row || ['none', 'impossible'].includes(game.interface)) return null;
    if (row.readsEnvServer) return `No server selected: reads the ${props.interfaceLabel(game.interface)} server set in env.`;
    if (props.readings?.[game.id]?.state === 'no_server') return 'No training server selected: select one on Servers.';

    return null;
}
</script>

<template>
    <section class="overflow-clip rounded-md border border-border bg-card" aria-label="Games">
        <Table v-if="games.length" class="text-[14px]">
            <TableHeader>
                <TableRow class="hover:bg-transparent">
                    <TableHead class="h-9 px-3 text-[12px] font-medium text-muted-foreground">Game</TableHead>
                    <TableHead class="h-9 text-[12px] font-medium text-muted-foreground">Player IDs</TableHead>
                    <TableHead class="h-9 text-[12px] font-medium text-muted-foreground">Attendance read by</TableHead>
                    <TableHead v-if="readings" class="h-9 text-[12px] font-medium text-muted-foreground">Reading</TableHead>
                    <TableHead v-if="isAdmin" class="h-9 w-24 px-3"><span class="sr-only">Actions</span></TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow
                    v-for="game in games"
                    :key="game.id"
                    :data-testid="`game-row-${game.slug}`"
                    :class="[game.retired ? 'text-muted-foreground' : '', game.id === selectedId || readings?.[game.id]?.state === 'failing' ? 'bg-muted/60' : '']"
                >
                    <TableCell class="px-3 py-2.5 align-top whitespace-normal">
                        <p class="flex flex-wrap items-center gap-2 font-semibold">
                            {{ game.name }}
                            <span v-if="game.abbreviation" :data-testid="`abbreviation-${game.slug}`" class="font-mono text-[11px] font-semibold text-muted-foreground">{{ game.abbreviation }}</span>
                            <Badge v-if="game.retired" variant="neutral" :data-testid="`retired-${game.slug}`">Retired</Badge>
                        </p>
                        <p v-if="game.identities != null" class="text-[12px] text-muted-foreground" :data-testid="`usage-${game.slug}`">
                            {{ plural(game.identities ?? 0, 'identity', 'identities') }} · {{ plural(game.sections ?? 0, 'section', 'sections') }}
                        </p>
                        <p class="text-[12px] text-muted-foreground">
                            <span :data-testid="`event-tags-${game.slug}`">{{ game.eventTags?.length ? `Calendar tags: ${game.eventTags.join(', ')}` : 'No calendar tags' }}</span>
                            · <span :data-testid="`event-calendars-${game.slug}`">{{ calendarsLine(game) ? `Forum calendars: ${calendarsLine(game)}` : 'No forum calendars' }}</span>
                        </p>
                    </TableCell>
                    <TableCell class="py-2.5 align-top whitespace-normal">
                        <span :data-testid="`kinds-${game.slug}`">{{ game.idKinds.join(', ') }}</span>
                        <span v-if="game.checkedKinds?.length" class="block text-[12px] text-muted-foreground" :data-testid="`checked-kinds-${game.slug}`">
                            Shape checked: {{ game.checkedKinds.join(', ') }}
                        </span>
                        <button
                            v-if="isAdmin && !game.retired && game.pendingAccountLinks > 0"
                            type="button"
                            class="block text-left text-[12px] underline underline-offset-2 hover:text-foreground"
                            :data-testid="`apply-account-links-${game.slug}`"
                            @click="emit('apply-links', game)"
                        >
                            {{ accountLabel(game) }}
                        </button>
                    </TableCell>
                    <TableCell class="py-2.5 align-top whitespace-normal" :data-testid="`interface-${game.slug}`">{{ interfaceLabel(game.interface) }}</TableCell>
                    <TableCell v-if="readings" class="py-2.5 align-top whitespace-normal">
                        <button type="button" class="rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="`${game.name} connections: ${READING[readings[game.id].state].label}`" :data-testid="`reading-${game.slug}`" @click="emit('connections', game)">
                            <StatusLabel :tone="READING[readings[game.id].state].tone" :dashed="!!READING[readings[game.id].state].dashed" class="cursor-pointer">{{ READING[readings[game.id].state].label }}</StatusLabel>
                        </button>
                        <p v-if="readingLine(game)" class="mt-0.5 text-[12px] text-muted-foreground" :data-testid="`reading-line-${game.slug}`">{{ readingLine(game) }}</p>
                        <p v-if="serverNote(game)" class="mt-0.5 text-[12px] text-muted-foreground" :data-testid="`env-${game.id}`">{{ serverNote(game) }}</p>
                    </TableCell>
                    <TableCell v-if="isAdmin" class="px-3 py-2 text-right align-top">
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
        <h2 id="identities-to-check" class="text-[16px] font-semibold">Identities to check <span class="font-normal text-muted-foreground">{{ identitiesToCheck.length }}</span></h2>
        <p class="mb-3 text-[13px] text-muted-foreground">Saved before these checks existed. Nothing here was changed. Fix each one on Game identities.</p>
        <div class="overflow-clip rounded-md border border-border bg-card">
            <Table class="text-[14px]">
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="h-9 px-3 text-[12px] font-medium text-muted-foreground">Trooper</TableHead>
                        <TableHead class="h-9 text-[12px] font-medium text-muted-foreground">Game</TableHead>
                        <TableHead class="h-9 text-[12px] font-medium text-muted-foreground">ID as saved</TableHead>
                        <TableHead class="h-9 px-3 text-[12px] font-medium text-muted-foreground">What to check</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="row in identitiesToCheck" :key="row.id" :data-testid="`check-${row.id}`">
                        <TableCell class="px-3 align-top font-medium">{{ row.trooper ?? 'Unknown trooper' }}</TableCell>
                        <TableCell class="align-top">{{ row.game }}<span class="block text-[12px] text-muted-foreground">{{ row.idKind }}</span></TableCell>
                        <TableCell class="align-top whitespace-normal"><bdi class="block font-mono text-[12px] break-all">{{ row.platformId }}</bdi></TableCell>
                        <TableCell class="px-3 align-top whitespace-normal">
                            <ul class="grid gap-0.5 text-[13px]">
                                <li v-for="problem in row.problems" :key="problem">{{ problem }}</li>
                            </ul>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </section>
</template>
