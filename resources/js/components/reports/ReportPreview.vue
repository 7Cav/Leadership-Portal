<script setup>
import { shownCallsign } from '@/lib/callsign';
import { computed, ref } from 'vue';
import { PhArrowsClockwise, PhCaretRight, PhCopy, PhLightning, PhLockSimple, PhStack, PhWarningCircle } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { copyText } from '@/lib/clipboard';
import LoaSyncNote from '@/components/LoaSyncNote.vue';
import TimeAgo from '@/components/TimeAgo.vue';
import { forumDateTime, weekPhrase } from '@/lib/forumDate';
import { baselineText, formatKpi, kpiChange, KPIS, onLeave, stamp, timeOf, unitLabel } from '@/lib/report';
import { excusedReason, lateNote, practiceOf, signatureOf } from '@/lib/rollcall';
import { reportSummary } from '@/lib/reportSummary';
import HighlightList from './HighlightList.vue';
import Delta from '@/components/patterns/Delta.vue';
import TrendChart from './TrendChart.vue';

// The right-hand preview (P3; Story 10.17 as the picked Epic 5 document, ReportDoc): the report as command will read it,
// head, the six KPIs, the training, who missed practice and the notes, then the trend, highlights and tables. A draft is live and says so;
// a sent report is the frozen snapshot and says when it froze (AD-12, AD-20).
const props = defineProps({
    unit: { type: Object, required: true },
    week: { type: Object, required: true },
    sent: { type: Boolean, default: false },
    // No saved row yet: "Not started" rather than a draft.
    notStarted: { type: Boolean, default: false },
    sentAt: { type: String, default: null },
    sentBy: { type: String, default: null },
    kpis: { type: Object, default: null },
    kpiError: { type: String, default: null },
    delta: { type: Object, default: null },
    baseline: { type: Object, required: true },
    trend: { type: Array, required: true },
    highlights: { type: Array, required: true },
    troopers: { type: Array, default: null },
    // The section's roll call rows for the week (`{ id, status, loa, excused }`), for the Attended line when `troopers`
    // is not sent, as on a sent report, whose roll call is locked with it.
    weekTroopers: { type: Array, default: null },
    children: { type: Array, default: null },
    missingChildren: { type: Array, default: () => [] },
    content: { type: Object, required: true },
    reasonLabels: { type: Object, required: true },
    names: { type: Object, default: () => ({}) },
    rosterSync: { type: Object, required: true },
    // A section's live draft: on LOA and at-risk move with leave, so its source and last sync show (AD-20).
    loaSync: { type: Object, default: null },
    computedAt: { type: String, required: true },
    // The unit's game when its attendance can never be read automatically: no mark comes from a capture, so the footer
    // does not mention one.
    selfReported: { type: String, default: null },
    // A section's practice start this week (ISO), said beside the training subject as the picked document does.
    practiceAt: { type: String, default: null },
});

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const practiceText = computed(() => (props.practiceAt ? `${WEEKDAYS[new Date(props.practiceAt).getUTCDay()]} ${forumDateTime(props.practiceAt)}Z` : null));
// "5 of 7 who had to attend": present or made up, of everyone not on leave and not excused from the practice.
const attended = computed(() => {
    const rows = (props.troopers ?? props.weekTroopers ?? []).filter((t) => !onLeave(t) && practiceOf(t) !== 'excused');
    if (!rows.some((t) => practiceOf(t))) return null;

    return `${rows.filter((t) => ['present', 'makeup'].includes(practiceOf(t))).length} of ${rows.length} who had to attend`;
});

// The signatures a reply gave after the week ended, by trooper id: a Late marker beside the signature, for leadership.
const late = computed(() => new Map((props.troopers ?? []).map((t) => [t.id, lateNote(t)])));

const audience = computed(() => (props.unit.parent ? `${unitLabel(props.unit.parent)} and command` : 'command'));
const reasonFor = computed(() => new Map((props.content.unaccounted ?? []).map((r) => [r.trooper_id, r.reason])));

const hints = computed(() => {
    if (!props.kpis) return {};
    const rows = props.troopers ?? [];
    const names = (filter) => rows.filter(filter).map((t) => t.name).join(', ');

    return {
        // The headcount sits beside the rollcall figure, labelled apart (#424); a report frozen before it has none.
        // A roll-up's roll call figure sums the sent reports; its headcount is the roster's for the week, sent or not (#624).
        strength: props.unit.isLeaf
            ? [props.kpis.headcount != null ? `Headcount ${props.kpis.headcount}, with staff` : null, 'Assigned troopers'].filter(Boolean).join(' · ')
            : ['In roll call from sent reports', props.kpis.headcount != null ? `Headcount ${props.kpis.headcount} from the roster, with staff` : null].filter(Boolean).join(' · '),
        rc: 'Signed, last 30 days',
        sp: 'Credited, last 30 days',
        atRisk: names((t) => t.atRisk) || '',
        onLoa: names(onLeave) || '',
        makeups: names((t) => t.status === 'makeup') || '',
    };
});

// The roll call page's words (2026-10-30). Excused shares the warning tone with LOA.
const RC = {
    will_attend: ['Will attend', 'good'],
    cannot_attend: ['Will not attend', 'neutral'],
    makeup_requested: ['Make-up requested', 'info'],
    excused: ['Excused', 'warn'],
    unsigned: ['Unsigned', 'warn'],
};
const SP = {
    present: ['Attended', 'good'],
    missed: ['Not attended', 'bad'],
    excused: ['Excused', 'warn'],
    makeup: ['Make-up complete', 'info'],
    loa: ['LOA', 'warn'],
};

function noteFor(trooper) {
    const parts = [];
    const reason = reasonFor.value.get(trooper.id);
    if (reason) parts.push(props.reasonLabels[reason]);
    if (trooper.atRisk) parts.push(`At-risk, ${trooper.missed} misses in 30 days`);
    // A leave week reads LOA whatever was captured, so where a mark came from says nothing there.
    if (onLeave(trooper)) return parts.join('. ');
    if (trooper.source === 'auto') parts.push('Marked from game server capture');
    // An automatic Excused shows on a half nobody recorded; say why once.
    if (trooper.excused && (signatureOf(trooper) === 'excused' || practiceOf(trooper) === 'excused')) parts.push(excusedReason(trooper.excused));

    return parts.join('. ');
}

// A few plain lines for a Discord or staff thread: the draft as it stands, or the sent snapshot.
function copySummary() {
    copyText(
        reportSummary({
            unit: props.unit,
            week: props.week,
            sent: props.sent,
            sentAt: props.sentAt,
            sentBy: props.sentBy,
            kpis: props.kpis,
            delta: props.delta,
            trainingSubject: props.content.trainingSubject,
            notes: props.content.notes,
        }),
        'Summary copied',
        { description: props.sent ? 'Paste it into Discord or a staff thread.' : 'This is the draft as it stands, not a sent report.', failed: 'Could not copy the summary' },
    );
}

// The picked document stops at the notes (Story 10.17); the working detail behind it (baseline, LOA source, highlights,
// trend, trooper table, provenance and the copyable summary) stays one click away in a fold.
const detailsOpen = ref(false);

const childLabel = (id) => unitLabel((props.children ?? []).find((c) => c.id === id)) || 'A unit no longer below this one';
</script>

<template>
    <section class="rounded-md border border-border bg-card px-6 py-5 outline-none max-sm:px-4" aria-labelledby="preview-title" tabindex="-1" id="preview">
        <div class="mb-3 flex items-center gap-2">
            <p v-if="!sent" class="text-caption font-semibold text-muted-foreground">Preview, as {{ audience }} will see it</p>
        </div>

        <article class="text-body">
            <header class="flex items-baseline justify-between gap-3 border-b border-border pb-3 max-sm:flex-col max-sm:gap-1">
                <div id="preview-title" class="min-w-0">
                    <p class="text-caption text-muted-foreground">Weekly report · {{ weekPhrase(week.start) }}</p>
                    <h3 class="text-heading font-semibold">
                        {{ unit.name || unitLabel(unit) }}
                        <span v-if="unit.callsign && unit.callsign !== unit.name" class="font-mono text-compact font-normal text-muted-foreground">{{ shownCallsign(unit.callsign) }}</span>
                    </h3>
                </div>
                <p v-if="unit.leader || (sent && sentBy)" class="text-right text-caption text-muted-foreground max-sm:text-left" data-testid="preview-leader">{{ unit.leader ?? sentBy }}</p>
            </header>

            <div v-if="kpiError" role="alert" class="flex items-start gap-2.5 border-b border-border py-4">
                <PhWarningCircle class="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden="true" />
                <p>{{ kpiError }}</p>
            </div>

            <div v-else-if="kpis" class="border-b border-border py-4">
                <dl class="grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-3" data-testid="kpi-grid">
                    <div v-for="kpi in KPIS" :key="kpi.key" class="min-w-0" :data-kpi="kpi.key">
                        <dt class="text-caption text-muted-foreground">{{ kpi.label }}</dt>
                        <dd class="flex items-baseline gap-2">
                            <span class="text-heading font-semibold tabular-nums">{{ formatKpi(kpis, kpi) }}</span>
                            <Delta :change="kpiChange(delta, kpi)" />
                        </dd>
                        <dd v-if="hints[kpi.key]" class="sr-only">{{ hints[kpi.key] }}</dd>
                    </div>
                </dl>
            </div>

            <section class="border-b border-border py-4">
                <h4 class="mb-1 text-caption font-semibold text-muted-foreground">Training</h4>
                <template v-if="unit.isLeaf">
                    <p>
                        <template v-if="content.trainingSubject?.trim()">{{ content.trainingSubject.trim() }}</template>
                        <span v-else class="text-muted-foreground italic">Training subject missing</span>
                        <template v-if="practiceText"> · {{ practiceText }}</template>
                    </p>
                    <p class="text-muted-foreground">{{ attended ? `Attended: ${attended}` : 'No attendance marked yet' }}</p>
                </template>
                <p v-else class="text-muted-foreground">Rolled up from sent reports only</p>
            </section>

            <section v-if="unit.isLeaf && content.unaccounted?.length" class="border-b border-border py-4" data-testid="missed-practice">
                <h4 class="mb-2 text-caption font-semibold text-muted-foreground">Missed practice</h4>
                <ul class="space-y-1.5">
                    <li v-for="row in content.unaccounted" :key="row.trooper_id">
                        <span class="font-medium">{{ names[row.trooper_id] ?? (troopers ?? []).find((t) => t.id === row.trooper_id)?.name ?? 'A trooper no longer in the section' }}</span>
                        <span class="text-muted-foreground"> · {{ reasonLabels[row.reason] ?? row.reason }}</span>
                    </li>
                </ul>
            </section>

            <section class="border-b border-border py-4">
                <h4 class="mb-1 text-caption font-semibold text-muted-foreground">{{ unit.isLeaf ? 'Notes from the section leader' : 'Notes from the leader' }}</h4>
                <p v-if="content.notes?.trim()" class="whitespace-pre-line wrap-anywhere">{{ content.notes.trim() }}</p>
                <p v-else class="text-muted-foreground">No notes.</p>
            </section>

            <div class="border-b border-border py-2">
                <Button
                    variant="ghost"
                    size="xs"
                    class="-ml-2 text-muted-foreground"
                    :aria-expanded="detailsOpen"
                    aria-controls="preview-details"
                    data-testid="preview-details-toggle"
                    @click="detailsOpen = !detailsOpen"
                >
                    <PhCaretRight :class="['transition-transform', detailsOpen && 'rotate-90']" aria-hidden="true" />Details
                </Button>
            </div>

            <div v-show="detailsOpen" id="preview-details" data-testid="preview-details">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-border py-3 text-caption text-muted-foreground">
                    <p v-if="!kpiError && kpis" data-testid="baseline">{{ baselineText(baseline) }}</p>
                    <LoaSyncNote v-if="loaSync" :sync="loaSync" />
                    <span class="flex-1" />
                    <Button variant="ghost" size="xs" data-testid="copy-summary" @click="copySummary"><PhCopy aria-hidden="true" />Copy summary</Button>
                </div>

            <template v-if="!kpiError && kpis">
                <section class="border-b border-border py-4">
                    <h4 class="mb-1 text-caption font-semibold text-muted-foreground">
                        Highlights <span class="font-normal">· {{ sent ? 'written from the frozen snapshot' : "written from this week's data, updates as you work" }}</span>
                    </h4>
                    <HighlightList :items="highlights" />
                </section>

                <section class="border-b border-border py-4">
                    <TrendChart :points="trend" :live="!sent" />
                </section>

                <section v-if="troopers" class="border-b border-border py-4">
                    <h4 class="mb-1 text-caption font-semibold text-muted-foreground">Troopers</h4>
                    <EmptyState v-if="!troopers.length" :icon="PhStack" title="No troopers in this section" class="py-6">
                        Troopers appear here once the roster places them in this section.
                    </EmptyState>
                    <div v-else class="overflow-x-auto">
                        <Table class="text-compact" data-testid="trooper-table">
                            <TableHeader>
                                <TableRow class="hover:bg-transparent">
                                    <TableHead class="h-auto py-2 text-caption">Trooper</TableHead>
                                    <TableHead class="h-auto py-2 text-caption">Roll call</TableHead>
                                    <TableHead class="h-auto py-2 text-caption">SP</TableHead>
                                    <TableHead class="h-auto py-2 text-caption">Note</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="t in troopers" :key="t.id">
                                    <TableCell class="font-medium">{{ t.name }}</TableCell>
                                    <TableCell>
                                        <Badge v-if="onLeave(t)" variant="warn">LOA</Badge>
                                        <span v-else class="inline-flex flex-wrap items-center gap-1">
                                            <Badge :variant="RC[signatureOf(t)][1]">{{ RC[signatureOf(t)][0] }}</Badge>
                                            <StatusLabel v-if="late.get(t.id)" tone="warn" :hint="late.get(t.id).hint" :details="late.get(t.id).details" data-testid="late-badge" testid="late">
                                                {{ late.get(t.id).label }}
                                            </StatusLabel>
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <Badge v-if="onLeave(t)" variant="warn">LOA</Badge>
                                        <Badge v-else-if="practiceOf(t)" :variant="SP[practiceOf(t)][1]">{{ SP[practiceOf(t)][0] }}</Badge>
                                        <Badge v-else variant="warn">Not marked</Badge>
                                    </TableCell>
                                    <TableCell class="min-w-[12rem] text-caption whitespace-normal text-muted-foreground">{{ noteFor(t) }}</TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </section>

                <section v-if="sent && unit.isLeaf && content.makeupChecks?.length" class="border-b border-border py-4" data-testid="makeup-checks-sent">
                    <h4 class="mb-2 text-caption font-semibold text-muted-foreground">Make-ups checked at send</h4>
                    <ul class="space-y-1.5">
                        <li v-for="row in content.makeupChecks" :key="row.trooper_id">
                            <span class="font-medium">{{ names[row.trooper_id] ?? 'A trooper no longer in the section' }}</span>
                            <span class="text-muted-foreground">, {{ row.done ? 'made it up' : 'did not make it up' }}</span>
                        </li>
                    </ul>
                </section>

            </template>
            </div>

            <template v-if="!kpiError && kpis">
                <section v-if="children" class="border-b border-border py-4">
                    <h4 class="mb-1 text-caption font-semibold text-muted-foreground">Units</h4>
                    <div class="overflow-x-auto">
                        <Table class="text-compact" data-testid="children-table">
                            <TableHeader>
                                <TableRow class="hover:bg-transparent">
                                    <TableHead class="h-auto py-2 text-caption">Unit</TableHead>
                                    <TableHead class="h-auto py-2 text-caption">Status</TableHead>
                                    <TableHead v-for="k in sent ? [] : KPIS.slice(0, 4)" :key="k.key" class="h-auto py-2 text-right text-caption">{{ k.label.replace(' · 30d', '') }}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="c in children" :key="c.id" :class="{ 'text-muted-foreground': !['sent', 'included'].includes(c.status) }">
                                    <TableCell class="font-medium">{{ unitLabel(c) }}</TableCell>
                                    <TableCell>
                                        <Badge v-if="c.status === 'sent'" variant="good">Sent</Badge>
                                        <Badge v-else-if="c.status === 'included'" variant="good">In this report</Badge>
                                        <Badge v-else-if="c.status === 'missing'" variant="neutral">Not in at send</Badge>
                                        <Badge v-else variant="neutral">Not in</Badge>
                                    </TableCell>
                                    <TableCell v-for="k in sent ? [] : KPIS.slice(0, 4)" :key="k.key" class="text-right tabular-nums">
                                        {{ c.kpis ? formatKpi(c.kpis, k) : '—' }}
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                    <p v-if="sent && missingChildren.length" class="mt-2 text-caption text-muted-foreground">
                        Sent without {{ missingChildren.map(childLabel).join(', ') }}.
                    </p>
                </section>
            </template>

            <footer v-show="sent || !unit.isLeaf || detailsOpen" class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-3 text-caption text-muted-foreground" data-testid="provenance">
                <!-- The roster sync is today's, not the freeze's: a sent report leaves it out rather than pair a later sync with its freeze. -->
                <span v-if="unit.isLeaf && !sent" class="inline-flex items-center gap-1.5" data-testid="roster-sync">
                    <PhArrowsClockwise aria-hidden="true" />
                    <span v-if="rosterSync.at">Roster from {{ rosterSync.source }}, synced <TimeAgo :at="rosterSync.at">{{ stamp(rosterSync.at) }}</TimeAgo></span>
                    <template v-else>Roster from {{ rosterSync.source }}, not synced yet</template>
                </span>
                <span v-if="sent" class="inline-flex items-center gap-2">
                    <PhLockSimple class="size-3.5" aria-hidden="true" /><span>Sent <TimeAgo :at="sentAt">{{ stamp(sentAt) }}</TimeAgo><template v-if="sentBy"> by {{ sentBy }}</template> · Frozen, these numbers no longer change</span>
                </span>
                <span v-else-if="unit.isLeaf" class="inline-flex items-center gap-1.5">
                    <PhLightning aria-hidden="true" /><span>Computed from roll call and attendance at <TimeAgo :at="computedAt">{{ timeOf(computedAt) }}</TimeAgo>. {{ selfReported ? 'All marks are manual.' : 'Marks are manual unless noted as game server capture.' }}</span>
                </span>
                <span v-else class="inline-flex items-center gap-1.5"><PhStack aria-hidden="true" />Built from the frozen reports of the units below</span>
            </footer>
        </article>
    </section>
</template>
