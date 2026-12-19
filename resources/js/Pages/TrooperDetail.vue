<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { PhArrowLeft, PhArrowSquareOut, PhEnvelopeSimple, PhSignOut } from '@phosphor-icons/vue';
import Notice from '@/components/Notice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import CallsignPanel from '@/components/milpac/CallsignPanel.vue';
import GameConnectionsPanel from '@/components/milpac/GameConnectionsPanel.vue';
import MilpacPanel from '@/components/milpac/MilpacPanel.vue';
import ReadinessMark from '@/components/milpac/ReadinessMark.vue';
import StaffPracticesPanel from '@/components/milpac/StaffPracticesPanel.vue';
import CellLegend from '@/components/patterns/CellLegend.vue';
import RowMenu from '@/components/patterns/RowMenu.vue';
import Figure from '@/components/patterns/Figure.vue';
import FiguresRow from '@/components/patterns/FiguresRow.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import WeekCell from '@/components/patterns/WeekCell.vue';
import TimeAgo from '@/components/TimeAgo.vue';
import TrooperContactLinks from '@/components/TrooperContactLinks.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { forumDate, forumDateTime } from '@/lib/forumDate';
import { makeupPmUrl } from '@/lib/makeupPm';
import { historyCell, RC_STATES, sourceLabel, SP_STATES, transferLabel, transferNote, trooperStatusOf, weekLabel } from '@/lib/roster';
import { staffMetText, staffReportsText, staffReportsTone, staffSentText, staffTipRows, staffWeekText, withStaffWeek } from '@/lib/staffWeeks';
import { usePageTrail } from '@/composables/usePageTrail';

// One trooper's record (Story 10.10, the picked Epic 6 variant A "Record console"; Stories 6.3 to 6.7 before it): the
// header with the billet and status, a facts strip from the cached Cav roster, attendance and the service record in the
// main column, courses and awards in a right rail. It carries what the roster's trooper Sheet showed (RC and SP over 30
// days, at risk, the 20 weeks, the leave ahead, the make-up PM), so every roster link opens this page. Everything is
// shaped on the server (`Milpac\TrooperMilpac`, `TrooperDetailController`); the page decides nothing about who may look.
const props = defineProps({
    // The guidon beside their section: the nearest one above it (their company's); null for none.
    unitGuidon: { type: Object, default: null },
    trooper: { type: Object, required: true },
    courses: { type: Object, required: true },
    awards: { type: Object, required: true },
    timeline: { type: Object, required: true },
    actions: { type: Array, required: true },
    // `{ username, missedWeeks }` when the viewer may send this trooper a makeup PM, else null.
    makeup: { type: Object, default: null },
    sync: { type: Object, required: true },
    // Their moves between units, newest first (2026-10-27): drawn as transfer events in the service record.
    transfers: { type: Array, default: () => [] },
    // `Kpi\AttendanceHistory`: the last 20 Cav weeks, oldest first, each with the section they were in that week.
    attendance: { type: Array, default: () => [] },
    // Their row of the KPI window (`{ rc, sp, missed, atRisk, onLoa, missedWeeks, makeupOwedWeeks }`, ratios as
    // `[part, whole]`, weeks as `Y-m-d`); null when not placed.
    kpis: { type: Object, default: null },
    // The first day of a leave starting next Cav week, `Y-m-d`; null with none.
    leaveFrom: { type: String, default: null },
    // The section practices a staff member attended (#448), with what this viewer may do; null for someone not on a staff.
    staffPractices: { type: Object, default: null },
    // A line HQ staff member's staff report weeks (`{ weeks, reports }`, the weeks oldest first over the same 20 weeks)
    // and their "x of y met" over the KPI window, as the roster's trooper Sheet showed them; null for anyone never on such an HQ.
    staff: { type: Object, default: null },
    // True when the viewer opened their own page and their scope does not reach it (2026-10-28): it is theirs to read,
    // but their unit's roster is not, so the way back to it is left out.
    ownPage: { type: Boolean, default: false },
    // `Milpac/GameConnections` (#175): every game with the ID they are linked by and when a capture last saw them.
    gameConnections: { type: Object, default: null },
    // `Rollcall/TrooperCallsigns` (17DEC26): their aviator callsign in their AO, the story only for the AO's HQ; null when
    // there is nothing to show this viewer.
    callsign: { type: Object, default: null },
});

const status = computed(() => trooperStatusOf(props.trooper.status));
const page = usePage();
const makeupHref = computed(() => (props.makeup ? makeupPmUrl(page.props.forum?.baseUrl, props.makeup.username, props.makeup.missedWeeks) : null));
const rosterHref = computed(() => (props.trooper.section ? `/roster/${props.trooper.section.id}` : '/roster'));
const sectionLabel = computed(() => {
    const section = props.trooper.section;
    if (!section) return null;

    return section.callsign ? `${section.callsign} ${section.name}` : section.name;
});
// Their unit in words (Story 10.10): "2nd Section, 1st Platoon, Alpha Company" in the subtitle, the first two in the
// facts strip. The callsign is the hover title; an older payload without the path falls back to the unit's name.
const unitPath = computed(() => {
    const section = props.trooper.section;
    if (!section) return [];

    return props.trooper.unitPath?.length ? props.trooper.unitPath : [section.name ?? section.callsign];
});
const unitWords = computed(() => unitPath.value.join(', '));
const unitShort = computed(() => unitPath.value.slice(0, 2).join(', '));
// The title row holds what the story shows there: the roll call and the platoon's training. The rest of the server's
// links (the section roster) and the way back to the roster sit in the "More" menu.
const PRIMARY = ['rollcall', 'readiness-matrix'];
const primaryActions = computed(() => PRIMARY.map((key) => props.actions.find((action) => action.key === key)).filter(Boolean));
const moreActions = computed(() => props.actions.filter((action) => !PRIMARY.includes(action.key)));
const hasMore = computed(() => !props.ownPage || moreActions.value.length > 0);
// The trooper's section goes into the shell's breadcrumb, between Roster and their name, by name (Story 10.10).
usePageTrail(computed(() => (props.ownPage ? [] : [{ label: props.trooper.section ? (props.trooper.section.name ?? props.trooper.section.callsign) : 'Unplaced', href: rosterHref.value }])));

// "2y 3m", "7m", or "Under a month": how long, from a whole-month count.
function duration(months) {
    if (months === null || months === undefined) return 'Unknown';
    if (months < 1) return 'Under a month';

    const years = Math.floor(months / 12);
    const rest = months % 12;

    return [years ? `${years}y` : null, rest ? `${rest}m` : null].filter(Boolean).join(' ');
}

// The page's one notice (10.3 ranks them): at risk is critical, a stale roster a warning, not placed or departed info.
const staleNotice = computed(() => {
    if (props.sync.lastSuccessAt === null) return 'No Cav roster sync has succeeded yet, so this record may be empty or out of date.';
    if (!props.sync.stale) return null;
    if (!props.sync.lastAttempt) return 'The Cav roster has not synced recently. This is the record from the last successful sync.';

    const outcome = props.sync.lastAttempt?.status === 'partial' ? 'was only partly applied' : 'failed';
    const at = props.sync.lastAttempt?.at ? ` on ${forumDateTime(props.sync.lastAttempt.at)}Z` : '';

    return `The latest Cav roster sync ${outcome}${at}. This is the record from the last successful sync.`;
});
const notPlaced = computed(() => !props.trooper.section && !props.trooper.departed);
const hasNotice = computed(() => !!(props.kpis?.atRisk || staleNotice.value || notPlaced.value || props.trooper.departed));
// "07NOV26, 14NOV26 and 28NOV26": dates in a sentence.
const dateList = (dates) => {
    const labels = dates.map((date) => forumDate(`${date}T00:00:00Z`));

    return labels.length > 1 ? `${labels.slice(0, -1).join(', ')} and ${labels.at(-1)}` : (labels[0] ?? '');
};
// The at-risk notice: how many practices they missed out of those held in the KPI window, the weeks, and a make-up
// asked for and not done yet.
const atRiskTitle = computed(() => {
    const kpis = props.kpis;
    if (!kpis?.atRisk) return null;

    return kpis.sp?.[1] ? `At risk: missed ${kpis.missed} of the last ${kpis.sp[1]} practices` : `At risk: missed ${kpis.missed} practices`;
});
const atRiskBody = computed(() => {
    const missed = props.kpis?.missedWeeks ?? [];
    const owed = props.kpis?.makeupOwedWeeks ?? [];

    return [
        missed.length ? `${dateList(missed)}.` : null,
        owed.length ? `A make-up was requested for ${dateList(owed)} and is not done yet.` : null,
    ]
        .filter(Boolean)
        .join(' ');
});

// The attendance history oldest first for the strip, newest first for the table, wherever it was recorded: after a
// transfer the weeks at the old section show too, each with its section (decided 2026-10-27).
const weeks = computed(() => {
    const current = props.attendance.at(-1)?.week;

    return props.attendance.map((week, index) => {
        const cell = historyCell(week, { current: week.week === current, joined: props.trooper.tis, departedAt: props.trooper.departedAt });

        // Before they joined there was no section to name (#623), whatever the placement history reads back.
        const row = { ...week, ...cell, section: cell.rc === 'out' ? null : week.section, current: week.week === current };
        // A line HQ staff member's week reads their staff report instead of "No section that week", as on the roster.
        // Both lists end at this week, so they line up from the end. The server sends a week only where they were on
        // that HQ with no roll call mark, so it stands in for whatever the HQ placement alone would read as.
        const staffWeeks = props.staff?.weeks ?? [];
        const entry = staffWeeks[staffWeeks.length - props.attendance.length + index];

        return entry ? { ...row, ...withStaffWeek({ rc: 'none', sp: 'none' }, entry) } : row;
    });
});
const staffReports = computed(() => (staffReportsText(props.staff?.reports) ? props.staff.reports : null));
const hasStaffWeeks = computed(() => weeks.value.some((week) => week.staff));
// The tooltip rows past the two states (practices, presence), one line each under the rule.
const staffDetails = (entry) => staffTipRows(entry).slice(2).map(([label, value]) => `${label}: ${value}`);
const stripTitle = (week) =>
    week.staff ? `${weekLabel(week.week)}. ${staffWeekText(week.staff)}.` : `${weekLabel(week.week)}. Roll call: ${RC_STATES[week.rc]}. SP: ${SP_STATES[week.sp]}.`;
const STAFF_TONE_CLASS = { bad: 'text-destructive', warn: 'text-warning', ok: '', muted: 'text-muted-foreground' };
const STAFF_SENT_CLASS = { notSent: 'text-destructive', open: 'text-muted-foreground', loa: 'text-muted-foreground', before: 'text-muted-foreground' };
const STAFF_MET_CLASS = { short: 'font-semibold text-destructive', notSent: 'font-semibold text-destructive', open: 'text-muted-foreground', loa: 'text-muted-foreground', before: 'text-muted-foreground' };
const newestFirst = computed(() => [...weeks.value].reverse());
const RC_BAD = ['bad', 'cn'];
// The week table reads a roll call signed to attend as "Signed", as the story does; the rest as everywhere else.
const rcText = (state) => (state === 'ok' ? 'Signed' : RC_STATES[state]);
const firstWeekLabel = computed(() => (weeks.value.length ? forumDate(`${weeks.value[0].week}T00:00:00Z`) : null));
const weekDate = (week) => forumDate(`${week}T00:00:00Z`);
// A week at another unit than their current one (after a transfer) names that unit; their own weeks need no label.
const otherSection = (row) => (row.section && row.section.id !== props.trooper.section?.id ? row.section.label : null);
// The courses' third group as the story heads it: required, and not held yet.
const groupLabel = (group) => (group.status === 'required' ? 'Required, not held' : group.label);
const leaveFromLabel = computed(() => (props.leaveFrom ? forumDate(`${props.leaveFrom}T00:00:00Z`) : null));

// The service record with the transfers as events of their own, newest first. One colour per type: courses blue,
// awards green, the rank milestone gold, a transfer neutral; a type this page does not know still gets a neutral dot.
const EVENT_DOT = { course: 'bg-info', promotion: 'bg-primary', award: 'bg-success', transfer: 'bg-muted-foreground' };
const eventDot = (type) => EVENT_DOT[type] ?? 'bg-muted-foreground';
const events = computed(() =>
    [
        ...props.timeline.entries,
        ...props.transfers.map((move) => ({ type: 'transfer', date: move.at.slice(0, 10), title: transferLabel(move), detail: transferNote(move) })),
    ].sort((a, b) => (a.date < b.date ? 1 : a.date > b.date ? -1 : 0)),
);
const legend = computed(() => [...props.timeline.legend, ...(props.transfers.length ? [{ type: 'transfer', label: 'Transfer' }] : [])]);
const typeLabel = computed(() => Object.fromEntries(legend.value.map((item) => [item.type, item.label])));
</script>

<template>
    <Head :title="`${trooper.displayName} · 7Cav Leadership Portal`" />

    <PageHeader :title="trooper.displayName">
        <template #meta>
            <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-1" data-testid="trooper-subtitle">
                <span data-testid="billet">{{ trooper.billet ?? 'No billet on record' }}</span>
                <span v-if="unitWords" class="inline-flex items-center gap-1" :title="sectionLabel ?? undefined" data-testid="unit-words">· {{ unitWords }}</span>
                <StatusLabel :tone="status.variant" :icon="trooper.departed ? PhSignOut : null" data-testid="status">{{ status.label }}</StatusLabel>
                <StatusLabel v-if="leaveFromLabel" tone="neutral" hint="Leave starting next Cav week, from LOA records" data-testid="leave-from">Leave from {{ leaveFromLabel }}</StatusLabel>
            </span>
        </template>

        <!-- Links the server already limited to this viewer's scope. Hiding one is cosmetic (AD-6): its route authorizes the request itself. -->
        <template #actions>
            <nav aria-label="Leadership actions" class="flex flex-wrap items-center gap-2" data-testid="quick-actions">
                <!-- As the story: the roll call, the platoon's training, the make-up PM and 7cav.us on the title row; the
                     way back to the roster and the section roster in More. -->
                <Button v-for="action in primaryActions" :key="action.key" as-child size="sm">
                    <Link :href="action.href" :data-testid="`action-${action.key}`">{{ action.label }}</Link>
                </Button>
                <Button v-if="makeupHref" as-child size="sm">
                    <a :href="makeupHref" target="_blank" rel="noopener noreferrer" data-testid="action-makeup-pm">
                        <PhEnvelopeSimple aria-hidden="true" />Send make-up PM<span class="sr-only"> (opens the forum in a new tab)</span>
                    </a>
                </Button>
                <Button as-child variant="ghost" size="sm">
                    <a :href="trooper.milpacUrl" target="_blank" rel="noopener noreferrer" data-testid="milpac-link">
                        7cav.us <PhArrowSquareOut aria-hidden="true" /><span class="sr-only">(opens in a new tab)</span>
                    </a>
                </Button>
                <!-- A plain forum PM and Discord (#1228); the milpac is the "7cav.us" button beside them. -->
                <TrooperContactLinks :trooper="trooper" :name="trooper.username || trooper.displayName" :milpac="false" />
                <RowMenu v-if="hasMore" label="More" data-testid="trooper-more">
                    <DropdownMenuItem v-if="!ownPage" as-child>
                        <Link :href="rosterHref" data-testid="back-to-roster"><PhArrowLeft aria-hidden="true" />Back to roster</Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem v-for="action in moreActions" :key="action.key" as-child>
                        <Link :href="action.href" :data-testid="`action-${action.key}`">{{ action.label }}</Link>
                    </DropdownMenuItem>
                </RowMenu>
            </nav>
        </template>

    </PageHeader>

    <div class="space-y-6">
        <div>
            <FiguresRow class="sm:grid-cols-3 lg:grid-cols-6" data-testid="id-block">
                <!-- A long rank ("Private First Class") wraps on a phone rather than being cut off (13DEC26). -->
                <Figure label="Rank" :value="trooper.rank ?? 'None'" compact class="max-sm:[&_[data-slot=figure-value]]:whitespace-normal" data-testid="rank" />
                <Figure label="MOS" :value="trooper.mos ?? 'None yet'" compact data-testid="mos" />
                <Figure label="Time in service" :value="duration(trooper.tisMonths)" compact data-testid="tis">
                    <dd v-if="trooper.tis" class="text-caption text-muted-foreground">Joined <span data-testid="joined">{{ forumDate(trooper.tis) }}</span></dd>
                </Figure>
                <Figure label="Time in grade" :value="duration(trooper.tigMonths)" compact data-testid="tig">
                    <dd v-if="trooper.tig" class="text-caption text-muted-foreground">Since {{ forumDate(trooper.tig) }}</dd>
                </Figure>
                <div class="flex min-w-0 flex-col gap-1 bg-card px-4 py-3" data-slot="figure" data-testid="section">
                    <dt class="text-caption text-muted-foreground" data-testid="section-term">Unit</dt>
                    <dd class="truncate font-medium max-sm:whitespace-normal" :title="sectionLabel ?? undefined">
                        <template v-if="sectionLabel">{{ unitShort }}</template>
                        <span v-else class="font-normal text-muted-foreground" data-testid="unmapped">Not placed yet</span>
                    </dd>
                    <dd v-if="trooper.departed && sectionLabel" class="text-caption text-muted-foreground">Last held</dd>
                </div>
                <Figure label="Milpac ID" :value="String(trooper.cavId)" compact class="font-mono [&_dd]:text-body [&_dd]:font-medium" data-testid="milpac-id" />
            </FiguresRow>
            <p data-testid="source-line" class="mt-1.5 text-caption" :class="sync.stale || sync.lastSuccessAt === null ? 'text-warning' : 'text-muted-foreground'">
                {{ sync.source }}
                <template v-if="sync.lastSuccessAt">
                    · last synced <span data-testid="last-synced"><TimeAgo :at="sync.lastSuccessAt">{{ forumDateTime(sync.lastSuccessAt) }}Z</TimeAgo></span>
                </template>
                <template v-else> · never synced</template>
            </p>
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]" data-testid="trooper-columns">
            <div class="flex min-w-0 flex-col gap-6" data-testid="column-record">
                <!-- The record's notice heads the main column, above Attendance, as the story has it. -->
                <template v-if="hasNotice">
                <NoticeStack>
                    <Notice v-if="kpis?.atRisk" tone="critical" :title="atRiskTitle" data-testid="at-risk-notice">
                        <template v-if="atRiskBody">{{ atRiskBody }} </template>A make-up or an attended practice this week clears it.
                    </Notice>
                    <Notice v-if="staleNotice" tone="warning" data-testid="stale-notice">{{ staleNotice }}</Notice>
                    <Notice v-if="trooper.departed" tone="info" title="Departed" data-testid="departed-notice">
                        No longer on any Cav roster. Kept here with their history; not counted in strength.
                    </Notice>
                    <Notice v-else-if="notPlaced" tone="info" title="Not placed in a unit yet" data-testid="not-placed-notice">
                        The Cav roster has not put them in a unit the portal knows. Nothing here needs you yet.
                    </Notice>
                </NoticeStack>
                </template>
                <MilpacPanel title="Attendance" data-testid="attendance-panel">
                    <p v-if="!attendance.length" class="px-4 py-6 text-compact text-muted-foreground" data-testid="attendance-empty">No weeks yet: not placed in a section.</p>
                    <template v-else>
                        <!-- The story goes straight to the strip; a staff member's reports, which stand in for their roll calls, keep one figure. -->
                        <FiguresRow v-if="staffReports" flush class="grid-cols-1 border-b border-border" data-testid="attendance-kpis">
                            <Figure v-if="staffReports" :label="`Staff reports, last ${staffReports.weeks} weeks`" :value="`${staffReports.met} of ${staffReports.due}`" compact data-testid="staff-reports">
                                <dd class="text-caption" :class="STAFF_TONE_CLASS[staffReportsTone(staffReports)]" data-testid="staff-reports-note">met · through the weekly staff report, not a roll call</dd>
                            </Figure>
                        </FiguresRow>

                        <div class="px-5 py-4">
                            <div class="w-fit max-w-full">
                                <!-- Room inside the scroller for the current week's outline (outline-offset 2 + 1.5px), which overflow-x would clip (live review 11DEC26). -->
                                <div class="-m-1 flex gap-1 overflow-x-auto p-1 pb-2" role="img" :aria-label="`Attendance over the last ${weeks.length} Cav weeks, from the week ${weekLabel(weeks[0].week)} to this week`" data-testid="attendance-strip">
                                    <span v-for="week in weeks" :key="week.week" :title="stripTitle(week)" :class="week.current && 'rounded-[4px] outline outline-[1.5px] outline-offset-2 outline-primary'">
                                        <WeekCell :rc="week.rc" :sp="week.sp" :staff="week.staff" size="sm" />
                                    </span>
                                </div>
                                <div class="mt-1 flex justify-between text-caption text-muted-foreground" data-testid="strip-ends">
                                    <span>{{ firstWeekLabel }}</span><span>{{ weeks.at(-1)?.current ? 'This week' : weekDate(weeks.at(-1).week) }}</span>
                                </div>
                            </div>
                            <CellLegend compact class="mt-3 border-t border-border !px-0 pt-3" />
                        </div>

                        <!-- Capped; a focusable scroll region so the keyboard can reach the rest. -->
                        <div class="max-h-96 overflow-y-auto border-t border-border" tabindex="0" aria-label="Attendance by Cav week, newest first">
                            <table class="w-full text-left text-compact" data-testid="attendance-history">
                                <thead class="sticky top-0 bg-card text-caption text-muted-foreground">
                                    <tr class="border-b border-border">
                                        <th scope="col" class="px-4 py-1.5 font-medium">Week</th>
                                        <th scope="col" class="px-2 py-1.5 font-medium">{{ hasStaffWeeks ? 'Roll call or staff report' : 'Roll call' }}</th>
                                        <th scope="col" class="px-2 py-1.5 font-medium">{{ hasStaffWeeks ? 'Section practice or accountability' : 'Section practice' }}</th>
                                        <th scope="col" class="px-2 py-1.5 pr-4 font-medium max-sm:hidden">Source</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in newestFirst" :key="row.week" class="border-b border-border align-top last:border-0" data-testid="attendance-week">
                                        <td class="px-4 py-2 whitespace-nowrap" :title="weekLabel(row.week)">
                                            <span class="font-mono text-compact tabular-nums">{{ weekDate(row.week) }}</span>
                                            <span v-if="otherSection(row)" class="block text-caption text-muted-foreground" data-testid="attendance-section">{{ otherSection(row) }}</span>
                                        </td>
                                        <template v-if="row.staff">
                                            <td class="px-2 py-2" :class="STAFF_SENT_CLASS[row.staff.state]" data-testid="trooper-staff-sent">
                                                {{ staffSentText(row.staff) }}
                                                <span class="block text-caption text-muted-foreground">Staff report{{ row.staff.hq ? `, ${row.staff.hq}` : '' }}</span>
                                            </td>
                                            <td class="px-2 py-2" :class="STAFF_MET_CLASS[row.staff.state]" data-testid="trooper-staff-met">
                                                {{ staffMetText(row.staff) }}
                                                <span v-for="line in staffDetails(row.staff)" :key="line" class="block text-caption font-normal text-muted-foreground">{{ line }}</span>
                                            </td>
                                        </template>
                                        <template v-else>
                                            <td class="px-2 py-2" :class="RC_BAD.includes(row.rc) && 'text-destructive'">{{ rcText(row.rc) }}</td>
                                            <td class="px-2 py-2 max-sm:pr-4" :class="row.sp === 'bad' ? 'font-semibold text-destructive' : row.sp === 'open' || row.sp === 'pending' ? 'text-muted-foreground' : ''">
                                                {{ SP_STATES[row.sp] }}
                                                <!-- On a phone the source goes under the practice mark, in place of its own column. -->
                                                <span v-if="sourceLabel(row)" class="block text-caption font-normal text-muted-foreground sm:hidden">{{ sourceLabel(row) }}</span>
                                            </td>
                                        </template>
                                        <td class="px-2 py-2 pr-4 text-caption text-muted-foreground max-sm:hidden">{{ sourceLabel(row) ?? '' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </MilpacPanel>

                <GameConnectionsPanel v-if="gameConnections" :trooper-id="trooper.id" :connections="gameConnections" />
                <StaffPracticesPanel v-if="staffPractices" :trooper-id="trooper.id" :staff-practices="staffPractices" />

                <MilpacPanel title="Service record" data-testid="timeline-panel">
                    <template v-if="legend.length" #count>
                        <ul class="flex flex-wrap justify-end gap-3 text-caption text-muted-foreground" data-testid="timeline-legend">
                            <li v-for="item in legend" :key="item.type" class="flex items-center gap-1.5" :data-testid="`legend-${item.type}`">
                                <span class="size-2 rounded-full" :class="eventDot(item.type)" aria-hidden="true" />
                                {{ item.label }}
                            </li>
                        </ul>
                    </template>

                    <p v-if="!events.length" class="px-4 py-6 text-compact text-muted-foreground" data-testid="timeline-empty">No service record events on file.</p>

                    <ol v-else class="max-h-96 overflow-y-auto" tabindex="0" aria-label="Service record events, newest first" data-testid="timeline-list">
                        <li v-for="(entry, index) in events" :key="`${entry.type}-${entry.date}-${index}`" class="grid grid-cols-[6rem_minmax(0,1fr)] items-start gap-x-2 gap-y-0.5 border-b sm:grid-cols-[6rem_7rem_minmax(0,1fr)] sm:gap-2 border-border px-4 py-2.5 text-compact last:border-b-0" :data-testid="`event-${entry.type}`">
                            <time :datetime="entry.date" class="font-mono text-caption text-muted-foreground" data-testid="event-date">{{ forumDate(entry.date) }}</time>
                            <span class="flex items-center gap-1.5 text-caption text-muted-foreground" data-testid="event-type"><span class="size-2 shrink-0 rounded-full" :class="eventDot(entry.type)" aria-hidden="true" />{{ typeLabel[entry.type] ?? entry.type }}</span>
                            <!-- On a phone the event goes under its date and type, at full width (13DEC26). -->
                            <span class="col-span-2 min-w-0 sm:col-span-1">
                                <span class="font-medium" data-testid="event-title">{{ entry.title }}</span>
                                <span v-if="entry.detail" class="block text-caption text-muted-foreground" data-testid="event-detail">{{ entry.detail }}</span>
                            </span>
                        </li>
                    </ol>
                </MilpacPanel>
            </div>

            <div class="flex min-w-0 flex-col gap-6" data-testid="column-profile">
                <CallsignPanel v-if="callsign" :trooper-id="trooper.id" :callsign="callsign" />
                <MilpacPanel title="Courses" data-testid="courses-panel">
                    <template v-if="courses.total" #count>
                        <span class="text-caption text-muted-foreground tabular-nums" data-testid="courses-count">{{ courses.qualified }} of {{ courses.total }} qualified</span>
                    </template>

                    <p v-if="!courses.groups.length" class="px-4 py-5 text-compact text-muted-foreground" data-testid="courses-empty">No courses on record.</p>

                    <section v-for="group in courses.groups" :key="group.status" :data-testid="`group-${group.status}`">
                        <h3 class="border-b border-border bg-muted/40 px-4 py-1 text-caption font-semibold text-muted-foreground">{{ groupLabel(group) }}</h3>
                        <ul class="divide-y divide-border">
                            <li v-for="course in group.courses" :key="course.code" class="flex items-center gap-2.5 px-4 py-2 text-compact" data-testid="course">
                                <ReadinessMark :status="group.status" size="sm" decorative />
                                <span class="min-w-0 flex-1 truncate" :title="course.name">{{ course.name }}</span>
                                <span v-if="course.awardedAt" class="font-mono text-caption text-muted-foreground" data-testid="awarded">{{ forumDate(course.awardedAt) }}</span>
                                <span v-else class="font-mono text-caption text-muted-foreground">{{ course.code }}</span>
                            </li>
                        </ul>
                    </section>
                </MilpacPanel>

                <!-- Read-only history from the Cav roster (AD-5): there is deliberately no way to add, edit or recommend an award here (FR17). -->
                <MilpacPanel title="Awards" data-testid="awards-panel">
                    <template #count><span class="text-caption text-muted-foreground">From the Cav roster</span></template>

                    <p v-if="!awards.available" class="px-4 py-5 text-compact text-muted-foreground" data-testid="awards-unavailable">
                        Awards are not synced from the Cav roster yet.
                        <a :href="trooper.milpacUrl" target="_blank" rel="noopener noreferrer" class="text-primary hover:underline" data-testid="awards-milpac-link">
                            See them on 7cav.us<span class="sr-only"> (opens in a new tab)</span>.
                        </a>
                    </p>
                    <p v-else-if="!awards.items.length" class="px-4 py-5 text-compact text-muted-foreground" data-testid="awards-empty">No awards on record.</p>
                    <ul v-else class="divide-y divide-border">
                        <li v-for="(award, index) in awards.items" :key="`${award.awardedAt}-${award.name}-${index}`" class="px-4 py-2 text-compact" data-testid="award">
                            <span class="flex items-baseline justify-between gap-2">
                                <span>{{ award.name }}</span>
                                <span v-if="award.awardedAt" class="font-mono text-caption text-muted-foreground" data-testid="award-date">{{ forumDate(award.awardedAt) }}</span>
                            </span>
                            <span v-if="award.citation" class="block text-caption text-muted-foreground" data-testid="award-citation">{{ award.citation }}</span>
                        </li>
                    </ul>
                </MilpacPanel>
            </div>
        </div>
    </div>
</template>
