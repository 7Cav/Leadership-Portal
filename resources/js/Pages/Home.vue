<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhCaretDown, PhCaretRight, PhChartLine, PhTray } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { forumDate, forumDateTime, weekPhrase, zuluTime } from '@/lib/forumDate';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { STATUS, statusLabel } from '@/lib/reportRollup';
import WeekHeading from '@/components/week/WeekHeading.vue';
import EmptyState from '@/components/EmptyState.vue';
import Notice from '@/components/Notice.vue';
import DemoHistoryNotice from '@/components/DemoHistoryNotice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import KpiTiles from '@/components/home/KpiTiles.vue';
import StepLanes from '@/components/home/StepLanes.vue';
import StepMatrix from '@/components/home/StepMatrix.vue';
import SubordinateUnits from '@/components/home/SubordinateUnits.vue';
import NeedsYou from '@/components/home/NeedsYou.vue';
import MissingCallsigns from '@/components/home/MissingCallsigns.vue';
import MissingIdentities from '@/components/home/MissingIdentities.vue';
import Guidon from '@/components/Guidon.vue';
import MissingPracticeSlots from '@/components/MissingPracticeSlots.vue';
import WeekEvents from '@/components/rollcall/WeekEvents.vue';

// The weekly-cycle home (Story 1.15) and the leader's dashboard (Stories 5.9 to 5.11), read as a briefing since Story
// 10.15 (the picked Epic 5 variant B): one sentence on where the week stands and how many days are left, a numbered "Needs you"
// list, the last 30 days in one band, the units below, and the week's steps (week bar, step lanes and matrix) folded
// under them, open for a section leader, whose week it is. The page's warnings share one NoticeStack. The calendar comes
// from HomeController via WeekOf (AD-11); the rest is the viewer's scope as the server read it. Where the scope or the
// data is missing each area is an honest empty state; nothing here shows a number the portal does not have.
const props = defineProps({
    // The guidon of the one unit in scope (or the nearest one above it) and that unit's designation; null for none.
    guidon: { type: Object, default: null },
    guidonUnit: { type: String, default: null },
    // The unit in scope in words ("Alpha Company"), for the sentence on where the week stands; null for several units.
    unitName: { type: String, default: null },
    // `{ start, reportDue }`, ISO-8601 UTC. `start` is the Saturday 0000Z that opens the week.
    week: { type: Object, required: true },
    // The six KPIs for the viewer's scope with their sent-snapshot history (Story 5.9); null when
    // the viewer's scope holds no units.
    kpis: { type: Object, default: null },
    // What needs the viewer's attention (Story 5.10): `{ items, totals }`; null without a scope.
    attention: { type: Object, default: null },
    // The direct subordinate units of the viewer's scope with KPIs and report status (Story 5.11).
    units: { type: Array, default: () => [] },
    // Whether the viewer's whole scope is one section (a section leader's Home); null from an older server.
    ownSection: { type: Boolean, default: null },
    // The week's five steps per section in scope (the step lanes and matrix).
    steps: { type: Array, default: () => [] },
    // Epic 9.1: pings to post on Discord by section id, or null.
    discordPostPings: { type: Object, default: null },
    // The viewer's own staff report while it is due and not sent, `{ week, due, href }`, or null.
    staffReport: { type: Object, default: null },
    // Troopers under the viewer's lead with no identity for their unit's game, `[{ game, count, troopers }]`.
    missingIdentities: { type: Array, default: () => [] },
    // Troopers with wings in their AO but no callsign there, for the AO's HQ only, `[{ game, staff, count, troopers }]`.
    missingCallsigns: { type: Array, default: () => [] },
    // Sections under the viewer's lead that play a game and have troopers but no practice slot, `[{ id, designation }]`.
    sectionsWithoutSlot: { type: Array, default: () => [] },
    // This week's events on the 7Cav calendar, `[{ state, game, items, readAt, lastReadFailed }]`, one per game the units in
    // scope play (`Rollcall\WeekEvents::forUnits()`); empty when none plays a game.
    events: { type: Array, default: () => [] },
    // Demo history is held in the portal (#115): a notice says the figures include it (11DEC26).
    demoHistory: { type: Boolean, default: false },
});

const page = usePage();

// Why enrichment produced nothing this login (Story 1.7). `not_on_roster` is a normal, expected
// population (a trooper without a milpac), not a Cav outage, and warning them on every login
// would bury the case this notice exists for.
const profileUnavailable = computed(() => {
    const reason = page.props.auth?.profileUnavailable ?? null;

    return reason && reason !== 'not_on_roster' ? reason : null;
});

const DAY = 24 * 60 * 60 * 1000;
const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

// Ticks the days left and the "today" marker. Thirty seconds is plenty for a minutes display.
const now = ref(Date.now());
let timer = null;
let reloading = false;

// `week` is fixed at page load. Once its deadline passes, the server has moved on to the next
// cycle, so fetch it (once, until that visit finishes) instead of counting down a stale week.
// Every prop on this page is that week's (the steps, worklist, KPIs and unit table), so all of
// them are reloaded, never the week bar alone over last cycle's numbers.
function tick() {
    now.value = Date.now();

    if (!reloading && now.value >= new Date(props.week.reportDue).getTime()) {
        reloading = true;
        router.reload({ onFinish: () => (reloading = false) });
    }
}

onMounted(() => {
    timer = setInterval(tick, 30_000);
});
onBeforeUnmount(() => clearInterval(timer));

const weekStart = computed(() => new Date(props.week.start).getTime());

// Sat → Fri, plus the Saturday the report is due on: the eight columns of the mockup's week bar.
const days = computed(() =>
    Array.from({ length: 8 }, (_, index) => {
        const at = new Date(weekStart.value + index * DAY);

        return { index, weekday: WEEKDAYS[at.getUTCDay()], date: forumDate(at), day: String(at.getUTCDate()).padStart(2, '0') };
    }),
);

// Days are whole UTC days from the week start, matching the server's Saturday 0000Z boundary.
const todayIndex = computed(() => Math.floor((now.value - weekStart.value) / DAY));

// The game boxes all read the one 7Cav calendar, so a failed last read is said once above them, not in every box (11DEC26).
const calendarStale = computed(() => {
    const kept = props.events.find((listing) => listing.state === 'listed' && !listing.frozen && listing.lastReadFailed && listing.readAt);

    return kept ? `The 7Cav calendar could not be read at the last try. Events are listed as read ${forumDateTime(kept.readAt)}Z.` : null;
});

const dueLabel = computed(() => {
    const due = new Date(props.week.reportDue);
    return `${WEEKDAYS[due.getUTCDay()]} ${forumDate(due)} ${zuluTime(due)}`;
});

// How far off the deadline is, in words as the briefing says it: "in 4 days", "in 5 hours", "in under an hour".
const dueIn = computed(() => {
    const left = new Date(props.week.reportDue).getTime() - now.value;
    const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
    const days = Math.floor(left / DAY);
    const hours = Math.floor(left / (60 * 60 * 1000));

    return days >= 1 ? `in ${plural(days, 'day')}` : hours >= 1 ? `in ${plural(hours, 'hour')}` : 'in under an hour';
});

// The week's dates under the title, in the house style: "Week Ending 11DEC26 (05DEC26 to 11DEC26)".
const weekRange = computed(() => {
    const start = new Date(weekStart.value);
    const end = new Date(weekStart.value + 6 * DAY);

    return `Week Ending ${forumDate(end)} (${forumDate(start)} to ${forumDate(end)})`;
});

const passed = computed(() => now.value >= new Date(props.week.reportDue).getTime());

// A section leader's Home: the server says so, as one unit row cannot tell a section from a one-section platoon.
const ownSection = computed(() => props.ownSection ?? (props.units.length === 1 && props.units[0].type === 'section'));

// The week step by step: folded for anyone above a section, open for a section leader, whose week it is.
const weekOpen = ref(ownSection.value);

// Where the week stands, from the week's steps, as a status label and one short line (live review 11DEC26: the old
// sentence read badly): the status, then how many section reports are open; when they are due sits on the line below.
const standing = computed(() => {
    const total = props.steps.length;
    const open = props.steps.filter((step) => step.report !== 'sent');

    if (!total) return { status: null, text: 'No section reports this week yet' };
    if (!open.length) return { status: 'sent', text: total === 1 ? 'Section report sent' : `All ${total} section reports sent` };
    if (ownSection.value) return { status: open[0].report === 'draft' ? 'draft' : 'not_started', text: 'Your section report' };

    return { status: 'holding', text: `${open.length} of ${total} section report${total === 1 ? '' : 's'} open` };
});

const staffReportText = computed(() =>
    props.staffReport
        ? `Your staff report for the ${weekPhrase(props.staffReport.week + 'T00:00:00Z')} is not sent yet. It is due ${forumDateTime(props.staffReport.due)}Z.`
        : null,
);

// The page's warnings fold into one NoticeStack under the header (Story 10.3); only the most urgent shows.
const pressingIdentities = computed(() => props.missingIdentities.some((group) => group.automatic !== false));
const hasNotice = computed(() => pressingIdentities.value || props.missingCallsigns.length > 0 || props.sectionsWithoutSlot.length > 0 || Boolean(profileUnavailable.value) || Boolean(props.staffReport) || props.demoHistory);
</script>

<template>
    <Head title="Home · 7Cav Leadership Portal" />

    <div>
        <PageHeader title="This week">
            <template v-if="guidon" #title-suffix>
                <!-- The guidon of the unit in scope; the unit's name is not beside it, so it is named. -->
                <Guidon :design="guidon" :height="28" :alt="`Guidon of ${guidonUnit}`" class="ml-3 inline-block align-[-6px]" />
            </template>
            <template #meta><span data-testid="home-week">{{ weekRange }}</span></template>

            <template v-if="hasNotice" #notice>
                <NoticeStack>
                    <!-- Not dismissible: it goes away once every trooper is linked. -->
                    <MissingIdentities v-if="pressingIdentities" tone="warning" :groups="missingIdentities" />
                    <!-- Not dismissible: it goes away once every section has a slot. -->
                    <MissingPracticeSlots v-if="sectionsWithoutSlot.length" tone="critical" :sections="sectionsWithoutSlot" />
                    <!-- Not dismissible: it goes away once each of them has a callsign. -->
                    <MissingCallsigns v-if="missingCallsigns.length" :groups="missingCallsigns" />
                    <!--
                      Degraded-mode notice (Story 1.7, AC #2): distinct from a login error, since a Cav outage never breaks
                      the login itself. No dismiss control: it stays until enrichment succeeds on a later login (AD-20, NFR8).
                    -->
                    <Notice v-if="profileUnavailable" tone="warning" data-testid="degraded-notice">
                        Roster enrichment is unavailable right now, so your rank, billet and MOS are missing for this session.
                        They return the next time you sign in while the Cav roster is reachable.
                    </Notice>
                    <!-- Demo history is held: the figures below count it (11DEC26). -->
                    <DemoHistoryNotice v-if="demoHistory" />
                    <!-- A platoon or company HQ staff member's own staff report, until they send it. -->
                    <Notice v-if="staffReport" tone="info" data-testid="home-staff-report">
                        {{ staffReportText }}
                        <template #action>
                            <Button size="sm" variant="secondary" as-child>
                                <Link :href="staffReport.href" data-testid="home-staff-report-link">Open staff report</Link>
                            </Button>
                        </template>
                    </Notice>
                </NoticeStack>
            </template>
        </PageHeader>

        <div class="max-w-[820px]">
            <div data-testid="home-status">
                <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-heading leading-7">
                    <StatusLabel v-if="standing.status" v-bind="statusLabel(standing.status)" data-testid="home-status-label">{{ STATUS[standing.status].label }}</StatusLabel>
                    <span data-testid="home-status-text">{{ standing.text }}</span>
                </p>
                <p class="mt-1 text-compact text-muted-foreground" data-testid="home-due">
                    Due {{ dueLabel }} ·
                    <span :class="passed ? 'font-medium text-destructive' : ''" data-testid="countdown">{{ passed ? 'Deadline passed' : dueIn }}</span>
                </p>
            </div>

            <NeedsYou v-if="attention" class="mt-8" :attention="attention" />
            <section v-else class="mt-8" aria-labelledby="needs-you-title">
                <h2 id="needs-you-title" class="mb-3 text-section font-semibold">Needs you</h2>
                <EmptyState :icon="PhTray" title="No units in your scope yet" class="rounded-md border border-border bg-card py-10">
                    Reports holding up the chain and at-risk troopers show here once a unit is assigned to you.
                </EmptyState>
            </section>

            <section class="mt-10" aria-labelledby="trends-title">
                <h2 id="trends-title" class="mb-3 text-section font-semibold">Last 30 days</h2>
                <KpiTiles v-if="kpis" :kpis="kpis" />
                <Card v-else class="gap-0 rounded-md py-0 shadow-none">
                    <EmptyState :icon="PhChartLine" title="No units in your scope yet" class="py-10">
                        KPIs for your command appear here once a unit is assigned to you.
                    </EmptyState>
                </Card>
            </section>

            <SubordinateUnits class="mt-10" :units="units" />

            <!-- The week step by step: the week bar with its step lanes, the calendar events and the step matrix. -->
            <section class="mt-10" aria-labelledby="week-steps-title" data-testid="week-steps">
                <h2 id="week-steps-title" class="text-section font-semibold">
                    <button
                        type="button"
                        class="flex items-center gap-2 rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        :aria-expanded="weekOpen ? 'true' : 'false'"
                        aria-controls="week-steps-panel"
                        data-testid="week-steps-toggle"
                        @click="weekOpen = !weekOpen"
                    >
                        <component :is="weekOpen ? PhCaretDown : PhCaretRight" class="size-4 text-muted-foreground" aria-hidden="true" />
                        This week, step by step
                    </button>
                </h2>

                <div v-show="weekOpen" id="week-steps-panel" class="mt-3 space-y-5">
                    <!-- Week bar: the Cav week, Saturday to Friday, and when the report is due. -->
                    <Card role="region" class="gap-0 overflow-hidden py-0" aria-labelledby="week-title" data-testid="week-bar">
                        <div class="flex flex-wrap items-end gap-x-6 gap-y-3 px-4 pt-4 pb-3 sm:px-5">
                            <div class="min-w-0">
                                <p class="text-caption text-muted-foreground">Weekly cycle</p>
                                <h3 id="week-title" class="text-section font-semibold"><WeekHeading :week="week.start" /></h3>
                            </div>
                            <p class="w-full text-caption text-muted-foreground sm:ml-auto sm:w-auto sm:text-right">Report due {{ dueLabel }}</p>
                        </div>

                    <!-- Phone: one compact row of days. -->
                    <ol class="grid grid-cols-8 gap-1 border-t border-border px-4 py-3 text-center text-micro sm:hidden" aria-label="Days of the week">
                        <li
                            v-for="day in days"
                            :key="day.index"
                            class="rounded-md py-1"
                            :class="{
                                'bg-primary font-semibold text-primary-foreground': day.index === todayIndex,
                                'text-muted-foreground': day.index < todayIndex,
                                'shadow-[inset_0_0_0_1px_var(--primary)]': day.index === 7 && todayIndex !== 7,
                            }"
                            :aria-current="day.index === todayIndex ? 'date' : undefined"
                        >
                            <span class="block">{{ day.weekday }}</span>
                            <span class="block tabular-nums">{{ day.day }}</span>
                        </li>
                    </ol>

                    <!-- Wider screens: the day grid the step lanes will run across. -->
                    <div class="hidden border-t border-border sm:block">
                        <div class="grid grid-cols-[9.5rem_repeat(7,minmax(0,1fr))_minmax(0,0.9fr)] text-caption">
                            <div class="flex items-end px-5 py-2 text-muted-foreground">Step</div>
                            <div
                                v-for="day in days"
                                :key="day.index"
                                class="border-l border-border px-2.5 py-2"
                                :class="{ 'bg-primary/7': day.index === todayIndex }"
                                :aria-current="day.index === todayIndex ? 'date' : undefined"
                            >
                                <div class="flex items-center gap-1.5" :class="day.index === todayIndex ? 'font-semibold' : 'font-medium'">
                                    {{ day.weekday }}
                                    <Badge variant="gold" v-if="day.index === todayIndex">Today</Badge>
                                </div>
                                <div class="text-muted-foreground tabular-nums">{{ day.date }}<template v-if="day.index === 7"> due</template></div>
                            </div>
                        </div>
                    </div>

                    <StepLanes :steps="steps" :today-index="todayIndex" />
                    </Card>

                    <!-- The week's calendar events for each game the units here play (moved from the roll call, 06DEC26). -->
                    <p v-if="calendarStale" class="text-caption text-muted-foreground" data-testid="home-week-events-stale">{{ calendarStale }}</p>
                    <div v-if="events.length" class="grid gap-3 md:grid-cols-2" data-testid="home-week-events">
                        <WeekEvents v-for="listing in events" :key="listing.game" :events="listing" :title="`${listing.game} events this week`" hide-stale />
                    </div>

                    <StepMatrix :steps="steps" :post-pings="discordPostPings" :week="week.start.slice(0, 10)" />
                </div>
            </section>
        </div>
    </div>
</template>
