<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    PhArrowLeft,
    PhArrowRight,
    PhCaretDown,
    PhCaretLeft,
    PhCaretRight,
    PhCheck,
    PhCheckCircle,
    PhLockSimple,
    PhMagnifyingGlass,
    PhPencilSimpleLine,
    PhUserCheck,
    PhX,
} from '@phosphor-icons/vue';
import EmptyState from '@/components/EmptyState.vue';
import Notice from '@/components/Notice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { useDueCountdown } from '@/composables/useDueCountdown';
import StaffHqHealth from '@/components/reports/StaffHqHealth.vue';
import StaffReportConflict from '@/components/reports/StaffReportConflict.vue';
import StaffReportDiscrepancy from '@/components/reports/StaffReportDiscrepancy.vue';
import StaffReportPresence from '@/components/reports/StaffReportPresence.vue';
import SelfReportedNotice from '@/components/reports/SelfReportedNotice.vue';
import StaffReportRevisions from '@/components/reports/StaffReportRevisions.vue';
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { forumDate, weekLabel, weekPhrase } from '@/lib/forumDate';
import WeekHeading from '@/components/week/WeekHeading.vue';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { useReportDeadline } from '@/composables/useReportDeadline';
import { onHttpException } from '@/lib/httpError';
import { postJson } from '@/lib/postJson';
import { stamp } from '@/lib/report';
import ReportEditRequestPanel from '@/components/reports/ReportEditRequestPanel.vue';
import OwedWeekNotice from '@/components/reports/OwedWeekNotice.vue';
import { NAMED_TYPES, attendedText, defaultTypes, heldNote, namedSentence, pickerCollapses, pickerGroups, pickerScopeText, presenceAnswer, sheetText, typesPhrase } from '@/lib/staffReport';
import { Checkbox } from '@/components/ui/checkbox';

// A platoon, company or battalion HQ staff member's own weekly staff report: their accountability (platoon and company
// HQ staff: a section practice in their unit or an FTX; battalion HQ staff: a section practice in the battalion, an
// operation, a class or another official event), their presence (a public server hour, an office hour, or neither),
// the other events they attended and their notes. The server says who may send it (the staff member alone, signed in as themselves), which sections
// the picker offers, which entries are already there and what the game server saw; this page only draws its answers
// and posts them. Once sent it reads back as sent; past its deadline it is locked until a leader above unlocks it.
const props = defineProps({
    // `{ id, displayName }`.
    trooper: { type: Object, required: true },
    // Whether the viewer is the staff member themselves.
    self: { type: Boolean, default: false },
    // The platoon, company or battalion HQ they were on when the week ended, `{ id, label, type }`, or null: no report that week.
    hq: { type: Object, default: null },
    // `{ date, start, due, overdueUntil, previous, next, beforeFloor, owed }`. `owed` is the week before, `YYYY-MM-DD`,
    // while the staff member still owes its report (their own page only), else null.
    week: { type: Object, required: true },
    // The report as sent, `{ sentAt, attended, practiceType, ftx: { name, date }, officeHour: { date, note }, presenceType,
    // otherEvents, notes, sheetPushedAt, presence, publicServer, practices: [{ sectionId, section, own }], revisions }`, or null. `revisions` are the versions an
    // edit replaced, newest first.
    report: { type: Object, default: null },
    // Whether the reports Google Sheet is set up: only then is a report not yet copied there called out.
    sheetConfigured: { type: Boolean, default: false },
    canSend: { type: Boolean, default: false },
    // Sent, and the staff member may still send it again with a reason, until it locks at its deadline.
    canEdit: { type: Boolean, default: false },
    // Demo mode (Admins): "Delete this staff report", for one sent during the demo.
    canDemoDelete: { type: Boolean, default: false },
    // Sent and past its deadline: asking a leader above to unlock it, and their decision (`ReportEditProps`).
    editRequest: { type: Object, default: null },
    // The week's staff practice entries already there, `[{ sectionId, section, enteredBy, selfReported }]`.
    entries: { type: Array, default: () => [] },
    // Section ids whose capture saw them on the game server this week: a hint, never ticked for them.
    seen: { type: Array, default: () => [] },
    // `[{ id, label, own, group, platoon, held }]`: the sections under the HQ, in order of battle. `held` says whether the
    // section's practice that week stands: `held`, `unmarked` or `not_held` once its time has passed, which can be
    // ticked, or `upcoming`, `no_slot` or `cancelled`, which cannot.
    sections: { type: Array, default: () => [] },
    // What the HQ reports under its accountability options, `{ types, own, battalion, otherGames }`; null reads as the default.
    accountability: { type: Object, default: null },
    // The week's 7Cav calendar events for the HQ's game, to pick the FTX from (#553): `{ state, game, items: [{ name, start,
    // url }], lastReadFailed }`, `state` being `listed`, `no_game` or `unavailable`. Null when nothing can be sent.
    events: { type: Object, default: null },
    maxPractices: { type: Number, default: 20 },
    // `{ ftxName, otherEvents, notes, officeHourNote }`: the most characters each takes.
    limits: { type: Object, default: () => ({ ftxName: 120, otherEvents: 500, notes: 1000, officeHourNote: 200 }) },
    // For a reader only: where the game server disagrees with the sent report, `{ notSeen, seenElsewhere }`, or null.
    discrepancy: { type: Object, default: null },
    // The section labels whose practice the sent report claims but the section marked as not held, or null.
    conflict: { type: Array, default: null },
    // For a reader only: the HQ's unit health that week ({@see StaffHqHealth.vue}), or null.
    health: { type: Object, default: null },
    // The HQ's game when its attendance can never be read automatically, else null: one notice in place of the alerts.
    selfReported: { type: String, default: null },
});

const entered = computed(() => new Map(props.entries.map((entry) => [entry.sectionId, entry])));
const seenIds = computed(() => new Set(props.seen));
const labels = computed(() => new Map([...props.sections.map((section) => [section.id, section.label]), ...props.entries.map((entry) => [entry.sectionId, entry.section])]));
// By default battalion HQ staff report an operation, a class or another official event, platoon and company HQ staff an
// FTX; the HQ's accountability options may say otherwise.
const offered = computed(() => props.accountability?.types ?? defaultTypes(props.hq?.type));

const form = useForm({
    attended: props.entries.length ? true : null,
    section_ids: props.entries.map((entry) => entry.sectionId),
    practice_type: offered.value.includes('sp') ? 'sp' : (offered.value[0] ?? 'sp'),
    ftx_name: '',
    ftx_date: '',
    presence_type: null,
    office_hour_date: '',
    office_hour_note: '',
    other_events: '',
    notes: '',
    reason: '',
});

// Picks made but not sent ask before leaving; sending is a POST, so it never asks.
useUnsavedChanges(() => ((props.canSend && !props.report) || editingReport.value) && form.isDirty);

// Edit report: the form again, filled in with what was sent. Sending it replaces the sent report.
const editingReport = ref(false);
function startEdit() {
    const sent = props.report;
    form.defaults({
        attended: sent.attended,
        section_ids: sent.practices.map((practice) => practice.sectionId),
        // A type the HQ no longer reports (an office hour or FTX sent before) starts over as an SP.
        practice_type: TYPES.value.some((option) => option.value === sent.practiceType) ? sent.practiceType : (TYPES.value[0]?.value ?? 'sp'),
        ftx_name: sent.ftx?.name ?? '',
        ftx_date: sent.ftx?.date ?? '',
        presence_type: sent.presenceType ?? null,
        office_hour_date: sent.officeHour?.date ?? '',
        office_hour_note: sent.officeHour?.note ?? '',
        other_events: sent.otherEvents ?? '',
        notes: sent.notes ?? '',
        reason: '',
    });
    form.reset();
    form.clearErrors();
    notesVisited.value = true;
    step.value = 'attended';
    editingReport.value = true;
}

const ATTENDED = computed(() => [
    { value: true, label: 'Yes', hint: capitalized(typesPhrase(offered.value)) },
    { value: false, label: 'No', hint: 'Not this week' },
]);
const TYPES = computed(() =>
    [
        { value: 'sp', label: 'Section practice', hint: 'Pick the sections' },
        { value: 'ftx', label: 'FTX', hint: 'Its name and date' },
        { value: 'operation', label: 'Operation', hint: 'Its name and date' },
        { value: 'class', label: 'Class', hint: 'Its name and date' },
        { value: 'event', label: 'Other official event', hint: 'Its name and date' },
    ].filter((option) => offered.value.includes(option.value)),
);
const capitalized = (text) => text.charAt(0).toUpperCase() + text.slice(1);
const PRESENCE = [
    { value: 'public_server', label: 'Public server hour', hint: 'An hour on the public server' },
    { value: 'office_hour', label: 'Office hour', hint: 'An hour in Discord voice' },
    { value: 'none', label: 'I did not', hint: 'Not this week' },
];

// The days a named event or an office hour can fall on: the Cav week, Saturday to Friday.
const weekEnd = computed(() => {
    const end = new Date(`${props.week.date}T00:00:00Z`);
    end.setUTCDate(end.getUTCDate() + 6);

    return end.toISOString().slice(0, 10);
});
const inWeek = (date) => date >= props.week.date && date <= weekEnd.value;
const type = computed(() => (form.attended === true ? form.practice_type : null));
// The named type picked (FTX, operation, class, event), or null.
const named = computed(() => (type.value && NAMED_TYPES[type.value] ? NAMED_TYPES[type.value] : null));
const namedLabel = computed(() => TYPES.value.find((option) => option.value === type.value)?.label ?? '');
// An FTX, operation or class is picked from the week's calendar events for the HQ's game, of that kind by the forum
// calendar each is filed in (an event tied to the game only by its title fits any kind): picking one fills in its name
// and its date (UTC). Typing them stays possible, for one the calendar does not list. Which of the three the report
// offers at all is the battalion's accountability options (`accountability.types`).
const PICKED_KINDS = {
    ftx: { one: 'FTX', many: 'FTXs' },
    operation: { one: 'operation', many: 'operations' },
    class: { one: 'class', many: 'classes' },
};
const pickedKind = computed(() => PICKED_KINDS[type.value] ?? null);
const calendarEvents = computed(() =>
    props.events?.state === 'listed' && pickedKind.value ? props.events.items.filter((event) => event.kind === type.value || event.kind == null) : [],
);
const eventDate = (event) => event.start.slice(0, 10);
const isPickedEvent = (event) => form.ftx_name === event.name && form.ftx_date === eventDate(event);
function pickEvent(event) {
    form.ftx_name = event.name;
    form.ftx_date = eventDate(event);
}
const calendarNote = computed(() => {
    if (!props.events) return null;
    const typeIt = `Type the name and date of the ${pickedKind.value?.one ?? 'event'}.`;
    if (props.events.state === 'no_game') return `Your HQ plays no game, so there are no calendar events to pick from. ${typeIt}`;
    if (props.events.state === 'unavailable') return `The 7Cav calendar could not be read. ${typeIt}`;
    if (!calendarEvents.value.length) return `No ${props.events.game} ${pickedKind.value?.many ?? 'events'} on the 7Cav calendar this week. ${typeIt}`;

    return null;
});
const sheetLine = computed(() => (props.report ? sheetText(props.report.sheetPushedAt, props.sheetConfigured) : null));

const filter = ref('');
const matching = computed(() => {
    const needle = filter.value.trim().toLowerCase();

    return needle ? props.sections.filter((section) => section.label.toLowerCase().includes(needle)) : props.sections;
});
// Grouped in the order the server sent them, nearest unit first, then by platoon in order of battle.
const groups = computed(() => pickerGroups(matching.value));
// Across a battalion every platoon but the staff member's own starts collapsed; a search opens them all.
const collapses = computed(() => !filter.value.trim() && pickerCollapses(pickerGroups(props.sections)));
const toggled = ref(new Set());
const platoonId = (group, platoon) => `${group.key}|${platoon.key}`;
function platoonOpen(group, platoon) {
    const flipped = toggled.value.has(platoonId(group, platoon));
    return !collapses.value || platoon.own ? !flipped : flipped;
}
function togglePlatoon(group, platoon) {
    const next = new Set(toggled.value);
    const id = platoonId(group, platoon);
    if (!next.delete(id)) next.add(id);
    toggled.value = next;
}
const picked = computed(() => new Set(form.section_ids));
// Entries already there that are no longer picked: sending takes them off.
const dropped = computed(() => props.entries.filter((entry) => type.value !== 'sp' && type.value !== 'ftx' ? true : !picked.value.has(entry.sectionId)));

// On a section practice report each section says where its practice stands. One whose time has not passed yet (or
// with no practice to claim) is greyed out and cannot be ticked; once its time has passed it can, marked held or not.
// One ticked already (an entry, or a report sent before) can still be unticked. An FTX's sections name who took part,
// so they say nothing and are not held back.
const heldById = computed(() => new Map(props.sections.map((section) => [section.id, section.held])));
const note = (id) => (type.value === 'sp' ? heldNote(heldById.value.get(id)) : null);
const blocked = (id) => (note(id)?.claimable === false ? note(id) : null);

function toggle(id) {
    if (!picked.value.has(id) && blocked(id)) return;
    form.section_ids = picked.value.has(id) ? form.section_ids.filter((sectionId) => sectionId !== id) : [...form.section_ids, id];
}

// What still stops the accountability details, then the presence answer.
const missingDetails = computed(() => {
    if (form.attended !== true) return null;
    if (form.section_ids.length > props.maxPractices && (type.value === 'sp' || type.value === 'ftx')) return `Pick at most ${props.maxPractices} practices.`;
    if (type.value === 'sp' && !form.section_ids.length) return 'Pick the section practice you attended.';
    const notHeld = type.value === 'sp' ? form.section_ids.filter((id) => blocked(id)) : [];
    if (notHeld.length) return `Untick ${notHeld.map((id) => labels.value.get(id) ?? 'a section').join(', ')}: no practice to claim there yet.`;
    if (named.value) {
        if (!form.ftx_name.trim()) return `Give the name of ${named.value.sentence.replace(/^an? /, 'the ')}.`;
        if (!inWeek(form.ftx_date)) return `Pick the ${named.value.short} date, ${forumDate(props.week.date)} to ${forumDate(weekEnd.value)}.`;
    }

    return null;
});
const missingPresence = computed(() => {
    if (form.presence_type === null) return 'Answer the presence question.';
    if (form.presence_type === 'office_hour') {
        if (!inWeek(form.office_hour_date)) return `Pick the office hour date, ${forumDate(props.week.date)} to ${forumDate(weekEnd.value)}.`;
        if (!form.office_hour_note.trim()) return 'Say in a few words what the office hour was.';
    }

    return null;
});
// What still stops the send, in the order the form asks it: shown beside the Send button.
const missing = computed(() => (form.attended === null ? 'Answer Yes or No.' : (missingDetails.value ?? missingPresence.value)));
const canSubmit = computed(() => !form.processing && missing.value === null && (!editingReport.value || !!form.reason.trim()));

// One question at a time: Yes or No, then (for Yes) what it was and its details, then the optional extras. A step is
// reachable once every step before it is answered; Send stays beside the steps the whole way.
const steps = computed(() => [
    { key: 'attended', label: 'Accountability' },
    ...(form.attended === false
        ? []
        : [
              { key: 'kind', label: 'What' },
              { key: 'details', label: named.value ? namedLabel.value : 'Practices' },
          ]),
    { key: 'presence', label: 'Presence' },
    { key: 'extras', label: 'Notes' },
]);
const step = ref(props.entries.length ? 'details' : 'attended');
// Whether the Notes step was ever open: Send asks first when it was not, so nobody skips it by accident.
const notesVisited = ref(false);
watch(step, (key) => {
    if (key === 'extras') notesVisited.value = true;
}, { immediate: true });
const askingNotes = ref(false);
// The line under each step in the rail: the answer so far, else what the step asks.
function stepSub(key) {
    if (key === 'attended') return form.attended === null ? 'Yes or No' : form.attended ? 'Yes' : 'No';
    if (key === 'kind') return TYPES.value.find((option) => option.value === form.practice_type)?.label ?? 'What it was';
    if (key === 'details') {
        if (named.value) return form.ftx_name.trim() || 'Its name and date';
        const picks = form.section_ids.map((id) => labels.value.get(id)).filter(Boolean);

        return picks.length ? picks.join(', ') : 'Pick the sections';
    }
    if (key === 'presence') return PRESENCE.find((option) => option.value === form.presence_type)?.label ?? 'Server or office hour';

    return 'Optional';
}
const stepIndex = computed(() => Math.max(0, steps.value.findIndex((item) => item.key === step.value)));

// What still stops a step, in the words of `missing`.
function missingAt(key) {
    if (key === 'attended') return form.attended === null ? 'Answer Yes or No.' : null;
    if (key === 'details') return missingDetails.value;
    if (key === 'presence') return missingPresence.value;

    return null;
}
const stepMissing = computed(() => missingAt(step.value));
const reachable = (i) => steps.value.slice(0, i).every((item) => missingAt(item.key) === null);

// A step that leaves the list (Details once No is picked) falls back to the last one still there.
watch(steps, (list) => {
    if (!list.some((item) => item.key === step.value)) step.value = list[list.length - 1].key;
});

function next() {
    if (stepMissing.value === null && stepIndex.value < steps.value.length - 1) step.value = steps.value[stepIndex.value + 1].key;
}
function back() {
    if (stepIndex.value > 0) step.value = steps.value[stepIndex.value - 1].key;
}
function answer(value) {
    form.attended = value;
    step.value = value ? 'kind' : 'presence';
}
function pickType(value) {
    form.practice_type = value;
    step.value = 'details';
}
function pickPresence(value) {
    form.presence_type = value;
}

const tile = 'flex cursor-pointer flex-col items-start gap-0.5 rounded-md border px-4 py-3 text-left text-body transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring';
const tileOn = 'border-foreground bg-primary/10 text-foreground';
const tileOff = 'border-input bg-card text-foreground hover:bg-muted/40';

// The answer as it will read once sent.
const summary = computed(() => {
    if (form.attended === null) return 'Not answered yet';

    return attendedText({
        attended: form.attended,
        practiceType: type.value,
        // An operation, a class or an event takes no section practice, as on submit.
        practices: type.value === 'sp' || type.value === 'ftx' ? form.section_ids.map((id) => labels.value.get(id)).filter(Boolean) : [],
        ftx: { name: form.ftx_name.trim(), date: inWeek(form.ftx_date) ? form.ftx_date : null },
    });
});
const presenceSummary = computed(
    () => presenceAnswer({ presenceType: form.presence_type, officeHour: { date: inWeek(form.office_hour_date) ? form.office_hour_date : null } }) || 'Not answered yet',
);

function send() {
    if (!canSubmit.value) return;
    if (!notesVisited.value) {
        askingNotes.value = true;

        return;
    }
    submit();
}
function sendAnyway() {
    askingNotes.value = false;
    submit();
}
function goToNotes() {
    askingNotes.value = false;
    step.value = 'extras';
}

function submit() {
    if (!canSubmit.value) return;
    form.transform((data) => {
        const kind = data.attended ? data.practice_type : null;

        return {
            attended: data.attended,
            // An operation, a class or an event takes no section practice.
            section_ids: kind === 'sp' || kind === 'ftx' ? data.section_ids : [],
            practice_type: kind,
            ftx_name: NAMED_TYPES[kind] ? data.ftx_name : null,
            ftx_date: NAMED_TYPES[kind] ? data.ftx_date : null,
            presence_type: data.presence_type,
            office_hour_date: data.presence_type === 'office_hour' ? data.office_hour_date : null,
            office_hour_note: data.presence_type === 'office_hour' ? data.office_hour_note : null,
            other_events: data.other_events,
            notes: data.notes,
            // Only an edit carries a reason: a first send posts the fields it always did.
            ...(editingReport.value ? { reason: data.reason } : {}),
        };
    }).post(`/staff-report/${props.trooper.id}/${props.week.date}`, {
        preserveScroll: true,
        onSuccess: () => {
            toast.success(editingReport.value ? 'Staff report sent again' : 'Staff report sent');
            editingReport.value = false;
        },
        onHttpException: onHttpException('The staff report was not sent', (message) => toast.error(message)),
    });
}

const weekUrl = (date) => `/staff-report/${props.trooper.id}/${date}`;
// The report-deadline notice, for the one who can send this report.
const deadline = useReportDeadline(() => (props.canSend && !props.week.notDue ? props.week.due : null), { sent: () => !!props.report, overdueUntil: () => props.week.overdueUntil ?? null });

// The deadline notice already says overdue when it shows, so the Due line only does without it.
const dueNote = useDueCountdown(() => (props.week.notDue ? null : props.week.due), { sent: () => !!props.report, showOverdue: () => !props.canSend });

const hqLabel = computed(() => (props.hq ? `${props.hq.label} HQ` : null));
// The picked report (Story 10.18, Staff report variant B "Guided"): your own is "Your staff report", someone else's is
// titled by their name.
const pageTitle = computed(() => (props.self ? 'Your staff report' : props.trooper.displayName));
const editableUntil = computed(() => props.editRequest?.editableUntil ?? props.week.due);

// The rule of one a week, as the server reads it (StaffReportWeek::metRule): "Yes" with a practice picked, or "Yes" to a
// named type or an office hour.
const metRule = computed(() => !!props.report?.attended && (props.report.practices.length > 0 || !!NAMED_TYPES[props.report.practiceType] || props.report.practiceType === 'office_hour'));
// Your own sent report, past its deadline and no longer open to edit.
const lockedLine = computed(() => props.self && !!props.report && !props.canEdit && !!props.editRequest);

function entryNote(id) {
    const entry = entered.value.get(id);
    if (!entry) return null;

    return entry.selfReported ? 'Already entered by you' : `Entered by ${entry.enteredBy ?? 'a user no longer in the portal'}`;
}


// Demo mode (Admins): delete a staff report sent during the demo, then reload the page.
const demoDeleteOpen = ref(false);
const demoDeleting = ref(false);
async function demoDelete() {
    demoDeleting.value = true;
    try {
        const result = await postJson(`/staff-report/${props.trooper.id}/${props.week.date}/demo-delete`, {}).catch(() => ({ ok: false, data: null }));
        if (!result.ok) {
            toast.error('Could not delete the staff report', { description: result.data?.message ?? 'Reload the page and try again.' });

            return;
        }
        demoDeleteOpen.value = false;
        toast.success('Staff report deleted');
        router.reload();
    } finally {
        demoDeleting.value = false;
    }
}
</script>

<template>
    <Head :title="`Staff report, ${weekPhrase(week.start)} · 7Cav Leadership Portal`" />

    <div class="flex max-w-[1240px] flex-col gap-4" data-testid="staff-report-page">
        <PageHeader :title="pageTitle" class="!mb-2">
            <template #meta>
                <span class="inline-flex flex-wrap items-center gap-x-1.5 gap-y-1">
                    <StatusLabel v-if="report" tone="good" :icon="PhLockSimple" data-testid="status-badge">Sent</StatusLabel>
                    <StatusLabel v-else-if="hq" tone="warn" data-testid="status-badge">Not sent</StatusLabel>
                    <span data-testid="staff-report-who">
                        <template v-if="!self">Staff report for {{ trooper.displayName }}</template><template v-if="hqLabel"><template v-if="!self">, </template>{{ hqLabel }}</template>
                    </span>
                    <span v-if="hqLabel || !self" aria-hidden="true">·</span>
                    <span class="inline-flex items-center gap-0.5" role="navigation" aria-label="Choose week">
                        <Link :href="weekUrl(week.previous)" class="grid size-6 place-items-center rounded hover:bg-muted hover:text-foreground" :aria-label="`Previous week, ${weekLabel(week.previous)}`"><PhCaretLeft class="size-3.5" /></Link>
                        <WeekHeading :week="week.start" />
                        <Link v-if="week.next" :href="weekUrl(week.next)" class="grid size-6 place-items-center rounded hover:bg-muted hover:text-foreground" :aria-label="`Next week, ${weekLabel(week.next)}`"><PhCaretRight class="size-3.5" /></Link>
                        <span v-else class="grid size-6 place-items-center opacity-40" role="img" aria-label="Next week, not open yet"><PhCaretRight class="size-3.5" /></span>
                    </span>
                    <template v-if="hq">
                        <span aria-hidden="true">·</span>
                        <span v-if="report" data-testid="sent-line">Sent {{ stamp(report.sentAt) }}</span>
                        <span v-else-if="week.notDue" data-testid="not-due-line">Not due, before the portal was in use</span>
                        <span v-else data-testid="due-line">
                            Due <span class="font-medium text-foreground tabular-nums">{{ stamp(week.due) }}</span>
                            <span v-if="dueNote" data-testid="due-countdown"> ({{ dueNote }})</span>
                        </span>
                    </template>
                </span>
            </template>
            <template v-if="report && !editingReport && (canEdit || canDemoDelete)" #actions>
                <Button v-if="canDemoDelete" variant="ghost" size="sm" class="text-destructive" data-testid="staff-report-demo-delete" @click="demoDeleteOpen = true">
                    Delete this staff report
                </Button>
                <Button v-if="canEdit" variant="secondary" size="sm" data-testid="staff-report-edit" @click="startEdit"><PhPencilSimpleLine aria-hidden="true" />Edit report</Button>
            </template>
        </PageHeader>

        <!-- Demo mode (Admins): delete a staff report sent during the demo. -->
        <AlertDialog :open="demoDeleteOpen" @update:open="(open) => (demoDeleteOpen = open)">
            <AlertDialogContent class="sm:max-w-md" data-testid="demo-delete-dialog">
                <AlertDialogTitle class="text-section leading-snug font-semibold">Delete this staff report?</AlertDialogTitle>
                <AlertDialogDescription class="text-compact text-muted-foreground">
                    Demo mode: the report goes as if it was never sent, and the week can be sent again. Only a report sent since demo mode went on can be
                    deleted. This cannot be undone.
                </AlertDialogDescription>
                <AlertDialogFooter class="flex-row flex-wrap justify-end gap-2">
                    <AlertDialogCancel class="mt-0">Cancel</AlertDialogCancel>
                    <Button variant="danger" type="button" :disabled="demoDeleting" data-testid="demo-delete-confirm" @click="demoDelete">Delete</Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <NoticeStack>
            <Notice v-if="deadline" :tone="deadline.tone" :icon="deadline.icon" :title="deadline.text" data-testid="report-deadline" :data-state="deadline.state">
                (due {{ deadline.dueLabel }})
            </Notice>
            <OwedWeekNotice v-if="week.owed" tone="critical" :owed="week.owed" :href="weekUrl(week.owed)">
                <template v-if="canSend && !report">This page sends the report for {{ weekLabel(week.start) }}.</template>
            </OwedWeekNotice>
        </NoticeStack>

        <Card v-if="!hq" class="max-w-3xl py-10" data-testid="staff-report-none">
            <EmptyState :icon="PhUserCheck" title="No staff report for this week">
                {{ self ? 'You were' : `${trooper.displayName} was` }} not on a platoon, company or battalion HQ when this week ended, so there is nothing to send.
            </EmptyState>
        </Card>

        <!-- Sent: read back as a document (Story 10.18, variant B), with what the server checked beside each answer. -->
        <div v-else-if="report && !editingReport" class="flex max-w-[760px] flex-col gap-5" data-testid="staff-report-sent">
            <p v-if="lockedLine" class="flex items-center gap-2 text-muted-foreground" data-testid="staff-report-locked-line">
                <PhLockSimple class="size-4 shrink-0" aria-hidden="true" />Locked since its deadline, {{ stamp(week.due) }}.
                <span v-if="sheetLine" data-testid="staff-report-sheet">{{ sheetLine }}.</span>
            </p>
            <p v-else class="flex flex-wrap items-center gap-x-2 gap-y-1 text-body" data-testid="staff-report-sent-line">
                <PhCheckCircle class="size-4 shrink-0 text-success" weight="fill" aria-hidden="true" />
                <span class="text-success">Sent {{ stamp(report.sentAt) }}.</span>
                <span v-if="sheetLine" class="text-muted-foreground" data-testid="staff-report-sheet">{{ sheetLine }}.</span>
                <span v-if="canEdit" class="text-muted-foreground" data-testid="staff-report-open-until">You can change it until {{ stamp(editableUntil) }}.</span>
            </p>

            <StaffReportConflict :name="trooper.displayName" :sections="conflict" />

            <article class="rounded-md border border-border bg-card px-6 py-6 text-body sm:px-8">
                <h2 class="text-compact font-semibold text-muted-foreground">Accountability</h2>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-section">
                    <span data-testid="staff-report-answer">
                        <template v-if="namedSentence(report)">{{ namedSentence(report) }}</template>
                        <template v-else-if="report.attended && report.practiceType === 'office_hour'">
                            Held an office hour<template v-if="report.officeHour?.date"> on {{ forumDate(report.officeHour.date) }}</template>.
                        </template>
                        <template v-else-if="report.attended">
                            Attended {{ report.practices.length }} {{ report.practices.length === 1 ? 'section practice' : 'section practices' }}.
                        </template>
                        <template v-else>Did not attend a section practice.</template>
                    </span>
                    <StaffReportDiscrepancy :discrepancy="discrepancy" />
                    <StaffReportPresence :presence="report.presence" :self-reported="!!selfReported" />
                </p>
                <SelfReportedNotice v-if="selfReported" :game="selfReported" class="mt-2" />
                <ul v-if="report.practices.length" class="mt-0.5 flex flex-wrap gap-x-4 gap-y-0.5 text-compact text-muted-foreground" data-testid="staff-report-practices">
                    <li v-for="practice in report.practices" :key="practice.sectionId">
                        <span class="font-mono text-foreground">{{ practice.section ?? 'A section since removed' }}</span><span class="ml-1.5">{{ practice.own ? 'Staff guest' : 'Guest' }}</span>
                    </li>
                </ul>

                <template v-if="report.presenceType">
                    <h2 class="mt-6 text-compact font-semibold text-muted-foreground">Presence</h2>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-section" data-testid="staff-report-presence-answer">
                        {{ presenceAnswer(report) }}
                        <StaffReportPresence :presence="report.publicServer" :name="trooper.displayName" :self-reported="!!selfReported" testid="staff-report-public-server" />
                    </p>
                </template>
                <p v-if="report.officeHour?.note" class="mt-0.5 text-compact whitespace-pre-line wrap-anywhere text-muted-foreground" data-testid="staff-report-office-hour">{{ report.officeHour.note }}</p>

                <template v-if="report.otherEvents">
                    <h2 class="mt-6 text-compact font-semibold text-muted-foreground">Other events</h2>
                    <p class="mt-1 whitespace-pre-line wrap-anywhere" data-testid="staff-report-other-events">{{ report.otherEvents }}</p>
                </template>
                <template v-if="report.notes">
                    <h2 class="mt-6 text-compact font-semibold text-muted-foreground">Notes</h2>
                    <p class="mt-1 whitespace-pre-line wrap-anywhere" data-testid="staff-report-notes">{{ report.notes }}</p>
                </template>

                <p class="mt-6 border-t border-border pt-4 text-compact" data-testid="staff-report-rule">
                    <span :class="metRule ? 'text-success' : 'text-destructive'">1 SP a week {{ metRule ? 'met' : 'missed' }}.</span>
                </p>

                <StaffReportRevisions v-if="report.revisions?.length" class="-mx-6 mt-6 -mb-6 sm:-mx-8" :revisions="report.revisions" />
            </article>

            <ReportEditRequestPanel v-if="editRequest" :edit-request="editRequest" :request-url="`${weekUrl(week.date)}/edit-request`" />
        </div>

        <!-- Not sent, and this viewer may send it: one question at a time, with the answer so far beside it. -->
        <form v-else-if="canSend || editingReport" class="grid items-start gap-6 lg:grid-cols-[200px_minmax(0,1fr)] lg:gap-8" data-testid="staff-report-form" @submit.prevent="send">
            <!-- Send asks first when the Notes step was never opened. -->
            <AlertDialog :open="askingNotes" @update:open="(open) => (askingNotes = open)">
                <AlertDialogContent class="sm:max-w-md" data-testid="notes-dialog">
                    <AlertDialogTitle class="text-section leading-snug font-semibold">Send without notes?</AlertDialogTitle>
                    <AlertDialogDescription class="text-compact text-muted-foreground">
                        You have not opened the Notes step. Send now if there is nothing else command should know about your week.
                    </AlertDialogDescription>
                    <AlertDialogFooter class="flex-row flex-wrap justify-end gap-2">
                        <AlertDialogCancel class="mt-0" data-testid="notes-dialog-go" @click="goToNotes">Go to Notes</AlertDialogCancel>
                        <Button variant="primary" type="button" :disabled="!canSubmit" data-testid="notes-dialog-send" @click="sendAnyway">Send anyway</Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
            <!-- The steps down the left (Story 10.18, variant B): done, here, or still to come; a step opens once those before it are answered. -->
            <!-- On a phone the rail and the Send card are grid items of their own, so Send falls under the question. -->
            <div class="contents lg:sticky lg:top-4 lg:flex lg:flex-col lg:gap-6">
            <nav aria-label="Report steps">
                <ol class="grid grid-cols-5 gap-1 lg:grid-cols-1 lg:gap-0 lg:space-y-1" data-testid="stepper">
                    <li v-for="(item, i) in steps" :key="item.key">
                        <button
                            type="button"
                            class="flex w-full min-w-0 items-start gap-3 rounded-md px-2 py-2 text-left text-body outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-default"
                            :class="[item.key === step ? 'bg-muted' : reachable(i) ? 'hover:bg-muted' : '']"
                            :aria-current="item.key === step ? 'step' : undefined"
                            :disabled="!reachable(i)"
                            :data-testid="`step-${item.key}`"
                            @click="step = item.key"
                        >
                            <span
                                class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full text-caption font-semibold tabular-nums"
                                :class="item.key === step ? 'bg-primary text-primary-foreground' : i < stepIndex ? 'bg-success/15 text-success' : 'border border-border text-muted-foreground'"
                            >
                                <PhCheck v-if="i < stepIndex" class="size-3.5" weight="bold" aria-hidden="true" />
                                <template v-else>{{ i + 1 }}</template>
                            </span>
                            <span class="hidden min-w-0 sm:block">
                                <span class="block truncate" :class="item.key === step ? 'font-semibold' : i > stepIndex ? 'text-muted-foreground' : ''">{{ item.label }}</span>
                                <span class="block truncate text-caption text-muted-foreground" :data-testid="`step-sub-${item.key}`">{{ stepSub(item.key) }}</span>
                            </span>
                        </button>
                    </li>
                </ol>
            </nav>
                <!-- The answer as it will be sent, and Send: under the steps, so it stays in reach on every step. -->
                <Card class="order-last gap-0 py-0 text-compact lg:order-none" data-testid="send-bar">
                    <h2 class="border-b border-border px-4 py-2.5 text-body font-semibold">As it will read</h2>
                    <dl class="grid gap-3 px-4 py-3">
                        <div>
                            <dt class="text-caption text-muted-foreground">Accountability</dt>
                            <dd data-testid="send-summary">{{ summary }}</dd>
                        </div>
                        <div>
                            <dt class="text-caption text-muted-foreground">Presence</dt>
                            <dd data-testid="send-presence">{{ presenceSummary }}</dd>
                        </div>
                        <div v-if="form.attended === true && (type === 'sp' || type === 'ftx') && form.section_ids.length">
                            <dt class="text-caption text-muted-foreground">{{ type === 'ftx' ? 'Sections' : 'Practices' }}</dt>
                            <dd>
                                <ul class="mt-1 flex flex-wrap gap-1.5" aria-label="Picked sections" data-testid="picked-chips">
                                    <li v-for="id in form.section_ids" :key="id">
                                        <span class="inline-flex items-center gap-1 rounded-md border border-primary/40 bg-primary/10 py-0.5 pr-0.5 pl-2 font-mono text-caption">
                                            {{ labels.get(id) ?? 'A section' }}
                                            <button
                                                type="button"
                                                class="grid size-5 place-items-center rounded-sm text-muted-foreground outline-none hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                                                :aria-label="`Remove ${labels.get(id) ?? 'this section'}`"
                                                :data-testid="`chip-remove-${id}`"
                                                @click="toggle(id)"
                                            >
                                                <PhX class="size-3" aria-hidden="true" />
                                            </button>
                                        </span>
                                    </li>
                                </ul>
                            </dd>
                        </div>
                        <div v-if="form.other_events.trim() || form.notes.trim()">
                            <dt class="text-caption text-muted-foreground">Also</dt>
                            <dd data-testid="send-extras">{{ [form.other_events.trim() && 'Other events', form.notes.trim() && 'Notes'].filter(Boolean).join(', ') }}</dd>
                        </div>
                    </dl>
                    <div class="border-t border-border px-4 py-3">
                        <p v-if="missing" class="mb-2 text-caption text-muted-foreground" data-testid="send-missing">{{ missing }}</p>
                        <p v-else-if="!editingReport" class="mb-2 text-caption text-muted-foreground">You can edit it until {{ stamp(week.due) }}.</p>
                        <div v-if="editingReport" class="mb-3 space-y-1.5">
                            <label for="edit-reason" class="text-caption font-medium">Reason for the record</label>
                            <Textarea id="edit-reason" v-model="form.reason" rows="2" maxlength="1000" placeholder="For example: added the practice I forgot" data-testid="staff-report-reason" />
                            <p v-if="form.errors.reason" role="alert" class="text-caption text-destructive">{{ form.errors.reason }}</p>
                        </div>
                        <Button variant="primary" type="submit" class="w-full" :disabled="!canSubmit" data-testid="staff-report-send">{{ editingReport ? 'Send again' : 'Send staff report' }}</Button>
                        <Button v-if="editingReport" type="button" variant="ghost" class="mt-2 w-full" :disabled="form.processing" data-testid="staff-report-cancel-edit" @click="editingReport = false">Cancel</Button>
                        <p v-if="dropped.length && form.attended !== null" class="mt-2 text-caption text-warning" data-testid="dropped-note">
                            Sending takes off the {{ dropped.length === 1 ? 'entry' : 'entries' }} you left out:
                            {{ dropped.map((entry) => entry.section).join(', ') }}.
                        </p>
                        <p v-if="form.errors.report" role="alert" class="mt-2 text-caption text-destructive" data-testid="error-report">{{ form.errors.report }}</p>
                    </div>
                </Card>
            </div>

            <div class="min-w-0 max-w-[720px] text-body">
                <div class="min-h-[18rem]">
                    <!-- 1. Yes or No. -->
                    <fieldset v-if="step === 'attended'" data-testid="step-panel-attended">
                        <legend class="text-heading font-semibold">
                            Did you attend {{ typesPhrase(offered, true) }} this week?
                        </legend>
                        <div class="mt-5 grid grid-cols-2 gap-3" role="radiogroup" aria-label="Accountability">
                            <button
                                v-for="choice in ATTENDED"
                                :key="String(choice.value)"
                                type="button"
                                role="radio"
                                :aria-checked="form.attended === choice.value"
                                :class="[tile, form.attended === choice.value ? tileOn : tileOff]"
                                :data-testid="choice.value ? 'attended-yes' : 'attended-no'"
                                @click="answer(choice.value)"
                            >
                                <span class="font-semibold">{{ choice.label }}</span>
                                <span class="text-caption font-normal text-muted-foreground">{{ choice.hint }}</span>
                            </button>
                        </div>
                        <p v-if="form.errors.attended" class="mt-1.5 text-caption text-destructive" data-testid="error-attended">{{ form.errors.attended }}</p>
                    </fieldset>

                    <!-- 2. What it was. -->
                    <fieldset v-else-if="step === 'kind'" data-testid="practice-type">
                        <legend class="text-heading font-semibold">What was it?</legend>
                        <p class="mt-1 text-muted-foreground">What you attended this week.</p>
                        <div class="mt-5 grid gap-3" :class="TYPES.length >= 4 ? 'sm:grid-cols-4' : TYPES.length === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2'" role="radiogroup" aria-label="What was it">
                            <button
                                v-for="option in TYPES"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="form.practice_type === option.value"
                                :class="[tile, form.practice_type === option.value ? tileOn : tileOff]"
                                :data-testid="`type-${option.value}`"
                                @click="pickType(option.value)"
                            >
                                <span class="font-semibold">{{ option.label }}</span>
                                <span class="text-caption font-normal text-muted-foreground">{{ option.hint }}</span>
                            </button>
                        </div>
                        <p v-if="form.errors.practice_type" class="mt-1.5 text-caption text-destructive" data-testid="error-practice-type">{{ form.errors.practice_type }}</p>
                    </fieldset>

                    <!-- 3. The details of that kind. -->
                    <div v-else-if="step === 'details'" class="flex flex-col gap-4" data-testid="step-panel-details">
                        <div v-if="pickedKind && events" data-testid="ftx-events">
                            <template v-if="calendarEvents.length">
                                <h2 class="text-heading font-semibold">Which {{ pickedKind.one }} was it?</h2>
                                <p class="mt-1 text-muted-foreground">
                                    The {{ events.game }} {{ pickedKind.many }} on the 7Cav calendar this week. Not listed? Type its name and date below.
                                    <template v-if="events.lastReadFailed"> The last read of the calendar failed, so this list may be out of date.</template>
                                </p>
                                <div class="mt-5 grid gap-3 sm:grid-cols-2" role="radiogroup" :aria-label="`Which ${pickedKind.one} was it`">
                                    <button
                                        v-for="(event, index) in calendarEvents"
                                        :key="`${event.name}|${event.start}`"
                                        type="button"
                                        role="radio"
                                        :aria-checked="isPickedEvent(event)"
                                        :class="[tile, isPickedEvent(event) ? tileOn : tileOff]"
                                        :data-testid="`ftx-event-${index}`"
                                        @click="pickEvent(event)"
                                    >
                                        <span class="font-semibold">{{ event.name }}</span>
                                        <span class="text-caption font-normal text-muted-foreground">{{ forumDate(eventDate(event)) }}</span>
                                    </button>
                                </div>
                            </template>
                            <p v-else-if="calendarNote" class="text-caption text-muted-foreground" data-testid="ftx-events-none">{{ calendarNote }}</p>
                        </div>

                        <div v-if="named" class="grid gap-3 sm:grid-cols-[1fr_auto]" data-testid="ftx-fields">
                            <label class="flex flex-col gap-1">
                                <span class="font-semibold">{{ type === 'ftx' ? 'Name of the FTX' : 'Name' }}</span>
                                <Input v-model="form.ftx_name" :maxlength="limits.ftxName" autocomplete="off" data-testid="ftx-name" />
                                <span v-if="form.errors.ftx_name" class="text-caption text-destructive" data-testid="error-ftx-name">{{ form.errors.ftx_name }}</span>
                            </label>
                            <label class="flex flex-col gap-1">
                                <span class="font-semibold">Date</span>
                                <Input v-model="form.ftx_date" type="date" :min="week.date" :max="weekEnd" data-testid="ftx-date" />
                                <span v-if="form.errors.ftx_date" class="text-caption text-destructive" data-testid="error-ftx-date">{{ form.errors.ftx_date }}</span>
                            </label>
                        </div>

                        <div v-if="type === 'sp' || type === 'ftx'" data-testid="practice-picker">
                            <h2 class="text-heading font-semibold">{{ type === 'ftx' ? 'Sections that took part (optional)' : 'Which practices did you attend?' }}</h2>
                            <p class="mt-1 text-muted-foreground">
                                {{ pickerScopeText(hq?.type, accountability) }} You are on their roll call as a staff guest.
                            </p>

                            <div class="relative mt-5">
                                <PhMagnifyingGlass class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                                <Input v-model="filter" class="pl-8" autocomplete="off" placeholder="Find a section" aria-label="Find a section" data-testid="section-filter" />
                            </div>

                            <div class="mt-2 max-h-[min(32rem,60vh)] overflow-y-auto pr-1">
                                <div v-for="group in groups" :key="group.key" class="mt-3" :data-testid="`sections-${group.key || 'others'}`">
                                    <h3 class="sticky top-0 z-10 bg-background py-1 text-compact font-semibold text-muted-foreground">{{ group.label }}</h3>
                                    <div v-for="platoon in group.platoons" :key="platoon.key" class="mt-2" :data-testid="`platoon-${platoon.key || 'none'}`">
                                        <button
                                            v-if="platoon.label && (group.platoons.length > 1 || platoon.key !== group.key)"
                                            type="button"
                                            class="mb-1.5 flex min-h-8 w-full items-center gap-1.5 rounded-md px-1 text-left text-compact font-semibold text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            :aria-expanded="platoonOpen(group, platoon)"
                                            :aria-controls="`platoon-rows-${group.key || 'others'}-${platoon.key}`"
                                            :data-testid="`platoon-toggle-${platoon.key}`"
                                            @click="togglePlatoon(group, platoon)"
                                        >
                                            <PhCaretDown class="size-3.5 transition-transform" :class="platoonOpen(group, platoon) ? '' : '-rotate-90'" aria-hidden="true" />
                                            <span class="font-mono">{{ platoon.label }}</span>
                                            <span class="font-normal">({{ platoon.rows.length }})</span>
                                        </button>
                                        <ul
                                            v-show="platoonOpen(group, platoon)"
                                            :id="`platoon-rows-${group.key || 'others'}-${platoon.key}`"
                                            class="divide-y divide-border rounded-md border border-border bg-card"
                                        >
                                            <li v-for="section in platoon.rows" :key="section.id">
                                                <label
                                                    :for="`staff-section-${section.id}`"
                                                    class="flex items-start gap-3 px-4 py-3 transition-colors has-[button:focus-visible]:ring-2 has-[button:focus-visible]:ring-ring has-[button:focus-visible]:ring-inset"
                                                    :class="[
                                                        blocked(section.id) && !picked.has(section.id) ? 'cursor-not-allowed text-muted-foreground' : 'cursor-pointer hover:bg-muted/40',
                                                    ]"
                                                    :title="note(section.id)?.long"
                                                    :data-held="section.held ?? 'held'"
                                                    :data-testid="`section-row-${section.id}`"
                                                >
                                                    <Checkbox
                                                        :id="`staff-section-${section.id}`"
                                                        class="mt-0.5 shrink-0 focus-visible:ring-0"
                                                        :model-value="picked.has(section.id)"
                                                        :disabled="!!blocked(section.id) && !picked.has(section.id)"
                                                        :aria-describedby="note(section.id) ? `held-${section.id}` : undefined"
                                                        :data-testid="`section-${section.id}`"
                                                        @update:model-value="toggle(section.id)"
                                                    />
                                                    <span class="min-w-0 flex-1">
                                                        <span class="font-mono font-medium">{{ section.label }}</span>
                                                        <span class="block text-caption text-muted-foreground">
                                                            <span
                                                                v-if="note(section.id)"
                                                                :id="`held-${section.id}`"
                                                                :class="blocked(section.id) && picked.has(section.id) ? 'text-warning' : ''"
                                                                :data-testid="`held-${section.id}`"
                                                            >
                                                                {{ note(section.id).short }}<span class="sr-only">. {{ note(section.id).long }}</span>
                                                            </span>
                                                            <template v-if="seenIds.has(section.id)"><template v-if="note(section.id)"> · </template><span class="text-success" :data-testid="`seen-${section.id}`">Seen on the game server</span></template>
                                                        </span>
                                                        <span v-if="entryNote(section.id)" class="block text-caption text-muted-foreground" :data-testid="`entered-${section.id}`">{{ entryNote(section.id) }}</span>
                                                        <span v-if="section.held === 'not_held' && type === 'sp'" class="mt-1 block text-caption text-warning" aria-hidden="true">{{ note(section.id).long }}</span>
                                                    </span>
                                                </label>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                                <p v-if="!matching.length" class="py-3 text-caption text-muted-foreground" data-testid="sections-empty">
                                    <template v-if="filter.trim()">No section matches "{{ filter.trim() }}".</template>
                                    <template v-else>No section plays your HQ's game.</template>
                                </p>
                            </div>
                            <p v-if="seen.length" class="mt-2 text-caption text-muted-foreground">
                                Seen on the game server means a capture saw you on the server that week. It is not picked for you.
                            </p>
                            <p v-if="form.errors.section_ids" class="mt-1.5 text-caption text-destructive" data-testid="error-sections">{{ form.errors.section_ids }}</p>
                        </div>
                    </div>

                    <!-- 4. Presence: a public server hour, an office hour, or neither. -->
                    <fieldset v-else-if="step === 'presence'" data-testid="step-panel-presence">
                        <legend class="text-heading font-semibold">Did you do a public server hour or an office hour?</legend>
                        <p class="mt-1 text-muted-foreground">Presence this week, alongside the practice.</p>
                        <div class="mt-5 grid gap-3 sm:grid-cols-3" role="radiogroup" aria-label="Presence">
                            <button
                                v-for="option in PRESENCE"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="form.presence_type === option.value"
                                :class="[tile, form.presence_type === option.value ? tileOn : tileOff]"
                                :data-testid="`presence-${option.value}`"
                                @click="pickPresence(option.value)"
                            >
                                <span class="font-semibold">{{ option.label }}</span>
                                <span class="text-caption font-normal text-muted-foreground">{{ option.hint }}</span>
                            </button>
                        </div>
                        <div v-if="form.presence_type === 'office_hour'" class="mt-5 grid gap-4 sm:grid-cols-[180px_minmax(0,1fr)]" data-testid="office-hour-fields">
                            <label class="flex flex-col gap-1.5">
                                <span class="font-semibold">Date</span>
                                <Input v-model="form.office_hour_date" type="date" :min="week.date" :max="weekEnd" data-testid="office-hour-date" />
                                <span v-if="form.errors.office_hour_date" class="text-caption text-destructive" data-testid="error-office-hour-date">{{ form.errors.office_hour_date }}</span>
                            </label>
                            <label class="flex flex-col gap-1.5">
                                <span class="flex items-baseline font-semibold">
                                    What was it about?
                                    <span class="ml-auto text-caption font-normal text-muted-foreground tabular-nums">{{ form.office_hour_note.length }}/{{ limits.officeHourNote }}</span>
                                </span>
                                <Input v-model="form.office_hour_note" :maxlength="limits.officeHourNote" autocomplete="off" placeholder="A few words" data-testid="office-hour-note" />
                                <span v-if="form.errors.office_hour_note" class="text-caption text-destructive" data-testid="error-office-hour-note">{{ form.errors.office_hour_note }}</span>
                            </label>
                        </div>
                        <p v-if="form.errors.presence_type" class="mt-1.5 text-caption text-destructive" data-testid="error-presence-type">{{ form.errors.presence_type }}</p>
                    </fieldset>

                    <!-- 5. Notes and other events, optional. -->
                    <div v-else class="flex flex-col gap-4" data-testid="step-panel-extras">
                        <div>
                            <h2 class="text-heading font-semibold">Anything else <span class="font-normal text-muted-foreground">(optional)</span></h2>
                            <p class="mt-1 text-muted-foreground">Anything command should know about your week, and any other events you attended.</p>
                        </div>
                        <label class="flex flex-col gap-1.5" data-testid="other-events-section">
                            <span class="font-semibold">Other events you attended</span>
                            <Textarea v-model="form.other_events" :maxlength="limits.otherEvents" rows="2" data-testid="other-events" />
                            <span v-if="form.errors.other_events" class="text-caption text-destructive" data-testid="error-other-events">{{ form.errors.other_events }}</span>
                        </label>
                        <label class="flex flex-col gap-1.5" data-testid="notes-section">
                            <span class="font-semibold">Notes</span>
                            <Textarea v-model="form.notes" :maxlength="limits.notes" rows="3" data-testid="notes" />
                            <span v-if="form.errors.notes" class="text-caption text-destructive" data-testid="error-notes">{{ form.errors.notes }}</span>
                        </label>
                    </div>
                </div>

                <div class="mt-10 flex items-center gap-3 border-t border-border pt-4">
                    <Button v-if="stepIndex > 0" type="button" variant="ghost" data-testid="step-back" @click="back">
                        <PhArrowLeft aria-hidden="true" />{{ steps[stepIndex - 1].label }}
                    </Button>
                    <p v-if="stepMissing" class="ml-auto text-caption text-muted-foreground" data-testid="step-missing">{{ stepMissing }}</p>
                    <Button variant="primary" v-if="stepIndex < steps.length - 1" type="button" :class="stepMissing ? '' : 'ml-auto'" :disabled="!!stepMissing" data-testid="step-next" @click="next">
                        Next: {{ steps[stepIndex + 1].label.toLowerCase() }}<PhArrowRight aria-hidden="true" />
                    </Button>
                </div>
            </div>

        </form>

        <!-- Not sent, and this viewer only reads it, or the week can no longer be sent. -->
        <Card v-else class="max-w-3xl py-10" data-testid="staff-report-unsent">
            <EmptyState :icon="PhUserCheck" title="Not sent yet">
                <template v-if="week.beforeFloor">This week is too far back to send.</template>
                <template v-else-if="self">You can no longer send this staff report.</template>
                <template v-else>Only {{ trooper.displayName }} can send their staff report.</template>
            </EmptyState>
        </Card>

        <StaffHqHealth v-if="health" class="mt-4 max-w-[760px]" variant="section" :health="health" />
    </div>
</template>
