import { shownCallsign } from './callsign';
import { forumDate, weekPhrase, zuluTime } from '@/lib/forumDate';
import { isLocked, owesMakeup, practiceOf, signatureOf } from '@/lib/rollcall';

// Presentation rules for the weekly report screen (Stories 5.3–5.5, mockups/v2/report-p3.html).
// The numbers themselves come from the server (KpiService, AD-21); this file only formats them,
// colours their change and turns the week's facts into the readiness checklist and the
// highlights a leader reviews before sending.

// The six KPIs in report order. `polarity` is what an increase means (5.4): +1 good, -1 needs
// attention, 0 neither (see changeTone). `deltaKey` is the matching field of the server's delta (rates in basis points).
export const KPIS = [
    { key: 'strength', label: 'Strength', polarity: 1, deltaKey: 'strength' },
    { key: 'rc', label: 'RC % · 30d', polarity: 1, deltaKey: 'rcBp', rate: true },
    { key: 'sp', label: 'SP % · 30d', polarity: 1, deltaKey: 'spBp', rate: true },
    { key: 'atRisk', label: 'At risk', polarity: -1, deltaKey: 'atRisk' },
    { key: 'onLoa', label: 'On LOA', polarity: 0, deltaKey: 'onLoa' },
    { key: 'makeups', label: 'Make-ups', polarity: 0, deltaKey: 'makeups' },
];

// A ratio as a whole percent, halves up, or null when nothing was eligible — rendered "—", never 0%. Worked in
// integers, as `Ratio::percent()` on the server, which takes a rate's delta between these same whole percents.
export function percent(ratio) {
    if (!ratio || !ratio.denominator) return null;

    return Math.floor((200 * ratio.numerator + ratio.denominator) / (2 * ratio.denominator));
}

export function kpiValue(kpis, kpi) {
    if (!kpis) return null;

    return kpi.rate ? percent(kpis[kpi.key]) : kpis[kpi.key];
}

export function formatKpi(kpis, kpi) {
    const value = kpiValue(kpis, kpi);
    if (value === null || value === undefined) return '—';

    return kpi.rate ? `${value}%` : String(value);
}

// Whether a KPI's change is good, bad or neutral: no change is neutral, and so is any change of a KPI with no polarity
// (LOA and make-ups, Epic 5: more leave or more make-ups is neither a win nor a worry, so it is never green or red).
export function changeTone(value, kpi) {
    if (value === 0 || !kpi.polarity) return 'neutral';

    return (value > 0) === (kpi.polarity > 0) ? 'good' : 'bad';
}

// The change shown beside a KPI: a signed whole number (rates in percentage points), its direction, and whether that
// direction is good, bad or neutral (no change, or a KPI with no polarity; see changeTone). Null when there is no change
// to report — a rate that had nothing eligible in either week.
export function kpiChange(delta, kpi) {
    const raw = delta?.[kpi.deltaKey];
    if (raw === null || raw === undefined) return null;

    const value = kpi.rate ? Math.round(raw / 100) : raw;
    const tone = changeTone(value, kpi);

    return {
        value,
        text: `${value > 0 ? '+' : ''}${value}`,
        direction: value === 0 ? 'flat' : value > 0 ? 'up' : 'down',
        tone,
        unit: kpi.rate ? 'points' : '',
    };
}

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

// `Sat 10OCT26 23 59Z` (hair space), or `Sat 10OCT26 2359Z` with `{ plain: true }` for copied text.
export function stamp(value, options = {}) {
    if (!value) return null;

    return `${WEEKDAYS[new Date(value).getUTCDay()]} ${forumDate(value)} ${zuluTime(value, options)}`;
}

export function timeOf(value) {
    return value ? zuluTime(value) : null;
}

export function unitLabel(unit) {
    return shownCallsign(unit?.callsign) || unit?.name || '';
}

// What the deltas are measured against (5.4), as one sentence under the KPI grid.
export function baselineText(baseline) {
    if (baseline?.kind === 'prior') return `Change compared with your sent report for the ${weekPhrase(baseline.week)}.`;
    if (baseline?.kind === 'incomplete') {
        return `No change shown: this week or the ${weekPhrase(baseline.week)} is missing a unit's report, so the two cover different units.`;
    }
    if (baseline?.kind === 'no_prior') {
        return `No prior baseline: last week was not sent. The last sent report is for the ${weekPhrase(baseline.week)}.`;
    }

    return 'First report: no earlier sent report to compare with.';
}

// On leave for the week by the one LOA rule (`LoaCoverage`): the KPI reading's `onLoa`, the covering leave (`loa`), or an
// older stored LOA mark. Such a week reads LOA on both halves whatever was signed or captured, as the roll call shows it.
export const onLeave = (t) => Boolean(t.onLoa) || isLocked(t);
const isLoa = onLeave;

// The week's roll call as RC counts it: signed means signed, of those due. Troopers on leave and those excused (by a
// leader or automatically in a first week, 2026-10-30) have nothing to sign, so they are left out of both numbers and
// named after them, as Home's Roll call signed does: "3 of 5, 2 on LOA".
export function rollcallTally(troopers) {
    const rows = troopers ?? [];
    const loa = rows.filter(isLoa).length;
    const excused = rows.filter((t) => !isLoa(t) && signatureOf(t) === 'excused').length;
    const due = rows.filter((t) => !isLoa(t) && signatureOf(t) !== 'excused');
    const signed = due.filter((t) => signatureOf(t) !== 'unsigned').length;
    const away = [loa ? `${loa} on LOA` : null, excused ? `${excused} excused` : null].filter(Boolean).join(', ');

    return { signed, due: due.length, loa, excused, away: away ? `, ${away}` : '' };
}
const practiceOut = (t) => isLoa(t) || practiceOf(t) === 'excused';

// The week's unaccounted troopers: marked missed with no makeup. Each needs a reason (5.5).
export function unaccountedTroopers(troopers) {
    return (troopers ?? []).filter((t) => t.status === 'missed');
}

// The readiness checklist (P3). `content` is the leader's live form state; `reviewed` the local
// "I have read the preview" tick. Leaf and roll-up reports check different things. `suggested` lists the troopers
// whose reason is a pre-selected suggestion the leader has not kept yet: their check stays open until they do.
// `practice` is `{ confirmed, held, slotSet }` for a section with troopers on its roll call, null when nothing needs
// confirming. Its checks are `blocking`, since the server refuses the send until the practice is confirmed as held or not
// held, and, when the section needs a weekly practice slot (`slotSet` false), until it has one.
export function readinessChecks({ isLeaf, troopers, children, content, reviewed, suggested = [], practice = null }) {
    const reviewCheck = {
        id: 'reviewed',
        title: 'Notes reviewed',
        done: reviewed,
        count: '',
        detail: reviewed ? 'You read the preview as command will see it.' : 'Read the preview, then confirm under your notes.',
        next: 'Read the preview and confirm your notes',
    };

    if (!isLeaf) {
        const kids = children ?? [];
        const sent = kids.filter((c) => c.status === 'sent').length;
        const waiting = kids.filter((c) => c.status !== 'sent').map(unitLabel);

        return [
            {
                id: 'children',
                title: 'Every unit has sent',
                done: waiting.length === 0,
                count: `${sent}/${kids.length}`,
                detail: waiting.length ? `Waiting on ${waiting.join(', ')}.` : 'Every report below you is in.',
                next: `Wait for ${waiting.join(', ')}, or send without them`,
            },
            reviewCheck,
        ];
    }

    const roster = troopers ?? [];
    const tally = rollcallTally(roster);
    const eligible = roster.filter((t) => !practiceOut(t));
    const marked = eligible.filter((t) => t.status !== null).length;
    const unmarked = eligible.filter((t) => t.status === null);
    const unaccounted = unaccountedTroopers(roster);
    const reasons = new Map((content.unaccounted ?? []).map((row) => [row.trooper_id, row.reason]));
    const explained = unaccounted.filter((t) => reasons.get(t.id)).length;
    const toConfirm = unaccounted.filter((t) => !reasons.get(t.id) && suggested.includes(t.id));
    const subject = (content.trainingSubject ?? '').trim();
    // A section with no troopers has no roll call, practice or misses to check: those read as not applicable (they do
    // not hold the send back), never as 0/0 done.
    const notApplicable = (check) =>
        roster.length ? check : { ...check, done: true, na: true, count: 'n/a', detail: 'No troopers in this section.' };

    return [
        ...[
            {
                id: 'rollcall',
                title: 'Roll call complete',
                done: tally.signed === tally.due,
                count: `${tally.signed}/${tally.due}`,
                detail: tally.signed === tally.due ? `Everyone due signed${tally.away}.` : `${tally.due - tally.signed} not signed yet${tally.away}.`,
                next: 'Chase the unsigned troopers in roll call',
            },
            {
                id: 'practice',
                title: 'Practice marked',
                done: unmarked.length === 0,
                count: `${marked}/${eligible.length}`,
                detail: unmarked.length ? `${unmarked.map((t) => t.name).join(', ')} not marked.` : 'Every trooper has a practice mark.',
                next: 'Mark the rest of practice in roll call',
            },
        ].map(notApplicable),
        ...(practice && practice.slotSet === false
            ? [
                  {
                      id: 'slot',
                      title: 'Practice slot set',
                      done: false,
                      count: '',
                      detail: "Set your section's regular practice time on the roll call. It is set once and kept every week, and the report cannot be sent until it is.",
                      next: 'Set the practice slot in roll call',
                      blocking: true,
                  },
              ]
            : []),
        ...(practice
            ? [
                  {
                      id: 'confirmed',
                      title: 'Practice confirmed',
                      done: practice.confirmed,
                      count: '',
                      detail: practice.confirmed
                          ? practice.held === false
                              ? 'Confirmed as not held.'
                              : 'Confirmed as held.'
                          : 'Say on the roll call whether the practice was held. The report cannot be sent until you do.',
                      next: 'Confirm the practice in roll call',
                      blocking: true,
                  },
              ]
            : []),
        // A clock change in the week before it or the week of it (16NOV26): the platoon leader keeps or moves the slot.
        ...(practice?.clockChange
            ? [
                  {
                      id: 'clockChange',
                      title: 'Practice slot confirmed for the clock change',
                      done: Boolean(practice.clockChange.confirmed),
                      count: '',
                      detail: practice.clockChange.confirmed
                          ? `${practice.clockChange.confirmed.by ?? 'Your platoon leader'} ${practice.clockChange.confirmed.moved ? 'moved' : 'kept'} the slot.`
                          : `Clocks change on ${forumDate(practice.clockChange.at)}. Your platoon leader keeps or moves the practice slot on the roll call. The report cannot be sent until then.`,
                      next: 'Ask your platoon leader to confirm the practice slot',
                      blocking: true,
                  },
              ]
            : []),
        ...[
            {
                id: 'unaccounted',
                title: 'Unaccounted troopers explained',
                done: explained === unaccounted.length,
                count: `${explained}/${unaccounted.length}`,
                detail:
                    explained === unaccounted.length
                        ? 'Every miss without a makeup has a reason command can read.'
                        : toConfirm.length === unaccounted.length - explained
                          ? `${plural(toConfirm.length, 'suggested reason')} to keep or change.`
                          : `${unaccounted.length - explained} ${unaccounted.length - explained === 1 ? 'miss has' : 'misses have'} no reason yet.`,
                next: `Choose a reason for ${unaccounted.filter((t) => !reasons.get(t.id)).map((t) => t.name).join(' and ')}`,
            },
        ].map(notApplicable),
        {
            id: 'subject',
            title: 'Training subject filled',
            done: subject.length >= 3,
            count: '',
            detail: subject.length >= 3 ? `"${subject}"` : 'Command uses it to track what each section trained.',
            next: 'Fill in the training subject',
        },
        reviewCheck,
    ];
}

// The reason recorded with a send (AD-16). Prefilled and editable; an incomplete report says
// which checks were still open, so the audit log shows it was sent knowingly.
export function defaultSendReason(openChecks, missingUnits = []) {
    const open = openChecks.map((c) => c.title.toLowerCase());
    const parts = [];
    if (open.length) parts.push(`open items: ${open.join(', ')}`);
    if (missingUnits.length) parts.push(`without ${missingUnits.join(', ')}`);

    return parts.length ? `Weekly report, sent with ${parts.join('; ')}` : 'Weekly report';
}

function plural(n, word) {
    return `${n} ${word}${n === 1 ? '' : 's'}`;
}

// Highlights written from the week's data (P3). Facts only: each sentence restates something the
// KPIs or the trooper rows already show, so it can never claim what the data does not.
export function highlights({ kpis, delta, troopers, reasons, reasonLabels, children, isLeaf }) {
    if (!kpis) return [];

    const list = [];
    const sp = percent(kpis.sp);
    const spChange = kpiChange(delta, KPIS[2]);
    const makeups = plural(kpis.makeups, 'makeup');

    if (sp === null) {
        list.push({ id: 'sp', icon: 'minus', tone: 'neutral', text: `No practice held in the last 30 days yet, ${makeups} this week.` });
    } else if (spChange && spChange.value !== 0) {
        list.push({
            id: 'sp',
            icon: spChange.direction === 'up' ? 'up' : 'down',
            tone: spChange.tone,
            text: `SP ${spChange.direction} ${Math.abs(spChange.value)} pts to ${sp}% over 30 days, ${makeups} this week.`,
        });
    } else {
        list.push({ id: 'sp', icon: 'minus', tone: 'neutral', text: `SP at ${sp}% over 30 days, ${makeups} this week.` });
    }

    if (!isLeaf) {
        const kids = children ?? [];
        const sent = kids.filter((c) => c.status === 'sent');
        const waiting = kids.filter((c) => c.status !== 'sent').map(unitLabel);
        list.push({
            id: 'children',
            icon: 'stack',
            tone: waiting.length ? 'warn' : 'good',
            text: waiting.length
                ? `${sent.length} of ${kids.length} sent. Waiting on ${waiting.join(', ')}.`
                : `All ${kids.length} reports below this one are in.`,
        });
        sent.filter((c) => c.trainingSubject).forEach((c) =>
            list.push({ id: `trained-${c.id}`, icon: 'target', tone: 'neutral', text: `${unitLabel(c)} trained ${c.trainingSubject}.` }),
        );
        if (kpis.atRisk > 0) {
            list.push({ id: 'risk', icon: 'warning', tone: 'bad', text: `${plural(kpis.atRisk, 'trooper')} at-risk across the sent reports.` });
        }

        return list;
    }

    const rows = troopers ?? [];
    const reasonOf = (id) => reasons?.get(id);
    const reasonText = (id) => (reasonOf(id) ? `Reason: ${reasonLabels[reasonOf(id)].toLowerCase()}.` : 'No reason recorded yet.');

    rows.filter((t) => t.atRisk).forEach((t) =>
        list.push({ id: `risk-${t.id}`, icon: 'warning', tone: 'bad', text: `${t.name} has missed ${t.missed} practices in 30 days and is at-risk. ${reasonText(t.id)}` }),
    );
    rows.filter((t) => t.status === 'missed' && !t.atRisk && !isLoa(t)).forEach((t) =>
        list.push({ id: `miss-${t.id}`, icon: 'miss', tone: 'bad', text: `${t.name} missed practice with no makeup. ${reasonText(t.id)}` }),
    );

    const unmarked = rows.filter((t) => practiceOf(t) === null && !isLoa(t));
    if (unmarked.length && rows.length) {
        list.push({ id: 'unmarked', icon: 'question', tone: 'warn', text: `${plural(unmarked.length, 'trooper')} not marked for this week's practice yet.` });
    }

    if (rows.length) {
        const tally = rollcallTally(rows);
        const rc = percent(kpis.rc);
        const signedText = tally.due ? `Roll call signed by ${tally.signed} of ${tally.due}` : 'Nobody due to sign the roll call';
        list.push({
            id: 'rc',
            icon: 'signature',
            tone: tally.signed === tally.due ? 'good' : 'neutral',
            text: `${signedText}${tally.away}${rc === null ? '' : `, RC ${rc}% over 30 days`}.`,
        });
    }

    rows.filter(owesMakeup).forEach((t) =>
        list.push({ id: `owed-${t.id}`, icon: 'makeup', tone: 'warn', text: `${t.name} asked for a make-up and has none recorded yet.` }),
    );
    rows.filter((t) => !isLoa(t) && practiceOf(t) === 'excused').forEach((t) =>
        list.push({ id: `exc-${t.id}`, icon: 'excused', tone: 'neutral', text: `${t.name} is excused this week${t.excused && t.status === null ? ', automatically in their first week' : ''}.` }),
    );

    return list;
}

// A sent report's highlights: only what the frozen snapshot and its notes hold (AD-12).
export function frozenHighlights({ kpis, delta, unaccounted, names, reasonLabels, missingChildren }) {
    const list = highlights({ kpis, delta, troopers: [], isLeaf: true });
    (unaccounted ?? []).forEach((row) =>
        list.push({
            id: `ua-${row.trooper_id}`,
            icon: 'miss',
            tone: 'bad',
            text: `${names[row.trooper_id] ?? 'A trooper no longer in the section'} missed practice. Reason: ${reasonLabels[row.reason]?.toLowerCase() ?? row.reason}.`,
        }),
    );
    if (missingChildren?.length) {
        list.push({ id: 'missing', icon: 'stack', tone: 'warn', text: `Sent without ${plural(missingChildren.length, 'unit')} that had not reported.` });
    }

    return list;
}

// Sentence-level diff of two notes, for History's "changes vs previous".
export function sentenceDiff(before, after) {
    const split = (text) =>
        (text ?? '')
            .split(/(?<=[.!?])\s+/)
            .map((s) => s.trim())
            .filter(Boolean);
    const a = split(before);
    const b = split(after);

    return [
        ...b.map((text) => ({ kind: a.includes(text) ? 'same' : 'added', text })),
        ...a.filter((text) => !b.includes(text)).map((text) => ({ kind: 'removed', text })),
    ];
}
