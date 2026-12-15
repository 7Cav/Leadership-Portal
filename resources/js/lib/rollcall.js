import {
    PhArrowUUpLeft,
    PhCalendarCheck,
    PhCheck,
    PhClockCounterClockwise,
    PhMinus,
    PhX,
} from '@phosphor-icons/vue';
import { forumDate, forumZulu, zuluTime } from './forumDate';
import { initialsOf } from './initials';

// The vocabulary of the rollcall screen (Stories 3.7–3.10, mockups/v2/rollcall-r3.html; statuses of 2026-10-30).
// Values are the `attendance.rollcall` / `attendance.status` enums; the order is the order of the buttons on a trooper
// card, so the number keys follow it. Excused shares the warning tone with LOA: the week counts for nothing.

// A trooper's signature on the week's roll call thread. Will attend, will not attend and make-up requested each count
// as signed; excused takes the week out of RC.
export const SIGNATURES = [
    { value: 'will_attend', label: 'Will attend', tone: 'ok', icon: PhCheck },
    { value: 'cannot_attend', label: 'Will not attend', tone: 'bad', icon: PhX },
    { value: 'makeup_requested', label: 'Make-up requested', tone: 'info', icon: PhClockCounterClockwise },
    { value: 'excused', label: 'Excused', tone: 'warn', icon: PhCalendarCheck },
    { value: 'unsigned', label: 'Unsigned', tone: 'neutral', icon: PhMinus },
];

// A Section Practice mark a leader may set by hand. `loa` is derived from LOA data, never chosen. Make-up complete
// covers a practice made up anywhere, the old "Attached" (another section's practice) included.
export const PRACTICE = [
    { value: 'present', label: 'Attended', tone: 'ok', icon: PhCheck },
    { value: 'missed', label: 'Not attended', tone: 'bad', icon: PhX },
    { value: 'excused', label: 'Excused', tone: 'warn', icon: PhCalendarCheck },
    { value: 'makeup', label: 'Make-up complete', tone: 'info', icon: PhArrowUUpLeft },
];

export function optionsFor(kind) {
    return kind === 'signature' ? SIGNATURES : PRACTICE;
}

export function signatureLabel(value) {
    return SIGNATURES.find((option) => option.value === value)?.label ?? 'Unsigned';
}

// Why a week is excused automatically (`trooper.excused` from the server, `Kpi\AutoExcused`): the first week after
// joining the Cav, or after being placed into a section.
const EXCUSED_REASONS = {
    recruit: 'First week after joining the Cav, excused automatically.',
    transfer: 'First week in this section after a transfer, excused automatically.',
};

export function excusedReason(reason) {
    return EXCUSED_REASONS[reason] ?? null;
}

// The reason line of an automatic Excused on a roll call row (13DEC26): "Excused: joined this week", with the day in its
// title, or "Counted: joined this week" once a leader chose Count this week. `trooper.autoExcused` is the server's
// `AutoExcused::detailsFor()` ({ reason, on, counted, countedBy }); a row without it falls back to `excused` alone.
// Shown only while the automatic Excused covers a fact nobody recorded, as before: `kind` narrows that to the signature
// or the practice half, either half when left out. Null when there is nothing to say.
const EXCUSED_WHY = { recruit: 'joined this week', transfer: 'transferred in this week' };
const EXCUSED_EVENT = { recruit: 'Joined the Cav', transfer: 'Placed in this section' };

export function excusedNote(trooper, kind = null) {
    const detail = trooper.autoExcused ?? (trooper.excused ? { reason: trooper.excused, on: null, counted: false, countedBy: null } : null);
    if (!detail || !EXCUSED_WHY[detail.reason]) return null;

    const asExcused = { ...trooper, excused: detail.reason };
    const covers = kind === 'signature' ? autoExcusesSignature(asExcused) : kind === 'practice' ? autoExcusesPractice(asExcused) : autoExcusesSignature(asExcused) || autoExcusesPractice(asExcused);
    if (!covers) return null;

    const event = `${EXCUSED_EVENT[detail.reason]}${detail.on ? ` ${forumDate(`${detail.on}T00:00:00Z`)}` : ''}.`;
    if (detail.counted) {
        return {
            label: `Counted: ${EXCUSED_WHY[detail.reason]}`,
            title: `${event} Counts like any other week${detail.countedBy ? `, set by ${detail.countedBy}` : ''}.`,
            counted: true,
        };
    }

    return { label: `Excused: ${EXCUSED_WHY[detail.reason]}`, title: `${event} The first week is excused automatically.`, counted: false };
}

// The automatic Excused covers a fact only while no one recorded it: an unsigned signature, and a practice mark that is
// empty or an automatic one that is not attended. Whatever a leader sets wins. The server reads the same rule
// (`AutoExcused::excusesSignature()` / `excusesPractice()`).
export function autoExcusesSignature(trooper) {
    return Boolean(trooper.excused) && (!trooper.rollcall || trooper.rollcall === 'unsigned');
}

export function autoExcusesPractice(trooper) {
    if (!trooper.excused) return false;
    if (trooper.status === null || trooper.status === undefined) return true;

    return trooper.source === 'auto' && !['present', 'makeup', 'loa'].includes(trooper.status);
}

// The signature and the practice mark as they count: what was recorded, else the automatic Excused.
export function signatureOf(trooper) {
    return autoExcusesSignature(trooper) ? 'excused' : trooper.rollcall;
}

export function practiceOf(trooper) {
    if (isLocked(trooper)) return 'loa';

    return autoExcusesPractice(trooper) ? 'excused' : (trooper.status ?? null);
}

// A make-up asked for on the roll call and not recorded yet (`KpiService::owesMakeup()`): made up, attended after all,
// excused or on leave settles it. Read from what was recorded, as the server reads it.
export function owesMakeup(trooper) {
    return trooper.rollcall === 'makeup_requested' && !isLocked(trooper) && !['makeup', 'present', 'excused', 'loa'].includes(trooper.status);
}

// The roll call page's "Owes a make-up" list: the server's earlier window weeks (`makeupOwed`, refreshed on each save),
// with this week read live from the cards. Each entry is `{ trooper, weeks }`, weeks oldest first.
export function makeupOwedList(troopers, serverList, week) {
    const earlier = new Map((serverList ?? []).map((row) => [row.trooperId, row.weeks.filter((w) => w !== week)]));

    return troopers
        .map((trooper) => ({ trooper, weeks: [...(earlier.get(trooper.id) ?? []), ...(owesMakeup(trooper) ? [week] : [])] }))
        .filter((row) => row.weeks.length);
}

// A row on a week that has ended whose trooper the placement history keeps on it (`RollcallRoster::placementNote`):
// the badge and its title, or null.
const PLACEMENT_NOTES = {
    moved_out: { label: 'Moved out', title: 'In another unit now, and still on this roll call: they were in this section when the week ended.' },
    joined: { label: 'Joined', title: 'Moved into this section partway through the week.' },
    departed: { label: 'Departed', title: 'No longer on any Cav roster, and still on this roll call: they served this week.' },
};

export function placementNote(value) {
    return PLACEMENT_NOTES[value] ?? null;
}

export function practiceLabel(value) {
    if (value === 'loa') return 'LOA';

    return PRACTICE.find((option) => option.value === value)?.label ?? 'Not marked';
}

// "Will attend", "Attended": a value as it reads inside a sentence, a shared word kept as one ("LOA").
export function inSentence(label) {
    return label === 'LOA' ? label : label.charAt(0).toLowerCase() + label.slice(1);
}

// An LOA-derived row is locked: nothing on it may be set by hand (3.4 / 3.8). The leave comes from the server's
// one coverage definition (`trooper.loa`, `LoaCover::toArray()`); nothing stores an `loa` mark any more, but an
// older stored one still locks its row. A leave that needs review is not coverage, so that row stays markable.
export function isLocked(trooper) {
    return trooper.loa?.state === 'covered' || trooper.status === 'loa';
}

// A trooper's forum username, synced from the roster (2.10); until it syncs, their milpac id —
// never an invented name. Matches the server's `Trooper::display_name` fallback.
export function displayName(trooper) {
    return trooper.name ?? `#${trooper.cavId}`;
}

// The rank insignia Cav serves (`rankIcon`, synced from the roster), only as an https URL on 7cav.us with a plain path,
// since the template writes it into an [IMG] tag; anything else, or none, is empty. The server keeps the same rule
// (`CavRosterEntry::RANK_IMAGE`), so this only guards against a value that slipped past it.
const RANK_ICON = /^https:\/\/7cav\.us\/[A-Za-z0-9._~%/-]{1,200}(\?[0-9]{1,20})?$/;

export function rankIconOf(trooper) {
    return typeof trooper.rankIcon === 'string' && RANK_ICON.test(trooper.rankIcon) ? trooper.rankIcon : '';
}

// The trooper's skill badge (`RollcallRoster::forWeek()`, `qualification`): its image when it is an https address on
// 7cav.us, as the rank insignia must be, else empty, and its name. Both empty when they hold none.
export function qualificationOf(trooper) {
    const badge = trooper.qualification;
    if (!badge || typeof badge.name !== 'string') return { image: '', name: '' };

    return { image: typeof badge.imageUrl === 'string' && RANK_ICON.test(badge.imageUrl) ? badge.imageUrl : '', name: badge.name };
}

// The short rank the forum uses ("SGT"), falling back to the full one.
export function rankOf(trooper) {
    return trooper.rankShort ?? trooper.rank ?? null;
}

// "SGT Vasquez.R" — the server's `display_name` when it sent one.
export function fullName(trooper) {
    return trooper.displayName ?? [rankOf(trooper), displayName(trooper)].filter(Boolean).join(' ');
}

export function initials(trooper) {
    return initialsOf(trooper.name) || '#';
}

// Totals over the section, LOA rows counted on their own (they are neither expected to sign nor
// to attend). Each counts the value as it counts: an automatic Excused is excused, not unsigned or unmarked.
export function countsOf(troopers) {
    const active = troopers.filter((trooper) => !isLocked(trooper));
    const count = (predicate) => active.filter(predicate).length;
    const sig = (value) => count((t) => signatureOf(t) === value);
    const sp = (value) => count((t) => practiceOf(t) === value);

    return {
        total: active.length,
        loa: troopers.length - active.length,
        willAttend: sig('will_attend'),
        cannotAttend: sig('cannot_attend'),
        makeupRequested: sig('makeup_requested'),
        excusedSignature: sig('excused'),
        unsigned: sig('unsigned'),
        present: sp('present'),
        missed: sp('missed'),
        excused: sp('excused'),
        makeup: sp('makeup'),
        unmarked: sp(null),
        makeupOwed: count(owesMakeup),
    };
}

// Where a section's rollcall stands for the week, for the section picker: `{ state, text }`, where
// `state` is `done` (marked posted), `todo` (work left) or `none` (no troopers). The words follow
// the home step matrix; the counts are the server's (`progress` from `weekProgress`), with
// troopers on LOA neither unsigned nor unmarked, as on this screen.
export function sectionStatus(progress) {
    if (!progress) return null;
    // The reply reader found the post in the linked thread wanting (`postFlagged`): posted, but not done.
    if (progress.posted && progress.postFlagged) return { state: 'todo', text: 'Posted · check the thread' };
    if (progress.posted) return { state: 'done', text: 'Posted' };
    if (progress.strength === 0) return { state: 'none', text: 'No troopers' };
    if (!progress.started && progress.strength > progress.onLoa) return { state: 'todo', text: 'Not started' };

    const left = [progress.unsigned && `${progress.unsigned} unsigned`, progress.unmarked && `${progress.unmarked} not marked`].filter(Boolean);

    return { state: 'todo', text: left.length ? left.join(', ') : 'Not posted' };
}

// "3 unlinked players": the count the rollcall header and review step show (#176).
export function unlinkedLabel(count) {
    return `${count} unmatched ${count === 1 ? 'player' : 'players'}`;
}

// What a game's server feeds are called on screen, by `capture_source` value (7.8, 7.9).
export const CAPTURE_SOURCES = { crcon: 'CRCON', battlemetrics: 'BattleMetrics', nightwatch: 'Nightwatch', dragnet: 'DCS Dragnet', demo: 'a demo server read' };

// Where a capture's marks came from (7.8): every feed that answered, since a game read from several training servers
// stores them comma-joined (#389). With none recorded it is "the game server", never "null".
export function captureSourceLabel(source) {
    if (!source) return 'the game server';

    return source
        .split(',')
        .map((feed) => CAPTURE_SOURCES[feed] ?? feed)
        .join(' + ');
}

// Which feed could not be read, for the telemetry notice and its retry (7.9, #176): "Hell Let Loose server (CRCON)",
// so a down feed never reads as an empty server. With no game known for the section it is the plain "Game server".
export function feedLabel(telemetry) {
    if (!telemetry?.platformLabel) return 'Game server';
    const feeds = (telemetry.feeds ?? []).map((feed) => CAPTURE_SOURCES[feed] ?? feed);

    return `${telemetry.platformLabel} server${feeds.length ? ` (${feeds.join(', ')})` : ''}`;
}

// The three steps of the guided week, with whether each is done. `unlinked` is how many players the capture saw that
// no trooper is linked to yet (7.7, #176): the practice step carries the count and stays a warning while any are left,
// so a leader on any step sees that someone who was online is not accounted for, even with every trooper marked.
export function stepsOf(troopers, postedAt = null, unlinked = 0) {
    const c = countsOf(troopers);
    // With nobody in the section there is nothing to sign or mark: neutral, never "All 0 signed".
    const empty = c.total === 0;

    return [
        {
            n: 1,
            title: 'Signatures',
            sub: empty ? 'No troopers' : c.unsigned ? `${c.total - c.unsigned} of ${c.total} signed` : `All ${c.total} signed`,
            state: empty ? 'neutral' : c.unsigned ? 'warn' : 'done',
        },
        {
            n: 2,
            title: 'Section practice',
            sub: empty ? 'No troopers' : c.unmarked ? `${c.unmarked} left to mark` : 'All marked',
            state: c.unmarked || unlinked ? 'warn' : empty ? 'neutral' : 'done',
            unlinked,
        },
        {
            n: 3,
            title: 'Review and post',
            sub: postedAt ? 'Posted' : 'Not posted yet',
            state: postedAt ? 'done' : 'todo',
        },
    ];
}

// The four steps of a week on the new flow (#703): create the roll call with its date and topic, post it, sign and
// mark, then close it for review, which sends the weekly report. `cycle` is what the page knows of the week:
// `{ created, postedAt, practiceAt, confirmed, sent, unlinked }`. Sign and mark is done once everyone has signed and is marked,
// nobody seen on the server is left unaccounted for, and the practice is confirmed; an unsigned trooper keeps it open.
export function cycleStepsOf(troopers, { created = false, postedAt = null, practiceAt = null, confirmed = false, sent = false, unlinked = 0 } = {}) {
    const c = countsOf(troopers);
    const empty = c.total === 0;
    const settled = !c.unmarked && !unlinked;
    // As the story words them (Story 10.12 story match): the practice under Create, the day posted under Post, and how
    // many troopers still need a choice under Sign and mark.
    const open = troopers.filter(needsChoice).length;

    return [
        { n: 1, title: 'Create', sub: created ? (practiceAt ? dayAndTime(practiceAt) : 'Done') : 'Date and topic', state: created ? 'done' : 'todo' },
        { n: 2, title: 'Post', sub: postedAt ? `Posted ${dayOf(postedAt)}` : 'Copy to the forum', state: postedAt ? 'done' : 'todo' },
        {
            n: 3,
            title: 'Sign and mark',
            sub: empty ? 'No troopers' : open ? `${open} still need${open === 1 ? 's' : ''} a choice` : 'Everyone chosen',
            state: empty ? 'neutral' : !settled || c.unsigned ? 'warn' : confirmed ? 'done' : 'todo',
            unlinked,
        },
        { n: 4, title: 'Close for review', sub: sent ? 'Sent for review' : 'Sends the weekly report', state: sent ? 'done' : 'todo' },
    ];
}

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
// "Sat 05DEC26", and with the Zulu time "Sun 06DEC26 19 00Z": the story's day and date in the portal's date style.
function dayOf(value) {
    return `${WEEKDAYS[new Date(value).getUTCDay()]} ${forumDate(value)}`;
}
function dayAndTime(value) {
    return `${dayOf(value)} ${zuluTime(value)}`;
}

// The step a week on the new flow opens on when the URL names none: the first with work left. A sent week opens on
// its last step, which says so. Signatures count only while the thread is still open, as on the three-step flow.
export function cycleLandingStep(troopers, { created = false, postedAt = null, sent = false } = {}, signaturesOpen = true) {
    if (sent) return 4;
    if (!created) return 1;
    if (!postedAt) return 2;
    const c = countsOf(troopers);

    return (signaturesOpen && c.unsigned) || c.unmarked ? 3 : 4;
}

// The step a rollcall opens on when the URL names none: the first one with work left. Signatures
// count only while the thread is still open; once it has closed, the practice marks come first.
// An empty roster has nothing to do and opens on step 1, as before.
export function landingStep(troopers, signaturesOpen) {
    if (!troopers.length) return 1;
    const c = countsOf(troopers);
    if (signaturesOpen && c.unsigned) return 1;

    return c.unmarked ? 2 : 3;
}

// The past weeks around `date` that still need work (`weekStatus` from the server: troopers left
// unmarked, or the rollcall not posted), split into the ones before and after it, newest first.
export function weeksNeedingWork(weekStatus, date) {
    const open = weekStatus
        .filter((week) => week.unmarked > 0 || !week.posted)
        .map((week) => ({ ...week, what: [week.unmarked && `${week.unmarked} not marked`, !week.posted && 'not posted'].filter(Boolean).join(', ') }))
        .sort((a, b) => b.date.localeCompare(a.date));

    return {
        earlier: open.filter((week) => week.date < date),
        later: open.filter((week) => week.date > date),
    };
}

// What the trooper's latest reply on the roll call thread says, when the card should show it beside the signature
// (`trooper.reply`, from the reply reader): a reply with no answer recognised, for the leader to read, or one whose answer
// differs from the signature that stands, which is a leader's set by hand (a reply never overwrites it).
export function replyNote(trooper) {
    const reply = trooper.reply;
    if (!reply) return null;
    if (!reply.answer) return { kind: 'unrecognised', label: 'Replied, but no answer recognised', url: reply.url ?? null };
    if (reply.answer !== trooper.rollcall) return { kind: 'differs', label: `Reply says ${inSentence(signatureLabel(reply.answer))}`, url: reply.url ?? null };

    return null;
}

// A signature a reply gave after the roll call's Cav week ended (`lateSignedAt`, judged by the server's one rule,
// `LateSignature`): a note for leadership on the roll call page and the report draft, never in the post. It
// still counts as signed. `{ label, hint, details }` (the hover and the tap say the same), or null while the trooper is on leave, or once a leader set the signature
// by hand or took it away on the page.
export function lateNote(trooper) {
    if (!trooper.lateSignedAt || isLocked(trooper) || trooper.rollcallSource === 'manual') return null;
    if (!['will_attend', 'cannot_attend', 'makeup_requested'].includes(trooper.rollcall)) return null;

    const when = `Signed ${forumZulu(trooper.lateSignedAt)}, after the week ended`;

    return { label: 'Late', hint: when, details: [when] };
}

// The troopers whose latest reply gave no answer the reader recognised, in the order given, for the list on step 1.
export function unrecognisedReplies(troopers) {
    return troopers.filter((trooper) => trooper.reply && !trooper.reply.answer);
}

// The signature line on a card: who set it, the thread's reply or a leader.
export function signatureLine(trooper, label) {
    if (trooper.rollcall === 'unsigned') return 'Not signed yet';
    if (trooper.rollcall === 'excused') return 'Excused this week';

    return trooper.rollcallSource === 'reply' ? `Signed in the thread: ${label}` : `Signed: ${label}`;
}

// Step 1 groups by signature, the ones to chase first.
export function signatureGroups(troopers) {
    const by = (value) => troopers.filter((t) => !isLocked(t) && signatureOf(t) === value);

    return [
        { id: 'unsigned', title: 'Unsigned', troopers: by('unsigned') },
        { id: 'cannot', title: 'Will not attend', troopers: by('cannot_attend') },
        { id: 'makeup', title: 'Make-up requested', troopers: by('makeup_requested') },
        { id: 'will', title: 'Will attend', troopers: by('will_attend') },
        { id: 'excused', title: 'Excused', troopers: by('excused') },
        { id: 'loa', title: 'On LOA', troopers: troopers.filter(isLocked) },
    ].filter((group) => group.troopers.length);
}

// Step 2 groups by what the trooper said, "will not attend" and "make-up requested" first: those are the marks most
// likely to need a decision. `onlyOpen` narrows to the rows that still need a look.
export function practiceGroups(troopers, onlyOpen = false) {
    const open = (t) => !onlyOpen || practiceOf(t) === null || practiceOf(t) === 'missed' || owesMakeup(t);
    const by = (value) => troopers.filter((t) => !isLocked(t) && signatureOf(t) === value && open(t));

    return [
        { id: 'cannot', title: 'Said they will not attend', hint: 'Check these first', troopers: by('cannot_attend') },
        { id: 'makeup', title: 'Asked for a make-up', hint: 'Mark Make-up complete once it is done', troopers: by('makeup_requested') },
        { id: 'unsigned', title: 'Did not sign', troopers: by('unsigned') },
        { id: 'will', title: 'Said they will attend', troopers: by('will_attend') },
        { id: 'excused', title: 'Excused from the roll call', troopers: by('excused') },
        { id: 'loa', title: 'On LOA', troopers: onlyOpen ? [] : troopers.filter(isLocked) },
    ].filter((group) => group.troopers.length);
}

// The Sign and mark step (Story 10.12): two required choices per trooper, the roll call signing and the attendance at
// SP. Unsigned is not a choice there: it is the empty control, outlined until something is chosen.
export const SIGN_CHOICES = SIGNATURES.filter((option) => option.value !== 'unsigned');

// Still needs a choice: no signing or no SP mark as they count (an automatic Excused counts as chosen). A trooper on
// leave has nothing to choose.
export function needsChoice(trooper) {
    if (isLocked(trooper)) return false;
    const signature = signatureOf(trooper);

    return !signature || signature === 'unsigned' || practiceOf(trooper) === null;
}

// The line under a trooper's name on the Sign and mark step: a make-up still owed, else where the placement history
// keeps them this week.
const PLACEMENT_LINES = { joined: 'Joined this week', moved_out: 'Moved out this week', departed: 'Departed since this week' };

export function choiceSubline(trooper) {
    if (owesMakeup(trooper)) return 'Owes a make-up';

    return PLACEMENT_LINES[trooper.placement] ?? null;
}

// The note row under a trooper on the Sign and mark step: their reply when the card should show it (`replyNote`),
// else "No reply in the thread yet" while they are unsigned. `{ kind, text, url }`, or null.
export function choiceNote(trooper) {
    if (isLocked(trooper)) return null;
    const reply = replyNote(trooper);
    if (reply) return { kind: reply.kind, text: reply.label, url: reply.url };
    if (signatureOf(trooper) === 'unsigned') return { kind: 'none', text: 'No reply in the thread yet', url: null };

    return null;
}

// The stage a section's week is at on the roll call's week list (Story 10.12), by the server's `stage`.
export const STAGES = {
    not_created: { label: 'Not created', tone: 'neutral' },
    created: { label: 'Created · not posted', tone: 'warn' },
    open: { label: 'Posted · open', tone: 'info' },
    ready: { label: 'Ready to close', tone: 'good' },
    late: { label: 'Week ended · not closed', tone: 'bad' },
    closed: { label: 'Closed · sent', tone: 'neutral' },
};
