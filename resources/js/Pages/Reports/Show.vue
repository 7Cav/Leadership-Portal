<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    PhCalendarBlank,
    PhCaretLeft,
    PhCaretRight,
    PhClockCounterClockwise,
    PhCloudArrowUp,
    PhCloudCheck,
    PhCloudSlash,
    PhInfo,
    PhLockSimple,
    PhPaperPlaneTilt,
    PhPencilSimpleLine,
    PhSealCheck,
    PhStack,
} from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import HistoryPanel from '@/components/reports/HistoryPanel.vue';
import PlatoonTopicField from '@/components/reports/PlatoonTopicField.vue';
import ReadinessChecklist from '@/components/reports/ReadinessChecklist.vue';
import Notice from '@/components/Notice.vue';
import { reportDeadline } from '@/lib/reportDeadline';
import ReportPreview from '@/components/reports/ReportPreview.vue';
import EditReportDialog from '@/components/reports/EditReportDialog.vue';
import OwedWeekNotice from '@/components/reports/OwedWeekNotice.vue';
import ReportEditRequestPanel from '@/components/reports/ReportEditRequestPanel.vue';
import SendDialog from '@/components/reports/SendDialog.vue';
import RollcallSummary from '@/components/reports/RollcallSummary.vue';
import SelfReportedNotice from '@/components/reports/SelfReportedNotice.vue';
import StaffReportsPanel from '@/components/reports/StaffReportsPanel.vue';
import TimeAgo from '@/components/TimeAgo.vue';
import Guidon from '@/components/Guidon.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { usePageTrail } from '@/composables/usePageTrail';
import { weekLabel, weekPhrase } from '@/lib/forumDate';
import WeekHeading from '@/components/week/WeekHeading.vue';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { useReportDeadline } from '@/composables/useReportDeadline';
import {
    defaultSendReason,
    frozenHighlights,
    highlights as writeHighlights,
    percent,
    readinessChecks,
    stamp,
    timeOf,
    unaccountedTroopers,
    unitLabel,
} from '@/lib/report';

// The weekly report as the picked console (Story 10.17, Epic 5 variant A "Command console"; Stories 5.3 to 5.5 before
// it). The head says the week, the status and the deadline on one line, with the mode switch, the training plan and the
// send on the right, and every page message in one notice. Left: the roll call summary, what still stands between the
// leader and sending (each check links to its fix), the training subject and the notes. Right: the live preview, as
// command will see it. A sent report is the frozen snapshot, read-only, with Edit report in the head. All numbers come
// from ReportController; nothing here estimates one.
const props = defineProps({
    unit: { type: Object, required: true },
    week: { type: Object, required: true },
    report: { type: Object, required: true },
    kpis: { type: Object, default: null },
    delta: { type: Object, default: null },
    kpiError: { type: String, default: null },
    baseline: { type: Object, required: true },
    trend: { type: Array, required: true },
    troopers: { type: Array, default: null },
    names: { type: Object, default: () => ({}) },
    children: { type: Array, default: null },
    missingChildren: { type: Array, default: () => [] },
    history: { type: Array, required: true },
    reasons: { type: Array, required: true },
    rosterSync: { type: Object, required: true },
    // A section's live draft only: where leave comes from and when it last synced (`LoaSyncState::toArray()`, AD-20).
    loaSync: { type: Object, default: null },
    computedAt: { type: String, required: true },
    // Whether the viewer may save or send this report: false for a unit they only see through a
    // staff grant, which reads but never writes (the server refuses those writes).
    canWrite: { type: Boolean, default: false },
    // The platoon's training topic for the week: on a section's draft, its platoon's; on a
    // platoon's screen, the one it set for its sections.
    topic: { type: Object, default: null },
    // A section's roll call for the summary at the top (#703): `{ trainingStart, threadUrl, href }`. Null above a section.
    rollcall: { type: Object, default: null },
    canSetTopic: { type: Boolean, default: false },
    // Carry-forward: the subject of the section's last sent report, offered on an empty field.
    suggestedSubject: { type: String, default: null },
    // The reason the portal's data gives for a trooper (`{ [trooperId]: reason }`): departed, moved out, or leave that
    // needs review. Pre-selected for an unaccounted trooper with no reason yet, for the leader to keep or change.
    suggestedReasons: { type: Object, default: () => ({}) },
    // A platoon's or company's HQ staff and their own staff reports for the week, read only and
    // live; null for any other unit.
    staffReports: { type: Array, default: null },
    // The unit's game (its own or the nearest above it) when its attendance can never be read automatically, else null:
    // one notice near the top says all attendance is self-reported, and nothing below calls server data missing.
    selfReported: { type: String, default: null },
    // A section's draft with troopers: whether the week's practice is confirmed (`{ confirmed, held }`, #634) and whether
    // the section has the weekly practice slot it needs (`slotSet`), both of which the send needs. Null when nothing does.
    practice: { type: Object, default: null },
});

const page = usePage();

// "Sent" here means frozen. A sent report reopened with Edit report (`report.editing`) is composed again like a draft,
// but nothing is saved until it is sent again: its sent version stays the record until then.
const editing = computed(() => !!props.report.editing);
const sent = computed(() => props.report.status === 'sent' && !editing.value);
const deadline = useReportDeadline(() => props.week.due, { sent, overdueUntil: () => props.week.overdueUntil ?? null });
// View-as (1.13) and a staff grant are read-only: every write is refused server-side, so say so
// here rather than let a save fail.
const viewAs = computed(() => page.props.viewAs ?? null);
// A week before the week floor is shown read-only: the server refuses a draft or send for it.
const readOnly = computed(() => sent.value || !!viewAs.value || !props.canWrite || !!props.week.beforeFloor);
const readOnlyNote = computed(() => {
    if (viewAs.value) return `Read-only while viewing as ${viewAs.value.label}`;
    if (!props.canWrite) return 'Read-only: a staff grant lets you view this report, not edit or send it';
    return props.week.beforeFloor ? 'Read-only, this week is too far back to change' : null;
});

const weekDate = computed(() => props.week.start.slice(0, 10));
// The unit goes into the shell's breadcrumb after Reports (Story 10.17), so the page shows one path.
usePageTrail(computed(() => [{ label: unitLabel(props.unit) }]));
const statusLabel = computed(() => {
    if (sent.value) return { tone: 'good', icon: PhLockSimple, text: 'Sent' };
    if (editing.value) return { tone: 'warn', text: 'Being edited' };
    if (notStarted.value) return { tone: 'neutral', dashed: true, text: 'Not started' };

    return { tone: 'warn', text: 'Draft' };
});
const baseUrl = computed(() => `/reports/${props.unit.id}/${weekDate.value}`);
const weekUrl = (date) => `/reports/${props.unit.id}/${date}`;
const rollcallUrl = computed(() => (props.unit.isLeaf ? `/rollcall/${props.unit.id}?week=${weekDate.value}` : null));
const reasonLabels = computed(() => Object.fromEntries(props.reasons.map((r) => [r.value, r.label])));
const parentLabel = computed(() => (props.unit.parent ? unitLabel(props.unit.parent) : null));
// "88%", or "—" with no percent sign when nothing was eligible.
const percentText = (ratio) => (percent(ratio) === null ? '—' : `${percent(ratio)}%`);

// ---- The leader's content, autosaved as a draft (5.5) ----
// The training subject follows the platoon's topic: enforced, it is the subject and cannot be
// changed; otherwise it fills an empty field and the leader may change it. The server applies the
// same rule, so an enforced topic holds whatever this page sends.
const sectionTopic = computed(() => (props.unit.isLeaf && !sent.value ? props.topic : null));
const subjectLocked = computed(() => !!sectionTopic.value?.enforced);
const topicFrom = computed(() => unitLabel(sectionTopic.value?.platoon) || 'your platoon');

function initialSubject() {
    if (subjectLocked.value) return sectionTopic.value.subject;

    return props.report.trainingSubject || sectionTopic.value?.subject || '';
}

// A suggested reason is pre-selected but not yet the leader's: it stays out of what is saved, previewed and sent, and
// its check stays open, until they keep it or choose another. So nothing reaches command without them seeing it.
function initialSuggestions() {
    if (!props.unit.isLeaf || readOnly.value) return [];
    const saved = new Set((props.report.unaccounted ?? []).map((r) => r.trooper_id));

    return unaccountedTroopers(props.troopers)
        .filter((t) => !saved.has(t.id) && props.suggestedReasons?.[t.id])
        .map((t) => ({ trooper_id: t.id, reason: props.suggestedReasons[t.id] }));
}

const suggestions = initialSuggestions();
const content = reactive({
    notes: props.report.notes ?? '',
    trainingSubject: initialSubject(),
    unaccounted: [...(props.report.unaccounted ?? []), ...suggestions],
});
const unconfirmed = ref(new Set(suggestions.map((r) => r.trooper_id)));
const suggested = computed(() => Object.fromEntries(content.unaccounted.filter((r) => unconfirmed.value.has(r.trooper_id)).map((r) => [r.trooper_id, r.reason])));
// What the leader has actually chosen: saved, previewed and sent.
const chosen = computed(() => ({
    notes: content.notes,
    trainingSubject: content.trainingSubject,
    unaccounted: content.unaccounted.filter((r) => !unconfirmed.value.has(r.trooper_id)),
}));

function confirmSuggestion(trooperId) {
    if (!unconfirmed.value.has(trooperId)) return;
    const next = new Set(unconfirmed.value);
    next.delete(trooperId);
    unconfirmed.value = next;
}
const reviewed = ref(false);
const staleReview = ref(false);
const subjectTouched = ref(false);

const save = reactive({ state: props.report.savedAt ? 'saved' : 'idle', at: props.report.savedAt });
// A report nobody has saved yet (no row, `status: none`) is "Not started", as on Home; it is a draft from the first save.
const notStarted = computed(() => props.report.status === 'none' && !save.at);
let timer = null;
// Bumped on every edit, so a save that lands can tell whether it carried the latest content.
let revision = 0;

function payload() {
    return { notes: content.notes, training_subject: content.trainingSubject, unaccounted: chosen.value.unaccounted };
}

function saveDraft() {
    clearTimeout(timer);
    timer = null;
    if (readOnly.value || editing.value) return;

    const sentRevision = revision;
    save.state = 'saving';
    router.put(baseUrl.value, payload(), {
        preserveState: true,
        preserveScroll: true,
        only: ['report', 'computedAt'],
        onSuccess: () => {
            save.at = props.report.savedAt;
            // An edit made while this save was in flight is not in it: the screen stays unsaved
            // (and leaving stays guarded) until that edit's own save lands.
            if (revision === sentRevision) {
                save.state = 'saved';
            } else {
                save.state = 'pending';
                rearm();
            }
        },
        onError: (errors) => saveFailed(Object.values(errors)[0]),
        onHttpException: (response) => {
            saveFailed(httpProblem(response, 'The portal could not save your draft. Try again.'));

            return false;
        },
        onNetworkError: () => {
            saveFailed('Could not reach the portal. Your changes are kept here; try again.');

            return false;
        },
    });
}

function saveFailed(description) {
    save.state = 'error';
    toast.error('Could not save the draft', { description });
}

// A 419 is an expired session on a page left open a long time, a 429 the per-minute limit on saves or sends; anything
// else is the server's.
function httpProblem(response, fallback) {
    if (response?.status === 419) return 'Your session expired. Copy your notes, then reload the page to sign in again.';
    if (response?.status === 429) return 'Too many requests in a minute. Your changes are kept here; try again in a moment.';

    return fallback;
}

watch(
    () => [content.notes, content.trainingSubject, JSON.stringify(chosen.value.unaccounted)],
    ([notes], [notesBefore]) => {
        if (readOnly.value) return;
        // Editing what command will read after confirming it un-confirms it, so the tick stays honest.
        if (notes !== notesBefore && reviewed.value) {
            reviewed.value = false;
            staleReview.value = true;
        }
        revision++;
        save.state = 'pending';
        clearTimeout(timer);
        // An edited sent report has no draft to save into: the edits are kept here until it is sent again.
        if (!editing.value) timer = setTimeout(saveDraft, 800);
    },
);

// Unsaved edits are never dropped silently: leaving the page (another week, another screen, or
// closing the tab) while a save is pending or failed asks first.
const unsaved = () => !readOnly.value && ['pending', 'saving', 'error'].includes(save.state);
useUnsavedChanges(unsaved, { message: 'Your latest changes to this report are not saved yet. Leave anyway?' });
onBeforeUnmount(() => clearTimeout(timer));

// ---- Readiness and highlights ----
const checks = computed(() =>
    readinessChecks({
        isLeaf: props.unit.isLeaf,
        troopers: props.troopers,
        children: props.children,
        content: chosen.value,
        reviewed: reviewed.value,
        suggested: Object.keys(suggested.value).map(Number),
        practice: props.practice,
    }),
);
const openChecks = computed(() => checks.value.filter((c) => !c.done));
// A check the server enforces (the practice slot, and the practice confirmation, #634): "Send anyway" cannot pass it.
const blocking = computed(() => openChecks.value.find((c) => c.blocking) ?? null);
const blocked = computed(() => blocking.value !== null);
// What the disabled send says: the first check that blocks it, as its next step.
const blockedNote = computed(() => (blocking.value ? `${blocking.value.next} first` : null));
// Children still out are named on their own in the overview and the reason, not as an open check.
const openItems = computed(() => openChecks.value.filter((c) => c.id !== 'children'));
const missingUnits = computed(() => (props.children ?? []).filter((c) => c.status !== 'sent').map(unitLabel));

const highlightItems = computed(() =>
    sent.value
        ? frozenHighlights({
              kpis: props.kpis,
              delta: props.delta,
              unaccounted: content.unaccounted,
              names: props.names,
              reasonLabels: reasonLabels.value,
              missingChildren: props.missingChildren,
          })
        : writeHighlights({
              kpis: props.kpis,
              delta: props.delta,
              troopers: props.troopers,
              reasons: new Map(chosen.value.unaccounted.map((r) => [r.trooper_id, r.reason])),
              reasonLabels: reasonLabels.value,
              children: props.children,
              isLeaf: props.unit.isLeaf,
          }),
);

const noAttendanceYet = computed(
    () => props.unit.isLeaf && !sent.value && (props.troopers ?? []).length > 0 && props.troopers.every((t) => t.status === null && t.rollcall === 'unsigned'),
);

// ---- Send (5.6 via the pre-send overview, 5.5) ----
// Who asked for a make-up on this week's roll call and has none recorded: the send asks, for each, whether they made it up.
const makeupOwed = computed(() =>
    props.unit.isLeaf && !sent.value ? (props.troopers ?? []).filter((t) => t.owesMakeup).map((t) => ({ trooperId: t.id, name: t.name })) : [],
);
const dialogOpen = ref(false);
const sending = ref(false);
const sendError = ref(null);

function openSend() {
    if (readOnly.value || props.kpiError) return;
    sendError.value = null;
    dialogOpen.value = true;
}

// Where this send started, for counting how many reports are sent from the roll call (#703, the issue's success check):
// the dialog the roll call opened (`?send=1`) while it stays open, the report page otherwise. Closing that dialog makes
// a later send the page's.
const openedFromRollcall = ref(false);
watch(dialogOpen, (open) => {
    if (!open) openedFromRollcall.value = false;
});

// "Send for review" on the roll call (#703) lands here with `?send=1`: the send dialog opens at once, as "Send anyway"
// would open it, so the leader sees exactly what freezes and answers the make-up checks. A report the send bar would
// not open (sent, read-only, practice not confirmed, KPIs unavailable) stays as it is.
onMounted(() => {
    const query = new URLSearchParams(window.location.search);
    if (query.get('send') !== '1') return;
    // Handled once: a reload or Back does not open it again, or count as the roll call's.
    query.delete('send');
    window.history.replaceState(window.history.state, '', `${window.location.pathname}${query.size ? `?${query}` : ''}${window.location.hash}`);
    if (!blocked.value && !readOnly.value && !props.kpiError) {
        openedFromRollcall.value = true;

        return openSend();
    }
    // Arrived to send, but the report cannot go yet: say why instead of opening nothing.
    if (sent.value) return;
    toast.warning('This report cannot be sent yet', {
        description: blocked.value ? `${blockedNote.value}.` : (props.kpiError ?? readOnlyNote.value ?? 'It is read-only here.'),
    });
});

// The send cleared the pending autosave; when it fails, keep the edits saving as a draft.
function rearm() {
    if (save.state === 'pending' && !timer && !editing.value) timer = setTimeout(saveDraft, 800);
}

function confirmSend(reason, makeupChecks = []) {
    clearTimeout(timer);
    timer = null;
    sending.value = true;
    const again = editing.value;
    router.post(`${baseUrl.value}/send`, { ...payload(), reason, makeup_checks: makeupChecks, from: openedFromRollcall.value ? 'rollcall' : 'report' }, {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
            save.state = 'saved';
            toast.success(`Report sent${again ? ' again' : ''}${parentLabel.value ? ` to ${parentLabel.value}` : ''}`, {
                description: `Frozen ${stamp(props.report.sentAt)}.`,
            });
            nextTick(() => document.getElementById('sent-title')?.focus());
        },
        onError: (errors) => {
            sendError.value = errors.reason ?? errors.report ?? errors.makeup_checks ?? errors.unaccounted ?? Object.values(errors)[0];
            rearm();
        },
        onHttpException: (response) => {
            sendError.value = httpProblem(response, 'The portal could not send the report. It has not been sent; try again.');
            rearm();

            return false;
        },
        onNetworkError: () => {
            sendError.value = 'Could not reach the portal. The report has not been sent; try again.';
            rearm();

            return false;
        },
        onFinish: () => {
            sending.value = false;
        },
    });
}

// ---- Edit report: reopen a sent report until its deadline, or until an approved request unlocked it to ----
const editOpen = ref(false);
const reopening = ref(false);
const editError = ref(null);

function openEdit() {
    editError.value = null;
    editOpen.value = true;
}

function confirmEdit(reason) {
    reopening.value = true;
    router.post(`${baseUrl.value}/edit`, { reason }, {
        preserveScroll: true,
        onSuccess: () => {
            editOpen.value = false;
            reviewed.value = false;
        },
        onError: (errors) => {
            editError.value = errors.reason ?? errors.report ?? Object.values(errors)[0];
        },
        onHttpException: (response) => {
            editError.value = httpProblem(response, 'The portal could not open the report for editing. Try again.');

            return false;
        },
        onNetworkError: () => {
            editError.value = 'Could not reach the portal. Try again.';

            return false;
        },
        onFinish: () => {
            reopening.value = false;
        },
    });
}

// ---- Header ----
const now = ref(Date.now());
let clock = null;
onMounted(() => {
    clock = setInterval(() => (now.value = Date.now()), 30_000);
});
onBeforeUnmount(() => clearInterval(clock));

const countdown = computed(() => {
    let seconds = Math.floor((new Date(props.week.due).getTime() - now.value) / 1000);
    // Past the deadline the report-deadline notice below says it ("Report overdue by 20 h"): the header says nothing more while
    // it shows, and "Deadline passed" once the week has left the overdue window.
    if (seconds <= 0) return reportDeadline(props.week.due, now.value, false, props.week.overdueUntil)?.overdue ? null : 'Deadline passed';
    const d = Math.floor(seconds / 86400);
    seconds -= d * 86400;
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds - h * 3600) / 60);

    return `${d}d ${String(h).padStart(2, '0')}h ${String(m).padStart(2, '0')}m left`;
});
// Until when a sent report can be edited: its deadline, or the later time an approved request to edit it unlocked it to.
const editUntil = computed(() => props.report.editRequest?.editableUntil ?? props.week.due);

const saveLabel = computed(
    () =>
        ({
            pending: 'Unsaved changes',
            saving: 'Saving',
            saved: `Draft saved ${timeOf(save.at) ?? ''}`.trim(),
            error: 'Not saved',
            idle: 'Nothing saved yet',
        })[save.state],
);
const saveIcon = computed(() => ({ saving: PhCloudArrowUp, pending: PhCloudArrowUp, error: PhCloudSlash })[save.state] ?? PhCloudCheck);

const historyEntries = computed(() => [
    ...(sent.value
        ? [
              {
                  week: props.week.start,
                  sentAt: props.report.sentAt,
                  sentBy: props.report.sentBy,
                  kpis: props.kpis,
                  delta: props.delta,
                  notes: props.report.notes,
                  trainingSubject: props.report.trainingSubject,
                  unaccounted: props.report.unaccounted ?? [],
                  missingChildren: props.missingChildren,
                  revisions: props.report.revisions ?? [],
              },
          ]
        : []),
    ...props.history,
]);

function focusTarget(id) {
    const target = { 'training-subject': 'training-subject', reviewed: 'reviewed', preview: 'preview' }[id];
    const el = document.getElementById(target);
    el?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    setTimeout(() => el?.focus({ preventScroll: true }), 250);
}

function jumpToNext() {
    const next = openChecks.value[0];
    if (!next) return;
    if (next.id === 'subject') return focusTarget('training-subject');
    if (next.id === 'reviewed') return focusTarget('reviewed');
    const el = document.querySelector(`[data-check="${next.id}"] button`);
    el?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    el?.focus({ preventScroll: true });
}

const subjectInvalid = computed(() => props.unit.isLeaf && subjectTouched.value && content.trainingSubject.trim().length < 3);

// Last week's subject, offered (never filled in on its own) while the field is empty.
const suggestion = computed(() =>
    props.unit.isLeaf && !readOnly.value && !subjectLocked.value && props.suggestedSubject && !content.trainingSubject.trim() ? props.suggestedSubject : null,
);

function useSuggestion() {
    content.trainingSubject = suggestion.value;
    subjectTouched.value = true;
}
</script>

<template>
    <Head :title="`${unitLabel(unit)} report, ${weekPhrase(week.start)} · 7Cav Leadership Portal`" />

    <Tabs default-value="report" class="gap-0" data-testid="report-page">
        <PageHeader :title="`${unit.name || unitLabel(unit)} weekly report`">
            <template #title-suffix>
                <Guidon v-if="unit.guidon" :design="unit.guidon" :height="28" class="ml-3 inline-block align-[-6px]" />
            </template>
            <template #meta>
                <span class="inline-flex flex-wrap items-center gap-x-1.5 gap-y-1">
                    <StatusLabel :tone="statusLabel.tone" :icon="statusLabel.icon" :dashed="statusLabel.dashed" data-testid="status-badge">{{ statusLabel.text }}</StatusLabel>
                    <span class="inline-flex items-center gap-0.5" aria-label="Choose week" role="navigation">
                        <Link :href="weekUrl(week.previous)" class="grid size-6 place-items-center rounded hover:bg-muted hover:text-foreground" :aria-label="`Previous week, ${weekLabel(week.previous)}`"><PhCaretLeft class="size-3.5" /></Link>
                        <WeekHeading :week="week.start" />
                        <Link v-if="week.next" :href="weekUrl(week.next)" class="grid size-6 place-items-center rounded hover:bg-muted hover:text-foreground" :aria-label="`Next week, ${weekLabel(week.next)}`"><PhCaretRight class="size-3.5" /></Link>
                        <span v-else class="grid size-6 place-items-center opacity-40" aria-label="Next week, not open yet" role="img"><PhCaretRight class="size-3.5" /></span>
                    </span>
                    <span aria-hidden="true">·</span>
                    <template v-if="sent">
                        <span data-testid="sent-line">Sent <TimeAgo :at="report.sentAt">{{ stamp(report.sentAt) }}</TimeAgo><template v-if="report.sentBy"> by {{ report.sentBy }}</template></span>
                    </template>
                    <template v-else>
                        <span>{{ parentLabel ? `Due to ${parentLabel} ${stamp(week.due)}` : `Due ${stamp(week.due)}` }}</span>
                        <template v-if="countdown"><span aria-hidden="true">·</span><span class="font-medium text-foreground tabular-nums" data-testid="countdown">{{ countdown }}</span></template>
                    </template>
                </span>
            </template>
            <template #actions>
                <!-- The month's training plan (#380): a platoon's own, or above one, every platoon's beneath. -->
                <Button v-if="!unit.isLeaf && !week.beforeFloor" variant="ghost" size="sm" as-child>
                    <Link :href="`/reports/${unit.id}/plans/${weekDate.slice(0, 7)}`" data-testid="training-plan-link"><PhCalendarBlank aria-hidden="true" />Training plan</Link>
                </Button>
                <Button v-if="sent && report.canEdit" variant="secondary" size="sm" data-testid="edit-report" @click="openEdit">
                    <PhPencilSimpleLine aria-hidden="true" />Edit report
                </Button>
                <template v-if="!sent && !week.beforeFloor">
                    <Button
                        variant="primary"
                        size="sm"
                        :disabled="readOnly || !!kpiError || openChecks.length > 0"
                        :title="readOnlyNote ?? undefined"
                        aria-describedby="send-bar-title"
                        data-testid="send-button"
                        @click="openSend"
                    >
                        <PhPaperPlaneTilt v-if="!openChecks.length" aria-hidden="true" />
                        <PhLockSimple v-else aria-hidden="true" />
                        {{ editing ? 'Review and send again' : 'Review and send' }}
                    </Button>
                </template>
            </template>
            <template #notice>
                <!-- Every message on the page in one notice (10.3): the most urgent shows, the rest fold under it. -->
                <div class="space-y-3">
                    <NoticeStack>
                        <Notice v-if="deadline" :tone="deadline.tone" :icon="deadline.icon" :title="deadline.text" data-testid="report-deadline" :data-state="deadline.state">
                            (due {{ deadline.dueLabel }})
                        </Notice>
                        <OwedWeekNotice v-if="week.owed" tone="critical" :owed="week.owed" :href="weekUrl(week.owed)">This page sends the report for {{ weekLabel(week.start) }}.</OwedWeekNotice>
                        <Notice v-if="editing" tone="warning" :icon="PhPencilSimpleLine" data-testid="editing-banner">
                            You are editing the report sent {{ stamp(report.sentAt) }}. Until you send it again, the sent version stays the record and your changes are
                            kept on this page only. It locks at {{ stamp(editUntil) }}.
                        </Notice>
                        <Notice v-if="sent && report.changedChildren?.length" tone="info" data-testid="changed-children">
                            {{ report.changedChildren.map(unitLabel).join(', ') }}
                            {{ report.changedChildren.length === 1 ? 'changed its report' : 'changed their reports' }} after this one was sent. The numbers here are from
                            before the {{ report.changedChildren.length === 1 ? 'change' : 'changes' }}.
                        </Notice>
                        <SelfReportedNotice v-if="selfReported" tone="warning" :game="selfReported" />
                        <Notice v-if="noAttendanceYet" tone="info" data-testid="no-attendance">
                            No roll call signatures or practice marks yet this week. The 30-day rates include earlier weeks; this week's numbers fill in as roll call is
                            signed and practice is marked.
                        </Notice>
                    </NoticeStack>
                    <!-- Outside the stack: the record's own state never folds under another notice, so the focus after Send lands on it. -->
                    <Notice v-if="sent" tone="success" :icon="PhSealCheck" title="Sent and frozen" data-testid="sent-panel">
                        <span id="sent-title" tabindex="-1" class="outline-none">
                            This is the report as {{ parentLabel ?? 'command' }} received it, frozen <TimeAgo :at="report.sentAt">{{ stamp(report.sentAt) }}</TimeAgo
                            ><template v-if="report.sentBy"> by {{ report.sentBy }}</template>.
                            <template v-if="missingChildren.length"> Sent without {{ missingChildren.length }} {{ missingChildren.length === 1 ? 'unit' : 'units' }} that had not reported.</template>
                            <template v-if="report.canEdit"> Editing reopens it until {{ stamp(editUntil) }}; the sent version stays the record until you send again.</template>
                            <template v-else> The snapshot never changes. Later roll call edits stay out of it.</template>
                        </span>
                    </Notice>
                </div>
            </template>
            <template #tabs>
                <!-- The tabs and the mode switch share one row, the tab rule under both. -->
                <div class="flex flex-wrap items-end justify-between gap-x-3 border-b border-border">
                    <TabsList aria-label="Report views" class="w-auto border-b-0">
                        <TabsTrigger value="report"><PhPencilSimpleLine aria-hidden="true" />{{ unit.isLeaf ? 'Report' : 'Roll-up' }}</TabsTrigger>
                        <TabsTrigger value="history" data-testid="history-tab">
                            <PhClockCounterClockwise aria-hidden="true" />History
                            <Badge variant="neutral" class="tabular-nums">{{ historyEntries.length }}</Badge>
                        </TabsTrigger>
                    </TabsList>
                    <!-- The shared mode switch (5.3 AC): this screen creates and sends; the roll-up navigates. -->
                    <nav aria-label="Report mode" class="mb-1.5 inline-flex w-fit gap-0.5 rounded-md bg-muted p-0.5 text-xs font-medium">
                        <span aria-current="page" class="inline-flex h-[1.625rem] items-center gap-1.5 rounded-sm bg-card px-2.5 text-foreground shadow-sm">
                            <PhPencilSimpleLine aria-hidden="true" />Create and send
                        </span>
                        <Link href="/reports" class="inline-flex h-[1.625rem] items-center gap-1.5 rounded-sm px-2.5 text-muted-foreground hover:text-foreground">
                            <PhStack aria-hidden="true" />Command roll-up
                        </Link>
                    </nav>
                </div>
            </template>
        </PageHeader>

        <TabsContent value="report" class="flex flex-col">
            <ReportEditRequestPanel v-if="sent && report.editRequest" class="mb-5 max-w-[760px]" :edit-request="report.editRequest" :request-url="`${baseUrl}/edit-request`" />

            <div class="grid grid-cols-1 gap-6" :class="sent ? '' : 'lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]'">
                <!-- Left: what the leader still has to do and fill in. -->
                <div v-if="!sent" class="flex min-w-0 flex-col gap-5" data-testid="report-inputs">
                    <ReadinessChecklist
                        :checks="checks"
                        :troopers="troopers ?? []"
                        :children="children ?? []"
                        :unaccounted="content.unaccounted"
                        :suggested="suggested"
                        :reasons="reasons"
                        :rollcall-url="rollcallUrl"
                        :week-date="weekDate"
                        :read-only="readOnly"
                        @update:unaccounted="content.unaccounted = $event"
                        @confirm="confirmSuggestion"
                        @focus="focusTarget"
                    />

                    <!-- Where the send stands: the meter, and what blocks it or comes next. -->
                    <div v-if="!week.beforeFloor" class="-mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 px-1" data-testid="send-bar">
                        <div class="min-w-0 flex-1">
                            <p class="text-[13px] font-medium" id="send-bar-title">
                                {{ openChecks.length ? `${openChecks.length} ${openChecks.length === 1 ? 'check' : 'checks'} left before you can send` : 'Ready to freeze and send' }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <template v-if="readOnlyNote">{{ readOnlyNote }}.</template>
                                <template v-else-if="blockedNote">{{ blockedNote }}. </template>
                                <template v-if="!readOnlyNote && openChecks.length">
                                    Next:
                                    <button type="button" class="underline underline-offset-2 hover:text-foreground" @click="jumpToNext">{{ openChecks[0].next }}</button>
                                </template>
                                <template v-else-if="!readOnlyNote">Goes to {{ parentLabel ?? 'command' }}. You can edit it until {{ stamp(editUntil) }}.</template>
                            </p>
                        </div>
                        <!-- Past the open checks where the rules allow it; never past a blocking one. -->
                        <Button
                            v-if="openChecks.length"
                            variant="secondary"
                            size="sm"
                            :disabled="readOnly || !!kpiError || blocked"
                            :title="readOnlyNote ?? blockedNote ?? undefined"
                            data-testid="send-anyway"
                            @click="openSend"
                        >
                            Send anyway
                        </Button>
                    </div>

                    <div v-if="unit.isLeaf" class="space-y-1.5">
                        <Label for="training-subject" class="text-[14px] font-semibold">Training subject</Label>
                        <Input
                            id="training-subject"
                            v-model="content.trainingSubject"
                            :disabled="readOnly || subjectLocked"
                            maxlength="255"
                            autocomplete="off"
                            aria-required="true"
                            :aria-invalid="subjectInvalid"
                            :aria-describedby="`training-subject-help${subjectInvalid ? ' training-subject-error' : ''}`"
                            @blur="subjectTouched = true"
                        />
                        <p v-if="subjectLocked" id="training-subject-help" class="flex items-center gap-1.5 text-xs text-muted-foreground" data-testid="topic-note">
                            <PhLockSimple aria-hidden="true" />Set by {{ topicFrom }} for this week. Your platoon leader locked it.
                        </p>
                        <p v-else-if="sectionTopic" id="training-subject-help" class="text-xs text-muted-foreground" data-testid="topic-note">
                            {{ topicFrom }} set "{{ sectionTopic.subject }}" for this week. You can change it.
                        </p>
                        <p v-else id="training-subject-help" class="text-xs text-muted-foreground">One line, shown as the report headline. For example: Room clearing, two-man entries.</p>
                        <p v-if="suggestion" class="text-xs text-muted-foreground" data-testid="subject-suggestion">
                            Last week: {{ suggestion }}.
                            <button type="button" class="font-medium text-foreground underline underline-offset-2" @click="useSuggestion">Use it again</button>
                        </p>
                        <p v-if="subjectInvalid" id="training-subject-error" class="text-xs text-destructive">Add a training subject. Command uses it to track what each section trained.</p>
                    </div>
                    <PlatoonTopicField v-if="unit.type === 'platoon' && (topic || canSetTopic)" :topic="topic" :can-set="canSetTopic" :read-only="readOnly" :url="`${baseUrl}/topic`" />

                    <div class="space-y-1.5" data-testid="notes-panel">
                        <Label for="report-notes" class="text-[14px] font-semibold">Notes for command</Label>
                        <Textarea id="report-notes" v-model="content.notes" :disabled="readOnly" rows="6" maxlength="5000" placeholder="Anything command should know about this week" aria-describedby="report-notes-help" />
                        <p id="report-notes-help" class="flex flex-wrap items-center gap-x-1.5 text-xs text-muted-foreground">
                            <span class="inline-flex items-center gap-1.5" aria-live="polite" data-testid="save-state">
                            <template v-if="readOnlyNote"><PhLockSimple aria-hidden="true" />{{ readOnlyNote }}</template>
                            <template v-else-if="editing">{{ save.state === 'pending' ? 'Unsaved changes' : 'Saved when you send it again' }}</template>
                            <template v-else>
                                <component :is="saveIcon" aria-hidden="true" :class="{ 'text-destructive': save.state === 'error' }" />
                                <span v-if="save.state === 'saved' && save.at">Draft saved <TimeAgo :at="save.at" quiet>{{ timeOf(save.at) }}</TimeAgo></span>
                                <template v-else>{{ saveLabel }}</template>
                                <button v-if="save.state === 'error'" type="button" class="underline underline-offset-2 hover:text-foreground" @click="saveDraft">Retry</button>
                            </template>
                            </span>
                            <span v-if="!readOnlyNote && !editing">· frozen with the report when you send</span>
                        </p>
                    </div>

                    <div class="rounded-md border p-3" :class="staleReview ? 'border-warning/45 bg-warning/6' : 'border-border'">
                        <div class="flex items-start gap-2.5 text-[13px]">
                            <Checkbox id="reviewed" v-model="reviewed" :disabled="readOnly" aria-describedby="reviewed-help" class="mt-0.5" @update:model-value="staleReview = false" />
                            <div>
                                <Label for="reviewed" class="text-[13px] font-medium">I have read the preview and my notes as command will see them</Label>
                                <p id="reviewed-help" class="mt-0.5 text-xs text-muted-foreground">
                                    {{ staleReview ? 'You edited the notes after confirming. Read them once more, then tick again.' : 'Editing the notes afterwards unticks this.' }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- The section's roll call in one place (#703), below the inputs the picked console lists first (Story 10.17). -->
                    <RollcallSummary
                        v-if="unit.isLeaf && rollcall"
                        :rollcall="rollcall"
                        :subject="content.trainingSubject || null"
                        :enforced="Boolean(topic?.enforced)"
                        :troopers="rollcall.troopers ?? troopers ?? []"
                        :unaccounted="chosen.unaccounted"
                        :names="names"
                        :reason-labels="reasonLabels"
                    />
                </div>

                <!-- Right: the report as command will see it; a sent report is the frozen record on its own. -->
                <div class="flex min-w-0 flex-col gap-5" :class="sent && 'max-w-[760px]'" data-testid="report-preview-column">
                    <ReportPreview
                        :unit="unit"
                        :week="week"
                        :sent="sent"
                        :not-started="notStarted"
                        :sent-at="report.sentAt"
                        :sent-by="report.sentBy"
                        :kpis="kpis"
                        :kpi-error="kpiError"
                        :delta="delta"
                        :baseline="baseline"
                        :trend="trend"
                        :highlights="highlightItems"
                        :troopers="troopers"
                        :children="children"
                        :missing-children="missingChildren"
                        :content="sent ? { ...content, makeupChecks: report.makeupChecks ?? [] } : chosen"
                        :reason-labels="reasonLabels"
                        :names="names"
                        :roster-sync="rosterSync"
                        :loa-sync="loaSync"
                        :computed-at="computedAt"
                        :self-reported="selfReported"
                        :practice-at="unit.isLeaf ? (rollcall?.trainingStart ?? null) : null"
                    />
                    <!-- A sent section report keeps its roll call card below the record (#703, Story 10.17 review findings). -->
                    <RollcallSummary
                        v-if="sent && unit.isLeaf && rollcall"
                        live
                        :rollcall="rollcall"
                        :subject="report.trainingSubject"
                        :enforced="Boolean(topic?.enforced)"
                        :troopers="rollcall.troopers ?? troopers ?? []"
                        :unaccounted="report.unaccounted ?? []"
                        :names="names"
                        :reason-labels="reasonLabels"
                    />
                    <!-- A platoon leader still sets the sections' topic once the platoon's own report is sent. -->
                    <PlatoonTopicField v-if="sent && unit.type === 'platoon' && (topic || canSetTopic)" :topic="topic" :can-set="canSetTopic" :read-only="readOnly" :url="`${baseUrl}/topic`" />
                    <StaffReportsPanel v-if="staffReports" :rows="staffReports" :self-reported="selfReported" :notice="false" />
                </div>
            </div>
        </TabsContent>

        <TabsContent value="history">
            <HistoryPanel :entries="historyEntries" :reason-labels="reasonLabels" :names="names" :is-leaf="unit.isLeaf" />
        </TabsContent>

        <SendDialog
            v-model:open="dialogOpen"
            :unit="unit"
            :kpis="kpis"
            :delta="delta"
            :content="chosen"
            :open-checks="openItems"
            :missing-units="missingUnits"
            :makeup-owed="makeupOwed"
            :default-reason="defaultSendReason(openItems, missingUnits)"
            :due="editUntil"
            :again="editing"
            :reviewed="reviewed"
            @update:reviewed="(value) => ((reviewed = value), (staleReview = false))"
            :processing="sending"
            :error="sendError"
            @confirm="confirmSend"
        />
        <EditReportDialog v-model:open="editOpen" :due="editUntil" :processing="reopening" :error="editError" @confirm="confirmEdit" />
    </Tabs>
</template>
