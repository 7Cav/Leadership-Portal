<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { PhCaretDown } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import NoValue from '@/components/NoValue.vue';
import Figure from '@/components/patterns/Figure.vue';
import FiguresRow from '@/components/patterns/FiguresRow.vue';
import FloatingTip from '@/components/patterns/FloatingTip.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import PageTabs from '@/components/patterns/PageTabs.vue';
import { forumDate, forumZulu } from '@/lib/forumDate';

// Server stats: who plays on the regiment's game servers, public and training, from the hourly reads
// (`portal:collect-server-stats`). An Admin reads it as the third tab of Games and servers (`tabs`); anyone else as a
// page of its own. Filters in one row of chips (span, game, server), then the headline figures, players
// per day, the busiest hours, the top players and how each server's reads are going. A player is shown by the name they
// were last seen under, a member also by their Cav name; a platform ID never reaches the page.
//
// "Hours" is the hours a player was seen in (one per server and hour): BattleMetrics and Nightwatch only say who was
// there, so that is the one measure every server has. CRCON's exact minutes show beside it where there are any.
const props = defineProps({
    filters: { type: Object, required: true },
    spans: { type: Array, required: true },
    // `[{ id, name, abbreviation }]`, the games with a selected server.
    games: { type: Array, required: true },
    // `[{ id, name, gameId, type, lastRead: { hourStart, succeeded, reason, readAt } | null }]`
    servers: { type: Array, required: true },
    // `{ players, members, guests, playerHours, hoursRead, hoursFailed, firstHour, peak: { at, players } | null }`
    summary: { type: Object, required: true },
    // `[{ name, game, member, hours, days, minutes, lastSeen }]`, most hours first.
    top: { type: Array, required: true },
    // `[{ day, members, guests }]`, oldest first.
    daily: { type: Array, required: true },
    // 7 rows (Monday first) of 24 UTC hours: the average players on, or null where no hour was read.
    heatmap: { type: Array, required: true },
    enabled: { type: Boolean, required: true },
    retentionDays: { type: Number, required: true },
    // Admin only, else null: `{ games, servers }`, the counts on Games and servers' other two tabs.
    tabs: { type: Object, default: null },
});

const TABS = computed(() =>
    props.tabs
        ? [
              { id: 'games', label: 'Games', href: '/settings/games', count: props.tabs.games },
              { id: 'servers', label: 'Servers', href: '/settings/games?tab=servers', count: props.tabs.servers },
              { id: 'stats', label: 'Server stats', href: '/settings/server-stats' },
          ]
        : [],
);

const SPAN_LABELS = { 7: 'Last 7 days', 30: 'Last 30 days', 90: 'Last 90 days', all: 'Everything kept' };
const WHO = [
    { value: 'all', label: 'Everyone' },
    { value: 'members', label: 'Members' },
    { value: 'guests', label: 'Guests' },
];
const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

function apply(change) {
    const next = { ...props.filters, ...change };
    const query = Object.fromEntries(Object.entries(next).filter(([key, value]) => value !== null && value !== '' && !(key === 'span' && value === '30') && !(key === 'who' && value === 'all')));
    router.get('/settings/server-stats', query, { preserveState: true, preserveScroll: true });
}

const gameName = computed(() => props.games.find((game) => game.id === props.filters.game)?.name ?? 'Every game');
const shownServers = computed(() => props.servers.filter((server) => props.filters.game === null || server.gameId === props.filters.game));
const serverName = computed(() => props.servers.find((server) => server.id === props.filters.server)?.name ?? 'Every server');
const gameOf = (id) => props.games.find((game) => game.id === id);
const typeLabel = (type) => (type === 'training' ? 'Training' : 'Public');

const hasData = computed(() => props.summary.hoursRead > 0);
const showGame = computed(() => props.filters.game === null && props.games.length > 1);
const showMinutes = computed(() => props.top.some((row) => row.minutes !== null));
const number = (value) => new Intl.NumberFormat('en-US').format(value);
const hoursAndMinutes = (minutes) => `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

// Players per day: one stacked bar a day, members at the base. The colours are this page's two series (members,
// guests), checked for colour-blind separation in both themes. Drawn in HTML, not a stretched SVG, so a bar keeps its
// corners at any width (an SVG scaled to the card bent a few days' bars into ovals, 18DEC26) and never grows wider than
// a bar should. Values sit in the floating tip, at once on hover or focus, and in the table under the chart.
const dailyMax = computed(() => Math.max(1, ...props.daily.map((day) => day.members + day.guests)));
const CHART_HEIGHT = 140;
// The surface gap between the two segments of a bar.
const SEGMENT_GAP = 2;
// A day with players always shows at least a sliver.
const px = (value) => (value > 0 ? Math.max(2, (value / dailyMax.value) * CHART_HEIGHT) : 0);
const bars = computed(() =>
    props.daily.map((day) => {
        const members = px(day.members);
        const guests = day.guests ? Math.max(1, px(day.guests) - (members ? SEGMENT_GAP : 0)) : 0;

        return { day, members, guests, guestsAt: members ? members + SEGMENT_GAP : 0 };
    }),
);
const dayLabel = (day) => forumDate(`${day.day}T00:00:00Z`);
const dayAria = (day) => `${dayLabel(day)}: ${day.members + day.guests} players, ${day.members} members, ${day.guests} guests`;
const firstTick = computed(() => props.daily[0]?.day ?? null);
const lastTick = computed(() => props.daily[props.daily.length - 1]?.day ?? null);

// The floating tip's series keys: the page's own colours, read off the page because the tip is drawn outside it.
const page = ref(null);
const seriesColour = (name) => (page.value ? getComputedStyle(page.value).getPropertyValue(`--stats-${name}`).trim() : undefined);

const dailyChart = ref(null);
function dailyTip(key) {
    const day = props.daily[Number(key)];
    if (!day) return null;

    return {
        title: dayLabel(day),
        rows: [
            ['Players', number(day.members + day.guests)],
            ['Members', number(day.members), null, seriesColour('members')],
            ['Guests', number(day.guests), null, seriesColour('guests')],
        ],
    };
}

// The chart is one stop for the keyboard: the arrow keys move from day to day (and Home, End), each showing its tip.
const activeDay = ref(null);
function stepDay(event) {
    const last = props.daily.length - 1;
    const now = activeDay.value ?? last;
    const next = { ArrowLeft: now - 1, ArrowRight: now + 1, Home: 0, End: last }[event.key];
    if (next === undefined) return;
    event.preventDefault();
    activeDay.value = Math.max(0, Math.min(last, next));
    dailyChart.value?.querySelector(`[data-tip="${activeDay.value}"]`)?.focus();
}
const dayTabIndex = (index) => (index === (activeDay.value ?? props.daily.length - 1) ? 0 : -1);

// The busiest hours: one hue, light to dark by the average players on. An hour never read stays empty.
const heatMax = computed(() => Math.max(1, ...props.heatmap.flat().filter((value) => value !== null)));
const heatStyle = (value) => (value === null ? {} : { backgroundColor: `color-mix(in oklab, var(--stats-members) ${Math.round(12 + (value / heatMax.value) * 88)}%, var(--card))` });
const hourLabel = (hour) => `${String(hour).padStart(2, '0')}00Z`;
const heatTable = ref(null);
function heatTip(key) {
    const [day, hour] = key.split('-').map(Number);
    const value = props.heatmap[day]?.[hour];
    if (value === undefined) return null;

    return {
        title: `${DAYS[day]} ${hourLabel(hour)} to ${hourLabel((hour + 1) % 24)}`,
        rows: value === null ? [['Not read', '']] : [['Players on average', number(value)]],
    };
}

const readState = (read) => {
    if (!read) return { label: 'Not read yet', tone: 'text-muted-foreground' };
    if (read.succeeded) return { label: `Read ${forumZulu(read.readAt)}`, tone: 'text-muted-foreground' };

    return { label: `Last read failed ${forumZulu(read.readAt)}`, tone: 'text-destructive' };
};
</script>

<template>
    <Head :title="tabs ? 'Games and servers · Server stats · 7Cav Leadership Portal' : 'Server stats · 7Cav Leadership Portal'" />

    <div ref="page" data-testid="server-stats-page" class="server-stats">
        <PageHeader :title="tabs ? 'Games and servers' : 'Server stats'">
            <template #meta>
                Who plays on our game servers, public and training, read every hour. Kept for {{ retentionDays }} days.
            </template>
            <template v-if="tabs" #tabs>
                <!-- The base line Games and servers draws under its tabs, so the row looks the same on all three. -->
                <PageTabs :tabs="TABS" current="stats" label="Games and servers" testid="games-tabs" class="[&>nav]:shadow-[inset_0_-1px_0_var(--border)]" />
            </template>
        </PageHeader>

        <div class="mb-5 flex flex-wrap items-center gap-2" data-testid="filters">
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button type="button" class="h-8 bg-card px-2.5 text-compact font-normal" data-testid="span-chip">
                        {{ SPAN_LABELS[filters.span] }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuRadioGroup :model-value="filters.span" @update:model-value="(span) => apply({ span })">
                        <DropdownMenuRadioItem v-for="span in spans" :key="span" :value="span" :data-testid="`span-${span}`">{{ SPAN_LABELS[span] }}</DropdownMenuRadioItem>
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
            <DropdownMenu v-if="games.length > 1">
                <DropdownMenuTrigger as-child>
                    <Button type="button" class="h-8 bg-card px-2.5 text-compact font-normal" data-testid="game-chip">
                        {{ gameName }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuRadioGroup :model-value="String(filters.game ?? '')" @update:model-value="(game) => apply({ game: game === '' ? null : Number(game), server: null })">
                        <DropdownMenuRadioItem value="" data-testid="game-any">Every game</DropdownMenuRadioItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuRadioItem v-for="game in games" :key="game.id" :value="String(game.id)" :data-testid="`game-${game.id}`">{{ game.name }}</DropdownMenuRadioItem>
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
            <DropdownMenu v-if="shownServers.length > 1">
                <DropdownMenuTrigger as-child>
                    <Button type="button" class="h-8 bg-card px-2.5 text-compact font-normal" data-testid="server-chip">
                        {{ serverName }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuRadioGroup :model-value="String(filters.server ?? '')" @update:model-value="(server) => apply({ server: server === '' ? null : Number(server) })">
                        <DropdownMenuRadioItem value="" data-testid="server-any">Every server</DropdownMenuRadioItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuRadioItem v-for="server in shownServers" :key="server.id" :value="String(server.id)" :data-testid="`server-${server.id}`">
                            {{ server.name }} <span class="ml-1 text-muted-foreground">{{ typeLabel(server.type) }}</span>
                        </DropdownMenuRadioItem>
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <EmptyState v-if="!servers.length" title="No server is selected" class="py-12" data-testid="no-servers">
            An Admin selects the servers to read on Games and servers. The stats start with the first hour read after that.
        </EmptyState>

        <EmptyState v-else-if="!hasData" :title="enabled ? 'No hour read yet' : 'Server stats are switched off'" class="py-12" data-testid="no-data">
            <template v-if="enabled">The servers are read a few minutes past every hour. Check back after the next read.</template>
            <template v-else>The hourly read is off on this portal, so no new hours are added.</template>
        </EmptyState>

        <template v-else>
            <FiguresRow class="mb-6 sm:grid-cols-3 lg:grid-cols-5" data-testid="figures">
                <Figure label="Players" :value="number(summary.players)" data-testid="figure-players" />
                <Figure label="Members" :value="number(summary.members)" data-testid="figure-members" />
                <Figure label="Guests" :value="number(summary.guests)" data-testid="figure-guests" />
                <Figure label="Player hours" :value="number(summary.playerHours)" data-testid="figure-player-hours" />
                <Figure label="Busiest hour" :value="summary.peak ? summary.peak.players : null" unit=" players" data-testid="figure-peak">
                    <dd v-if="summary.peak" class="mt-0.5 text-caption text-muted-foreground">{{ forumZulu(summary.peak.at) }}</dd>
                </Figure>
            </FiguresRow>

            <p class="-mt-4 mb-6 text-caption text-muted-foreground" data-testid="coverage">
                {{ number(summary.hoursRead) }} server hours read since {{ forumDate(summary.firstHour) }}<template v-if="summary.hoursFailed">, {{ number(summary.hoursFailed) }} could not be read</template>.
            </p>

            <section class="mb-8" aria-labelledby="daily-heading" data-testid="daily">
                <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="daily-heading" class="text-section font-semibold">Players per day<span v-if="filters.span === 'all'" class="font-normal text-muted-foreground">, last 90 days</span></h2>
                    <ul class="flex gap-4 text-caption text-muted-foreground" aria-hidden="true">
                        <li class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-(--stats-members)" />Members</li>
                        <li class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-(--stats-guests)" />Guests</li>
                    </ul>
                </div>
                <div class="rounded-md border border-border bg-card p-3">
                    <div
                        ref="dailyChart"
                        class="flex items-end gap-0.5 border-b border-border"
                        :style="{ height: `${CHART_HEIGHT}px` }"
                        role="group"
                        aria-label="Players per day, one bar a day"
                        data-testid="daily-chart"
                        @keydown="stepDay"
                    >
                        <div
                            v-for="(bar, index) in bars"
                            :key="bar.day.day"
                            class="daily-day group relative flex h-full min-w-0 flex-1 items-end justify-center rounded-t-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :data-tip="index"
                            :tabindex="dayTabIndex(index)"
                            :aria-label="dayAria(bar.day)"
                            :data-testid="`day-${bar.day.day}`"
                            @focus="activeDay = index"
                        >
                            <div class="daily-bar relative w-full max-w-12" data-tip-anchor :style="{ height: `${bar.guestsAt + bar.guests || bar.members}px` }">
                                <span v-if="bar.members" class="absolute inset-x-0 bottom-0 bg-(--stats-members)" :class="bar.guests ? '' : 'rounded-t-sm'" :style="{ height: `${bar.members}px` }" data-testid="bar-members" />
                                <span v-if="bar.guests" class="absolute inset-x-0 rounded-t-sm bg-(--stats-guests)" :style="{ bottom: `${bar.guestsAt}px`, height: `${bar.guests}px` }" data-testid="bar-guests" />
                            </div>
                        </div>
                    </div>
                    <FloatingTip :container="dailyChart" :resolve="dailyTip" testid="daily-tip" />
                    <div class="mt-1 flex justify-between text-micro text-muted-foreground" aria-hidden="true">
                        <span>{{ firstTick && forumDate(`${firstTick}T00:00:00Z`) }}</span>
                        <span>Most: {{ number(dailyMax) }}</span>
                        <span>{{ lastTick && forumDate(`${lastTick}T00:00:00Z`) }}</span>
                    </div>
                    <table class="sr-only">
                        <caption>Players per day</caption>
                        <thead><tr><th>Day</th><th>Members</th><th>Guests</th></tr></thead>
                        <tbody>
                            <tr v-for="day in daily" :key="day.day"><td>{{ forumDate(`${day.day}T00:00:00Z`) }}</td><td>{{ day.members }}</td><td>{{ day.guests }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="mb-8" aria-labelledby="heat-heading" data-testid="heatmap">
                <h2 id="heat-heading" class="mb-2 text-section font-semibold">Busiest hours <span class="font-normal text-muted-foreground">(average players on, Zulu)</span></h2>
                <div class="overflow-x-auto rounded-md border border-border bg-card p-3">
                    <table ref="heatTable" class="border-separate border-spacing-0.5 text-micro">
                        <thead>
                            <tr>
                                <th scope="col"><span class="sr-only">Day</span></th>
                                <th v-for="hour in 24" :key="hour" scope="col" class="w-6 font-normal text-muted-foreground">{{ (hour - 1) % 3 === 0 ? String(hour - 1).padStart(2, '0') : '' }}<span v-if="(hour - 1) % 3 !== 0" class="sr-only">{{ String(hour - 1).padStart(2, '0') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, day) in heatmap" :key="day">
                                <th scope="row" class="pr-2 text-left font-normal text-muted-foreground">{{ DAYS[day] }}</th>
                                <td v-for="(value, hour) in row" :key="hour" :data-tip="`${day}-${hour}`" :style="heatStyle(value)" class="heat-cell h-6 w-6 rounded-sm border border-border/60" :data-testid="`heat-${day}-${hour}`">
                                    <span class="sr-only">{{ value === null ? 'not read' : value }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <FloatingTip :container="heatTable" :resolve="heatTip" testid="heat-tip" />
                </div>
            </section>

            <section class="mb-8" aria-labelledby="top-heading" data-testid="top">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="top-heading" class="text-section font-semibold">Most seen players</h2>
                    <div class="inline-flex rounded-md border border-border bg-card p-0.5" role="group" aria-label="Show">
                        <button v-for="option in WHO" :key="option.value" type="button" class="rounded px-2.5 py-1 text-compact" :class="filters.who === option.value ? 'bg-muted font-medium' : 'text-muted-foreground hover:text-foreground'" :aria-pressed="filters.who === option.value" :data-testid="`who-${option.value}`" @click="apply({ who: option.value })">
                            {{ option.label }}
                        </button>
                    </div>
                </div>
                <EmptyState v-if="!top.length" :title="filters.who === 'members' ? 'No member was seen' : filters.who === 'guests' ? 'No guest was seen' : 'No player was seen'" class="py-8" data-testid="top-empty">
                    Try a longer span or another server.
                </EmptyState>
                <div v-else class="max-w-[960px] overflow-x-auto rounded-md border border-border bg-card">
                    <Table class="text-body">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead class="w-10 text-right text-caption">#</TableHead>
                                <TableHead class="text-caption">Player</TableHead>
                                <TableHead class="text-caption">Member</TableHead>
                                <TableHead v-if="showGame" class="text-caption">Game</TableHead>
                                <TableHead class="text-right text-caption">Hours</TableHead>
                                <TableHead class="text-right text-caption">Days</TableHead>
                                <TableHead v-if="showMinutes" class="text-right text-caption">Time on</TableHead>
                                <TableHead class="text-caption">Last seen</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="(row, index) in top" :key="index" data-testid="top-row">
                                <TableCell class="text-right text-muted-foreground tabular-nums">{{ index + 1 }}</TableCell>
                                <TableCell class="font-medium" data-testid="top-name">{{ row.name }}</TableCell>
                                <TableCell data-testid="top-member">
                                    <span v-if="row.member">{{ row.member }}</span>
                                    <span v-else class="text-muted-foreground">Guest</span>
                                </TableCell>
                                <TableCell v-if="showGame" class="text-muted-foreground">{{ row.game }}</TableCell>
                                <TableCell class="text-right tabular-nums" data-testid="top-hours">{{ number(row.hours) }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{ number(row.days) }}</TableCell>
                                <TableCell v-if="showMinutes" class="text-right tabular-nums">
                                    <template v-if="row.minutes !== null">{{ hoursAndMinutes(row.minutes) }}</template>
                                    <NoValue v-else />
                                </TableCell>
                                <TableCell class="whitespace-nowrap text-muted-foreground">{{ forumZulu(row.lastSeen) }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
                <p class="mt-2 text-caption text-muted-foreground">Hours counts each hour a player was seen on a server. Time on is the exact time where the server reports it (CRCON).</p>
            </section>
        </template>

        <section v-if="servers.length" aria-labelledby="servers-heading" data-testid="servers">
            <h2 id="servers-heading" class="mb-2 text-section font-semibold">Servers read</h2>
            <div class="max-w-[960px] overflow-x-auto rounded-md border border-border bg-card">
                <Table class="text-body">
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="text-caption">Server</TableHead>
                            <TableHead class="text-caption">Game</TableHead>
                            <TableHead class="text-caption">Type</TableHead>
                            <TableHead class="text-caption">Last read</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="server in servers" :key="server.id" :data-testid="`server-row-${server.id}`">
                            <TableCell class="font-medium">{{ server.name }}</TableCell>
                            <TableCell class="text-muted-foreground">{{ gameOf(server.gameId)?.name }}</TableCell>
                            <TableCell>{{ typeLabel(server.type) }}</TableCell>
                            <TableCell :class="readState(server.lastRead).tone" :title="server.lastRead && !server.lastRead.succeeded ? server.lastRead.reason : undefined">{{ readState(server.lastRead).label }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </section>
    </div>
</template>

<style scoped>
/* The hovered or focused day lifts: a wash behind its column, so the reader sees which day the tip is for. */
.daily-day:hover,
.daily-day:focus-visible {
    background-color: color-mix(in oklab, var(--foreground) 8%, transparent);
}

.daily-day:hover .daily-bar,
.daily-day:focus-visible .daily-bar {
    filter: brightness(1.12);
}

.heat-cell:hover {
    outline: 1px solid var(--foreground);
    outline-offset: -1px;
}

/* The page's two series, members and guests: checked for colour-blind separation against the card in each theme. */
.server-stats {
    --stats-members: #397aac;
    --stats-guests: #c67d10;
}

:global(.dark) .server-stats {
    --stats-members: #4f95cc;
    --stats-guests: #c98f1c;
}
</style>
