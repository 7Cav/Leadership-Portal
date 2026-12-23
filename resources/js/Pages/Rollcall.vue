<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { useMediaQuery } from '@vueuse/core';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    PhArrowsClockwise,
    PhBroadcast,
    PhCaretLeft,
    PhCaretDown,
    PhCaretRight,
    PhCheck,
    PhChecks,
    PhCircleNotch,
    PhCloudCheck,
    PhCloudSlash,
    PhHandSwipeRight,
    PhLockSimple,
    PhClock,
    PhCheckCircle,
    PhCalendarPlus,
    PhClockCounterClockwise,
    PhCopy,
    PhDesktopTower,
    PhEye,
    PhPaperPlaneTilt,
    PhPlugsConnected,
    PhPlus,
    PhTrash,
    PhUsersThree,
    PhUserCircleDashed,
    PhWarning,
    PhX,
} from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import EmptyState from '@/components/EmptyState.vue';
import MissingIdentities from '@/components/home/MissingIdentities.vue';
import { missingIdentityGroups } from '@/lib/missingIdentities';
import AirframePanel from '@/components/rollcall/AirframePanel.vue';
import FireteamPanel from '@/components/rollcall/FireteamPanel.vue';
import FlightPanel from '@/components/rollcall/FlightPanel.vue';
import GuestsPanel from '@/components/rollcall/GuestsPanel.vue';
import AttendanceSourceLegend from '@/components/attendance/AttendanceSourceLegend.vue';
import SectionPicker from '@/components/rollcall/SectionPicker.vue';
import WeekList from '@/components/rollcall/WeekList.vue';
import TimeAgo from '@/components/TimeAgo.vue';
import StepReview from '@/components/rollcall/StepReview.vue';
import TrooperCard from '@/components/rollcall/TrooperCard.vue';
import UnmatchedDrawer from '@/components/rollcall/UnmatchedDrawer.vue';
import { forumDate, forumDateTime, weekLabel, weekPhrase, zuluTime } from '@/lib/forumDate';
import ForumPost from '@/components/rollcall/ForumPost.vue';
import TemplatePick from '@/components/rollcall/TemplatePick.vue';
import PracticeSlot from '@/components/rollcall/PracticeSlot.vue';
import TrainingCard from '@/components/rollcall/TrainingCard.vue';
import RollcallClose from '@/components/rollcall/RollcallClose.vue';
import RollcallCreate from '@/components/rollcall/RollcallCreate.vue';
import RepliesReadNow from '@/components/rollcall/RepliesReadNow.vue';
import GroupPm from '@/components/rollcall/GroupPm.vue';
import { makeupGroupPm, unsignedPm, unsignedTroopers } from '@/lib/groupPm';
import PostCheck from '@/components/rollcall/PostCheck.vue';
import Notice from '@/components/Notice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import MoreMenu from '@/components/patterns/MoreMenu.vue';
import { Kbd } from '@/components/ui/kbd';
import PageHeader from '@/components/patterns/PageHeader.vue';
import MakeupSourceDialog from '@/components/rollcall/MakeupSourceDialog.vue';
import SignMarkList from '@/components/rollcall/SignMarkList.vue';
import MotionCheck from '@/components/motion/MotionCheck.vue';
import MotionSparks from '@/components/motion/MotionSparks.vue';
import { useMotion } from '@/composables/useMotion';
import CaptureStatus from '@/components/rollcall/CaptureStatus.vue';
import DiscordPing from '@/components/rollcall/DiscordPing.vue';
import IdentityLinkPopover from '@/components/rollcall/IdentityLinkPopover.vue';
import RecordFlyout from '@/components/patterns/RecordFlyout.vue';
import ClockChangeCard from '@/components/rollcall/ClockChangeCard.vue';
import { copyText } from '@/lib/clipboard';
import { messageFor, unreachable, useRollcallAutosave, whenLeft } from '@/composables/useRollcallAutosave';
import { useReportDeadline } from '@/composables/useReportDeadline';
import { takeHistoryRestore } from '@/lib/historyRestore';
import { orderTroopers } from '@/lib/fireteams';
import { postJson } from '@/lib/postJson';
import { rollcallPost } from '@/lib/rollcallBbcode';
import { setupGapPostMessage, setupGapView } from '@/lib/setupGaps';
import { displayKeys, isShortcut, isTypingTarget, keyLabel, overlayOpen, shortcutIndex, SHORTCUTS } from '@/lib/shortcuts';
import {
    captureSourceLabel,
    countsOf,
    cycleLandingStep,
    cycleStepsOf,
    displayName,
    feedLabel,
    isLocked,
    landingStep,
    makeupOwedList,
    needsChoice,
    optionsFor,
    practiceGroups,
    practiceLabel,
    practiceOf,
    signatureGroups,
    signatureOf,
    signatureLabel,
    stepsOf,
    unlinkedLabel,
    unrecognisedReplies,
    weeksNeedingWork,
} from '@/lib/rollcall';
import { cn } from '@/lib/utils';
import DemoHistoryNotice from '@/components/DemoHistoryNotice.vue';

// The weekly rollcall of one section (Stories 3.7–3.10), binding design mockups/v2/rollcall-r3.html
// "Guided week": three steps — signatures, Section Practice, review and post — over the section's
// troopers. With no section chosen (`section` null) it is the section picker. A week on the new flow (#703, mockups
// 703-1 to 703-4) is the weekly cycle instead: create (date and topic), post, sign and mark, close for review.
const props = defineProps({
    // The section's company guidon (or the nearest one above it); the story's head has none, so it is not drawn (Story 10.12 story match).
    guidon: { type: Object, default: null },
    // `{ id, designation, name, platoon }`, or null for the picker.
    section: { type: Object, default: null },
    // Every section in the viewer's scope: `[{ id, designation, name, platoon }]`.
    sections: { type: Array, required: true },
    // `{ start, date, closes, isCurrent, previous, next, current, beforeFloor }` (AD-11).
    week: { type: Object, required: true },
    // `[{ id, cavId, rank, name, rollcall, status, source, priorStatus, loa, joined, history, role, fireteamLeaderId }]`. `loa` is the
    // trooper's leave for the week (`LoaCover::toArray()`, covered or needs review), else null (3.4, 4.4). `history` is the last four
    // completed weeks' SP marks for the card's attendance strip: `[{ week, status, held, loa }]`, oldest first. `role` is
    // `sl`, `asl`, `ftl` or null.
    troopers: { type: Array, default: () => [] },
    // Where the leave data comes from and when it last synced (`LoaSyncState::toArray()`, 4.3, AD-20).
    loaSync: { type: Object, default: null },
    priorWeekMarked: { type: Boolean, default: false },
    // `[{ date, unmarked, posted }]`: the last few past weeks. The week arrows no longer flag them (Story 10.12): the
    // week list's rail says which weeks still need work.
    weekStatus: { type: Array, default: () => [] },
    // `[{ trooperId, missed, windowWeeks }]`, from the shared KPI service (AD-21).
    atRisk: { type: Array, default: () => [] },
    // `[{ trooperId, weeks }]`: who asked for a make-up in a window week and has none recorded yet (2026-10-30).
    makeupOwed: { type: Array, default: () => [] },
    // `{ source, syncedAt }` (AD-20).
    roster: { type: Object, default: null },
    practice: { type: Object, default: null },
    // The section's weekly practice slot and this week's practice (#392), or null when it has none.
    practiceSlot: { type: Object, default: null },
    // True when the section plays a game and has troopers but no slot: the page warns at the top until one is set.
    practiceSlotMissing: { type: Boolean, default: false },
    // A clock change the platoon leader keeps or moves the slot for (16NOV26), or null.
    clockChange: { type: Object, default: null },
    // The setup this section's roll call needs and does not have, each with its code for S6 (RollcallSetupGaps):
    // `{ code, short, title, message, replaces, fix }`, `fix` (where it is fixed) for an Admin only.
    setupGaps: { type: Array, default: () => [] },
    // The Cav week a slot saved now starts with when this week is held, or null.
    practiceSlotChangesFrom: { type: String, default: null },
    // Whether the section's game is read from its server; the slot warning says what a slot changes only then.
    practiceSlotAutomatic: { type: Boolean, default: true },
    // `{ source, capturedAt }` once a capture run stamped this practice, else null (7.7). Drives the
    // capture banner and the confirm action (7.8).
    capture: { type: Object, default: null },
    // Why there is no capture, when the server could not be read or is not set up (7.9):
    // `{ state: 'failed' | 'not_configured', platformLabel, feeds, lastAttemptAt, canRetry }`, else null. `feeds` are the
    // game's sources a capture tries (`crcon`, ...), so the telemetry notice names the feed that is down (#176). `detail` is `no_server`, `impossible` or `internal_error`.
    telemetry: { type: Object, default: null },
    // `[{ platform, platformLabel, playerName, platformId }]`: players the capture saw that no
    // trooper is linked to (7.7).
    unmatched: { type: Array, default: () => [] },
    // The same shape: players this practice's capture saw that a leader dismissed, for the drawer's
    // "Dismissed" list and its Undo (#176).
    dismissed: { type: Array, default: () => [] },
    // The same shape plus `trooperName`: players the capture saw who are linked to a trooper who has left. Listed as
    // departed in the drawer, with nothing to link or mark.
    departed: { type: Array, default: () => [] },
    // Troopers from other sections recorded at this practice (JSAM evidence, 2026-10-23), by the capture or by hand:
    // `[{ trooperId, name, displayName, rank, section, source, recordedBy }]`.
    guests: { type: Array, default: () => [] },
    // The rollcall template this section renders from, resolved on this request (3.6, 3.11, #375):
    // `{ state, companyId, templateId, name, source, versionId, version, body }`. Null for the picker.
    template: { type: Object, default: null },
    // The templates the section may pick from and its pick (#375): `{ options: [{ id, name, isRegimentDefault, version }], picked }`.
    templatePicker: { type: Object, default: null },
    // Whether the viewer may write here: false for a section they only see through a staff grant,
    // which reads but never marks, confirms or posts (the server refuses those writes).
    canWrite: { type: Boolean, default: false },
    // The section's weekly report for this week has been sent (AD-12): the rollcall is read-only.
    locked: { type: Boolean, default: false },
    // The section's report for this week: `{ due, overdueUntil, sent, href }`, for the report-deadline notice. Null for the picker.
    report: { type: Object, default: null },
    // How the post shows fireteams and who may change it (`SectionFireteams::options()` on the server). Null for the picker.
    fireteams: { type: Object, default: null },
    // The section's approved airframes or vehicles and who may pick (`SectionAirframes::rollcallProps()`, 17DEC26). Null
    // when no unit up the chain keeps a list, or for the picker.
    airframes: { type: Object, default: null },
    // The live Signed RC and Attended SP image addresses a template prints as `{{rc_image}}` and `{{sp_image}}` (#641).
    resultImages: { type: Object, default: null },
    // The week's training topic (#703): `{ subject, enforced, platoon, canEdit }`, the weekly report's training subject.
    training: { type: Object, default: null },
    // The topic of the section's last week that had one, `{ subject, week }`, which the Create step offers to reuse
    // (0.9.0). Null once this week's roll call is created, or with no topic in the last four weeks.
    lastTopic: { type: Object, default: null },
    // The section's chain of command up to its battalion, which a template prints as `{{coc}}`. Empty for the picker.
    chainOfCommand: { type: Array, default: () => [] },
    // The week's events on the 7Cav calendar for the section's game (#751, `Rollcall\WeekEvents`), which a template prints
    // as `{{events}}`: `{ state, game, items: [{ name, start, url }], readAt, lastReadFailed, frozen }`. Null for the picker.
    events: { type: Object, default: null },
    // The make-up finder (0.9.0, `Commands\Practices\MakeupPractices`): the other sections' practices this Cav week that
    // play the section's game, `{ state, game, week, servers, items }`, for whoever owes a make-up. Null for the picker.
    makeupPractices: { type: Object, default: null },
    // What a make-up marked by hand may stand for this week (#661, `Commands\Attendance\MakeupSources::choices()`):
    // `{ kinds: [{ kind, label, allowed, reason }], practices: [{ sectionId, designation }], events, game }`. Marking
    // Make-up complete asks for one before it saves. Null for the picker.
    makeupChoices: { type: Object, default: null },
    // Which roll call flow the week follows (#703): `{ version, created: { at, by } | null }`. Null for the picker.
    flow: { type: Object, default: null },
    // The section's report draft for the close step (#703): `{ notes, unaccounted, reasons }`. Null for the picker.
    reportDraft: { type: Object, default: null },
    // The week list's rail (Story 10.12): `[{ date, needs, current }]`, this week and the four before it. Only without a section.
    weekRail: { type: Array, default: () => [] },
    // Demo history is held in the portal (#115): the week list says its figures include it (11DEC26).
    demoHistory: { type: Boolean, default: false },
    // cavbot2 is configured (0.9.0): the signatures step offers "Message on Discord" beside the forum PM links.
    discord: { type: Boolean, default: false },
    // Epic 9.1: the last ping to sign per trooper and the troopers with no Discord linked, or null without CavBot.
    discordPings: { type: Object, default: null },
});

const page = usePage();

// The screen's working copy of the marks, and what they were when the page loaded (the review
// step lists the difference as this visit's changes). A reload that answers while one of the
// leader's marks is not saved yet keeps that mark on screen: it saves after the server read the page.
const rows = ref([]);
const baseline = ref(new Map());
// While the marks are read again after a history restore (below), the baseline the page opened with: the marks the
// server answers then include this visit's own changes, which must not become the new "before".
let keptBaseline = null;
watch(
    () => props.troopers,
    (troopers) => {
        const shown = new Map(rows.value.map((trooper) => [trooper.id, trooper]));
        // A class or FTX the servers saw is only offered as a make-up of a kind the section counts: the save refuses any other.
        const counted = props.makeupChoices ? new Set((props.makeupChoices.kinds ?? []).filter((item) => item.allowed).map((item) => item.kind)) : null;
        rows.value = troopers.map((trooper) => {
            const row = { ...trooper };
            if (counted && row.classesSeen?.length) row.classesSeen = row.classesSeen.filter((item) => counted.has(item.kind ?? 'class'));
            const mine = shown.get(trooper.id);
            if (mine && autosave?.isPending(trooper.id, 'status')) Object.assign(row, { status: mine.status, source: mine.source, makeupSource: mine.makeupSource ?? null });
            if (mine && autosave?.isPending(trooper.id, 'rollcall')) row.rollcall = mine.rollcall;

            return row;
        });
        baseline.value = new Map(
            troopers.map((trooper) => [trooper.id, keptBaseline?.get(trooper.id) ?? { rollcall: trooper.rollcall, status: trooper.status, source: trooper.source, makeupSource: trooper.makeupSource ?? null }]),
        );
    },
    { immediate: true },
);

// The section in the order its post lists it (the owner's order, 2026-10-16): SL, ASL, fireteam leaders when shown,
// then everyone by rank. Every list on the screen follows it.
const fireteams = ref(props.fireteams);
watch(() => props.fireteams, (value) => (fireteams.value = value));
const orderedRows = computed(() => orderTroopers(rows.value, fireteams.value ?? {}));

// A fireteam change was saved: take the roles, fireteam letters and options the server now holds. Without the letters
// a new FTL would have none on screen and the post would hand out the free ones by rank until the page reloaded. A
// post already on the forum lists the old order, so it needs reposting when the BBCode changed.
function onFireteams({ fireteams: options, troopers }) {
    const before = bbcode.value;
    const byId = new Map(troopers.map((trooper) => [trooper.id, trooper]));
    for (const row of rows.value) {
        const saved = byId.get(row.id);
        if (saved) Object.assign(row, {
                role: saved.role,
                leadsFireteam: saved.leadsFireteam,
                fireteam: saved.fireteam ?? null,
                fireteamLeaderId: saved.fireteamLeaderId,
            });
        // In a section that flies (17DEC26), the trooper's flight seat as the server now holds it.
        if (saved && 'flight' in saved) Object.assign(row, { flight: saved.flight, seat: saved.seat });
    }
    fireteams.value = options;
    if (posted.value && bbcode.value !== before) editedSincePost.value = true;
}

// An airframe or vehicle was picked (17DEC26): take the pick the server now holds. A post already on the forum shows the
// old one, so it needs reposting when the BBCode changed.
function onAirframe({ trooperId, airframe }) {
    const before = bbcode.value;
    const row = rows.value.find((trooper) => trooper.id === trooperId);
    if (row) row.airframe = airframe ?? null;
    if (posted.value && bbcode.value !== before) editedSincePost.value = true;
}

// The players still waiting for a trooper: leaves the list as the leader links or dismisses them.
const unmatchedPlayers = ref(props.unmatched);
// Players linked from the drawer since the page loaded, kept there greyed out with an Undo: `{ player, trooperId,
// trooperName, replaced, clearMark, restoreMissed }`. A reload drops them, as the link is then simply made.
const linkedPlayers = ref([]);
watch(
    () => props.unmatched,
    (unmatched) => {
        unmatchedPlayers.value = unmatched;
        linkedPlayers.value = [];
    },
);
// The capture line counts the players linked from the drawer since the page loaded as matched, so it follows the
// links without a reload; an Undo takes one off again (review findings).
const captureLine = computed(() => (props.capture ? { ...props.capture, matched: Math.min(props.capture.seen ?? Infinity, (props.capture.matched ?? 0) + linkedPlayers.value.length) } : null));
const showUnmatched = computed(() => Boolean(props.capture) && unmatchedPlayers.value.length > 0);
// How many are left, for the stepper and the review step (#176): a leader on any step sees that someone who was
// online is not accounted for yet. It follows the drawer, so it drops as each player is linked or dismissed.
const unlinkedCount = computed(() => (showUnmatched.value ? unmatchedPlayers.value.length : 0));
// The players dismissed for this practice (#176): the drawer stays while any are, so a dismissal can be undone
// after the toast is gone, even once nobody is left to link.
const dismissedPlayers = ref(props.dismissed);
watch(() => props.dismissed, (dismissed) => (dismissedPlayers.value = dismissed));
// The footer link that opens the full list in a flyout (Story 10.13).
const unmatchedOpen = ref(false);
const unmatchedLinkLabel = computed(() => {
    const n = unmatchedPlayers.value.length;
    if (n) return `${n} ${n === 1 ? 'player' : 'players'} on the server ${n === 1 ? 'matches' : 'match'} nobody`;

    return 'Players on the server';
});
// The legend under the rows (Story 10.13, as picked): a captured practice with a trooper the server cannot see.
const captureNote = computed(() => Boolean(props.capture) && rows.value.some((t) => t.missingGame && t.missingGameAutomatic !== false));
const showDrawer = computed(
    () =>
        Boolean(props.capture) &&
        (unmatchedPlayers.value.length > 0 || dismissedPlayers.value.length > 0 || linkedPlayers.value.length > 0 || props.departed.length > 0),
);

const liveAtRisk = ref(props.atRisk);
watch(() => props.atRisk, (atRisk) => (liveAtRisk.value = atRisk));
const liveMakeupOwed = ref(props.makeupOwed);
watch(() => props.makeupOwed, (owed) => (liveMakeupOwed.value = owed));

// A view-as preview (Story 1.13) and a staff grant are read-only: the server refuses every write
// then, so the screen says so up front instead of letting saves fail. So is a week before the week floor.
const viewAs = computed(() => page.props.viewAs ?? null);
// Whether Settings, Templates is open to the viewer, for the note under the regiment default: never in a preview.
const canEditTemplates = computed(() => !viewAs.value && (page.props.canManageTemplates === true || page.props.auth?.user?.is_admin === true));
// Why nothing here may be written at all, posting included: a preview, a staff grant, or a week
// before the week floor. A sent report's lock is separate below, since it leaves posting open.
const previewReason = computed(() => {
    if (viewAs.value) return `Read-only while viewing as ${viewAs.value.label}`;
    if (!props.canWrite) return 'Read-only: a staff grant lets you view this section, not mark it';
    return props.week.beforeFloor ? 'Read-only, this week is too far back to change' : null;
});

const LOCKED_MESSAGE = 'The report for this week has been sent, so its roll call is locked.';

const autosave = props.section
    ? useRollcallAutosave({
          url: `/rollcall/${props.section.id}`,
          week: props.week.date,
          onSaved: (data) => {
              liveAtRisk.value = data.atRisk ?? liveAtRisk.value;
              liveMakeupOwed.value = data.makeupOwed ?? liveMakeupOwed.value;
              // A hand edit of a mark clears an earlier confirmation on the server (7.8).
              if ('confirmation' in data) confirmation.value = data.confirmation;
          },
          // A leave synced after the page loaded: the server refused their practice mark (3.4). The row
          // takes back what it held and locks, as it would have on load; its signature still saves.
          onLeave: (ids) => {
              for (const id of ids) {
                  const row = rows.value.find((t) => t.id === id);
                  const was = baseline.value.get(id);
                  if (!row) continue;
                  if (was) Object.assign(row, { status: was.status, source: was.source });
                  row.loa ??= { state: 'covered', fromSave: true };
              }
          },
          // Moved out of the section since the page loaded: their marks were not saved, so the row takes back what it
          // held, and the counts and the forum post do not show a mark the server never recorded.
          onRejected: (ids) => {
              for (const id of ids) {
                  const row = rows.value.find((t) => t.id === id);
                  const was = baseline.value.get(id);
                  if (row && was) Object.assign(row, was);
              }
          },
          // A make-up the server would not take (#661): the row takes back what it held, and the leader reads why.
          onMakeupRefused: ({ ids, message }) => {
              for (const id of ids) {
                  const row = rows.value.find((t) => t.id === id);
                  const was = baseline.value.get(id);
                  if (row && was) Object.assign(row, { status: was.status, source: was.source, makeupSource: was.makeupSource ?? null });
              }
              toast.error('Make-up not saved', { description: message });
          },
          // The report was sent while this screen was open: reload the frozen marks, and `locked`.
          onLocked: () => router.reload(),
          nameOf: (id) => displayName(rows.value.find((t) => t.id === id) ?? { cavId: id }),
      })
    : null;

// A week whose report has been sent is locked (AD-12), read-only the same way as a preview: the
// server refuses every save for it. Known from the page load, or from a save refused because the
// report was sent since. Copying the forum post stays possible; marking it posted is refused too.
const weekLocked = computed(() => props.locked || Boolean(autosave?.locked.value));
const lockedReason = computed(() => (weekLocked.value ? (autosave?.lockedMessage.value ?? LOCKED_MESSAGE) : null));
const editable = computed(() => !previewReason.value && !weekLocked.value);

// The report-deadline notice: not for next week, whose report is a week off. Its Open report link is left out when the
// page is not editable (a preview or a locked week).
const deadline = useReportDeadline(() => (props.report && !props.report.notDue && !props.week.upcoming ? props.report.due : null), {
    sent: () => !!props.report?.sent,
    overdueUntil: () => props.report?.overdueUntil ?? null,
});
const readOnlyReason = computed(() => previewReason.value ?? lockedReason.value);

// The row's `makeupSource` for a make-up just picked, until the page next reads it from the server.
function pendingSource(basis) {
    const choices = props.makeupChoices ?? {};
    // A platoon FTX is sent as `ftx_id` and listed as `ftx:{id}`.
    const eventId = basis.ftx_id ? `ftx:${basis.ftx_id}` : basis.event_id;
    const event = (choices.events ?? []).find((item) => item.id === eventId);
    const section = (choices.practices ?? []).find((item) => item.sectionId === basis.section_id);
    const kindLabel = (choices.kinds ?? []).find((item) => item.kind === basis.kind)?.label ?? 'Make-up';
    const label = basis.kind === 'sp' ? `Practice at ${section?.designation ?? 'another section'}` : basis.kind === 'server_hour' ? `Server hour: ${basis.note}` : `${kindLabel}: ${event?.name ?? basis.note ?? ''}`;

    return { kind: basis.kind, label, url: event?.url ?? null, note: null, confirmed: basis.confirmed ?? null, link: basis.link ?? null };
}

// Marking Make-up complete by hand asks what it was first (#661): the mark waits for the dialog, and cancelling leaves
// the trooper as they were.
const makeupAsk = ref({ open: false, trooper: null, options: {}, preset: null });

function askMakeup(trooper, options = {}, preset = null) {
    makeupAsk.value = { open: true, trooper, options, preset };
}

// "Accept make-up" on an S7 class the servers saw them at (#891): the dialog opens on that class, and still asks how
// the leader confirmed it with S7. On a platoon FTX (13DEC26, `ftx:{id}`) it opens on that FTX.
function acceptClass(trooper, eventId) {
    if (!editable.value || isLocked(trooper)) return;
    const kind = String(eventId).startsWith('ftx:') ? 'ftx' : 'class';
    askMakeup(trooper, {}, { kind, event_id: eventId });
}

function confirmMakeup(basis) {
    const { trooper, options } = makeupAsk.value;
    if (trooper) set(trooper, 'practice', 'makeup', { ...options, makeup: basis });
}

function set(trooper, kind, value, options = {}) {
    if (!editable.value || isLocked(trooper)) return;
    const field = kind === 'signature' ? 'rollcall' : 'status';
    if (field === 'status' && value === 'makeup' && !options.makeup) {
        askMakeup(trooper, options);
        return;
    }
    if (trooper[field] === value && !options.makeup) return;

    trooper[field] = value;
    edits++;
    // A signature set by hand is the leader's: the thread's replies never overwrite it.
    if (field === 'rollcall') trooper.rollcallSource = 'manual';
    if (field === 'status') {
        trooper.source = 'manual';
        // What the make-up stands for, shown on the row until the save answers (#661).
        trooper.makeupSource = value === 'makeup' && options.makeup ? { ...pendingSource(options.makeup), evidence: null, auto: false } : null;
        practiceEdits.set(trooper.id, (practiceEdits.get(trooper.id) ?? 0) + 1);
    }
    if (posted.value) editedSincePost.value = true;
    autosave.queue(trooper.id, field, value, options);
}

// Count this week / Excuse again on an automatically excused week (13DEC26): one audited write per click, not part of
// the marks' autosave. The server answers the trooper's `excused` and `autoExcused` as the page reads them, so the
// cards, the counts and the forum post follow; a post already made then needs editing.
const excusing = ref(new Set());

async function countWeek(trooper, count) {
    if (!editable.value || excusing.value.has(trooper.id)) return;
    excusing.value = new Set([...excusing.value, trooper.id]);
    try {
        const result = await postJson(`/rollcall/${props.section.id}/excused`, { week: props.week.date, trooper_id: trooper.id, count }).catch(unreachable);
        if (!result.ok) {
            toast.error(count ? 'Could not count this week' : 'Could not excuse this week again', { description: messageFor(result) });
            // The report was sent since the page loaded: show the week as the server now has it.
            if (result.status === 409 && result.data?.locked) router.reload();
            return;
        }
        trooper.excused = result.data.excused;
        trooper.autoExcused = result.data.autoExcused;
        if (posted.value) editedSincePost.value = true;
    } finally {
        const next = new Set(excusing.value);
        next.delete(trooper.id);
        excusing.value = next;
    }
}

// "Mark all present", "Mark the rest missed" and "use last week's marks" set many rows at once. Their saves are held for
// the undo window, because a saved practice mark cannot be cleared again (3.3).
const UNDO_MS = 6000;

// Undo toasts still open; marking posted saves their held changes early, so it closes them.
const undoToasts = new Set();

// Save the held changes now and close their Undo toasts: once a change is saved, Undo could only
// answer "already saved". Marking posted and confirming need the marks on the server first, and
// moving to another step commits them too: an Undo is for the step it was made on, and a hold must
// not outlive it (the step change keeps this screen, but browser Back to a step rebuilds it).
function commitHeld() {
    for (const id of undoToasts) toast.dismiss(id);
    undoToasts.clear();

    return autosave.flush({ includeHeld: true });
}

function applyMany(entries, title) {
    // A make-up is never set in bulk: each one says what it was (#661).
    entries = entries.filter(({ value }) => value !== 'makeup');
    if (!entries.length) return;
    const before = entries.map(({ trooper, value }) => ({ trooper, value, status: trooper.status, source: trooper.source }));
    for (const { trooper, value } of entries) set(trooper, 'practice', value, { holdMs: UNDO_MS });

    const id = toast.success(title, {
        description: entries.map(({ trooper }) => displayName(trooper)).join(', '),
        duration: UNDO_MS,
        action: {
            label: 'Undo',
            onClick: () => {
                // Only rows still holding the bulk value: a mark changed by hand since then stays.
                // A change already saved stays: a saved practice mark cannot be cleared again.
                const held = before.filter(({ trooper, value }) => trooper.status === value);
                const cancelled = new Set(autosave.cancel(held.map(({ trooper }) => trooper.id), 'status'));
                for (const { trooper, status, source } of held) {
                    if (cancelled.has(trooper.id)) Object.assign(trooper, { status, source });
                }
                if (cancelled.size < held.length) {
                    toast.warning('Some marks were already saved', {
                        description: `${held.length - cancelled.size} could not be undone. Change them by hand if they are wrong.`,
                    });
                }
            },
        },
        onDismiss: () => undoToasts.delete(id),
        onAutoClose: () => undoToasts.delete(id),
    });
    undoToasts.add(id);
}

const sameUnmatched = (a, b) => a.platform === b.platform && a.platformId === b.platformId;

// Practice marks set on this screen, counted per trooper, and the count when each link was sent:
// a link answer must not overwrite a mark the leader set while it was in flight. `edits` counts
// every mark, for the same check on marking the rollcall posted.
let edits = 0;
const practiceEdits = new Map();
const editsAtLink = new Map();

// Before a link is sent, the marks waiting in the autosave go first, so the server's manual-wins
// pre-mark sees a mark the leader just set instead of racing it. Held marks (an open Undo) stay held.
function beforeLink(trooperId) {
    editsAtLink.set(trooperId, practiceEdits.get(trooperId) ?? 0);

    return autosave.flush();
}

// The server linked the player and pre-marked the trooper (a manual mark is kept, so the row takes
// what the server says it now holds), unless the leader's own mark is newer than that answer: still
// queued or held, or set while the link was in flight. That mark saves as manual and wins.
// A trooper from outside the section (0.9.0) is listed as a guest instead: nothing on this roll call changes, the Guests
// list is read again, and the toast says what became of their guest entry and make-up.
const OUTSIDE_MAKEUP = {
    marked: 'Listed as a guest. Their own roll call shows Make-up complete for this week.',
    kept: 'Listed as a guest. Their own roll call already had a mark for this week, so it stayed.',
    locked: 'Listed as a guest. Their own section\'s week is locked, so no make-up was recorded there.',
    pending: 'Listed as a guest. Their own roll call gets Make-up complete once this practice is over.',
    staff: 'Listed as a guest. HQ staff have no roll call of their own; the server read shows on their staff report.',
    none: 'Listed as a guest. They have no section roll call this week, so no make-up is needed.',
};

function reloadGuests() {
    router.reload({ only: ['guests'], preserveScroll: true, preserveState: true });
}

function onLinkedOutside({ player, trooper, trooperName, guest, makeup, guestAdded, notGuest, replaced, atRisk }) {
    unmatchedPlayers.value = unmatchedPlayers.value.filter((p) => !sameUnmatched(p, player));
    const name = trooperName ?? `trooper ${trooper.id}`;
    const entry = { player, trooperId: trooper.id, trooperName: name, replaced: replaced ?? null, clearMark: false, restoreMissed: false, removeGuest: Boolean(guestAdded), outside: true };
    linkedPlayers.value = [...linkedPlayers.value.filter((e) => !sameUnmatched(e.player, player)), entry];
    liveAtRisk.value = atRisk ?? liveAtRisk.value;
    if (guest) reloadGuests();
    const description = guest ? (guest.staffGuest ? OUTSIDE_MAKEUP.staff.replace('Listed as a guest', 'Listed as a staff guest') : (OUTSIDE_MAKEUP[makeup] ?? OUTSIDE_MAKEUP.marked)) : `Linked only. ${notGuest ?? ''}`.trim();
    const toastOf = guest ? toast.success : toast.warning;
    toastOf(`Linked ${player.playerName} to ${name}`, { description, action: { label: 'Undo', onClick: () => undoLink(entry) } });
}

function onLinked(result) {
    if (result.outside) {
        onLinkedOutside(result);

        return;
    }
    const { player, marked, trooper, before, replaced, atRisk } = result;
    unmatchedPlayers.value = unmatchedPlayers.value.filter((p) => !sameUnmatched(p, player));
    const row = rows.value.find((t) => t.id === trooper.id);
    const entry = {
        player,
        trooperId: trooper.id,
        trooperName: row ? displayName(row) : `trooper ${trooper.id}`,
        replaced: replaced ?? null,
        clearMark: Boolean(marked),
        restoreMissed: before?.status === 'missed' && before?.source === 'auto',
    };
    // The server has linked the ID, so the row's "no ID for this game" warning goes; an Undo puts it back (review findings).
    if (row?.missingGame && row.missingPlatform === player.platform) {
        entry.missing = { missingGame: row.missingGame, missingPlatform: row.missingPlatform };
        Object.assign(row, { missingGame: null, missingPlatform: null });
    }
    linkedPlayers.value = [...linkedPlayers.value.filter((e) => !sameUnmatched(e.player, player)), entry];
    const undo = { label: 'Undo', onClick: () => undoLink(entry) };
    const newerHere = autosave.isPending(trooper.id, 'status') || (practiceEdits.get(trooper.id) ?? 0) !== (editsAtLink.get(trooper.id) ?? 0);
    editsAtLink.delete(trooper.id);
    if (row && trooper.status && !newerHere) {
        Object.assign(row, { status: trooper.status, source: trooper.source });
        // A mark written after the forum post makes that post stale, as a hand edit does.
        if (marked && posted.value) editedSincePost.value = true;
    }
    liveAtRisk.value = atRisk ?? liveAtRisk.value;
    const name = row ? displayName(row) : `trooper ${trooper.id}`;
    if (newerHere) toast.success(`Linked ${player.playerName} to ${name}`, { description: 'The mark you just set stays.', action: undo });
    else if (marked) toast.success(`Linked ${player.playerName} to ${name}`, { description: 'Marked attended for this practice.', action: undo });
    else if (confirmation.value) toast.success(`Linked ${player.playerName} to ${name}`, { description: 'The practice is confirmed, so its marks were not changed.', action: undo });
    else toast.success(`Linked ${player.playerName} to ${name}`, { description: 'Their existing mark was kept.', action: undo });
}

// Undo a link made from the drawer, from its toast or its greyed-out row: the player is unmatched again, the trooper
// keeps the ID they had before, and the attended mark the link gave goes back unless someone changed it since.
// Resolves whether it worked; a refusal is said in a toast.
async function undoLink(entry) {
    if (!linkedPlayers.value.includes(entry)) return false;
    const result = await postJson(`/rollcall/${props.section.id}/unmatched/unlink`, {
        week: props.week.date,
        platform: entry.player.platform,
        platform_id: entry.player.platformId,
        trooper_id: entry.trooperId,
        replaced: entry.replaced,
        clear_mark: entry.clearMark,
        restore_missed: entry.restoreMissed,
        ...(entry.outside ? { remove_guest: entry.removeGuest } : {}),
    }).catch(unreachable);
    if (!result.ok) {
        toast.error(`Could not undo linking ${entry.player.playerName}`, { description: messageFor(result) });

        return false;
    }
    linkedPlayers.value = linkedPlayers.value.filter((e) => e !== entry);
    unmatchedPlayers.value = moveTo(unmatchedPlayers.value, entry.player);
    const { trooper, cleared, atRisk } = result.data ?? {};
    const row = rows.value.find((t) => t.id === entry.trooperId);
    if (row && entry.missing) Object.assign(row, entry.missing);
    if (row && trooper && cleared && !autosave.isPending(entry.trooperId, 'status')) {
        Object.assign(row, { status: trooper.status ?? null, source: trooper.source ?? null });
        if (posted.value) editedSincePost.value = true;
    }
    liveAtRisk.value = atRisk ?? liveAtRisk.value;
    if (entry.outside) {
        if (entry.removeGuest) reloadGuests();
        toast.success(`Unlinked ${entry.player.playerName}`, {
            description: entry.removeGuest ? `${entry.trooperName} is no longer listed as a guest here.` : `${entry.trooperName}'s ID was taken back.`,
        });

        return true;
    }
    toast.success(`Unlinked ${entry.player.playerName}`, {
        description: cleared ? `${entry.trooperName}'s attended mark was taken back.` : entry.clearMark ? `${entry.trooperName}'s mark was changed since, so it stays.` : `${entry.trooperName}'s mark is unchanged.`,
    });

    return true;
}

// Both lists are kept in the server's order, by name, so a player moved between them lands where a reload puts them.
const byName = (a, b) => a.playerName.localeCompare(b.playerName, undefined, { sensitivity: 'base' });
const moveTo = (list, player) => [...list.filter((p) => !sameUnmatched(p, player)), player].sort(byName);

function onDismissed(player) {
    unmatchedPlayers.value = unmatchedPlayers.value.filter((p) => !sameUnmatched(p, player));
    dismissedPlayers.value = moveTo(dismissedPlayers.value, player);
    toast.success(`Dismissed ${player.playerName}`, {
        description: 'They stay off the unmatched lists until linked to a trooper.',
        action: { label: 'Undo', onClick: () => restoreDismissed(player) },
    });
}

// Undo a dismissal (#176), from the toast or the drawer's "Dismissed" list: one audited save on the server, then the
// player is back on this practice's list. Resolves whether it worked; a refusal is said in a toast.
async function restoreDismissed(player) {
    const result = await postJson(`/rollcall/${props.section.id}/unmatched/restore`, {
        week: props.week.date,
        platform: player.platform,
        platform_id: player.platformId,
    }).catch(unreachable);
    if (!result.ok) {
        toast.error(`Could not undo dismissing ${player.playerName}`, { description: messageFor(result) });

        return false;
    }
    dismissedPlayers.value = dismissedPlayers.value.filter((p) => !sameUnmatched(p, player));
    unmatchedPlayers.value = moveTo(unmatchedPlayers.value, player);
    toast.success(`${player.playerName} is listed again`, { description: 'Link them to a trooper, or dismiss them again.' });

    return true;
}

// Not marked yet, an automatic Excused aside: "Mark all present" and "Mark the rest missed" leave an excused first week alone.
const unmarked = computed(() => rows.value.filter((t) => !isLocked(t) && practiceOf(t) === null));
// Leave and an Excused belong to their own week: last week's never carries over.
const prefillable = computed(() => unmarked.value.filter((t) => t.priorStatus && t.priorStatus !== 'loa' && t.priorStatus !== 'excused'));

function markAllPresent() {
    const entries = unmarked.value.map((trooper) => ({ trooper, value: 'present' }));
    applyMany(entries, `Marked ${entries.length} as attended`);
}

// Everyone still unmarked missed the practice: the same rows as "Mark all present" (LOA rows are
// locked and skipped), held for the same Undo window.
function markRestMissed() {
    if (!editable.value) return;
    const entries = unmarked.value.map((trooper) => ({ trooper, value: 'missed' }));
    applyMany(entries, `Marked ${entries.length} as not attended`);
}

function useLastWeek() {
    const entries = prefillable.value.map((trooper) => ({ trooper, value: trooper.priorStatus }));
    applyMany(entries, `Used last week's marks for ${entries.length}`);
}

// Keyboard (mockup aside): J / K or the arrows move between cards, the number keys set the focused card.
function onCardKeydown(event) {
    const face = event.target.closest?.('[data-card-face]');
    if (!face || event.target !== face || event.metaKey || event.ctrlKey || event.altKey) return;
    const faces = [...event.currentTarget.querySelectorAll('[data-card-face]')];
    const index = faces.indexOf(face);

    // Sign and mark lists both: the focused card's own list says which marks the number keys set.
    const kind = face.closest('[data-kind]')?.dataset.kind ?? (panel.value === 'signatures' ? 'signature' : 'practice');
    const mark = shortcutIndex(event, `rollcall.${kind}`);

    // The keys come from lib/shortcuts.js, which also feeds the `?` list and the keyboard card below.
    if (isShortcut(event, 'rollcall.next')) {
        event.preventDefault();
        faces[index + 1]?.focus();
    } else if (isShortcut(event, 'rollcall.previous')) {
        event.preventDefault();
        faces[index - 1]?.focus();
    } else if (mark >= 0) {
        const id = Number(face.closest('[data-trooper]').dataset.trooper);
        const option = optionsFor(kind)[mark];
        const trooper = rows.value.find((t) => t.id === id);
        if (!option || !trooper) return;
        event.preventDefault();
        // The event's list, kept for after the re-render (`currentTarget` is gone once the handler returns).
        const list = event.currentTarget;
        set(trooper, kind, option.value);
        // The card may have moved to another group; keep the focus on the same trooper. Under "Needs a look" a mark can
        // take the card off the list: the focus goes to the card that took its place (the next one), or the one before
        // it at the end, so J / K keep working instead of the focus dropping to the page. With no card left, the
        // step's heading takes it.
        nextTick(() => {
            const same = list.querySelector(`[data-trooper="${id}"] [data-card-face]`);
            if (same) return same.focus();
            const remaining = [...list.querySelectorAll('[data-card-face]')];
            const next = remaining[index] ?? remaining[index - 1] ?? remaining.at(-1);
            if (next) next.focus();
            else stepHeading.value?.focus();
        });
    }
}

// The number keys the keyboard card shows for this step: "1 to 5" for signatures, "1 to 4" for marks.
const markKeys = computed(() => displayKeys(SHORTCUTS[panel.value === 'signatures' ? 'rollcall.signature' : 'rollcall.practice']).map(keyLabel));

// What changed on this visit, for the review step.
const changes = computed(() =>
    orderedRows.value.flatMap((trooper) => {
        const was = baseline.value.get(trooper.id);
        if (!was) return [];
        const out = [];
        if (was.rollcall !== trooper.rollcall) {
            out.push({ key: `${trooper.id}-sig`, trooper, what: 'Signature', from: signatureLabel(was.rollcall), to: signatureLabel(trooper.rollcall) });
        }
        if (was.status !== trooper.status) {
            out.push({ key: `${trooper.id}-sp`, trooper, what: 'SP', from: practiceLabel(was.status), to: practiceLabel(trooper.status) });
        }

        return out;
    }),
);

// The section's template and its pick (#375). A pick is saved at once and answers with the template the section now
// resolves to, so the post follows it without a reload.
const currentTemplate = ref(props.template);
const templatePicker = ref(props.templatePicker);
watch(
    () => [props.template, props.templatePicker],
    () => {
        currentTemplate.value = props.template;
        templatePicker.value = props.templatePicker;
    },
);
const pickingTemplate = ref(false);
// Picking is not week data, so a sent week does not lock it; a preview and a read-only section do.
// The practice slot (#392): the server's answer after a change replaces the prop until the next load brings it again.
// A clock change where the platoon leader lives (16NOV26): the card asks them to keep or move the slot. Its answer
// brings the slot and the change as they now stand.
const clockChangeOverride = ref(undefined);
const clockChangeState = computed(() => (clockChangeOverride.value === undefined ? props.clockChange : clockChangeOverride.value));
watch(
    () => props.clockChange,
    () => (clockChangeOverride.value = undefined),
);
function onClockChangeConfirmed({ practiceSlot, clockChange }) {
    if (practiceSlot !== undefined) slotOverride.value = practiceSlot;
    clockChangeOverride.value = clockChange ?? null;
}

const slotOverride = ref(undefined);
const currentSlot = computed(() => (slotOverride.value === undefined ? props.practiceSlot : slotOverride.value));
watch(
    () => props.practiceSlot,
    () => (slotOverride.value = undefined),
);
// A sent week does not stop the weekly slot (a change then starts next week), only this week's move or cancel.
const slotDisabled = computed(() => previewReason.value);
const slotEditor = ref(null);
// Gone as soon as a slot is saved here, without waiting for the next load.
const slotMissing = computed(() => props.practiceSlotMissing && !currentSlot.value);
// Where each setup gap shows, so the page says it once (lib/setupGaps.js).
const gaps = computed(() => setupGapView(props.setupGaps, props.telemetry));
// The practice step's own telemetry notice, unless a setup gap says it at the top.
const telemetryNotice = computed(() => (props.telemetry && !gaps.value.coversTelemetry ? props.telemetry : null));

const templatePickDisabled = computed(() => previewReason.value ?? (props.canWrite ? null : 'Only the section and its command can pick its template'));

async function pickTemplate(id) {
    pickingTemplate.value = true;
    try {
        const result = await postJson(`/rollcall/${props.section.id}/template`, { template_id: id }).catch(unreachable);
        if (result.ok && result.data?.template) {
            currentTemplate.value = result.data.template;
            templatePicker.value = result.data.templatePicker;
            toast.success('Template changed', { description: `The post now uses ${result.data.template.name}.` });
        } else {
            toast.error('Could not change the template', { description: messageFor(result) });
        }
    } finally {
        pickingTemplate.value = false;
    }
}

// The week's training (#703): the topic the server answered with after a save replaces the prop until the next load.
// When practice starts this week: the slot or this week's own time, none when cancelled or without a slot.
const training = ref(props.training);
watch(
    () => props.training,
    (value) => onTraining(value),
);
const trainingStart = computed(() => (currentSlot.value?.week?.cancelled ? null : (currentSlot.value?.week?.start ?? null)));

// The forum post (3.10, 3.11): the section's template filled with the current marks, generated client-side and copied
// by the leader. The portal makes no outbound call on copy or on marking posted (AD-20).
const nicknameHref = computed(() => (props.section ? `/settings/org-structure?unit=${props.section.id}` : null));
const rawPost = computed(() =>
    props.section
        ? rollcallPost(currentTemplate.value, {
              section: props.section,
              week: props.week,
              troopers: rows.value,
              fireteams: fireteams.value ?? {},
              airframes: props.airframes,
              resultImages: props.resultImages ?? {},
              chainOfCommand: props.chainOfCommand,
              guests: props.guests,
              events: props.events?.state === 'listed' ? (props.events.items ?? []) : [],
              training: { date: trainingStart.value, topic: training.value?.subject ?? null },
          })
        : null,
);
const post = computed(() => {
    const out = rawPost.value;

    // No template applies because of a setup gap: the empty post area says it in the gap's words, with its code.
    return out?.state === 'none' && gaps.value.post ? { ...out, message: setupGapPostMessage(gaps.value.post) } : out;
});

// A post on the forum printed the old date or topic, so it needs reposting when the BBCode changed.
function onTraining(value) {
    const before = bbcode.value;
    training.value = value;
    nextTick(() => {
        if (posted.value && bbcode.value !== before) editedSincePost.value = true;
    });
}
function onSlot(slot) {
    const before = bbcode.value;
    slotOverride.value = slot;
    nextTick(() => {
        if (posted.value && bbcode.value !== before) editedSincePost.value = true;
    });
}
const bbcode = computed(() => (post.value?.state === 'ready' ? post.value.text : ''));
// The BBCode as the leader last copied it. "Copied" holds only while the post on screen is still that text: a mark or a
// fireteam changed since means what they paste, or already pasted, is out of date (`copyStale`).
const copiedText = ref(null);
const copied = computed(() => copiedText.value !== null && copiedText.value === bbcode.value);
const copyStale = computed(() => copiedText.value !== null && !copied.value);
const posting = ref(false);

// A copy that worked draws a check in place of the copy icon for a moment (motion system), beside the toast.
const { playing: copyPlaying, play: playCopied } = useMotion().moment(1400);

async function copyBbcode() {
    if (post.value?.state !== 'ready') return;

    // The text as it was clicked: a mark that lands while the clipboard is busy makes this copy stale, not current.
    const text = bbcode.value;
    const ok = await copyText(text, 'BBCode copied', {
        description: `Start this week's thread in the ${props.section.designation} roll call forum and paste it there.`,
        failed: 'Could not copy the BBCode',
        fallback: 'Open the BBCode tab and copy it by hand.',
    });
    if (ok) {
        copiedText.value = text;
        playCopied();
    }
}

// `clear` takes the recorded thread link away (a link to the wrong place, or to a thread since deleted); otherwise the
// link in the box replaces it, and an empty box keeps it.
async function markPosted({ clear = false } = {}) {
    posting.value = true;
    try {
        // The post on the forum was made from the marks on screen, so they must be saved first.
        if (!(await commitHeld())) {
            toast.error('Changes are not saved yet', { description: autosave.error.value ?? autosave.lockedMessage.value });

            return;
        }
        // A mark changed while this request is in flight saves after the post was stamped: stale.
        const editsBefore = edits;
        // Copied here, but the post changed since: the forum has the older text, so the stamp is not a current post.
        const staleCopy = copyStale.value;
        // The forum thread it went in (#703), when the leader gave one on the post step; none keeps the one on record.
        const thread = threadUrl.value.trim();
        const link = thread ? { thread_url: thread } : clear ? { clear_thread: true } : {};
        const result = await postJson(`/rollcall/${props.section.id}/posted`, { week: props.week.date, ...link }).catch(unreachable);
        if (result.ok && result.data?.posted) {
            posted.value = result.data.posted;
            editedSincePost.value = staleCopy || edits !== editsBefore;
            if (staleCopy) {
                toast.warning('Marked posted, but the copied BBCode is out of date', {
                    description: 'Marks changed after you copied it. Copy it again, update the roll call post on the forum, then mark it posted again.',
                });
            } else if (clear) {
                toast.success('Thread link removed', { description: `${props.section.designation}, week ${weekRange.value}` });
            } else {
                toast.success('Roll call marked posted', { description: `${props.section.designation}, week ${weekRange.value}` });
            }
        } else {
            toast.error('Could not mark the roll call posted', { description: messageFor(result) });
            // The report was sent since the page loaded: show the week as the server now has it.
            if (result.status === 409 && result.data?.locked) router.reload();
        }
    } finally {
        posting.value = false;
    }
}

// The roll call was created (#703): the server's flow, topic and practice slot replace the page's, and the leader goes
// on to post it.
function onCreated({ flow, training: saved, practiceSlot }) {
    flowState.value = flow;
    training.value = saved;
    slotOverride.value = practiceSlot;
    go(2);
}

// Unticking "I edited the forum post" after a misclick (#766): the server puts back the stamp the tick replaced, so a
// reload, and command, see the post as not edited again. Before the tick the post needed editing, or was never stamped.
async function unmarkEdited() {
    posting.value = true;
    try {
        const result = await postJson(`/rollcall/${props.section.id}/posted/undo`, { week: props.week.date }).catch(unreachable);
        if (result.ok) {
            posted.value = result.data?.posted ?? null;
            editedSincePost.value = posted.value !== null;
        } else {
            toast.error('Could not untick it', { description: messageFor(result) });
            if (result.status === 409 && result.data?.locked) router.reload();
        }
    } finally {
        posting.value = false;
    }
}

// "Mark as posted, continue" on the post step: the same stamp as "Mark roll call posted", then on to sign and mark.
// Once posted, a changed link is saved on its own (Save link), and an emptied box takes the link away (Remove link).
const threadLinkChanged = computed(() => Boolean(posted.value) && threadUrl.value.trim() !== (posted.value?.threadUrl ?? ''));
function saveThreadLink() {
    return markPosted({ clear: !threadUrl.value.trim() });
}

async function markPostedAndContinue() {
    const before = posted.value?.at ?? null;
    await markPosted();
    if (posted.value && posted.value.at !== before) go(3);
}

// "Send for review" (#703): the weekly report's own send dialog, on the report page (`?send=1`), so the notes, the
// unaccounted reasons and the make-up checks are asked exactly as there. The marks on screen are saved first, since the
// send freezes what the server holds; a save that fails keeps the leader here.
const sendingForReview = ref(false);
// A topic typed on the training card and not saved yet (#703): the send would freeze the old one.
const trainingDirty = ref(false);

// The report's notes and unaccounted reasons, written on the close step (#703): saved a moment after each change, one
// save at a time and in order (each sends what is on screen when it goes), on leaving the page, and before closing, as
// the report's own draft. A reload never puts older text back over what is not saved yet.
const reportDraft = ref(props.reportDraft ?? { notes: null, unaccounted: [], reasons: [] });
let notesTimer = null;
let notesDirty = false;
let notesInFlight = null;
const notesBusy = () => notesTimer !== null || notesDirty || notesInFlight !== null;
watch(
    () => props.reportDraft,
    (value) => {
        if (value && !notesBusy()) reportDraft.value = value;
    },
);
onBeforeUnmount(() => {
    if (notesTimer !== null || notesDirty) saveNotes({ keepalive: true });
});
function onDraft(value) {
    reportDraft.value = value;
    notesDirty = true;
    clearTimeout(notesTimer);
    notesTimer = setTimeout(() => saveNotes(), 800);
}
// Resolves whether everything typed so far is saved: waits for a save already on its way, then sends the latest.
function saveNotes({ keepalive = false } = {}) {
    clearTimeout(notesTimer);
    notesTimer = null;
    const send = async (previous) => {
        if (!notesDirty) return previous;
        notesDirty = false;
        const { notes, unaccounted } = reportDraft.value;
        const result = await postJson(`/rollcall/${props.section.id}/report-notes`, { week: props.week.date, notes: notes || null, unaccounted }, { keepalive }).catch(
            unreachable,
        );
        if (result.ok) return true;
        notesDirty = true;
        toast.error('Could not save the notes', { description: messageFor(result) });
        if (result.status === 409 && result.data?.locked) router.reload();

        return false;
    };
    const run = (notesInFlight ?? Promise.resolve(true)).then(send);
    notesInFlight = run;
    run.finally(() => {
        if (notesInFlight === run) notesInFlight = null;
    });

    return run;
}

async function sendForReview() {
    if (trainingDirty.value) {
        toast.warning('Save the training topic first', { description: 'The topic you typed is not saved, so the report would go without it.' });

        return;
    }
    sendingForReview.value = true;
    try {
        // Notes still waiting to save, or on their way, go first: the send dialog shows what the report holds. A reopened
        // report takes its notes on the report page, which the send opens, so there is nothing to save here (#1021).
        if (!props.report?.editing && notesBusy() && !(await saveNotes())) return;
        if (!(await commitHeld())) {
            toast.error('Changes are not saved yet', { description: autosave.error.value ?? autosave.lockedMessage.value });

            return;
        }
        router.visit(`${props.report.href}?send=1`);
    } finally {
        sendingForReview.value = false;
    }
}

// Capture review (7.8): where the marks came from and when (AD-20), and the leader's confirmation
// of them. Confirming is its own audited save, so held and pending marks are saved first.
const captureLabel = computed(() => (props.capture ? captureSourceLabel(props.capture.source) : null));
const capturedLabel = computed(() => (props.capture ? `${forumDateTime(props.capture.capturedAt)}Z` : null));
const confirmation = ref(props.practice?.confirmation ?? null);
const confirming = ref(false);
const confirmationLabel = computed(() =>
    confirmation.value ? `Confirmed ${forumDateTime(confirmation.value.at)}Z${confirmation.value.by ? ` by ${confirmation.value.by}` : ''}` : null,
);
// Held unless the leader said otherwise: a confirmation from before "not held" existed says held.
const confirmedHeld = computed(() => confirmation.value !== null && confirmation.value.held !== false);
// The practice counts once it is over (#634): confirming is refused before its hour ends. With no hour (no slot, or the
// week cancelled) it can be confirmed any time in the week.
const now = ref(Date.now());
let clock;
onMounted(() => (clock = setInterval(() => (now.value = Date.now()), 30000)));
onBeforeUnmount(() => clearInterval(clock));
const practiceEndsAt = computed(() => props.practice?.endsAt ?? null);
const practiceOver = computed(() => !practiceEndsAt.value || new Date(practiceEndsAt.value).getTime() <= now.value);
const notOverReason = computed(() => {
    if (practiceOver.value) return null;
    const at = new Date(practiceEndsAt.value);

    return `Confirm the practice once it ends, ${['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][at.getUTCDay()]} ${forumDateTime(at)}Z`;
});

async function confirmPractice(held = true) {
    confirming.value = true;
    try {
        if (!(await commitHeld())) {
            toast.error('Changes are not saved yet', { description: autosave.error.value ?? autosave.lockedMessage.value });

            return;
        }
        // The confirmation on screen goes along, so a leader who confirms just after another one
        // gets theirs back instead of a second stamp (7.8).
        const result = await postJson(`/rollcall/${props.section.id}/confirm`, {
            week: props.week.date,
            confirmedAt: confirmation.value?.at ?? null,
            held,
        }).catch(unreachable);
        if (result.ok && result.data?.confirmation) {
            confirmation.value = result.data.confirmation;
            toast.success(confirmedHeld.value ? 'Practice confirmed as held' : 'Practice confirmed as not held', {
                description: `${props.section.designation}, week ${weekRange.value}`,
            });
        } else {
            toast.error('Could not confirm the practice', { description: messageFor(result) });
            // The report was sent since the page loaded: show the week as the server now has it.
            if (result.status === 409 && result.data?.locked) router.reload();
        }
    } finally {
        confirming.value = false;
    }
}

// Why a practice has no server data (Story 7.9): the game server could not be read (with when, AD-20), or telemetry is
// not set up for the game. `detail` is `no_server` when no training server is selected for the game (#389), `impossible`
// when the game's attendance can never be read automatically, `internal_error` when the last capture broke on the
// portal's own error rather than a feed. Either way nothing was pre-filled and the leader marks by hand. Not dismissible:
// a failed capture shows until a capture succeeds; a game without capture shows until a server is set up (never, for
// `impossible`). The feed that is down is named by game and source (#176): "Hell Let Loose server
// (CRCON)", never a bare "server" that could read as nobody having been online.
const telemetryFailed = computed(() => props.telemetry?.state === 'failed');
const telemetryFeed = computed(() => (props.telemetry ? feedLabel(props.telemetry) : null));
const telemetryTried = computed(() => (props.telemetry?.lastAttemptAt ? `${forumDateTime(props.telemetry.lastAttemptAt)}Z` : null));

// "Try again" on the telemetry notice (7.9): queue a fresh capture, then poll the practice's state
// until the run reports back. The run is asynchronous, so a failure is said out loud when it arrives
// and a success reloads the page to show the pre-filled marks; the leader can mark by hand throughout.
const RETRY_POLL_MS = 2500;
const RETRY_POLLS = 24;
const retrying = ref(false);

// The poll belongs to this screen: leaving it (another week, another page) ends it at once, so it
// never reloads or toasts over whatever is shown next.
let left = false;
let leave;
const leaving = new Promise((resolve) => (leave = resolve));
onBeforeUnmount(() => {
    left = true;
    leave();
    // The autosave sends the held marks as the screen goes, so an Undo toast left open on the next
    // page could not take them back.
    for (const id of undoToasts) toast.dismiss(id);
    undoToasts.clear();
});

const pause = (ms) =>
    new Promise((resolve) => {
        const timer = setTimeout(resolve, ms);
        leaving.then(() => {
            clearTimeout(timer);
            resolve();
        });
    });
// A partial reload of this page: the autosave's leave guard lets it through (it is not leaving).
const refreshTelemetry = () =>
    Promise.race([
        new Promise((resolve) => router.reload({ only: ['telemetry', 'capture'], preserveState: true, preserveScroll: true, onFinish: resolve })),
        leaving,
    ]);

async function retryCapture() {
    retrying.value = true;
    try {
        const before = props.telemetry?.lastAttemptAt ?? null;
        const result = await postJson(`/rollcall/${props.section.id}/capture`, { week: props.week.date }).catch(unreachable);
        if (left) return;
        if (!result.ok) {
            toast.error('Could not retry the capture', { description: messageFor(result) });
            if (result.status === 409 && result.data?.locked) router.reload();

            return;
        }

        for (let poll = 0; poll < RETRY_POLLS; poll++) {
            await pause(RETRY_POLL_MS);
            if (left) return;
            await refreshTelemetry();
            if (left) return;

            if (props.capture) {
                // Marks were pre-filled on the server: save what is pending, then show them.
                const saved = await autosave.flush({ includeHeld: true });
                if (left) return;
                if (!saved) {
                    toast.error('Changes are not saved yet', { description: autosave.error.value ?? autosave.lockedMessage.value });

                    return;
                }
                toast.success(`Read ${captureLabel.value}`, { description: 'Marks were filled in. Check them, then confirm.' });
                router.reload({ preserveScroll: true });

                return;
            }
            if ((props.telemetry?.lastAttemptAt ?? null) !== before) {
                toast.error(`${feedLabel(props.telemetry)} still could not be read`, { description: 'Nothing was pre-filled. Mark attendance by hand.' });

                return;
            }
        }
        toast.warning('Still waiting for the game server', { description: 'The check is queued. Reload in a moment to see the result.' });
    } finally {
        retrying.value = false;
    }
}

const postedLabel = computed(() => (posted.value ? `${forumDateTime(posted.value.at)}Z` : null));

// `2255Z` of the last save, while that is what the save state reads.
const savedClock = computed(() => {
    if (!autosave || ['saving', 'error'].includes(autosave.state.value) || !autosave.savedAt.value) return null;

    return `${forumDateTime(autosave.savedAt.value).split(' ')[1]}Z`;
});

const saveLabel = computed(() => {
    if (!autosave) return null;
    if (autosave.state.value === 'saving') return 'Saving';
    if (autosave.state.value === 'error') return 'Not saved';
    if (savedClock.value) return `Saved ${savedClock.value}`;
    if (autosave.pendingCount.value) return 'Unsaved changes';

    return null;
});

// Rollcall posted to the forum (3.10): when and by whom, and whether marks changed since — then
// the post on the forum is stale and needs reposting.
const markedSince = (practice) =>
    Boolean(practice?.posted && practice.lastMarkedAt && new Date(practice.lastMarkedAt) > new Date(practice.posted.at));
const posted = ref(props.practice?.posted ?? null);
const editedSincePost = ref(markedSince(props.practice));
// A repost is only asked for while one can be made: a sent report locks the week, marking it posted again included, so
// a locked week reads as posted and points at Request edit on the report instead.
const repostNeeded = computed(() => editedSincePost.value && !weekLocked.value);
// The forum thread link typed on the post step (#703), filled from the one on record.
const threadUrl = ref(props.practice?.posted?.threadUrl ?? '');
watch(posted, (value) => {
    if (value?.threadUrl) threadUrl.value = value.threadUrl;
});

// A reload that keeps this screen (the capture retry's, or any preserve-state visit) brings a fresh
// `practice`: posted and confirmed are re-read from it, not kept from the first load. An edit seen
// here since the same post stays flagged even before its save reaches the server.
watch(
    () => props.practice,
    (practice) => {
        const samePost = Boolean(posted.value && practice?.posted && practice.posted.at === posted.value.at);
        editedSincePost.value = markedSince(practice) || (samePost && editedSincePost.value);
        posted.value = practice?.posted ?? null;
        confirmation.value = practice?.confirmation ?? null;
    },
);

const counts = computed(() => countsOf(rows.value));

// The week's flow (#703): a create answers with the flow as the server now holds it.
const flowState = ref(props.flow);
watch(
    () => props.flow,
    (value) => (flowState.value = value),
);
// The weekly cycle of the new flow; the three steps otherwise.
const cycle = computed(() => flowState.value?.version === 2);
const created = computed(() => Boolean(flowState.value?.created));
// Closed for review: the week's lock (AD-12), not the report's status, which stays sent while an edit reopens it.
const reportSent = computed(() => weekLocked.value);
const steps = computed(() =>
    cycle.value
        ? cycleStepsOf(rows.value, {
              created: created.value,
              postedAt: posted.value?.at ?? null,
              practiceAt: trainingStart.value,
              confirmed: Boolean(confirmation.value),
              sent: reportSent.value,
              unlinked: unlinkedCount.value,
          })
        : stepsOf(rows.value, posted.value && !repostNeeded.value ? posted.value.at : null, unlinkedCount.value),
);
// Where the cycle stands, for the badge beside the title (mockups 703-1 to 703-4).
const cycleState = computed(() => {
    if (!cycle.value) return null;
    if (reportSent.value) return 'Closed · sent for review';
    if (!created.value) return 'Not created yet';
    if (!posted.value) return 'Created · not posted';
    if (steps.value[2].state === 'done') return 'Ready to close';

    return 'Posted · open';
});

// The step is part of the URL (`?step=2`), so a step can be linked to and Back walks the steps.
// Without one the rollcall opens on the first step with work left. The rollcall thread closes on
// the week's last minute, so only the current week's signatures are still open. Worked out once on
// load: marking the last trooper of a step does not move the screen.
// Next week (`week.upcoming`) opens only to create and post: its roll call goes up early, the rest waits for the week.
const upcoming = computed(() => Boolean(props.week.upcoming));
const landing = !props.section
    ? 1
    : props.week.upcoming
      ? props.flow?.version === 2
          ? props.flow?.created
              ? 2
              : 1
          : 3
      : props.flow?.version === 2
      ? cycleLandingStep(props.troopers, { created: Boolean(props.flow.created), postedAt: props.practice?.posted?.at ?? null, sent: props.locked }, props.week.isCurrent)
      : landingStep(props.troopers, props.week.isCurrent);
const query = computed(() => new URL(page.url, 'http://portal.local').searchParams);
const step = computed(() => {
    // A week on the new flow has nothing to post, sign or mark before its roll call is created.
    if (cycle.value && !created.value && !reportSent.value) return 1;

    const requested = Number(query.value.get('step'));

    if (requested >= 1 && requested <= steps.value.length && !stepClosed(requested)) return requested;

    // A milpac jump (`?focus=`) needs the trooper's card on screen, and the review step has none: a week with no work
    // left opens on the practice step instead (sign and mark on the new flow).
    if (query.value.has('focus') && !upcoming.value) return cycle.value ? 3 : Math.min(landing, 2);

    return landing;
});
// What the step shows: the three steps' signatures, practice and review, or the cycle's create, post, sign (signatures
// and practice together) and close.
const panel = computed(() => (cycle.value ? ['create', 'post', 'sign', 'close'] : ['signatures', 'practice', 'review'])[step.value - 1]);
// The steps that list the trooper cards, and the ones with the practice marks (the unmatched players drawer goes there).
const markingCards = computed(() => ['signatures', 'practice', 'sign'].includes(panel.value));
const markingPractice = computed(() => panel.value === 'practice' || panel.value === 'sign');
// A step that cannot be opened yet: everything after create, until the roll call is created.
// Next week opens only what can be done before it starts: create and post on the cycle, review and post on the three steps.
const upcomingClosed = (n) => upcoming.value && (cycle.value ? n > 2 : n < 3);
const stepClosed = (n) => (cycle.value && !created.value && !reportSent.value && n > 1) || upcomingClosed(n);
const stepClosedTitle = (n) => (upcomingClosed(n) && (created.value || !cycle.value) ? 'Opens when the week starts' : 'Create the roll call first');
const stepHeading = ref(null);

// A trooper's milpac links here with `?focus=<trooper id>` ("Jump to rollcall"): the page opens on that trooper's card,
// scrolled into view, focused and outlined. It applies once, on arrival; moving to another step drops it. A trooper
// who is not on this section's roster this week has no card, and the page simply opens at the top.
const spotlight = ref(null);
function focusTrooper(id) {
    const card = document.querySelector(`[data-trooper="${id}"]`);
    if (!card) return;
    spotlight.value = id;
    card.scrollIntoView?.({ block: 'center' });
    card.querySelector('[data-card-face]')?.focus({ preventScroll: true });
}
onMounted(() => {
    const id = Number(query.value.get('focus'));
    if (Number.isInteger(id) && id > 0) nextTick(() => focusTrooper(id));
});

// Browser Back or Forward rebuilds this screen from the history entry, whose marks are the ones the step was first
// opened with: going back a step would show marks saved since as never made. Read them again from the server, once the
// screen that was just left has sent what it still held, and keep the opening marks as this visit's "before". It is a
// partial reload of what changes as the week is worked, so a mark set meanwhile neither trips the leave guard nor is
// overwritten (the rows keep a mark not saved yet).
const LIVE_PROPS = ['troopers', 'practice', 'atRisk', 'makeupOwed', 'weekStatus', 'fireteams', 'unmatched', 'dismissed', 'departed', 'capture', 'telemetry', 'locked', 'report', 'training', 'reportDraft'];
// Demo mode's made-up server read (Admins): the capture runs on the list typed, then the page reloads.
const fakeOpen = ref(false);
const faking = ref(false);
const fakeList = ref('');
async function fakeServerRead() {
    faking.value = true;
    try {
        const result = await postJson(`/rollcall/${props.section.id}/demo-server`, { week: props.week.date, list: fakeList.value }).catch(unreachable);
        if (!result.ok) {
            toast.error('Could not read the made-up list', { description: messageFor(result) });

            return;
        }
        fakeOpen.value = false;
        toast.success('Server read made up', { description: result.data.summary });
        router.reload();
    } finally {
        faking.value = false;
    }
}

// Demo mode's delete buttons (Admins): one record of this week, made during the demo, as if it never happened.
const DEMO_DELETES = {
    rollcall: {
        label: 'Delete this roll call',
        title: 'Delete this roll call?',
        body: 'The roll call goes with everything on it: marks, replies, guests and the make-ups they gave, and the report for the week if there is one.',
        done: 'Roll call deleted',
    },
    report: {
        label: "Delete this week's report",
        title: "Delete this week's report?",
        body: "The section's report for the week goes, and the roll call can change again. The roll call itself stays.",
        done: 'Report deleted',
    },
    'server-read': {
        label: 'Delete the made-up server read',
        title: 'Delete the made-up server read?',
        body: 'The automatic marks, the players it saw and the make-ups it gave go. Marks a leader made by hand stay.',
        done: 'Server read deleted',
    },
};
const demoDeleteItems = computed(() => {
    const can = props.practice?.replies?.demoDeletes;
    if (!can) return [];

    return [can.rollcall && 'rollcall', can.report && 'report', can.serverRead && 'server-read'].filter(Boolean);
});
const demoDeleting = ref(null);
const demoDeleteBusy = ref(false);
async function demoDelete() {
    const kind = demoDeleting.value;
    demoDeleteBusy.value = true;
    try {
        const result = await postJson(`/rollcall/${props.section.id}/demo-delete/${kind}`, { week: props.week.date }).catch(unreachable);
        if (!result.ok) {
            toast.error('Could not delete that', { description: messageFor(result) });

            return;
        }
        demoDeleting.value = null;
        toast.success(DEMO_DELETES[kind].done, { description: result.data.summary });
        router.reload();
    } finally {
        demoDeleteBusy.value = false;
    }
}

// "Read replies now" read the thread: show the signatures it set (a mark not saved yet stays, as on any reload).
function onRepliesRead(result) {
    if (result?.locked) return router.reload();
    router.reload({ only: LIVE_PROPS, preserveScroll: true });
}
// A save that never answers must not keep the marks stale for good: past a few seconds, read them anyway.
const LEFT_WAIT_MS = 3000;
onMounted(() => {
    if (!autosave || !takeHistoryRestore()) return;
    Promise.race([whenLeft(), pause(LEFT_WAIT_MS)]).then(() => {
        if (left) return;
        keptBaseline = baseline.value;
        router.reload({ only: LIVE_PROPS, onFinish: () => nextTick(() => (keptBaseline = null)) });
    });
});

// Moving to another step commits the marks held for Undo (see `commitHeld`): the save goes now, while
// this screen is still here to show whether it worked.
function go(n) {
    if (stepClosed(n)) return;
    if (autosave && n !== step.value) commitHeld();
    const params = new URLSearchParams(query.value);
    params.set('step', String(n));
    params.delete('focus');
    spotlight.value = null;
    router.push({ url: `${new URL(page.url, 'http://portal.local').pathname}?${params}`, preserveState: true, preserveScroll: true });
    nextTick(() => stepHeading.value?.focus());
}

// While last week's report is still due the bare URL may open that week, so every link names its week then, the
// running one included. Otherwise the running week needs none.
const bareWeek = computed(() => (props.week.reporting ?? props.week.current) === props.week.current);

function weekHref(date) {
    const params = date && (date !== props.week.current || !bareWeek.value) ? `?week=${date}` : '';

    return `/rollcall/${props.section.id}${params}`;
}

// The bare picker leaves the week out, so a section chosen there opens as the bare URL would.
const weekQuery = computed(() => (props.week.isCurrent && (bareWeek.value || !props.section) ? null : props.week.date));

// The picker itself, even for a leader the server would land on a section (`?pick`).
const pickerHref = computed(() => `/rollcall?pick=1${weekQuery.value ? `&week=${weekQuery.value}` : ''}`);
const weekRange = computed(() => weekLabel(props.week.start));

// Past weeks left unfinished are flagged on the arrow that leads to them, so none is forgotten.
const unfinished = computed(() => weeksNeedingWork(props.weekStatus, props.week.date));
function unfinishedLabel(weeks, direction) {
    if (!weeks.length) return null;
    const list = weeks.map((week) => `${weekLabel(week.date)} (${week.what})`).join(', ');

    return `${weeks.length} ${direction} ${weeks.length === 1 ? 'week needs' : 'weeks need'} work: ${list}`;
}
const earlierLabel = computed(() => unfinishedLabel(unfinished.value.earlier, 'earlier'));
const laterLabel = computed(() => unfinishedLabel(unfinished.value.later, 'later'));
const closesLabel = computed(() => {
    const at = new Date(props.week.closes);

    return `${['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][at.getUTCDay()]} ${forumDateTime(at)}Z`;
});
const syncedLabel = computed(() => (props.roster?.syncedAt ? `${forumDateTime(props.roster.syncedAt)}Z` : null));

// The page's title and its one line of context (Story 10.12, story match): the section in words with its platoon
// ("2nd Section, 1st Platoon"; the callsign is the tag beside it), then "Week of Sat 05DEC26 · practice Sun 06DEC26 19 00Z".
const sectionTitle = computed(() => {
    if (!props.section) return '';
    const name = props.section.name && props.section.name !== props.section.designation ? props.section.name : props.section.designation;

    return props.section.platoonName && props.section.platoonName !== name ? `${name}, ${props.section.platoonName}` : name;
});
const WEEKDAY = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const weekOf = computed(() => `Sat ${forumDate(props.week.start)}`);
const practiceLine = computed(() => {
    if (cycle.value && !created.value && !reportSent.value) return 'not created yet';
    if (currentSlot.value?.week?.cancelled) return 'no practice this week';
    if (!trainingStart.value) return null;
    const at = new Date(trainingStart.value);

    return `practice ${WEEKDAY[at.getUTCDay()]} ${forumDate(at)} ${zuluTime(at)}`;
});
// The week list (Story 10.12), for the same week: every section in scope and where its roll call stands.
const listHref = pickerHref;

// The week list's "New roll call" (Story 10.12 story match): the first section with no roll call for the week yet, by
// its button in the head or the N key.
const notCreated = computed(() => (props.section ? [] : props.sections.filter((s) => s.stage === 'not_created')));
const newRollcallHref = computed(() => {
    const first = notCreated.value[0];
    if (!first) return null;
    const named = props.week.date !== props.week.current || !bareWeek.value;

    return `/rollcall/${first.id}${named ? `?week=${props.week.date}` : ''}`;
});
function onListKeydown(event) {
    if (props.section || !newRollcallHref.value || event.defaultPrevented || isTypingTarget(event.target) || overlayOpen()) return;
    if (!isShortcut(event, 'rollcall.new')) return;
    event.preventDefault();
    router.visit(newRollcallHref.value);
}
onMounted(() => window.addEventListener('keydown', onListKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onListKeydown));

// Every page message goes in one stack, the most urgent showing (Story 10.12).
const missingGroups = computed(() => missingIdentityGroups(rows.value));
const missingPressing = computed(() => missingGroups.value.some((group) => group.automatic !== false));
const hasNotice = computed(() =>
    Boolean(
        autosave?.state.value === 'error' ||
            autosave?.rejectedMessage.value ||
            autosave?.onLeaveMessage.value ||
            slotMissing.value ||
            gaps.value.notices.length > 0 ||
            clockChangeState.value ||
            deadline.value ||
            (missingPressing.value && panel.value !== 'sign') ||
            previewReason.value ||
            lockedReason.value ||
            props.week.upcoming ||
            (!props.week.isCurrent && editable.value),
    ),
);

const pickerOpen = ref(false);
// A phone held upright, and a phone either way up: the head folds down there so the steps start on the first
// screen. Upright, the actions share the week's line and take short labels; either way up, the training card waits for
// Review and post, where the post uses it (the head's line already names the practice day). Desktop is unchanged.
const phone = useMediaQuery('(max-width: 639px)');
const compact = useMediaQuery('(max-width: 639px), (max-height: 500px) and (max-width: 1023px)');
// The head keeps one meta line, as the story does (Story 10.12 review findings): the close time, the roster sync, the
// practice slot and the practice confirmation fold under Details, opened from the More menu. On the three-step flow
// the fold opens on its own when it holds something to do: no practice slot, or a practice that is over and not
// confirmed yet. The guided flow asks for the confirmation on its Close step instead (Story 10.12 story match). It
// never closes on its own.
const detailsOpen = ref(false);
// Opened by the page rather than by the reader: on a phone the fold then shows only what is asked of them.
const detailsAuto = ref(false);
// The slot editor lives in the fold, so anything that opens it opens the fold first.
function editSlot() {
    detailsOpen.value = true;
    nextTick(() => slotEditor.value?.startEditing());
}
function toggleDetails() {
    detailsOpen.value = !detailsOpen.value;
    detailsAuto.value = false;
}
// On a phone a missing slot does not open the fold: the critical notice above it already asks for the slot.
const confirmWanted = computed(() => Boolean(rows.value.length && !upcoming.value && !confirmation.value && practiceOver.value && editable.value));
const detailsWanted = computed(() => !cycle.value && Boolean((slotMissing.value && !compact.value) || confirmWanted.value));
watch(
    detailsWanted,
    (wanted) => {
        if (!wanted || detailsOpen.value) return;
        detailsOpen.value = true;
        detailsAuto.value = true;
    },
    { immediate: true },
);
const practiceFilter = ref('all');
// The Sign and mark step's folds and its More menu's toggle (Story 10.12 story match): the unmatched players' panel,
// the guests, the counts and keys, and each row's recent weeks.
const guestsOpen = ref(false);
const countsOpen = ref(false);
const showHistory = ref(false);
const signatureView = computed(() => signatureGroups(orderedRows.value));
// Replies on the thread whose answer the reader did not recognise: listed on the signatures step for the leader to read.
const unreadReplies = computed(() => unrecognisedReplies(orderedRows.value.filter((t) => !isLocked(t) && t.rollcall === 'unsigned')));
const practiceView = computed(() => practiceGroups(orderedRows.value, practiceFilter.value === 'open'));

// When the last trooper not on LOA is marked Attended, a wave runs down the practice list (`.attended-wave`, app.css):
// each card's place in it, by the order shown, for a moment. Only on the change to all attended, never on load.
const waving = ref(false);
const allAttended = computed(() => {
    const open = rows.value.filter((t) => !isLocked(t));
    return open.length > 0 && open.every((t) => practiceOf(t) === 'present');
});
let waveTimer = null;
watch(allAttended, (now, before) => {
    if (!now || before !== false) return;
    window.clearTimeout(waveTimer);
    waving.value = true;
    waveTimer = window.setTimeout(() => (waving.value = false), 3200);
});
onBeforeUnmount(() => window.clearTimeout(waveTimer));
const waveOrder = computed(() => {
    if (!waving.value) return new Map();
    const shown = practiceView.value.flatMap((group) => group.troopers).filter((t) => !isLocked(t));
    return new Map(shown.map((t, i) => [t.id, i]));
});
// The Sign and mark step (Story 10.12): how many still need a choice, said in the heading and beside Next.
const openChoices = computed(() => rows.value.filter(needsChoice).length);
// Sign and mark's two moments (motion system, as picked 11DEC26 in Storybook, Rework/Animations/Roll call): the last
// trooper not on leave marked Attended brings a check badge that gathers and springs out with sparks, the heading
// rises and each Attended glints down the list (Everyone attended C); the last choice made pulses Next and brings
// "Ready to close" up beside it (Every choice made A). Each plays on the press that does it, never on opening the step.
const { moment, onTurnsTrue } = useMotion();
const { playing: allPlaying, play: playAll } = moment(2400);
const { playing: donePlaying, play: playDone } = moment(2400);
const allChosen = computed(() => rows.value.length > 0 && openChoices.value === 0);
onTurnsTrue(allAttended, playAll);
onTurnsTrue(allChosen, playDone);
const signHeading = computed(() => {
    if (openChoices.value) return `${openChoices.value} ${openChoices.value === 1 ? 'trooper still needs' : 'troopers still need'} a choice`;
    if (allAttended.value) return `All ${rows.value.filter((t) => !isLocked(t)).length} attended at SP`;

    return 'Everyone has a signing and an SP mark';
});
// Where the pre-filled values came from: the thread's replies, and the game server or last week for SP.
const signIntro = computed(() => {
    // The server could not be read or is not set up (Story 10.13): say SP is chosen by hand this week.
    if (!props.capture && props.telemetry) return 'Signings come from the thread. Choose every SP mark by hand this week.';
    const prefilled = Boolean(props.capture) || props.priorWeekMarked || rows.value.some((t) => !isLocked(t) && (t.rollcall ?? 'unsigned') !== 'unsigned');
    if (!prefilled) return 'Nothing was pre-filled: no marks last week, no replies read yet, and the server saw nobody. Choose a signing and an SP mark for each trooper.';
    // Read from the server (Story 10.13, as picked): the source and the time are on the capture line below.
    if (props.capture) return 'Signings come from the thread and SP from the server. Change any that are wrong.';
    const sp = props.priorWeekMarked ? "SP is yours to set; last week's marks show as a suggestion" : 'SP is yours to set';

    return `Each trooper needs a roll call signing and an attendance at SP. Signings are read from the replies in the thread every hour and ${sp}; change any that are wrong.`;
});

// What "Needs a look" lists: not marked, not attended, or still owing a make-up.
const openCount = computed(() => practiceGroups(rows.value, true).reduce((sum, group) => sum + group.troopers.length, 0));
// Who owes a make-up (2026-10-30): earlier weeks from the server, this week read live from the cards.
const makeupOwed = computed(() => makeupOwedList(orderedRows.value, liveMakeupOwed.value, props.week.date));
// "PM the unsigned" (0.9.0): forum PM links to everyone still unsigned while the week's signatures are open, and to
// everyone who owes a make-up, on the signatures step; "Message on Discord" beside them only with cavbot2 configured.
const unsignedCount = computed(() => (props.week.isCurrent ? unsignedTroopers(orderedRows.value).length : 0));
const unsignedGroup = computed(() => unsignedPm(page.props.forum?.baseUrl, orderedRows.value, props.week.date, posted.value?.threadUrl));
const makeupGroup = computed(() => makeupGroupPm(page.props.forum?.baseUrl, makeupOwed.value, posted.value?.threadUrl));
const discordOffered = computed(() => props.discord && !previewReason.value);
</script>

<template>
    <Head :title="section ? `Roll call ${section.designation} · 7Cav Leadership Portal` : 'Roll call · 7Cav Leadership Portal'" />

    <!-- No section chosen: the week list (Story 10.12), every section in scope and where its week stands. -->
    <div v-if="!section">
        <PageHeader title="Roll call">
            <template #meta>
                <span data-testid="list-week">{{ weekRange }}</span> · threads close {{ closesLabel }}
            </template>
            <!-- As the story: the one action, with its key. The week arrows gave way to the rail of weeks beside the list. -->
            <template v-if="notCreated.length" #actions>
                <Button variant="primary" as-child>
                    <Link :href="newRollcallHref" :title="`${notCreated.length} ${notCreated.length === 1 ? 'section has' : 'sections have'} no roll call this week yet`" data-testid="new-rollcall">
                        <PhPlus />New roll call<Kbd class="ml-1 border-primary-foreground/20 bg-transparent text-primary-foreground/70">{{ keyLabel(SHORTCUTS['rollcall.new'].keys[0]) }}</Kbd>
                    </Link>
                </Button>
            </template>
            <template v-if="demoHistory" #notice><DemoHistoryNotice /></template>
        </PageHeader>
        <WeekList :sections="sections" :week="week" :rail="weekRail" />
    </div>

    <div v-else class="mx-auto max-w-[1240px]">
        <!-- Page head (Story 10.12, story match): the section in words, its callsign as a small tag, the week and its practice
             in one line, and Switch section. The week arrows, the stage, the slot, the confirmation and the week's details
             sit in the More menu and the Details fold under the head. -->
        <PageHeader :title="sectionTitle" meta-actions>
            <template #title-suffix>
                <span class="ml-2 align-middle font-mono text-compact font-normal text-muted-foreground" data-testid="section-designation">{{ section.designation }}</span>
            </template>
            <template #meta>
                <span data-testid="week-heading">Week of {{ weekOf }}</span><template v-if="practiceLine"> · <span data-testid="practice-line">{{ practiceLine }}</span></template>
            </template>
            <template #actions>
                <span role="status" aria-live="polite" class="inline-flex items-center gap-1.5 text-compact text-muted-foreground" data-testid="save-state">
                    <template v-if="saveLabel">
                        <PhCircleNotch v-if="autosave.state.value === 'saving'" class="size-4 animate-spin" aria-hidden="true" />
                        <PhCloudSlash v-else-if="autosave.state.value === 'error'" class="size-4 text-destructive" aria-hidden="true" />
                        <PhCloudCheck v-else-if="autosave.state.value === 'saved'" class="size-4 text-success" aria-hidden="true" />
                        <span :class="phone && 'sr-only'">
                            <template v-if="savedClock">Saved <TimeAgo :at="autosave.savedAt.value" quiet>{{ savedClock }}</TimeAgo></template>
                            <template v-else>{{ saveLabel }}</template>
                        </span>
                    </template>
                </span>
                <Button variant="ghost" size="sm" :aria-label="phone ? 'Switch section' : undefined" data-testid="switch-section" @click="pickerOpen = true">
                    {{ phone ? 'Switch' : 'Switch section' }}<PhCaretDown class="text-muted-foreground" />
                </Button>
                <MoreMenu label="More for this roll call" testid="rollcall-more">
                    <template #default="{ item }">
                        <p v-if="cycleState" class="px-2 pt-1 pb-1.5 text-caption text-muted-foreground" data-testid="cycle-state">{{ cycleState }}</p>
                        <Link :href="weekHref(week.previous)" :class="item" :aria-label="earlierLabel ? `Previous week. ${earlierLabel}` : 'Previous week'" :title="earlierLabel ?? undefined" data-testid="previous-week" preserve-scroll>
                            <PhCaretLeft class="size-4 text-muted-foreground" aria-hidden="true" />Previous week<span v-if="earlierLabel" class="ml-auto size-1.5 rounded-full bg-warning" aria-hidden="true" data-testid="earlier-weeks-flag" />
                        </Link>
                        <Link v-if="week.next" :href="weekHref(week.next)" :class="item" :aria-label="laterLabel ? `Next week. ${laterLabel}` : 'Next week'" :title="laterLabel ?? undefined" data-testid="next-week" preserve-scroll>
                            <PhCaretRight class="size-4 text-muted-foreground" aria-hidden="true" />Next week<span v-if="laterLabel" class="ml-auto size-1.5 rounded-full bg-warning" aria-hidden="true" data-testid="later-weeks-flag" />
                        </Link>
                        <Link v-if="!week.isCurrent" :href="weekHref(week.current)" :class="item" data-testid="go-to-this-week">This week</Link>
                        <template v-if="rows.length && !upcoming">
                            <div class="-mx-1 my-1 h-px bg-border" aria-hidden="true" />
                            <button
                                v-if="!confirmation || !confirmedHeld"
                                type="button"
                                :class="item"
                                :disabled="!editable || confirming || !practiceOver"
                                :title="readOnlyReason ?? notOverReason ?? confirmationLabel ?? undefined"
                                data-testid="menu-confirm-practice"
                                @click="confirmPractice(true)"
                            >
                                <PhCheck class="size-4 text-muted-foreground" aria-hidden="true" />{{ confirmation ? 'Change to: took place' : 'Confirm practice took place' }}
                            </button>
                            <button
                                v-if="!confirmation || confirmedHeld"
                                type="button"
                                :class="item"
                                :disabled="!editable || confirming || !practiceOver"
                                :title="readOnlyReason ?? notOverReason ?? confirmationLabel ?? undefined"
                                data-testid="menu-confirm-not-held"
                                @click="confirmPractice(false)"
                            >
                                <PhX class="size-4 text-muted-foreground" aria-hidden="true" />{{ confirmation ? 'Change to: did not take place' : 'Practice did not take place' }}
                            </button>
                        </template>
                        <div class="-mx-1 my-1 h-px bg-border" aria-hidden="true" />
                        <button v-if="canWrite" type="button" :class="item" :disabled="Boolean(slotDisabled)" :title="slotDisabled ?? undefined" data-testid="menu-edit-slot" @click="editSlot()">
                            <PhClock class="size-4 text-muted-foreground" aria-hidden="true" />Practice slot
                        </button>
                        <button type="button" :class="item" :aria-expanded="detailsOpen" aria-controls="week-details" data-testid="week-details-toggle" @click="toggleDetails()">
                            <PhCaretDown :class="['size-4 text-muted-foreground transition-transform', detailsOpen && 'rotate-180']" aria-hidden="true" />{{ detailsOpen ? 'Hide week details' : 'Week details' }}
                        </button>
                        <Link :href="listHref" :class="item" data-testid="choose-section">All sections</Link>
                        <template v-if="practice?.replies?.canFakeServer">
                            <div class="-mx-1 my-1 h-px bg-border" aria-hidden="true" />
                            <button type="button" :class="item" data-testid="demo-server-open" @click="fakeOpen = true">
                                <PhDesktopTower class="size-4 text-muted-foreground" aria-hidden="true" />Make up a server read
                            </button>
                            <button
                                v-for="kind in demoDeleteItems"
                                :key="kind"
                                type="button"
                                :class="item.replace('text-foreground', 'text-destructive')"
                                :data-testid="`demo-delete-${kind}`"
                                @click="demoDeleting = kind"
                            >
                                <PhTrash class="size-4" aria-hidden="true" />{{ DEMO_DELETES[kind].label }}
                            </button>
                        </template>
                    </template>
                </MoreMenu>
            </template>
            <template #details>
                <div v-show="detailsOpen" id="week-details" class="contents" data-testid="week-details">
                    <span v-if="!(compact && detailsAuto)" class="inline-flex items-center gap-1.5" data-testid="signatures-close">
                        <PhClock class="size-4" aria-hidden="true" />Signatures close {{ closesLabel }}
                    </span>
                    <span v-if="!(compact && detailsAuto)" class="inline-flex items-center gap-1.5" data-testid="roster-provenance">
                        <PhArrowsClockwise class="size-4" aria-hidden="true" />
                        <template v-if="syncedLabel">Roster from {{ roster.source }}, synced <TimeAgo :at="roster.syncedAt">{{ syncedLabel }}</TimeAgo></template>
                        <template v-else>Roster from {{ roster?.source ?? 'milpac' }}, not synced yet</template>
                    </span>
                    <PracticeSlot
                        ref="slotEditor"
                        :section-id="section.id"
                        :week="week.date"
                        :slot="currentSlot"
                        :can-edit="canWrite"
                        :disabled-reason="slotDisabled"
                        :week-locked-reason="lockedReason"
                        :changes-from="practiceSlotChangesFrom"
                        :current-week="week.current"
                        @updated="onSlot"
                    />
                    <!-- Next week has had no practice yet, so there is nothing to confirm. -->
                    <span v-if="rows.length && !upcoming" class="inline-flex flex-wrap items-center gap-2" data-testid="confirm-cluster">
                        <!-- On a phone the two buttons say it without the badge until it is confirmed, so they fit one line. -->
                        <Badge v-if="confirmation || !phone" variant="neutral" :class="cn('font-normal', confirmation && 'border-success/35 bg-success/8 text-success')" data-testid="confirm-badge">
                            <PhCheckCircle v-if="confirmation" aria-hidden="true" />{{
                                confirmation ? (confirmedHeld ? 'Practice took place' : 'Practice did not take place') : 'Not confirmed'
                            }}
                        </Badge>
                        <!-- Once confirmed, the badge says which way and a single button switches to the other. -->
                        <Button
                            v-if="!confirmation || !confirmedHeld"
                            size="sm"
                            :variant="confirmation ? 'ghost' : 'secondary'"
                            :disabled="!editable || confirming || !practiceOver"
                            :title="readOnlyReason ?? notOverReason ?? confirmationLabel ?? undefined"
                            :aria-label="phone && confirmation ? 'Change to: took place' : undefined"
                            data-testid="confirm-practice"
                            @click="confirmPractice(true)"
                        >
                            <PhCheck v-if="!confirmation" />{{ confirmation ? (phone ? 'Change' : 'Change to: took place') : phone ? 'Practice took place' : 'Confirm practice took place' }}
                        </Button>
                        <Button
                            v-if="!confirmation || confirmedHeld"
                            size="sm"
                            variant="ghost"
                            :disabled="!editable || confirming || !practiceOver"
                            :title="readOnlyReason ?? notOverReason ?? confirmationLabel ?? undefined"
                            :aria-label="phone && confirmation ? 'Change to: did not take place' : undefined"
                            data-testid="confirm-not-held"
                            @click="confirmPractice(false)"
                        >
                            {{ confirmation ? (phone ? 'Change' : 'Change to: did not take place') : phone ? 'Did not take place' : 'Practice did not take place' }}
                        </Button>
                    </span>
                </div>
            </template>
            <template v-if="hasNotice" #notice>
                <NoticeStack>
                    <Notice v-if="autosave?.state.value === 'error'" tone="critical" :icon="PhCloudSlash" data-testid="save-error">
                        Your last changes are not saved. {{ autosave.error.value }} They stay on this screen until they save.
                        <template #action><Button variant="secondary" size="sm" @click="autosave.retry()">Retry</Button></template>
                    </Notice>
                    <Notice v-if="autosave?.rejectedMessage.value" tone="warning" data-testid="save-rejected">{{ autosave.rejectedMessage.value }}</Notice>
                    <Notice v-if="autosave?.onLeaveMessage.value" tone="info" quiet :icon="PhLockSimple" data-testid="save-on-leave">
                        {{ autosave.onLeaveMessage.value }} Reload to see their LOA dates.
                    </Notice>
                    <!-- Not dismissible: it goes away once the section has a slot. -->
                    <Notice v-if="slotMissing" tone="critical" title="This section has no practice slot set" data-testid="slot-missing-banner">
                        <p v-if="practiceSlotAutomatic" data-testid="slot-missing-consequence">Without a slot, its practices aren't captured automatically and make-ups aren't given from the game server.</p>
                        <p v-if="gaps.slot" data-testid="slot-missing-code">{{ gaps.slot.message }}</p>
                        <template v-if="canWrite" #action>
                            <Button
                                size="sm"
                                variant="secondary"
                                class="w-full sm:w-auto"
                                :disabled="Boolean(slotDisabled)"
                                :title="slotDisabled ?? undefined"
                                data-testid="slot-missing-set"
                                @click="editSlot()"
                            >
                                Set the practice slot
                            </Button>
                        </template>
                    </Notice>
                    <!-- Not dismissible: each goes away once S6 fixes the setup. The fix line is for Admins only. -->
                    <Notice v-for="gap in gaps.notices" :key="gap.code" tone="warning" :title="gap.title" data-testid="setup-gap" :data-code="gap.code">
                        <p>{{ gap.message }}</p>
                        <p v-if="gap.fix" class="text-compact text-muted-foreground" data-testid="setup-gap-fix">
                            Fixed in
                            <Link v-if="gap.fix.href" :href="gap.fix.href" class="font-medium underline underline-offset-2 hover:decoration-2">{{ gap.fix.label }}</Link>
                            <template v-else>{{ gap.fix.label }}</template>.
                        </p>
                    </Notice>
                    <ClockChangeCard
                        v-if="clockChangeState"
                        :tone="clockChangeState.confirmed ? 'warning' : 'critical'"
                        :section-id="section.id"
                        :week="week.date"
                        :change="clockChangeState"
                        :practice-start="currentSlot?.week?.start ?? null"
                        @confirmed="onClockChangeConfirmed"
                    />
                    <Notice v-if="deadline" :tone="deadline.tone" :icon="deadline.icon" :title="deadline.text" data-testid="report-deadline" :data-state="deadline.state">
                        (due {{ deadline.dueLabel }})
                        <template v-if="report.href && editable" #action>
                            <Link :href="report.href" class="font-medium underline underline-offset-2 hover:decoration-2" data-testid="report-deadline-link">Open report</Link>
                        </template>
                    </Notice>
                    <MissingIdentities v-if="missingPressing && panel !== 'sign'" tone="warning" :groups="missingGroups" :own="false" />
                    <Notice v-if="previewReason" tone="info" :icon="PhEye" data-testid="read-only-notice">
                        {{ previewReason }}.<template v-if="viewAs"> Exit view as to mark attendance.</template>
                    </Notice>
                    <Notice v-if="lockedReason" tone="info" :icon="PhLockSimple" data-testid="locked-notice">{{ lockedReason }} You can still copy the roll call post.</Notice>
                    <!-- Only where a change can be made: a read-only week already says why nothing here changes. -->
                    <Notice v-if="week.upcoming" tone="info" :icon="PhCalendarPlus" data-testid="upcoming-week-notice">
                        <template v-if="cycle">This is next week. You can create and post its roll call now, so troopers have longer to sign. Signing and marking open when the week starts.</template>
                        <template v-else>This is next week. You can post its roll call now, so troopers have longer to sign. Signatures and practice open when the week starts.</template>
                    </Notice>
                    <Notice v-else-if="!week.isCurrent && editable" tone="warning" :icon="PhClockCounterClockwise" data-testid="past-week-notice">
                        Editing the past {{ weekPhrase(week.start) }}. Changes correct that week's record and are logged like any other mark.
                    </Notice>
                </NoticeStack>
            </template>
        </PageHeader>

        <!-- The week's training (#703): on the three-step flow above the steps; on the cycle it sits on the Create step. On a
             phone it waits for Review and post, under the steps (below). -->
        <TrainingCard
            v-if="training && !cycle && !compact"
            class="mb-6"
            :section-id="section.id"
            :week="week.date"
            :training="training"
            :start="trainingStart"
            :editable="editable"
            :disabled-reason="readOnlyReason"
            :can-change-date="canWrite && Boolean(currentSlot)"
            @updated="onTraining"
            @dirty="(value) => (trainingDirty = value)"
            @locked="router.reload()"
            @change-date="editSlot()"
        />

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[200px_minmax(0,1fr)] lg:gap-8">
            <!-- Stepper: down the side on a wide screen, across the top on a phone. -->
            <nav aria-label="Roll call steps" class="lg:sticky lg:top-[calc(var(--shell-top,3rem)+1.5rem)] lg:self-start">
                <ol :class="cn('grid gap-1 lg:grid-cols-1', steps.length === 4 ? 'grid-cols-4' : 'grid-cols-3')">
                    <li v-for="s in steps" :key="s.n">
                        <button
                            type="button"
                            :aria-current="step === s.n ? 'step' : undefined"
                            :aria-label="`Step ${s.n}, ${s.title}, ${s.sub}${s.unlinked ? `, ${unlinkedLabel(s.unlinked)}` : ''}`"
                            :class="
                                cn(
                                    'flex w-full flex-col items-center gap-1 rounded-md px-1.5 py-2 text-center hover:bg-muted lg:flex-row lg:items-start lg:gap-3 lg:px-2 lg:text-left disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:bg-transparent',
                                    step === s.n && 'bg-muted',
                                )
                            "
                            :data-step="s.n"
                            :data-state="s.state"
                            :disabled="stepClosed(s.n)"
                            :title="stepClosed(s.n) ? stepClosedTitle(s.n) : undefined"
                            @click="go(s.n)"
                        >
                            <span
                                :class="
                                    cn(
                                        'grid size-6 shrink-0 place-items-center rounded-full border border-border text-caption font-semibold text-muted-foreground tabular-nums lg:mt-0.5',
                                        s.state === 'done' && 'border-transparent bg-success/15 text-success',
                                        s.state === 'warn' && 'border-warning/45 text-warning',
                                        step === s.n && 'border-transparent bg-primary text-primary-foreground',
                                    )
                                "
                                aria-hidden="true"
                            >
                                <PhCheck v-if="s.state === 'done' && step !== s.n" weight="bold" class="size-3.5" />
                                <template v-else>{{ s.n }}</template>
                            </span>
                            <span class="min-w-0">
                                <span :class="cn('block truncate text-caption lg:text-body', step === s.n ? 'font-semibold' : stepClosed(s.n) && 'text-muted-foreground')">{{ s.title }}</span>
                                <span class="hidden text-caption text-muted-foreground tabular-nums lg:block">{{ s.sub }}</span>
                                <!-- Shown on every step and every width (#176): the step leads to the drawer that resolves them. On Sign
                                     and mark itself the link under the list says it, as the story (Story 10.12 story match). -->
                                <span v-if="s.unlinked && panel !== 'sign'" class="mt-0.5 block truncate text-micro text-warning tabular-nums" data-testid="unlinked-count">{{ unlinkedLabel(s.unlinked) }}</span>
                            </span>
                        </button>
                    </li>
                </ol>
            </nav>

            <div class="min-w-0">
        <TrainingCard
            v-if="training && !cycle && compact && panel === 'review'"
            class="mb-6"
            :section-id="section.id"
            :week="week.date"
            :training="training"
            :start="trainingStart"
            :editable="editable"
            :disabled-reason="readOnlyReason"
            :can-change-date="canWrite && Boolean(currentSlot)"
            @updated="onTraining"
            @dirty="(value) => (trainingDirty = value)"
            @locked="router.reload()"
            @change-date="editSlot()"
        />
        <!-- The new flow's create step (#703): the form until the roll call is created, then what was created. -->
        <template v-if="panel === 'create'">
            <RollcallCreate
                v-if="!created"
                :section-id="section.id"
                :week="week.date"
                :slot="currentSlot"
                :training="training"
                :last-topic="lastTopic"
                :editable="editable"
                :disabled-reason="readOnlyReason"
                @created="onCreated"
                @locked="router.reload()"
                @set-slot="editSlot()"
            />
            <div v-else class="max-w-[760px]" data-testid="rollcall-created">
                <h2 id="step-1-title" ref="stepHeading" tabindex="-1" class="text-heading font-semibold outline-none">Roll call created</h2>
                <p class="mt-1 text-muted-foreground">
                    Created {{ forumDateTime(flowState.created.at) }}Z<template v-if="flowState.created.by"> by {{ flowState.created.by }}</template>. Change the
                    training date or topic below.
                </p>
                <TrainingCard
                    v-if="training"
                    class="mt-5"
                    :section-id="section.id"
                    :week="week.date"
                    :training="training"
                    :start="trainingStart"
                    :editable="editable"
                    :disabled-reason="readOnlyReason"
                    :can-change-date="canWrite && Boolean(currentSlot)"
                    @updated="onTraining"
                    @dirty="(value) => (trainingDirty = value)"
                    @locked="router.reload()"
                    @change-date="editSlot()"
                />
                <div class="mt-10 flex justify-end border-t border-border pt-4">
                    <Button variant="primary" @click="go(2)">Next: post<PhCaretRight /></Button>
                </div>
            </div>
        </template>

        <!-- The new flow's close step (#703): re-copy the post, then close, which sends the weekly report. -->
        <RollcallClose
            v-else-if="panel === 'close'"
            :posted="posted"
            :edited-since-post="editedSincePost"
            :copied="copied"
            :copy-flash="copyPlaying"
            :post-ready="post.state === 'ready'"
            :counts="counts"
            :confirmed="Boolean(confirmation)"
            :slot-set="!slotMissing"
            :training-start="trainingStart"
            :topic="training?.subject ?? null"
            :platoon="training?.platoon ?? null"
            :report="{ sent: reportSent, editing: Boolean(report?.editing), href: report?.href ?? '' }"
            :disabled-reason="readOnlyReason"
            :posting="posting"
            :sending="sendingForReview"
            :confirm-blocked="readOnlyReason ?? notOverReason ?? (rows.length ? null : 'Nobody to mark this week')"
            :confirming="confirming"
            @confirm="confirmPractice(true)"
            @copy="copyBbcode"
            @mark-posted="markPosted"
            @unmark-edited="unmarkEdited"
            @send="sendForReview"
            :troopers="orderedRows"
            :draft="reportDraft"
            @update:draft="onDraft"
            @back="go(3)"
        >
            <template v-if="training" #training>
                <TrainingCard
                    :section-id="section.id"
                    :week="week.date"
                    :training="training"
                    :start="trainingStart"
                    :editable="editable"
                    :disabled-reason="readOnlyReason"
                    :can-change-date="canWrite && Boolean(currentSlot)"
                    @updated="onTraining"
                    @dirty="(value) => (trainingDirty = value)"
                    @locked="router.reload()"
                    @change-date="editSlot()"
                />
            </template>
            <StepReview
                :troopers="orderedRows"
                :at-risk="liveAtRisk"
                :makeup-owed="makeupOwed"
                :makeup-practices="makeupPractices"
                :current-week="week.current"
                :fix-step="3"
                @go="go"
            />
        </RollcallClose>

        <div v-else :class="cn('grid grid-cols-1 items-start gap-6', !cycle && 'xl:grid-cols-[minmax(0,1fr)_18.5rem]')">
            <section class="min-w-0" :aria-labelledby="`step-${step}-title`" @keydown="onCardKeydown">
                <!-- Empty roster -->
                <div v-if="!rows.length" data-testid="empty-section">
                    <EmptyState :icon="PhUsersThree" title="No troopers are placed in this section" class="py-12">
                        Troopers appear here once the roster sync maps them to {{ section.designation }} as their primary section. You can still close the week with no marks.
                        <template #action>
                            <Button variant="secondary" size="sm" as-child><Link :href="`/roster/${section.id}`" data-testid="empty-open-roster">Open the roster</Link></Button>
                        </template>
                    </EmptyState>
                </div>

                <template v-else>
                <!-- The new flow's sign and mark (#703, Story 10.12): two required choices per trooper. -->
                <template v-if="panel === 'sign'">
                    <!-- As the story (Story 10.12 story match): the heading and one action top right; the other bulk actions and
                         the recent weeks behind its More menu, the counts, guests and keys in folds under the list. -->
                    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-3">
                        <div class="min-w-0 flex-[1_1_24rem]">
                            <h2 :id="`step-${step}-title`" ref="stepHeading" tabindex="-1" class="flex items-center gap-2 text-heading font-semibold outline-none" data-testid="sign-heading">
                                <span
                                    v-if="allAttended"
                                    class="relative grid size-6 shrink-0 place-items-center rounded-full bg-success text-white"
                                    :class="allPlaying && 'animate-motion-burst'"
                                    data-testid="all-attended-badge"
                                >
                                    <MotionCheck class="size-4" :play="allPlaying" />
                                    <MotionSparks :play="allPlaying" :reach="56" :delay="216" />
                                </span>
                                <span :key="signHeading" :class="allPlaying && 'animate-motion-rise'">{{ signHeading }}</span>
                            </h2>
                            <p class="mt-1 max-w-[70ch] text-muted-foreground" data-testid="sign-intro">{{ signIntro }}</p>
                            <RepliesReadNow
                                v-if="posted?.threadUrl && practice?.replies"
                                class="mt-2"
                                :section-id="section.id"
                                :week="week.date"
                                :replies="practice.replies"
                                :troopers="orderedRows"
                                :disabled-reason="readOnlyReason"
                                @read="onRepliesRead"
                            />
                            <div v-if="unsignedCount || makeupOwed.length" class="mt-3 space-y-2" data-testid="group-pms">
                                <GroupPm
                                    v-if="unsignedCount"
                                    kind="unsigned"
                                    :label="`${unsignedCount} unsigned`"
                                    :section-id="section.id"
                                    :week="week.date"
                                    :pm="unsignedGroup"
                                    :discord="discordOffered"
                                    :disabled-reason="readOnlyReason"
                                />
                                <GroupPm
                                    v-if="makeupOwed.length"
                                    kind="makeup"
                                    :label="`${makeupOwed.length} ${makeupOwed.length === 1 ? 'owes' : 'owe'} a make-up`"
                                    :section-id="section.id"
                                    :week="week.date"
                                    :pm="makeupGroup"
                                    :discord="discordOffered"
                                    :disabled-reason="previewReason"
                                />
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-1" data-testid="sign-mark-toolbar">
                            <Button v-if="editable && unmarked.length" variant="secondary" data-testid="mark-all-present" @click="markAllPresent"><PhCheck />Mark the rest attended at SP</Button>
                            <MoreMenu label="More for Sign and mark" testid="sign-more">
                                <template #default="{ item }">
                                    <button v-if="editable && prefillable.length" type="button" :class="item" data-testid="use-last-week" @click="useLastWeek">
                                        <PhClockCounterClockwise class="size-4 text-muted-foreground" aria-hidden="true" />Use last week's marks ({{ prefillable.length }})
                                    </button>
                                    <button v-if="editable && unmarked.length" type="button" :class="item" data-testid="mark-rest-missed" @click="markRestMissed">
                                        <PhX class="size-4 text-muted-foreground" aria-hidden="true" />Mark the rest not attended
                                    </button>
                                    <button type="button" :class="item" :aria-pressed="showHistory" data-testid="show-history" @click="showHistory = !showHistory">
                                        <PhCheck :class="['size-4', showHistory ? 'text-foreground' : 'invisible']" aria-hidden="true" />Show recent weeks and last week's mark
                                    </button>
                                </template>
                            </MoreMenu>
                        </div>
                    </div>


                    <SignMarkList
                        :troopers="orderedRows"
                        :editable="editable"
                        :disabled-reason="readOnlyReason"
                        :loa-sync="loaSync"
                        :spotlight="spotlight"
                        :wave-order="waveOrder"
                        :history="showHistory"
                        :excusing="excusing"
                        @set="(trooper, kind, value) => set(trooper, kind, value)"
                        @count="countWeek"
                        @accept-class="acceptClass"
                    >
                        <template #capture>
                            <CaptureStatus
                                :capture="captureLine"
                                :telemetry="telemetry"
                                :window-start="trainingStart"
                                :window-end="practiceEndsAt"
                                :retrying="retrying"
                                :editable="editable"
                                @retry="retryCapture"
                            />
                        </template>
                        <template #after-name="{ trooper }">
                            <IdentityLinkPopover
                                v-if="trooper.missingGame"
                                :trooper="trooper"
                                :section-id="section.id"
                                :week="week.date"
                                :players="unmatchedPlayers"
                                :editable="editable"
                                :disabled-reason="readOnlyReason"
                                :before-link="beforeLink"
                                @linked="onLinked"
                            />
                            <DiscordPing
                                v-if="discordPings && week.isCurrent && signatureOf(trooper) === 'unsigned'"
                                :section-id="section.id"
                                :trooper-id="trooper.id"
                                reason="rollcall-sign"
                                :week="week.date"
                                :name="displayName(trooper)"
                                :last="discordPings.last?.[trooper.id] ?? null"
                                :unlinked="(discordPings.unlinked ?? []).includes(trooper.id)"
                                :disabled-reason="readOnlyReason"
                            />
                        </template>
                        <template #after>
                            <!-- The capture note and the players who are not ours, as the capture story (10.13) draws them under the list. -->
                            <p v-if="captureNote || showDrawer" class="mt-2 text-caption text-muted-foreground" data-testid="capture-note">
                                <template v-if="captureNote">
                                    <PhWarning class="mr-1 inline size-3.5 text-warning" weight="fill" aria-hidden="true" />No game identity, so the server cannot see
                                    them: click the icon to link one.
                                </template>
                                <button
                                    v-if="showDrawer"
                                    type="button"
                                    class="underline underline-offset-2 hover:text-foreground hover:decoration-2"
                                    data-testid="unmatched-open"
                                    @click="unmatchedOpen = true"
                                >
                                    Players who are not ours<span class="sr-only">: </span><span class="sr-only" data-testid="unmatched-banner">{{ unmatchedLinkLabel }}</span>
                                </button>
                            </p>
                            <RecordFlyout v-model:open="unmatchedOpen" title="Players on the server" kind="Practice capture">
                                <UnmatchedDrawer
                                    v-if="showDrawer"
                                    :section-id="section.id"
                                    :week="week.date"
                                    :players="unmatchedPlayers"
                                    :dismissed="dismissedPlayers"
                                    :departed="departed"
                                    :restore="restoreDismissed"
                                    :troopers="rows"
                                    :editable="editable"
                                    :disabled-reason="readOnlyReason"
                                    :before-link="beforeLink"
                                    :linked="linkedPlayers"
                                    :undo-link="undoLink"
                                    @linked="onLinked"
                                    @dismissed="onDismissed"
                                />
                            </RecordFlyout>
                            <div class="mt-6 space-y-3">
                                <button
                                    type="button"
                                    class="flex items-center gap-2 rounded-sm text-compact font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    :aria-expanded="guestsOpen"
                                    aria-controls="sign-guests"
                                    data-testid="guests-fold"
                                    @click="guestsOpen = !guestsOpen"
                                >
                                    <PhCaretRight :class="['size-4 text-muted-foreground transition-transform', guestsOpen && 'rotate-90']" aria-hidden="true" />Guests at this practice
                                    <span class="font-normal text-muted-foreground tabular-nums">{{ guests.length }}</span>
                                </button>
                                <div v-show="guestsOpen" id="sign-guests">
                                    <GuestsPanel
                                        :section-id="section.id"
                                        :week="week.date"
                                        :guests="guests"
                                        :editable="editable && !confirmation"
                                        :disabled-reason="readOnlyReason ?? (confirmation ? 'The practice is confirmed, so its guests can no longer change' : null)"
                                    />
                                </div>

                                <button
                                    type="button"
                                    class="flex items-center gap-2 rounded-sm text-compact font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    :aria-expanded="countsOpen"
                                    aria-controls="sign-counts"
                                    data-testid="counts-fold"
                                    @click="countsOpen = !countsOpen"
                                >
                                    <PhCaretRight :class="['size-4 text-muted-foreground transition-transform', countsOpen && 'rotate-90']" aria-hidden="true" />Counts and keys
                                </button>
                                <div v-show="countsOpen" id="sign-counts" class="space-y-2 pl-6">
                                    <p class="text-caption text-muted-foreground tabular-nums" data-testid="sign-tallies">
                                        {{ counts.willAttend }} will attend · <span :class="counts.unsigned && 'text-warning'">{{ counts.unsigned }} unsigned</span> · {{ counts.present }} attended ·
                                        <span :class="counts.missed && 'text-destructive'">{{ counts.missed }} not attended</span> · {{ counts.excused }} excused · {{ counts.makeup }} make-up complete ·
                                        <span :class="makeupOwed.length && 'text-warning'">{{ makeupOwed.length }} owe a make-up</span> · {{ counts.loa }} on LOA · signatures close {{ closesLabel }}
                                    </p>
                                    <p v-if="editable" class="flex flex-wrap gap-x-4 gap-y-1 text-caption text-muted-foreground pointer-coarse:hidden" data-testid="keyboard-card">
                                        <span data-testid="keyboard-move"><Kbd>{{ keyLabel(SHORTCUTS['rollcall.next'].keys[0]) }}</Kbd> <Kbd>{{ keyLabel(SHORTCUTS['rollcall.previous'].keys[0]) }}</Kbd> next or previous choice</span>
                                        <span data-testid="keyboard-mark"><Kbd>1</Kbd> to <Kbd>4</Kbd> set the focused choice</span>
                                        <span><Kbd>{{ keyLabel(SHORTCUTS.help.keys[0]) }}</Kbd> all keyboard shortcuts</span>
                                    </p>
                                </div>
                            </div>
                        </template>
                    </SignMarkList>

                    <div class="mt-10 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-4">
                        <Button variant="ghost" @click="go(2)"><PhCaretLeft />Post</Button>
                        <div class="flex flex-wrap items-center gap-3">
                            <span v-if="openChoices" class="text-caption text-muted-foreground" data-testid="sign-missing">Choose a signing and an SP mark for {{ openChoices }} more first</span>
                            <span v-else-if="rows.length" class="text-caption font-semibold text-success" :class="donePlaying && 'animate-motion-rise'" data-testid="sign-ready">Ready to close</span>
                            <span class="inline-flex rounded-md [--motion-tone:var(--primary)]" :class="donePlaying && 'animate-motion-pulse'">
                                <Button variant="primary" data-testid="continue-to-close" @click="go(4)">Next: close for review<PhCaretRight /></Button>
                            </span>
                        </div>
                    </div>
                </template>

                <!-- Step 1: signatures -->
                <template v-if="panel === 'signatures'">
                    <div class="mb-1">
                        <h2 v-if="panel !== 'sign'" :id="`step-${step}-title`" ref="stepHeading" tabindex="-1" class="text-heading font-semibold tracking-tight outline-none">
                            Signatures
                        </h2>
                        <h3 v-else class="mt-2 text-section font-semibold">Signatures</h3>
                        <p class="mt-0.5 max-w-[62ch] text-compact text-muted-foreground">
                            Signatures are read from the replies in the roll call thread every hour. Set one by hand for a trooper who told you directly; a reply never overwrites it.
                        </p>
                        <div v-if="unsignedCount || makeupOwed.length" class="mt-3 space-y-2" data-testid="group-pms">
                            <GroupPm
                                v-if="unsignedCount"
                                kind="unsigned"
                                :label="`${unsignedCount} unsigned`"
                                :section-id="section.id"
                                :week="week.date"
                                :pm="unsignedGroup"
                                :discord="discordOffered"
                                :disabled-reason="readOnlyReason"
                            />
                            <GroupPm
                                v-if="makeupOwed.length"
                                kind="makeup"
                                :label="`${makeupOwed.length} ${makeupOwed.length === 1 ? 'owes' : 'owe'} a make-up`"
                                :section-id="section.id"
                                :week="week.date"
                                :pm="makeupGroup"
                                :discord="discordOffered"
                                :disabled-reason="previewReason"
                            />
                        </div>
                    </div>
                    <div v-if="unreadReplies.length" class="mt-3 rounded-lg border border-warning/40 bg-warning/5 p-3 text-compact" data-testid="unread-replies">
                        <p class="font-semibold">Replied, but no answer recognised</p>
                        <ul class="mt-1.5 space-y-1">
                            <li v-for="trooper in unreadReplies" :key="trooper.id" class="flex flex-wrap items-baseline gap-x-2">
                                <span>{{ displayName(trooper) }}</span>
                                <a
                                    v-if="trooper.reply.url"
                                    :href="trooper.reply.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-caption text-muted-foreground underline underline-offset-2 hover:text-foreground"
                                    >Read the reply</a
                                >
                            </li>
                        </ul>
                    </div>
                    <p v-if="editable" class="mt-2 hidden items-center gap-2 text-caption text-muted-foreground pointer-coarse:flex">
                        <PhHandSwipeRight class="size-4" aria-hidden="true" />Swipe a card right for will attend, left for will not attend.
                    </p>
                    <div v-for="group in signatureView" :key="group.id" role="group" :aria-label="group.title" data-kind="signature">
                        <div class="flex items-baseline justify-between gap-3 px-1 pt-3.5 pb-1.5 text-compact font-semibold">
                            <span>{{ group.title }}</span>
                            <span class="text-caption font-normal text-muted-foreground tabular-nums">{{ group.troopers.length }}</span>
                        </div>
                        <div class="space-y-2">
                            <TrooperCard
                                v-for="trooper in group.troopers"
                                :key="trooper.id"
                                :trooper="trooper"
                                :loa-sync="loaSync"
                                kind="signature"
                                :editable="editable"
                                :disabled-reason="readOnlyReason"
                                :spotlight="spotlight === trooper.id"
                                :excusing="excusing.has(trooper.id)"
                                @set="(value) => set(trooper, 'signature', value)"
                                @count="(count) => countWeek(trooper, count)"
                            />
                        </div>
                    </div>
                    <div v-if="panel === 'signatures'" class="mt-5 flex items-center gap-2 py-3">
                        <Button variant="primary" class="ml-auto h-11 flex-1 sm:h-9 sm:flex-none" @click="go(2)">Next: section practice<PhCaretRight /></Button>
                    </div>
                </template>

                <!-- Step 2: section practice -->
                <template v-if="panel === 'practice'">
                    <div :class="cn('mb-1 flex flex-wrap items-start gap-3', panel === 'sign' && 'mt-8')">
                        <div class="min-w-0 flex-1 basis-full sm:basis-0">
                            <h2 v-if="panel !== 'sign'" :id="`step-${step}-title`" ref="stepHeading" tabindex="-1" class="text-heading font-semibold tracking-tight outline-none">
                                Section practice
                            </h2>
                            <h3 v-else class="text-section font-semibold">Section practice</h3>
                            <p class="mt-0.5 max-w-[62ch] text-compact text-muted-foreground">
                                Mark everyone who was expected. Troopers who said they will not attend or asked for a make-up are listed first.
                            </p>
                        </div>
                        <div class="inline-flex gap-0.5 rounded-md bg-muted p-0.5" role="group" aria-label="Show">
                            <button
                                v-for="option in [
                                    { id: 'all', label: 'All', count: rows.length },
                                    { id: 'open', label: 'Needs a look', count: openCount },
                                ]"
                                :key="option.id"
                                type="button"
                                :aria-pressed="practiceFilter === option.id"
                                class="inline-flex h-[26px] items-center gap-1.5 rounded-sm px-2.5 text-caption font-medium text-muted-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-[0_0_0_1px_var(--border)]"
                                @click="practiceFilter = option.id"
                            >
                                {{ option.label }} <span class="text-micro text-muted-foreground tabular-nums">{{ option.count }}</span>
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="capture"
                        role="status"
                        class="mt-3 flex flex-wrap items-start gap-x-2.5 gap-y-2 rounded-lg border border-info/35 bg-info/7 px-3.5 py-2.5 text-compact"
                        data-testid="capture-banner"
                    >
                        <PhBroadcast class="mt-0.5 size-4 shrink-0 text-info" aria-hidden="true" />
                        <p class="min-w-[14rem] flex-1">
                            Marks filled from {{ captureLabel }}, read <TimeAgo :at="capture.capturedAt" quiet>{{ capturedLabel }}</TimeAgo>.
                            <template v-if="showUnmatched">
                                <b class="font-semibold" data-testid="unmatched-banner">{{ unmatchedPlayers.length }} {{ unmatchedPlayers.length === 1 ? 'player needs' : 'players need' }} a trooper.</b>
                                Link or dismiss them in the panel.
                            </template>
                            <template v-else>Check them, fix any that are wrong, then confirm.</template>
                        </p>
                        <AttendanceSourceLegend class="w-full sm:w-auto" />
                    </div>

                    <Notice
                        v-if="telemetryNotice"
                        tone="warning"
                        :icon="telemetryFailed ? null : PhPlugsConnected"
                        class="mt-3"
                        data-testid="telemetry-banner"
                        :data-state="telemetry.state"
                    >
                        <template v-if="telemetryFailed && telemetry.detail === 'internal_error'">
                            The portal hit an error capturing this practice<template v-if="telemetryTried">, last tried <TimeAgo :at="telemetry.lastAttemptAt" quiet>{{ telemetryTried }}</TimeAgo></template>. Nothing was pre-filled. Mark attendance by hand.
                        </template>
                        <template v-else-if="telemetryFailed">
                            {{ telemetryFeed }} could not be read<template v-if="telemetryTried">, last tried <TimeAgo :at="telemetry.lastAttemptAt" quiet>{{ telemetryTried }}</TimeAgo></template>. Nothing was pre-filled. Mark attendance by hand.
                        </template>
                        <template v-else-if="telemetry.detail === 'impossible'">
                            Server data can't be read automatically for {{ telemetry.platformLabel }}. Mark attendance by hand.
                        </template>
                        <template v-else-if="telemetry.detail === 'no_server'">
                            The portal can read who joined {{ telemetry.platformLabel }} practice from a game server, but no server is set up for it yet, so nobody was
                            marked for you. Mark attendance by hand. Nothing is wrong with your roll call: an Admin picks the server under Settings, Servers.
                        </template>
                        <template v-else>
                            Capture is not set up yet<template v-if="telemetry.platformLabel"> for {{ telemetry.platformLabel }}</template>, so nothing was pre-filled. Mark attendance by hand.
                        </template>
                        <template v-if="telemetry.canRetry" #action>
                            <Button variant="secondary" size="sm" :disabled="!editable || retrying" data-testid="telemetry-retry" @click="retryCapture">
                                <PhCircleNotch v-if="retrying" class="animate-spin" aria-hidden="true" />{{ retrying ? 'Trying' : 'Try again' }}
                            </Button>
                        </template>
                    </Notice>

                    <div
                        role="status"
                        class="mt-3 flex flex-wrap items-start gap-x-2.5 gap-y-2 rounded-lg border border-border px-3.5 py-2.5 text-compact"
                        data-testid="prefill-banner"
                    >
                        <PhClockCounterClockwise class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <p v-if="priorWeekMarked" class="min-w-[14rem] flex-1">
                            Pre-filled from last week: each trooper still to mark shows last week's practice mark as a suggestion.
                        </p>
                        <p v-else class="min-w-[14rem] flex-1 text-muted-foreground">Nothing pre-filled: no practice marks were recorded last week.</p>
                        <AttendanceSourceLegend v-if="!capture && !telemetryNotice" class="w-full sm:w-auto" />
                        <Button v-if="editable && prefillable.length" variant="secondary" size="sm" data-testid="use-last-week" @click="useLastWeek">
                            Use last week's marks ({{ prefillable.length }})
                        </Button>
                    </div>

                    <p v-if="editable" class="mt-2 hidden items-center gap-2 text-caption text-muted-foreground pointer-coarse:flex">
                        <PhHandSwipeRight class="size-4" aria-hidden="true" />Swipe a card right for attended, left for not attended.
                    </p>
                    <div v-if="editable && unmarked.length" class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-caption text-muted-foreground">
                        <span>Sets the {{ unmarked.length }} {{ unmarked.length === 1 ? 'trooper' : 'troopers' }} not marked yet. Marks you already set stay.</span>
                        <div class="flex flex-wrap gap-2 sm:ml-auto">
                            <Button variant="secondary" size="sm" data-testid="mark-all-present" @click="markAllPresent">
                                <PhChecks />Mark all attended
                            </Button>
                            <Button
                                variant="secondary"
                                size="sm"
                                data-testid="mark-rest-missed"
                                :disabled="!editable || !unmarked.length"
                                @click="markRestMissed"
                            >
                                <PhX />Mark the rest not attended
                            </Button>
                        </div>
                    </div>

                    <template v-if="practiceView.length">
                        <div v-for="group in practiceView" :key="group.id" role="group" :aria-label="group.title" data-kind="practice">
                            <div class="flex items-baseline justify-between gap-3 px-1 pt-3.5 pb-1.5 text-compact font-semibold">
                                <span>{{ group.title }}</span>
                                <span class="text-caption font-normal text-muted-foreground tabular-nums">{{ group.hint ?? group.troopers.length }}</span>
                            </div>
                            <div class="space-y-2">
                                <TrooperCard
                                    v-for="trooper in group.troopers"
                                    :key="trooper.id"
                                    :trooper="trooper"
                                    :loa-sync="loaSync"
                                    kind="practice"
                                    :editable="editable"
                                    :disabled-reason="readOnlyReason"
                                    :spotlight="spotlight === trooper.id"
                                    :wave="waveOrder.get(trooper.id) ?? null"
                                    :excusing="excusing.has(trooper.id)"
                                    @set="(value) => set(trooper, 'practice', value)"
                                    @count="(count) => countWeek(trooper, count)"
                                    @accept-class="(eventId) => acceptClass(trooper, eventId)"
                                />
                            </div>
                        </div>
                    </template>
                    <EmptyState v-else :icon="PhCheck" title="Nothing needs a look" class="py-12">Everyone is marked and nobody missed.</EmptyState>

                    <!-- Who else attended this practice (JSAM evidence): on this step, since it is about the same practice the
                         marks above record and the capture banner reviews, and it locks with the practice's confirmation. -->
                    <GuestsPanel
                        :section-id="section.id"
                        :week="week.date"
                        :guests="guests"
                        :editable="editable && !confirmation"
                        :disabled-reason="readOnlyReason ?? (confirmation ? 'The practice is confirmed, so its guests can no longer change' : null)"
                    />

                    <div class="mt-5 flex items-center gap-2 py-3">
                        <Button variant="secondary" class="h-11 sm:h-9" @click="go(cycle ? 2 : 1)"><PhCaretLeft />Back</Button>
                        <Button variant="primary" class="ml-auto h-11 flex-1 sm:h-9 sm:flex-none" @click="go(cycle ? 4 : 3)">
                            {{ cycle ? 'Next: close for review' : 'Next: review and post' }}<PhCaretRight />
                        </Button>
                    </div>
                </template>

                <!-- Step 3: review and post -->
                <template v-if="panel === 'review'">
                    <div class="mb-1">
                        <h2 :id="`step-${step}-title`" ref="stepHeading" tabindex="-1" class="text-heading font-semibold tracking-tight outline-none">
                            Review and post
                        </h2>
                        <p class="mt-0.5 max-w-[62ch] text-compact text-muted-foreground">
                            Check the totals, start this week's thread in the section's roll call forum with the post, then mark it posted.
                        </p>
                    </div>
                    <!-- The rollcall can still be posted, but not without seeing who the server saw and nobody accounted for (#176). -->
                    <div
                        v-if="unlinkedCount"
                        role="status"
                        class="mt-3 flex flex-wrap items-center gap-x-2.5 gap-y-2 rounded-lg border border-warning/40 bg-warning/7 px-3.5 py-2.5 text-compact"
                        data-testid="unlinked-review"
                    >
                        <PhUserCircleDashed class="size-4 shrink-0 text-warning" aria-hidden="true" />
                        <p class="min-w-[14rem] flex-1">
                            <b class="font-semibold">{{ unlinkedLabel(unlinkedCount) }}</b> seen on the game server {{ unlinkedCount === 1 ? 'is' : 'are' }} not
                            accounted for. Link or dismiss them on the practice step.
                        </p>
                        <Button variant="secondary" size="sm" data-testid="unlinked-go" @click="go(2)">Go to section practice</Button>
                    </div>
                    <div
                        v-if="posted"
                        role="status"
                        :class="
                            cn(
                                'mt-3 flex items-start gap-2.5 rounded-lg border px-3.5 py-3 text-compact',
                                repostNeeded ? 'border-warning/40 bg-warning/7' : 'border-success/35 bg-success/7',
                            )
                        "
                        data-testid="posted-state"
                    >
                        <PhWarning v-if="repostNeeded" class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />
                        <PhCheckCircle v-else class="mt-0.5 size-4 shrink-0 text-success" aria-hidden="true" />
                        <div class="flex-1">
                            <p class="font-medium">
                                Roll call posted <TimeAgo :at="posted.at" quiet>{{ postedLabel }}</TimeAgo><template v-if="posted.by"> by {{ posted.by }}</template>
                            </p>
                            <p class="mt-0.5 text-caption text-muted-foreground">
                                <template v-if="repostNeeded">Marks changed since then. Repost the updated BBCode, then mark it posted again.</template>
                                <template v-else-if="weekLocked">
                                    The weekly report is sent, so this roll call is locked. To change it, edit the
                                    <Link v-if="report?.href" :href="report.href" class="underline underline-offset-2" data-testid="posted-report-link">report</Link
                                    ><template v-else>report</template>, or use Request edit there once it is past its deadline.
                                </template>
                                <template v-else>Edits after this show up here as changes to repost.</template>
                            </p>
                        </div>
                    </div>
                    <StepReview
                        :troopers="orderedRows"
                        :at-risk="liveAtRisk"
                        :makeup-owed="makeupOwed"
                        :makeup-practices="makeupPractices"
                        :current-week="week.current"
                        :upcoming="upcoming"
                        @go="go"
                    >
                        <template #changes>
                            <section aria-labelledby="review-changes" class="rounded-lg border border-border bg-card" data-testid="changes">
                                <div class="flex items-baseline justify-between gap-3 px-4 pt-3.5 pb-1">
                                    <h3 id="review-changes" class="text-compact font-semibold">Changes this visit</h3>
                                    <span class="text-caption text-muted-foreground tabular-nums">{{ changes.length }}</span>
                                </div>
                                <ul v-if="changes.length" class="p-1.5">
                                    <li v-for="change in changes" :key="change.key" class="p-2.5 text-compact">
                                        <span class="font-medium">{{ displayName(change.trooper) }}</span>
                                        <span class="ml-1 text-muted-foreground">{{ change.what }}</span>
                                        <span class="ml-1 inline-flex items-center gap-1.5">
                                            <span class="text-muted-foreground line-through decoration-border">{{ change.from }}</span>
                                            <PhCaretRight class="size-3 text-muted-foreground" aria-label="to" />
                                            <span>{{ change.to }}</span>
                                        </span>
                                    </li>
                                </ul>
                                <p v-else class="px-4 pt-1 pb-4 text-caption text-muted-foreground">Nothing changed on this visit.</p>
                            </section>
                        </template>
                        <component
                            :is="fireteams.flights ? FlightPanel : FireteamPanel"
                            v-if="fireteams"
                            :section-id="section.id"
                            :troopers="orderedRows"
                            :fireteams="fireteams"
                            :editable="editable"
                            :disabled-reason="readOnlyReason"
                            @updated="onFireteams"
                        />
                        <AirframePanel
                            v-if="airframes"
                            :section-id="section.id"
                            :troopers="orderedRows"
                            :airframes="airframes"
                            :editable="editable"
                            :disabled-reason="readOnlyReason"
                            @updated="onAirframe"
                        />
                        <TemplatePick
                            v-if="templatePicker"
                            :picker="templatePicker"
                            :template="currentTemplate"
                            :disabled-reason="templatePickDisabled"
                            :saving="pickingTemplate"
                            :section-id="section.id"
                            :can-edit-templates="canEditTemplates"
                            @pick="pickTemplate"
                        />
                        <ForumPost :post="post" :nickname-href="nicknameHref" />

                        <div class="mt-5 flex flex-wrap items-center gap-2 py-3">
                            <Button variant="secondary" class="hidden h-11 sm:inline-flex sm:h-9" @click="go(2)"><PhCaretLeft />Back</Button>
                            <Button variant="secondary" class="h-11 flex-1 sm:ml-auto sm:h-9 sm:flex-none" data-testid="copy-bbcode" :disabled="post.state !== 'ready'" @click="copyBbcode">
                                <MotionCheck v-if="copyPlaying" play class="size-4" data-testid="copied-check" /><PhCopy v-else />{{ copied ? 'Copy again' : 'Copy BBCode' }}
                            </Button>
                            <Button variant="primary"
                                class="h-11 flex-1 sm:h-9 sm:flex-none"
                                data-testid="mark-posted"
                                :disabled="Boolean(readOnlyReason) || posting"
                                :title="readOnlyReason ?? undefined"
                                @click="markPosted"
                            >
                                <PhCheck />{{ posted ? 'Mark posted again' : 'Mark roll call posted' }}
                            </Button>
                        </div>
                        <div
                            v-if="report && !report.sent"
                            class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-border pt-4 pb-3 text-compact"
                            data-testid="send-for-review"
                        >
                            <p class="min-w-[14rem] flex-1 text-muted-foreground">
                                Done with the week? Send the weekly report to Platoon Staff. Sending locks this roll call.
                            </p>
                            <Button
                                variant="secondary"
                                class="h-11 w-full sm:h-9 sm:w-auto"
                                :disabled="Boolean(readOnlyReason) || sendingForReview"
                                :title="readOnlyReason ?? undefined"
                                data-testid="send-for-review-open"
                                @click="sendForReview"
                            >
                                <PhPaperPlaneTilt />Send for review
                            </Button>
                        </div>
                    </StepReview>
                </template>

                <!-- The new flow's post step (#703, Story 10.12): copy the post to the forum, then say where it went. -->
                <template v-if="panel === 'post'">
                    <div class="max-w-[760px]">
                        <h2 :id="`step-${step}-title`" ref="stepHeading" tabindex="-1" class="text-heading font-semibold outline-none">Post the roll call</h2>
                        <p class="mt-1 text-muted-foreground">
                            Copy it, start a thread in the section's roll call forum, then paste the thread link here. The portal never posts for you.
                        </p>
                        <Notice v-if="posted" tone="success" class="mt-4" data-testid="posted-state">
                            Roll call posted <TimeAgo :at="posted.at" quiet>{{ postedLabel }}</TimeAgo><template v-if="posted.by"> by {{ posted.by }}</template>
                            <template v-if="copyStale">. Marks changed since you copied it: copy it again before you update the thread.</template>
                        </Notice>
                        <PostCheck v-if="posted" :check="posted.check" class="mt-2" />
                        <div class="mt-5 space-y-4">
                            <component
                                :is="fireteams.flights ? FlightPanel : FireteamPanel"
                                v-if="fireteams"
                                :section-id="section.id"
                                :troopers="orderedRows"
                                :fireteams="fireteams"
                                :editable="editable"
                                :disabled-reason="readOnlyReason"
                                @updated="onFireteams"
                            />
                            <AirframePanel
                                v-if="airframes"
                                :section-id="section.id"
                                :troopers="orderedRows"
                                :airframes="airframes"
                                :editable="editable"
                                :disabled-reason="readOnlyReason"
                                @updated="onAirframe"
                            />
                            <TemplatePick
                                v-if="templatePicker"
                                :picker="templatePicker"
                                :template="currentTemplate"
                                :disabled-reason="templatePickDisabled"
                                :saving="pickingTemplate"
                                :section-id="section.id"
                                :can-edit-templates="canEditTemplates"
                                @pick="pickTemplate"
                            />
                            <ForumPost :post="post" :nickname-href="nicknameHref" />
                        </div>
                        <Button v-if="post.state === 'ready'" variant="primary" size="lg" class="mt-4" data-testid="copy-bbcode" @click="copyBbcode">
                            <MotionCheck v-if="copyPlaying" play class="size-4" data-testid="copied-check" /><PhCopy v-else />{{ copied ? 'Copy again' : 'Copy the post' }}
                        </Button>

                        <div class="mt-8 border-t border-border pt-5" data-testid="post-aside">
                            <p class="font-semibold">Posted it?</p>
                            <p class="mt-0.5 text-caption text-muted-foreground" data-testid="thread-url-hint">
                                Paste the link to the thread. Signatures are read from it, the close step links to it, and Platoon Staff can open it from the report.
                            </p>
                            <div class="mt-2 flex max-w-[560px] flex-wrap gap-2">
                                <Label for="thread-url" class="sr-only">Forum thread link</Label>
                                <Input
                                    id="thread-url"
                                    v-model="threadUrl"
                                    class="min-w-[16rem] flex-1"
                                    type="url"
                                    inputmode="url"
                                    placeholder="Paste the thread link"
                                    :disabled="Boolean(readOnlyReason)"
                                    data-testid="thread-url"
                                />
                                <Button
                                    v-if="!posted"
                                    data-testid="mark-posted"
                                    :disabled="Boolean(readOnlyReason) || posting || !threadUrl.trim()"
                                    :title="readOnlyReason ?? (threadUrl.trim() ? undefined : 'Paste the forum thread link first')"
                                    @click="markPostedAndContinue"
                                >
                                    Mark as posted
                                </Button>
                                <Button
                                    v-else-if="threadLinkChanged"
                                    variant="secondary"
                                    data-testid="save-thread-link"
                                    :disabled="Boolean(readOnlyReason) || posting"
                                    :title="readOnlyReason ?? undefined"
                                    @click="saveThreadLink"
                                >
                                    {{ threadUrl.trim() ? 'Save link' : 'Remove link' }}
                                </Button>
                            </div>
                        </div>
                    </div>
                    <div class="mt-10 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-4">
                        <Button variant="ghost" @click="go(1)"><PhCaretLeft />Create</Button>
                        <div class="flex flex-wrap items-center gap-3">
                            <span v-if="!posted" class="text-caption text-muted-foreground" data-testid="post-missing">Not marked as posted yet</span>
                            <Button variant="primary" :disabled="stepClosed(3)" :title="stepClosed(3) ? stepClosedTitle(3) : undefined" data-testid="post-next" @click="go(3)">Next: sign and mark<PhCaretRight /></Button>
                        </div>
                    </div>
                </template>
                </template>
            </section>

            <!-- Aside: the step's tallies -->
            <aside v-if="!cycle" :class="cn('space-y-4 xl:sticky lg:top-[calc(var(--shell-top,3rem)+5.5rem)]', !(markingPractice && showDrawer) && 'hidden lg:block')" aria-label="Step details">
                <!-- Under the marks list on a phone, beside it on a wide screen (capture-review.html C). -->
                <UnmatchedDrawer
                    v-if="markingPractice && showDrawer"
                    :section-id="section.id"
                    :week="week.date"
                    :players="unmatchedPlayers"
                    :dismissed="dismissedPlayers"
                    :departed="departed"
                    :restore="restoreDismissed"
                    :troopers="rows"
                    :editable="editable"
                    :disabled-reason="readOnlyReason"
                    :before-link="beforeLink"
                    :linked="linkedPlayers"
                    :undo-link="undoLink"
                    @linked="onLinked"
                    @dismissed="onDismissed"
                />
                <div class="hidden space-y-4 lg:block">
                    <Card v-if="panel === 'signatures'" class="gap-0 p-4 text-compact">
                        <p class="mb-1 font-semibold">This week's thread</p>
                        <p class="text-caption text-muted-foreground">Signatures close {{ closesLabel }}.</p>
                        <dl class="mt-3 divide-y divide-border">
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Will attend</dt><dd class="font-medium tabular-nums">{{ counts.willAttend }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Will not attend</dt><dd class="font-medium tabular-nums">{{ counts.cannotAttend }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Make-up requested</dt><dd class="font-medium tabular-nums">{{ counts.makeupRequested }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Excused</dt><dd class="font-medium text-muted-foreground tabular-nums">{{ counts.excusedSignature }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Unsigned</dt><dd :class="cn('font-medium tabular-nums', counts.unsigned && 'text-warning')">{{ counts.unsigned }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">On LOA</dt><dd class="font-medium text-muted-foreground tabular-nums">{{ counts.loa }}</dd></div>
                        </dl>
                    </Card>
                    <!-- Sign and mark (#703, mockup 703-3): the week's tallies, and on to close once it is done. -->
                    <Card v-else-if="panel === 'sign'" class="gap-0 p-4 text-compact" data-testid="sign-tallies">
                        <p class="mb-1 font-semibold">This week</p>
                        <p class="text-caption text-muted-foreground">Signatures close {{ closesLabel }}.</p>
                        <dl class="mt-3 divide-y divide-border">
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Will attend</dt><dd class="font-medium tabular-nums">{{ counts.willAttend }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Unsigned</dt><dd :class="cn('font-medium tabular-nums', counts.unsigned && 'text-warning')">{{ counts.unsigned }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Attended</dt><dd class="font-medium tabular-nums">{{ counts.present }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Not attended</dt><dd :class="cn('font-medium tabular-nums', counts.missed && 'text-destructive')">{{ counts.missed }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Not marked</dt><dd :class="cn('font-medium tabular-nums', counts.unmarked && 'text-warning')">{{ counts.unmarked }}</dd></div>
                        </dl>
                        <Button variant="secondary" class="mt-3 w-full" data-testid="continue-to-close" @click="go(4)">Continue to close<PhCaretRight /></Button>
                        <p class="mt-2 text-caption text-muted-foreground">You can keep editing until you close. A mark you set by hand always wins over the game server.</p>
                    </Card>
                    <Card v-else-if="panel === 'practice'" class="gap-0 p-4 text-compact">
                        <p class="mb-1 font-semibold">Section practice</p>
                        <p class="text-caption text-muted-foreground">Week {{ weekRange }}.</p>
                        <dl class="mt-3 divide-y divide-border">
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Attended</dt><dd class="font-medium tabular-nums">{{ counts.present }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Not attended</dt><dd :class="cn('font-medium tabular-nums', counts.missed && 'text-destructive')">{{ counts.missed }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Excused</dt><dd class="font-medium text-muted-foreground tabular-nums">{{ counts.excused }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Make-up complete</dt><dd class="font-medium tabular-nums">{{ counts.makeup }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Owes a make-up</dt><dd :class="cn('font-medium tabular-nums', makeupOwed.length && 'text-warning')">{{ makeupOwed.length }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">Not marked</dt><dd :class="cn('font-medium tabular-nums', counts.unmarked && 'text-warning')">{{ counts.unmarked }}</dd></div>
                            <div class="flex justify-between py-1.5"><dt class="text-muted-foreground">On LOA</dt><dd class="font-medium text-muted-foreground tabular-nums">{{ counts.loa }}</dd></div>
                        </dl>
                    </Card>
                    <Card v-if="panel === 'post'" class="gap-2 p-4 text-compact" data-testid="post-aside">
                        <p class="font-semibold">Posted it?</p>
                        <p class="text-caption text-muted-foreground">
                            The portal never posts for you. Once this week's thread is up, mark it posted; signatures are read from that thread.
                        </p>
                    </Card>
                    <Card v-if="panel === 'review'" class="gap-0 p-4 text-compact">
                        <p class="mb-2 font-semibold">To finish</p>
                        <ol class="space-y-2.5">
                            <li
                                v-for="(item, index) in [
                                    { label: copyStale ? 'Copy the updated BBCode' : 'Copy the BBCode', done: copied },
                                    { label: 'Start this week\'s thread and paste it in', done: copied && !!posted && !repostNeeded },
                                    { label: 'Mark the roll call posted', done: !!posted && !repostNeeded },
                                ]"
                                :key="item.label"
                                class="flex items-center gap-2.5"
                            >
                                <span
                                    :class="
                                        cn(
                                            'grid size-6 place-items-center rounded-full border border-border bg-card text-caption font-semibold text-muted-foreground',
                                            item.done && 'border-success/35 bg-success/8 text-success',
                                        )
                                    "
                                    aria-hidden="true"
                                >
                                    <PhCheck v-if="item.done" /><template v-else>{{ index + 1 }}</template>
                                </span>
                                <span :class="item.done && 'text-muted-foreground'">{{ item.label }}</span>
                            </li>
                        </ol>
                    </Card>
                    <Card v-if="editable && markingCards" class="gap-1.5 p-4 text-caption text-muted-foreground pointer-coarse:hidden">
                        <p class="mb-1 text-compact font-semibold text-foreground">Keyboard</p>
                        <p class="flex justify-between" data-testid="keyboard-move">
                            <span>Next or previous trooper</span>
                            <span><kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-micro">{{ keyLabel(SHORTCUTS['rollcall.next'].keys[0]) }}</kbd> <kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-micro">{{ keyLabel(SHORTCUTS['rollcall.previous'].keys[0]) }}</kbd></span>
                        </p>
                        <p class="flex justify-between" data-testid="keyboard-mark">
                            <span>Set the mark on the focused card</span><span><kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-micro">{{ markKeys[0] }}</kbd> to <kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-micro">{{ markKeys[1] }}</kbd></span>
                        </p>
                        <p class="flex justify-between">
                            <span>All keyboard shortcuts</span><span><kbd class="rounded-sm border border-border bg-muted px-1 font-mono text-micro">{{ keyLabel(SHORTCUTS.help.keys[0]) }}</kbd></span>
                        </p>
                    </Card>
                </div>
            </aside>
        </div>

            </div>
        </div>

        <!-- Demo mode (Admins): run the capture on a made-up list of who was on the server, instead of the game server. -->
        <Dialog v-model:open="fakeOpen">
            <DialogContent class="gap-3 p-4 sm:max-w-md" data-testid="demo-server-dialog">
                <DialogHeader>
                    <DialogTitle>Make up a server read</DialogTitle>
                    <DialogDescription>
                        Demo mode. Who was "seen" at {{ section.designation }}'s practice this week, and for how many minutes. The capture runs on this list
                        as if the server had sent it: marks, make-ups for other sections and staff seen there all follow. Each trooper needs an identity on
                        the section's game.
                    </DialogDescription>
                </DialogHeader>
                <Label for="demo-server-list" class="sr-only">Who was seen</Label>
                <textarea
                    id="demo-server-list"
                    v-model="fakeList"
                    rows="5"
                    class="w-full rounded-md border border-input bg-card px-2 py-1.5 font-mono text-compact"
                    placeholder="Alpha.A 60&#10;Bravo.B 45&#10;Staff.S 50"
                    data-testid="demo-server-list"
                />
                <div class="flex justify-end gap-2">
                    <Button variant="ghost" @click="fakeOpen = false">Cancel</Button>
                    <Button variant="primary" :disabled="faking || !fakeList.trim()" data-testid="demo-server-run" @click="fakeServerRead">Read this list</Button>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Demo mode (Admins): delete one record of this week, made during the demo. -->
        <Dialog :open="demoDeleting !== null" @update:open="(open) => !open && (demoDeleting = null)">
            <DialogContent v-if="demoDeleting" class="gap-3 p-4 sm:max-w-md" data-testid="demo-delete-dialog">
                <DialogHeader>
                    <DialogTitle>{{ DEMO_DELETES[demoDeleting].title }}</DialogTitle>
                    <DialogDescription>
                        {{ DEMO_DELETES[demoDeleting].body }} Only what was made since demo mode went on can be deleted. This cannot be undone.
                    </DialogDescription>
                </DialogHeader>
                <div class="flex justify-end gap-2">
                    <Button variant="ghost" @click="demoDeleting = null">Cancel</Button>
                    <Button variant="danger" :disabled="demoDeleteBusy" data-testid="demo-delete-confirm" @click="demoDelete">Delete</Button>
                </div>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="pickerOpen">
            <DialogContent class="gap-3 p-4 sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Switch section</DialogTitle>
                    <DialogDescription>Open another section's roll call for the same week.</DialogDescription>
                </DialogHeader>
                <SectionPicker :sections="sections" :current-id="section.id" :week="weekQuery" @picked="pickerOpen = false" />
                <Link :href="listHref" class="text-compact text-muted-foreground underline underline-offset-2 hover:text-foreground" data-testid="picker-all-sections">All sections this week</Link>
            </DialogContent>
        </Dialog>
        <MakeupSourceDialog
            v-model:open="makeupAsk.open"
            :trooper="makeupAsk.trooper"
            :name="makeupAsk.trooper ? displayName(makeupAsk.trooper) : ''"
            :choices="makeupChoices"
            :preset="makeupAsk.preset"
            @confirm="confirmMakeup"
        />
    </div>
</template>
