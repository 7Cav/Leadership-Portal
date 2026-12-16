<script setup>
import { computed, useId } from 'vue';
import { forumDateTime } from '@/lib/forumDate';

// The week's events on the 7Cav calendar for the section's game (#751), as the post prints them with `{{events}}`.
// Only listed: nothing here marks anyone as having been at one. Read by the server from the calendar it keeps (the
// `events` prop, `Rollcall\WeekEvents`), and as the report froze them once it is sent. Classes (filed in the game's
// Classes calendar) are listed apart under their own heading, as the post prints them with `{{classes}}` (14DEC26).
const props = defineProps({
    // `{ state: 'listed' | 'no_game' | 'unavailable', game, items: [{ name, start, url, kind }], readAt, lastReadFailed, frozen }`.
    events: { type: Object, required: true },
    // The heading: Home names the game, since it lists one box per game the viewer's units play.
    title: { type: String, default: 'Events this week' },
    // Home lists one box per game from the one calendar, so it says once above them that the last read failed (11DEC26).
    hideStale: { type: Boolean, default: false },
});

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

/** An event's start as the page writes a moment in Zulu, with its weekday after: `21NOV26 1900Z (SAT)`; the line puts a colon before the name. */
function startLabel(start) {
    return `${forumDateTime(start)}Z (${WEEKDAYS[new Date(start).getUTCDay()].toUpperCase()})`;
}

// Unique per box, since Home shows one per game.
const headingId = useId();

const listed = computed(() => (props.events.state === 'listed' ? (props.events.items ?? []) : []));
const items = computed(() => listed.value.filter((event) => event.kind !== 'class'));
const classes = computed(() => listed.value.filter((event) => event.kind === 'class'));

// The two lists, each under its heading when there are classes; the events alone keep the box as it was.
const groups = computed(() =>
    classes.value.length === 0
        ? [{ key: 'events', heading: null, items: items.value }]
        : [
              ...(items.value.length > 0 ? [{ key: 'events', heading: 'Events', items: items.value }] : []),
              { key: 'classes', heading: 'Classes', items: classes.value },
          ],
);

// Why there is nothing to list, or null when there is.
const empty = computed(() => {
    if (props.events.state === 'no_game') return 'This section plays no game, so no calendar events are listed for it.';
    if (props.events.state === 'unavailable') return 'The 7Cav calendar could not be read, so no events are listed.';
    if (listed.value.length === 0) return `No ${props.events.game} events on the 7Cav calendar this week.`;

    return null;
});

// A list kept from before the last read failed may be missing a change made since.
const stale = computed(() =>
    !props.hideStale && props.events.state === 'listed' && !props.events.frozen && props.events.lastReadFailed && props.events.readAt
        ? `The calendar could not be read at the last try. Listed as read ${forumDateTime(props.events.readAt)}Z.`
        : null,
);
</script>

<template>
    <section class="rounded-lg border border-border bg-card px-4 py-3 text-compact" :aria-labelledby="headingId" data-testid="week-events">
        <h2 :id="headingId" class="text-compact font-semibold">{{ title }}</h2>
        <p v-if="empty" class="mt-1 text-caption text-muted-foreground" data-testid="week-events-empty">{{ empty }}</p>
        <template v-else>
            <template v-for="group in groups" :key="group.key">
                <h3 v-if="group.heading" class="mt-2 text-caption font-medium text-muted-foreground" :data-testid="`week-${group.key}-heading`">{{ group.heading }}</h3>
                <ul class="mt-1.5 divide-y divide-border" :data-testid="group.key === 'events' ? 'week-events-list' : 'week-classes-list'">
                    <li v-for="event in group.items" :key="`${event.start} ${event.name}`" class="flex flex-wrap items-baseline gap-x-1.5 gap-y-0.5 py-1.5">
                        <span class="shrink-0 font-medium tabular-nums" data-testid="week-event-start">{{ startLabel(event.start) }}:</span>
                        <a
                            v-if="event.url"
                            :href="event.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="min-w-0 break-words underline-offset-2 hover:underline"
                            data-testid="week-event-name"
                            >{{ event.name }}</a
                        >
                        <span v-else class="min-w-0 break-words" data-testid="week-event-name">{{ event.name }}</span>
                    </li>
                </ul>
            </template>
        </template>
        <p v-if="events.frozen" class="mt-1.5 text-caption text-muted-foreground" data-testid="week-events-frozen">As the report kept them when it was sent.</p>
        <p v-else-if="stale" class="mt-1.5 text-caption text-muted-foreground" data-testid="week-events-stale">{{ stale }}</p>
    </section>
</template>
