<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhCaretLeft, PhCaretRight, PhUserCheck } from '@phosphor-icons/vue';
import EmptyState from '@/components/EmptyState.vue';
import Guidon from '@/components/Guidon.vue';
import OwedWeekNotice from '@/components/reports/OwedWeekNotice.vue';
import StaffHqHealth from '@/components/reports/StaffHqHealth.vue';
import StaffReportConflict from '@/components/reports/StaffReportConflict.vue';
import StaffReportDiscrepancy from '@/components/reports/StaffReportDiscrepancy.vue';
import StaffReportPresence from '@/components/reports/StaffReportPresence.vue';
import SelfReportedNotice from '@/components/reports/SelfReportedNotice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import SavedViews from '@/components/patterns/SavedViews.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { forumZulu, weekLabel, weekPhrase, weekTitle } from '@/lib/forumDate';
import { countdownWords } from '@/lib/reportDeadline';
import { useDueCountdown } from '@/composables/useDueCountdown';
import { attendedText, presenceAnswer, sheetText } from '@/lib/staffReport';

// Story 10.17's sibling, 10.18: the picked overview (Staff report variant A "Console"): the head with the week and the
// due time, your own report in one card, one notice for staff who owe last week, the HQ's health strip, saved views and
// one table per HQ.
//
// The staff reports overview: every platoon, company and battalion HQ staff member whose staff report the viewer reads, for one
// Cav week, grouped by HQ down the tree. The server says who is listed, each one's status and where the game server
// disagrees; this page only draws it, and filters it to who has not sent or missed the rule.
const props = defineProps({
    // `{ date, start, due, previous, next, ended }`.
    week: { type: Object, required: true },
    // The viewer's own line when they file a report that week, else null. Same shape as a row, without `discrepancy`.
    own: { type: Object, default: null },
    // On the running week, how many listed staff still owe the week before's report, `{ week, count }`, or null.
    owed: { type: Object, default: null },
    // `[{ id, label, rows: [{ trooperId, name, billet, hq, status, attended, practiceType, ftx, officeHour, presenceType, publicServer, practices,
    // otherEvents, notes, sheetPushedAt, metRule, discrepancy, conflict, owesPrevious, href }] }]`. `owesPrevious`: on the
    // running week, they have not sent the week before's report (and were not on leave then). `conflict`: the sections
    // whose practice the report claims but the section marked as not held, or null.
    groups: { type: Array, default: () => [] },
    // Whether the reports Google Sheet is set up: only then is a sent report not yet copied there called out.
    sheetConfigured: { type: Boolean, default: false },
    // One listed HQ's unit health for the week ({@see StaffHqHealth.vue}), with `hqs` to switch between them, or null.
    health: { type: Object, default: null },
});

// Counts down to the due time, except once the viewer's own report is sent: "in 4 days", "in 6 hours", "in 40 min".
// Past it, says overdue only to a viewer whose own report is still unsent.
const countdown = useDueCountdown(() => props.week.due, { sent: () => props.own?.status === 'sent', showOverdue: () => !!props.own && props.own.status !== 'before' });
const dueNote = computed(() => countdownWords(countdown.value));

// The due time in the house style, with its weekday: `Sat 12DEC26 23 59Z`.
const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const dueWords = (value) => `${DAYS[new Date(value).getUTCDay()]} ${forumZulu(value)}`;

// The names of who owes last week stay folded under the count: an Admin can read 70 and more (live review 11DEC26).
const owingShown = ref(false);
// Demo mode (a screenshare, Settings > Demo data): the call-outs that name who has not sent a report stay off screen.
const page = usePage();
const demoMode = computed(() => page.props.features?.demoMode === true);

const owedTitle = computed(() =>
    props.owed ? `${props.owed.count} ${props.owed.count === 1 ? 'staff member has' : 'staff have'} not sent the report for ${weekLabel(props.owed.week)}.` : null,
);

// Who on the list still owes the week before's report, named in the notice as the picked overview does.
const owing = computed(() => props.groups.flatMap((group) => group.rows.filter((row) => row.owesPrevious).map((row) => row.name)));
const owingNames = computed(() => owing.value.join(', '));

const STATUS = {
    sent: { label: 'Sent', tone: 'good' },
    notSent: { label: 'Not sent', tone: 'warn' },
    notDue: { label: 'Not due yet', tone: 'neutral' },
    // A week before the portal was in use: nothing was ever due for it.
    before: { label: 'Not due', tone: 'neutral' },
};

const FILTERS = [
    { value: 'all', label: 'All', test: () => true },
    { value: 'notSent', label: 'Not sent', test: (row) => row.status === 'notSent' },
    { value: 'missed', label: 'Missed the rule', test: (row) => row.metRule === false },
];
const views = computed(() => FILTERS.map((option) => ({ key: option.value, label: option.label, count: counts.value[option.value], tone: option.value === 'all' ? null : 'warn' })));
const filter = ref('all');
const counts = computed(() => Object.fromEntries(FILTERS.map((option) => [option.value, props.groups.reduce((sum, group) => sum + group.rows.filter(option.test).length, 0)])));
const shown = computed(() => {
    const test = FILTERS.find((option) => option.value === filter.value).test;

    return props.groups.map((group) => ({ ...group, rows: group.rows.filter(test) })).filter((group) => group.rows.length);
});

const weekUrl = (date) => `/staff-reports?week=${date}`;
const hqUrl = (id) => `/staff-reports?week=${props.week.date}&hq=${id}`;

// The whole row opens the report. Its name is the one real link (keyboard and screen reader reach it there); a click
// anywhere else on the row follows it, and a click on a link or button inside the row is left to that control, so
// nothing opens twice. A focusable hint (the game server warning, `tabindex`) is left alone too.
function openRow(event, row) {
    if (event.target.closest('a, button, [role="button"], [tabindex]')) return;
    if (window.getSelection?.()?.toString()) return;
    router.visit(row.href);
}
</script>

<template>
    <Head :title="`Staff reports, ${weekPhrase(week.start)} · 7Cav Leadership Portal`" />

    <div class="flex flex-col gap-4" data-testid="staff-reports-page">
        <PageHeader title="Staff reports" class="!mb-2">
            <template #meta>
                <span data-testid="week-heading">{{ weekTitle(week.start) }}</span> ·
                <span data-testid="due-line">due {{ dueWords(week.due) }}<template v-if="dueNote">, {{ dueNote }}</template></span>
            </template>
            <template #actions>
                <nav class="flex items-center gap-1" aria-label="Choose week">
                    <Button variant="ghost" size="icon-sm" as-child>
                        <Link :href="weekUrl(week.previous)" :aria-label="`Previous week, ${weekLabel(week.previous)}`"><PhCaretLeft /></Link>
                    </Button>
                    <Button v-if="week.next" variant="ghost" size="icon-sm" as-child>
                        <Link :href="weekUrl(week.next)" :aria-label="`Next week, ${weekLabel(week.next)}`"><PhCaretRight /></Link>
                    </Button>
                    <Button v-else variant="ghost" size="icon-sm" disabled aria-label="Next week, not open yet"><PhCaretRight /></Button>
                </nav>
            </template>
        </PageHeader>

        <!-- Your own report in one card, with your own owed week in it. -->
        <Card v-if="own" class="flex flex-row flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-body" data-testid="own-staff-report">
            <div class="min-w-0 flex-1 basis-[14rem]">
                <p class="font-semibold">Your staff report, {{ own.hq }} HQ</p>
                <p class="text-caption text-muted-foreground">
                    <template v-if="own.status === 'sent'">Sent · attended: {{ attendedText(own) }}</template>
                    <StaffReportConflict v-if="own.status === 'sent'" :name="own.name" :sections="own.conflict" compact class="ml-1.5" />
                    <template v-else>Not sent yet · due {{ dueWords(week.due) }}</template>
                </p>
                <p v-if="own.owesPrevious && !demoMode" class="mt-1 text-caption text-destructive" data-testid="own-owed-week">
                    Your report for {{ weekLabel(week.previous) }} is not sent.
                    <Link :href="`/staff-report/${own.trooperId}/${week.previous}`" class="font-medium underline underline-offset-2" data-testid="owed-week-link">Open {{ weekLabel(week.previous) }}</Link>
                </p>
            </div>
            <Button variant="primary" v-if="own.status !== 'sent'" as-child>
                <Link :href="own.href" data-testid="own-staff-report-send">Send your staff report</Link>
            </Button>
            <Button v-else variant="secondary" as-child>
                <Link :href="own.href" data-testid="own-staff-report-open">Open your staff report</Link>
            </Button>
        </Card>

        <NoticeStack v-if="owed && !demoMode">
            <OwedWeekNotice tone="warning" :owed="owed.week" :href="weekUrl(owed.week)" :title="owedTitle" data-testid="staff-owed-week">
                <template v-if="owing.length > 3">
                    <template v-if="owingShown">{{ owingNames }}, marked below. </template>
                    <template v-else>They are marked below. </template>
                    <button type="button" class="font-medium underline underline-offset-2" :aria-expanded="owingShown" data-testid="staff-owed-names-toggle" @click="owingShown = !owingShown">
                        {{ owingShown ? 'Hide the names' : `Show all ${owing.length} names` }}
                    </button>
                </template>
                <template v-else>{{ owingNames ? `${owingNames}, marked below.` : 'They are marked below.' }}</template>
            </OwedWeekNotice>
        </NoticeStack>

        <StaffHqHealth v-if="health" :health="health" :hq-href="hqUrl" />

        <SavedViews v-if="groups.length" v-model="filter" :views="views" label="Show" param="show" data-testid="staff-reports-filter" />

        <!-- One quiet panel, as the picked overview's empty screen: no table frame around it. -->
        <Card v-if="!groups.length" class="items-center gap-1 px-6 py-12 text-center text-body" data-testid="staff-reports-none">
            <PhUserCheck class="size-6 text-muted-foreground" aria-hidden="true" />
            <p class="font-medium">No HQ staff to read this week</p>
            <p class="text-muted-foreground">Staff reports appear here for every platoon, company and battalion HQ staff member under you.</p>
        </Card>
        <Card v-else-if="!shown.length" class="gap-0 py-0" data-testid="staff-reports-filtered-none">
            <EmptyState :icon="PhUserCheck" class="border-0 py-12" :title="filter === 'notSent' ? 'Everyone has sent theirs' : 'Nobody missed the rule'" />
        </Card>

        <Card v-for="group in shown" :key="group.id" class="gap-0 overflow-hidden py-0 text-body" :data-testid="`staff-reports-hq-${group.id}`">
            <h2 class="flex items-center gap-2 border-b border-border px-4 py-2 text-body font-semibold"><Guidon :design="group.guidon" :height="14" />{{ group.label }} HQ</h2>
            <SelfReportedNotice v-if="group.selfReported" :game="group.selfReported" class="mx-4 my-2.5" />
            <!-- The same column widths in every HQ's table, so the columns line up down the page. -->
            <table class="w-full border-collapse text-left sm:table-fixed">
                <colgroup class="hidden sm:table-column-group">
                    <col class="w-[26%]" />
                    <col class="w-[150px]" />
                    <col />
                    <col class="w-[120px]" />
                </colgroup>
                <thead class="hidden text-left sm:table-header-group">
                    <tr class="bg-muted">
                        <th class="h-10 border-b border-border px-4 text-caption font-semibold whitespace-nowrap text-muted-foreground">Name</th>
                        <th class="h-10 border-b border-border px-4 text-caption font-semibold whitespace-nowrap text-muted-foreground">Status</th>
                        <th class="h-10 border-b border-border px-4 text-caption font-semibold whitespace-nowrap text-muted-foreground">Reported</th>
                        <th class="h-10 border-b border-border px-4 text-caption font-semibold whitespace-nowrap text-muted-foreground">1 SP a week</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in group.rows"
                        :key="row.trooperId"
                        class="grid cursor-pointer grid-cols-[1fr_auto] gap-x-3 gap-y-1 border-b border-border px-4 py-2.5 align-middle transition-colors last:border-b-0 focus-within:bg-muted/50 hover:bg-muted/50 sm:table-row sm:p-0"
                        :data-testid="`staff-reports-row-${row.trooperId}`"
                        @click="openRow($event, row)"
                    >
                        <td class="min-w-0 sm:px-4 sm:py-2.5">
                            <Link
                                :href="row.href"
                                class="rounded-sm font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card"
                                data-testid="row-link"
                            >{{ row.name }}</Link>
                            <p class="truncate text-caption text-muted-foreground">{{ row.billet }}</p>
                        </td>
                        <td class="justify-self-end sm:px-4 sm:py-2.5">
                            <span class="flex flex-col items-end gap-1 sm:items-start">
                                <StatusLabel :tone="STATUS[row.status].tone" :dashed="row.status === 'notDue' || row.status === 'before'" data-testid="row-status">{{ STATUS[row.status].label }}</StatusLabel>
                                <StatusLabel v-if="row.owesPrevious && !demoMode" tone="warn" :hint="`The report for ${weekLabel(week.previous)} is not sent.`" data-testid="row-owes-previous">Last week not sent</StatusLabel>
                                <StaffReportConflict :name="row.name" :sections="row.conflict" compact />
                            </span>
                        </td>
                        <td class="col-span-2 min-w-0 sm:px-4 sm:py-2.5">
                            <span v-if="row.status !== 'sent'" class="text-muted-foreground" data-testid="row-unsent">{{ own && row.trooperId === own.trooperId ? 'Yours, not sent yet' : '–' }}</span>
                            <span class="inline-flex items-center gap-1.5">
                                <span data-testid="row-attended">{{ attendedText(row) }}</span>
                                <StaffReportDiscrepancy :discrepancy="row.discrepancy" />
                                <StaffReportPresence :presence="row.presence" :self-reported="!!group.selfReported" />
                                <StaffReportPresence :presence="row.publicServer" :name="row.name" :self-reported="!!group.selfReported" testid="row-public-server" />
                            </span>
                            <p v-if="row.presenceType" class="text-caption text-muted-foreground" data-testid="row-presence">Presence: {{ presenceAnswer(row) }}</p>
                            <p v-if="row.officeHour?.note" class="text-caption text-muted-foreground" data-testid="row-office-hour">Office hour: {{ row.officeHour.note }}</p>
                            <p v-if="row.otherEvents" class="text-caption text-muted-foreground" data-testid="row-other-events">Other events: {{ row.otherEvents }}</p>
                            <p v-if="row.notes" class="truncate text-caption text-muted-foreground" :title="row.notes" data-testid="row-notes">Notes: {{ row.notes }}</p>
                            <p v-if="row.status === 'sent' && sheetText(row.sheetPushedAt, sheetConfigured)" class="text-caption text-muted-foreground" data-testid="row-sheet">
                                {{ sheetText(row.sheetPushedAt, sheetConfigured) }}
                            </p>
                        </td>
                        <td class="col-span-2 sm:px-4 sm:py-2.5">
                            <StatusLabel v-if="row.metRule === true" tone="good" data-testid="row-rule">Met</StatusLabel>
                            <StatusLabel v-else-if="row.metRule === false" tone="bad" data-testid="row-rule">Missed</StatusLabel>
                        </td>
                    </tr>
                </tbody>
            </table>
        </Card>
    </div>
</template>
