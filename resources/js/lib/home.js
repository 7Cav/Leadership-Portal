import { loaWrongForumText } from '@/lib/loaStatus';
import { KPIS, changeTone, kpiValue } from '@/lib/report';
import { forumDate, weekLabel } from '@/lib/forumDate';

// Presentation rules for the Home dashboard tiles (Story 5.9). The numbers come from the server
// (KpiService and sent snapshots, AD-21); this only turns them into a series per KPI.

// The figure labels of the picked Home briefing (Story 10.15). `KPIS` carries the order, polarity and delta keys.
const LABELS = {
    // The rollcall population the rates are over; the headcount with staff is in its tooltip (#424).
    strength: 'Strength',
    rc: 'RC % · 30d',
    sp: 'SP % · 30d',
    atRisk: 'At risk',
    onLoa: 'On LOA',
    makeups: 'Make-ups',
};

export const TILES = KPIS.map((kpi) => ({ ...kpi, label: LABELS[kpi.key] }));

// One KPI over the trailing whole weeks (oldest first) and now. A week that has no sent snapshot
// for the whole scope is a gap (`value: null`), never an estimate.
export function tileSeries(kpi, current, history) {
    return [
        ...history.map((point) => ({ week: point.week, value: kpiValue(point.kpis, kpi), reported: point.kpis !== null && point.kpis !== undefined, live: false })),
        { week: null, value: kpiValue(current, kpi), reported: true, live: true },
    ];
}

// A sparkline needs at least two sent weeks behind the live point: with only one, the "line" is a single diagonal
// segment that reads as broken, so the tile says it is building history instead.
export function hasTrend(series) {
    return series.filter((point) => point.value !== null).length >= 3 && series.some((point) => !point.live && point.value !== null);
}

// The change since the latest sent week, in the shape `Delta` takes; null without a baseline.
export function tileChange(kpi, series) {
    const now = series[series.length - 1].value;
    const before = [...series.slice(0, -1)].reverse().find((point) => point.value !== null)?.value;
    if (now === null || before === undefined) return null;

    const value = now - before;
    const tone = changeTone(value, kpi);

    return {
        value,
        text: `${value > 0 ? '+' : ''}${value}`,
        direction: value === 0 ? 'flat' : value > 0 ? 'up' : 'down',
        tone,
        unit: kpi.rate ? 'points' : '',
    };
}

// The week's step matrix and lanes. Every state here is "done" or "not yet": the portal defines no
// per-step deadline, so a step is never shown as overdue on a guess.

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

export const STEPS = ['Roll call posted', 'Roll call signed', 'SP held', 'Attendance marked', 'Report sent'];

const weekday = (value) => WEEKDAYS[new Date(value).getUTCDay()];

// Those on the roll call with nothing to sign: on LOA, or excused automatically. Left out of both numbers, as RC
// leaves them out on the reports, and named after them.
function awayText(step) {
    const parts = [step.onLoa ? `${step.onLoa} on LOA` : null, step.excused ? `${step.excused} excused` : null].filter(Boolean);

    return parts.length ? `, ${parts.join(', ')}` : '';
}

// One section's five cells: `{ state: ok | wait | none, text }`, and for the signed step a
// `percent` (null when the section has no troopers, or nobody due to sign). Signed is of `due`, the
// troopers who have something to sign; `strength` stands in for it where a step carries no `due`.
export function stepCells(step) {
    const hasTroopers = step.strength > 0;
    const due = step.due ?? step.strength;

    return {
        posted: step.postedAt ? { state: 'ok', text: weekday(step.postedAt) } : { state: 'wait', text: 'Not posted' },
        signed: {
            state: !hasTroopers ? 'none' : step.signed >= due ? 'ok' : 'wait',
            text: !hasTroopers ? 'No troopers' : `${due ? `${step.signed} of ${due} signed` : 'Nobody to sign'}${awayText(step)}`,
            percent: hasTroopers && due ? Math.round((step.signed / due) * 100) : null,
        },
        held: step.held ? { state: 'ok', text: 'Held' } : { state: 'wait', text: 'Not held' },
        marked: !hasTroopers
            ? { state: 'none', text: 'No troopers' }
            : { state: step.marked === step.strength ? 'ok' : 'wait', text: `${step.marked} of ${step.strength} marked` },
        report: {
            sent: { state: 'ok', text: step.sentAt ? `Sent ${weekday(step.sentAt)}` : 'Sent' },
            draft: { state: 'warn', text: 'Draft' },
            not_started: { state: 'wait', text: 'Not started' },
        }[step.report],
    };
}

// The week bar's five lanes: the same steps added up across every section in scope.
export function laneTotals(steps) {
    const count = (predicate) => steps.filter(predicate).length;
    const sum = (key) => steps.reduce((total, step) => total + step[key], 0);
    const lane = (label, done, of, text) => ({ label, done, of, text, fill: of ? done / of : 0, complete: of > 0 && done === of });

    const due = steps.reduce((total, step) => total + (step.due ?? step.strength), 0);
    const sent = count((step) => step.report === 'sent');
    const draft = count((step) => step.report === 'draft');

    return [
        lane('Roll call posted', count((step) => step.postedAt), steps.length, `${count((step) => step.postedAt)} of ${steps.length} posted`),
        lane('Roll call signed', sum('signed'), due, `${sum('signed')} of ${due} signed`),
        lane('SP held', count((step) => step.held), steps.length, `${count((step) => step.held)} of ${steps.length} held`),
        lane('Attendance marked', sum('marked'), sum('strength'), `${sum('marked')} of ${sum('strength')} marked`),
        lane('Report sent', sent, steps.length, `${sent} sent, ${draft} draft, ${steps.length - sent - draft} not started`),
    ];
}

// A unit in words: its name ("2nd Section"), and with `parent` the unit above it too ("2nd Section, 1st Platoon"), since two
// sections share a name across platoons. The callsign stands in for a unit the server sent without a name.
const named = (unit) => unit.name ?? unit.designation;
const withParent = (unit) => (unit.parent ? `${named(unit)}, ${unit.parent}` : named(unit));
// A unit with its callsign ("2nd Section 2/1/A/1-7"): on a long list of reports, sections share names across platoons and
// companies, so the callsign is what tells them apart (11DEC26).
const withCode = (unit) => (unit.name && unit.designation && unit.designation !== unit.name ? `${unit.name} ${unit.designation}` : named(unit));

// One "Needs you" line on Home (Story 10.15): what the item is, the detail under it and the action its link takes, in
// words as the picked briefing says them ("3rd Section report not started", "PFC L. Brandt is at risk"). The same
// kinds and links as the grouped Needs attention list, said as a sentence for the numbered briefing list.
export function attentionLine(item) {
    const where = item.section ? ` in ${withParent(item.section)}` : '';
    const weeks = (list) => `${list.length === 1 ? 'the week' : 'the weeks'} ${list.map(weekLabel).join(', ')}`;

    switch (item.kind) {
        case 'clock_change':
            return {
                label: `${withParent(item.unit)}: confirm the practice slot`,
                detail: `Clocks ${item.phase === 'before' ? 'change' : 'changed'} on ${forumDate(item.at)}: keep or move the practice slot`,
                action: 'Open roll call',
            };
        case 'holding':
            return {
                label: `${withCode(item.unit)} report ${item.status === 'draft' ? 'is a draft' : 'not started'}`,
                detail: `Holding up ${withCode(item.holds)}`,
                action: 'Open report',
            };
        case 'loa_review': {
            const type = item.typeLabel ?? 'LOA';
            const misfiled = loaWrongForumText(item.wrongForum);
            // A post in the wrong LOA forum (11DEC26): it counts as leave once it is reposted where it belongs.
            if (misfiled) {
                return {
                    label: `${item.trooper.displayName}: ${type} posted in the wrong forum`,
                    detail: misfiled,
                    action: item.section ? 'Open roll call' : 'Open trooper',
                };
            }
            return {
                label: `${item.trooper.displayName}: ${type} post needs review`,
                detail: [`The LOA sync could not read it${where}`, item.reviewReason].filter(Boolean).join('. '),
                action: item.section ? 'Open roll call' : 'Open trooper',
            };
        }
        // Setup a section's roll call needs (milestone 0.9.0): one line per code, with the code to give S6.
        case 'setup_gap': {
            const what = `${item.short.charAt(0).toLowerCase()}${item.short.slice(1)}`;
            return {
                label: item.sections.length === 1 ? `${withParent(item.sections[0])}: ${what}` : `${item.short} in ${item.sections.length} sections`,
                detail: `Contact S6 with code ${item.code}`,
                action: 'Open roll call',
            };
        }
        case 'makeup_owed':
            return {
                label: `${item.trooper.displayName} owes a make-up`,
                detail: `Make-up requested for ${weeks(item.weeks)}${where}`,
                action: item.section ? 'Open roll call' : 'Open trooper',
            };
        default:
            return {
                label: `${item.trooper.displayName} is at risk`,
                detail: `Missed ${item.missed} of the last ${item.windowWeeks} practices`,
                action: 'Open trooper',
            };
    }
}

// One "Needs you" line for the reports still out under one battalion or company, on a regiment or battalion Home
// (11DEC26): the count, how many of them are drafts, and the roll-up that lists them.
export function holdingGroupLine(group) {
    const notStarted = group.holding - group.drafts;
    const parts = [group.drafts ? `${group.drafts} ${group.drafts === 1 ? 'draft' : 'drafts'}` : null, notStarted ? `${notStarted} not started` : null].filter(Boolean);

    return {
        label: `${withCode(group.unit)}: ${group.holding} ${group.holding === 1 ? 'report' : 'reports'} not sent`,
        detail: parts.join(', '),
        action: 'Open roll-up',
    };
}
