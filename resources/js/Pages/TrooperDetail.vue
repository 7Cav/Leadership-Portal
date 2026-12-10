<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { PhArrowLeft, PhArrowSquareOut, PhEnvelopeSimple, PhSignOut } from '@phosphor-icons/vue';
import Notice from '@/components/Notice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import CounselingPanel from '@/components/milpac/CounselingPanel.vue';
import MilpacPanel from '@/components/milpac/MilpacPanel.vue';
import ReadinessMark from '@/components/milpac/ReadinessMark.vue';
import StaffPracticesPanel from '@/components/milpac/StaffPracticesPanel.vue';
import CellLegend from '@/components/patterns/CellLegend.vue';
import Figure from '@/components/patterns/Figure.vue';
import FiguresRow from '@/components/patterns/FiguresRow.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import WeekCell from '@/components/patterns/WeekCell.vue';
import TimeAgo from '@/components/TimeAgo.vue';
import Guidon from '@/components/Guidon.vue';
import { Button } from '@/components/ui/button';
import { forumDate, forumDateTime } from '@/lib/forumDate';
import { makeupPmUrl } from '@/lib/makeupPm';
import { historyCell, percentLabel, RC_STATES, sourceLabel, SP_STATES, transferLabel, transferNote, trooperStatusOf, weekLabel } from '@/lib/roster';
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
    // Their row of the KPI window (`{ rc, sp, missed, atRisk, onLoa }`, ratios as `[part, whole]`); null when not placed.
    kpis: { type: Object, default: null },
    // The first day of a leave starting next Cav week, `Y-m-d`; null with none.
    leaveFrom: { type: String, default: null },
    // `Milpac/CounselingHistory`: null while counseling is switched off (`portal.counseling`), and then no panel shows.
    counseling: { type: Object, default: null },
    // The section practices a staff member attended (#448), with what this viewer may do; null for someone not on a staff.
    staffPractices: { type: Object, default: null },
    // A line HQ staff member's staff report weeks (`{ weeks, reports }`, the weeks oldest first over the same 20 weeks)
    // and their "x of y met" over the KPI window, as the roster's trooper Sheet showed them; null for anyone never on such an HQ.
    staff: { type: Object, default: null },
    // True when the viewer opened their own page and their scope does not reach it (2026-10-28): it is theirs to read,
    // but their unit's roster is not, so the way back to it is left out.
    ownPage: { type: Boolean, default: false },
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
// Only a section is a "Section" (#622): a platoon, company, ELOA or the Reservists can hold them too.
const sectionTerm = computed(() => (props.trooper.section?.type === 'section' ? 'Section' : 'Unit'));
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
                <span v-if="sectionLabel" class="inline-flex items-center gap-1">· <Guidon :design="unitGuidon" :height="16" />{{ sectionLabel }}</span>
                <StatusLabel :tone="status.variant" :icon="trooper.departed ? PhSignOut : null" data-testid="status">{{ status.label }}</StatusLabel>
                <StatusLabel v-if="leaveFromLabel" tone="neutral" hint="Leave starting next Cav week, from LOA records" data-testid="leave-from">Leave from {{ leaveFromLabel }}</StatusLabel>
            </span>
        </template>

        <!-- Links the server already limited to this viewer's scope. Hiding one is cosmetic (AD-6): its route authorizes the request itself. -->
        <template #actions>
            <nav aria-label="Leadership actions" class="flex flex-wrap items-center gap-2" data-testid="quick-actions">
                <Button v-if="!ownPage" as-child variant="ghost" size="sm">
                    <Link :href="rosterHref" data-testid="back-to-roster"><PhArrowLeft aria-hidden="true" />Back to roster</Link>
                </Button>
                <Button v-for="action in actions" :key="action.key" as-child size="sm">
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
            </nav>
        </template>

        <template v-if="hasNotice" #notice>
            <NoticeStack>
                <Notice v-if="kpis?.atRisk" tone="critical" title="At risk" data-testid="at-risk-notice">
                    Missed {{ kpis.missed }} section practices in the last 4 Cav weeks. A trooper is flagged at 2 missed practices; LOA weeks never count.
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
    </PageHeader>

    <div class="space-y-6">
        <div>
            <FiguresRow class="sm:grid-cols-3 lg:grid-cols-6" data-testid="id-block">
                <Figure label="Rank" :value="trooper.rank ?? 'None'" compact data-testid="rank" />
                <Figure label="MOS" :value="trooper.mos ?? 'None yet'" compact data-testid="mos" />
                <Figure label="Time in service" :value="duration(trooper.tisMonths)" compact data-testid="tis">
                    <dd v-if="trooper.tis" class="text-xs text-muted-foreground">Joined <span data-testid="joined">{{ forumDate(trooper.tis) }}</span></dd>
                </Figure>
                <Figure label="Time in grade" :value="duration(trooper.tigMonths)" compact data-testid="tig">
                    <dd v-if="trooper.tig" class="text-xs text-muted-foreground">Since {{ forumDate(trooper.tig) }}</dd>
                </Figure>
                <div class="flex min-w-0 flex-col gap-1 bg-card px-4 py-3" data-slot="figure" data-testid="section">
                    <dt class="text-xs text-muted-foreground" data-testid="section-term">{{ sectionTerm }}</dt>
                    <dd class="truncate text-lg font-semibold" :title="sectionLabel ?? undefined">
                        <template v-if="sectionLabel">{{ trooper.section.callsign ?? trooper.section.name }}</template>
                        <span v-else class="font-normal text-muted-foreground" data-testid="unmapped">Not placed yet</span>
                    </dd>
                    <dd v-if="trooper.departed && sectionLabel" class="text-xs text-muted-foreground">Last held</dd>
                </div>
                <Figure label="Milpac ID" :value="String(trooper.cavId)" compact class="font-mono" data-testid="milpac-id" />
            </FiguresRow>
            <p data-testid="source-line" class="mt-1.5 text-xs" :class="sync.stale || sync.lastSuccessAt === null ? 'text-warning' : 'text-muted-foreground'">
                {{ sync.source }}
                <template v-if="sync.lastSuccessAt">
                    · last synced <span data-testid="last-synced"><TimeAgo :at="sync.lastSuccessAt">{{ forumDateTime(sync.lastSuccessAt) }}Z</TimeAgo></span>
                </template>
                <template v-else> · never synced</template>
            </p>
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]" data-testid="trooper-columns">
            <div class="flex min-w-0 flex-col gap-6" data-testid="column-record">
                <MilpacPanel title="Attendance" data-testid="attendance-panel">
                    <p v-if="!attendance.length" class="px-4 py-6 text-[13px] text-muted-foreground" data-testid="attendance-empty">No weeks yet: not placed in a section.</p>
                    <template v-else>
                        <FiguresRow v-if="kpis || staffReports" flush class="border-b border-border" :class="kpis && staffReports ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-3'" data-testid="attendance-kpis">
                            <template v-if="kpis">
                            <Figure label="RC 30d" :value="percentLabel(kpis.rc)" compact>
                                <dd class="text-xs text-muted-foreground tabular-nums">{{ kpis.rc[0] }} of {{ kpis.rc[1] }} signed</dd>
                            </Figure>
                            <Figure label="SP 30d" :value="percentLabel(kpis.sp)" compact>
                                <dd class="text-xs text-muted-foreground tabular-nums">{{ kpis.sp[0] }} of {{ kpis.sp[1] }} attended</dd>
                            </Figure>
                            <Figure label="Missed, 30d" :value="kpis.missed" :warn="kpis.atRisk" compact>
                                <dd class="text-xs text-muted-foreground">section practices<template v-if="kpis.onLoa"> · on LOA this week</template></dd>
                            </Figure>
                            </template>
                            <Figure v-if="staffReports" :label="`Staff reports, last ${staffReports.weeks} weeks`" :value="`${staffReports.met} of ${staffReports.due}`" compact data-testid="staff-reports">
                                <dd class="text-xs" :class="STAFF_TONE_CLASS[staffReportsTone(staffReports)]" data-testid="staff-reports-note">met · through the weekly staff report, not a roll call</dd>
                            </Figure>
                        </FiguresRow>

                        <div class="px-4 py-4">
                            <h3 class="mb-2 text-xs text-muted-foreground">Last {{ weeks.length }} Cav weeks</h3>
                            <div class="flex gap-[3px] overflow-x-auto pb-1" role="img" :aria-label="`Attendance over the last ${weeks.length} Cav weeks, from the week ${weekLabel(weeks[0].week)} to this week`" data-testid="attendance-strip">
                                <span v-for="week in weeks" :key="week.week" :title="stripTitle(week)" :class="week.current && 'rounded-[4px] outline outline-[1.5px] outline-offset-2 outline-primary'">
                                    <WeekCell :rc="week.rc" :sp="week.sp" :staff="week.staff" size="xs" />
                                </span>
                            </div>
                        </div>
                        <CellLegend class="border-t border-border" />

                        <!-- Capped; a focusable scroll region so the keyboard can reach the rest. -->
                        <div class="max-h-96 overflow-y-auto border-t border-border" tabindex="0" aria-label="Attendance by Cav week, newest first">
                            <table class="w-full text-left text-[13px]" data-testid="attendance-history">
                                <thead class="sticky top-0 bg-card text-xs text-muted-foreground">
                                    <tr class="border-b border-border">
                                        <th scope="col" class="px-4 py-1.5 font-medium">Week</th>
                                        <th scope="col" class="px-2 py-1.5 font-medium">Section</th>
                                        <th scope="col" class="px-2 py-1.5 font-medium">{{ hasStaffWeeks ? 'Roll call or staff report' : 'Roll call' }}</th>
                                        <th scope="col" class="px-2 py-1.5 font-medium">{{ hasStaffWeeks ? 'SP or accountability' : 'SP' }}</th>
                                        <th scope="col" class="px-2 py-1.5 pr-4 font-medium">Source</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in newestFirst" :key="row.week" class="border-b border-border align-top last:border-0" data-testid="attendance-week">
                                        <td class="px-4 py-2 whitespace-nowrap">
                                            <span class="font-medium tabular-nums">{{ weekLabel(row.week) }}</span>
                                            <span v-if="row.current" class="block text-xs text-muted-foreground">This week</span>
                                        </td>
                                        <td class="px-2 py-2" data-testid="attendance-section">{{ row.section?.label ?? 'None' }}</td>
                                        <template v-if="row.staff">
                                            <td class="px-2 py-2" :class="STAFF_SENT_CLASS[row.staff.state]" data-testid="trooper-staff-sent">
                                                {{ staffSentText(row.staff) }}
                                                <span class="block text-xs text-muted-foreground">Staff report{{ row.staff.hq ? `, ${row.staff.hq}` : '' }}</span>
                                            </td>
                                            <td class="px-2 py-2" :class="STAFF_MET_CLASS[row.staff.state]" data-testid="trooper-staff-met">
                                                {{ staffMetText(row.staff) }}
                                                <span v-for="line in staffDetails(row.staff)" :key="line" class="block text-xs font-normal text-muted-foreground">{{ line }}</span>
                                            </td>
                                        </template>
                                        <template v-else>
                                            <td class="px-2 py-2" :class="RC_BAD.includes(row.rc) && 'text-destructive'">{{ RC_STATES[row.rc] }}</td>
                                            <td class="px-2 py-2" :class="row.sp === 'bad' ? 'font-semibold text-destructive' : row.sp === 'open' || row.sp === 'pending' ? 'text-muted-foreground' : ''">{{ SP_STATES[row.sp] }}</td>
                                        </template>
                                        <td class="px-2 py-2 pr-4 text-xs text-muted-foreground">{{ sourceLabel(row) ?? '' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </MilpacPanel>

                <StaffPracticesPanel v-if="staffPractices" :trooper-id="trooper.id" :staff-practices="staffPractices" />

                <CounselingPanel v-if="counseling" :trooper-id="trooper.id" :counseling="counseling" />

                <MilpacPanel title="Service record" data-testid="timeline-panel">
                    <template v-if="legend.length" #count>
                        <ul class="flex flex-wrap justify-end gap-3 text-xs text-muted-foreground" data-testid="timeline-legend">
                            <li v-for="item in legend" :key="item.type" class="flex items-center gap-1.5" :data-testid="`legend-${item.type}`">
                                <span class="size-2 rounded-full" :class="eventDot(item.type)" aria-hidden="true" />
                                {{ item.label }}
                            </li>
                        </ul>
                    </template>

                    <p v-if="!events.length" class="px-4 py-6 text-[13px] text-muted-foreground" data-testid="timeline-empty">No service record events on file.</p>

                    <ol v-else class="max-h-96 overflow-y-auto" tabindex="0" aria-label="Service record events, newest first" data-testid="timeline-list">
                        <li v-for="(entry, index) in events" :key="`${entry.type}-${entry.date}-${index}`" class="grid grid-cols-[6rem_7rem_minmax(0,1fr)] items-start gap-2 border-b border-border px-4 py-2.5 text-[13px] last:border-b-0" :data-testid="`event-${entry.type}`">
                            <time :datetime="entry.date" class="font-mono text-xs text-muted-foreground" data-testid="event-date">{{ forumDate(entry.date) }}</time>
                            <span class="flex items-center gap-1.5 text-xs text-muted-foreground" data-testid="event-type"><span class="size-2 shrink-0 rounded-full" :class="eventDot(entry.type)" aria-hidden="true" />{{ typeLabel[entry.type] ?? entry.type }}</span>
                            <span class="min-w-0">
                                <span class="font-medium" data-testid="event-title">{{ entry.title }}</span>
                                <span v-if="entry.detail" class="block text-xs text-muted-foreground" data-testid="event-detail">{{ entry.detail }}</span>
                            </span>
                        </li>
                    </ol>
                </MilpacPanel>
            </div>

            <div class="flex min-w-0 flex-col gap-6" data-testid="column-profile">
                <MilpacPanel title="Courses" data-testid="courses-panel">
                    <template v-if="courses.total" #count>
                        <span class="text-xs text-muted-foreground tabular-nums" data-testid="courses-count">{{ courses.qualified }} of {{ courses.total }} qualified</span>
                    </template>

                    <p v-if="!courses.groups.length" class="px-4 py-5 text-[13px] text-muted-foreground" data-testid="courses-empty">No courses on record.</p>

                    <section v-for="group in courses.groups" :key="group.status" :data-testid="`group-${group.status}`">
                        <h3 class="border-b border-border bg-muted/40 px-4 py-1 text-xs font-semibold text-muted-foreground">{{ group.label }}</h3>
                        <ul class="divide-y divide-border">
                            <li v-for="course in group.courses" :key="course.code" class="flex items-center gap-2.5 px-4 py-2 text-[13px]" data-testid="course">
                                <ReadinessMark :status="group.status" size="sm" decorative />
                                <span class="min-w-0 flex-1 truncate" :title="course.name">{{ course.name }}</span>
                                <span v-if="course.awardedAt" class="font-mono text-xs text-muted-foreground" data-testid="awarded">{{ forumDate(course.awardedAt) }}</span>
                                <span v-else class="font-mono text-xs text-muted-foreground">{{ course.code }}</span>
                            </li>
                        </ul>
                    </section>
                </MilpacPanel>

                <!-- Read-only history from the Cav roster (AD-5): there is deliberately no way to add, edit or recommend an award here (FR17). -->
                <MilpacPanel title="Awards" data-testid="awards-panel">
                    <template #count><span class="text-xs text-muted-foreground">From the Cav roster</span></template>

                    <p v-if="!awards.available" class="px-4 py-5 text-[13px] text-muted-foreground" data-testid="awards-unavailable">
                        Awards are not synced from the Cav roster yet.
                        <a :href="trooper.milpacUrl" target="_blank" rel="noopener noreferrer" class="text-primary hover:underline" data-testid="awards-milpac-link">
                            See them on 7cav.us<span class="sr-only"> (opens in a new tab)</span>.
                        </a>
                    </p>
                    <p v-else-if="!awards.items.length" class="px-4 py-5 text-[13px] text-muted-foreground" data-testid="awards-empty">No awards on record.</p>
                    <ul v-else class="divide-y divide-border">
                        <li v-for="(award, index) in awards.items" :key="`${award.awardedAt}-${award.name}-${index}`" class="px-4 py-2 text-[13px]" data-testid="award">
                            <span class="flex items-baseline justify-between gap-2">
                                <span>{{ award.name }}</span>
                                <span v-if="award.awardedAt" class="font-mono text-xs text-muted-foreground" data-testid="award-date">{{ forumDate(award.awardedAt) }}</span>
                            </span>
                            <span v-if="award.citation" class="block text-xs text-muted-foreground" data-testid="award-citation">{{ award.citation }}</span>
                        </li>
                    </ul>
                </MilpacPanel>
            </div>
        </div>
    </div>
</template>
