import { describe, expect, it } from 'vitest';
import {
    KPIS,
    baselineText,
    defaultSendReason,
    formatKpi,
    highlights,
    kpiChange,
    onLeave,
    percent,
    readinessChecks,
    sentenceDiff,
} from '../report';
import { percent as rollupPercent } from '../reportRollup';
import { percent as rosterPercent } from '../roster';

const kpi = (key) => KPIS.find((k) => k.key === key);
const trooper = (id, overrides = {}) => ({ id, name: `PFC T${id}`, rollcall: 'will_attend', status: 'present', atRisk: false, missed: 0, onLoa: false, ...overrides });

describe('KPI formatting', () => {
    it('renders a rate with nothing eligible as a dash, never 0%', () => {
        expect(percent({ numerator: 0, denominator: 0 })).toBeNull();
        expect(formatKpi({ rc: { numerator: 0, denominator: 0 } }, kpi('rc'))).toBe('—');
        expect(formatKpi({ rc: { numerator: 3, denominator: 4 } }, kpi('rc'))).toBe('75%');
    });

    it('colours a change by what it means for that KPI (5.4)', () => {
        expect(kpiChange({ strength: 1 }, kpi('strength'))).toMatchObject({ text: '+1', tone: 'good', direction: 'up' });
        expect(kpiChange({ atRisk: 1 }, kpi('atRisk'))).toMatchObject({ text: '+1', tone: 'bad' });
        expect(kpiChange({ onLoa: -1 }, kpi('onLoa'))).toMatchObject({ text: '-1', tone: 'neutral' });
        expect(kpiChange({ makeups: 3 }, kpi('makeups'))).toMatchObject({ text: '+3', tone: 'neutral' });
        expect(kpiChange({ makeups: 0 }, kpi('makeups'))).toMatchObject({ text: '0', tone: 'neutral', direction: 'flat' });
    });

    it('turns a rate delta in basis points into whole percentage points', () => {
        expect(kpiChange({ spBp: -312 }, kpi('sp'))).toMatchObject({ value: -3, tone: 'bad', unit: 'points' });
    });

    it('rounds a rate to a whole percent with halves up, as the server does before taking a delta', () => {
        expect(percent({ numerator: 37, denominator: 40 })).toBe(93);
        expect(percent({ numerator: 1, denominator: 8 })).toBe(13);
        expect(percent({ numerator: 1, denominator: 3 })).toBe(33);
        expect(percent({ numerator: 0, denominator: 0 })).toBeNull();
    });

    // Floats land 23/40 * 100 just under 57.5, so Math.round once read 57 on the roster and the roll-up (#1025).
    it.each([
        { numerator: 23, denominator: 40, expected: 58 },
        { numerator: 46, denominator: 80, expected: 58 },
        { numerator: 69, denominator: 120, expected: 58 },
        { numerator: 29, denominator: 200, expected: 15 },
        { numerator: 113, denominator: 200, expected: 57 },
    ])('rounds $numerator/$denominator to $expected percent in every helper', ({ numerator, denominator, expected }) => {
        expect(percent({ numerator, denominator })).toBe(expected);
        expect(rollupPercent({ numerator, denominator })).toBe(expected);
        expect(rosterPercent([numerator, denominator])).toBe(expected);
    });

    it('shows no change when there is no delta or the rate had nothing eligible', () => {
        expect(kpiChange(null, kpi('strength'))).toBeNull();
        expect(kpiChange({ rcBp: null }, kpi('rc'))).toBeNull();
    });
});

describe('baselineText', () => {
    it('distinguishes the prior week, a skipped week, and a first report', () => {
        expect(baselineText({ kind: 'prior', week: '2026-09-26T00:00:00+00:00' })).toContain('the week ending 02OCT26 (26SEP26 to 02OCT26)');
        expect(baselineText({ kind: 'no_prior', week: '2026-09-19T00:00:00+00:00' })).toMatch(/No prior baseline.*the week ending 25SEP26 \(19SEP26 to 25SEP26\)/);
        expect(baselineText({ kind: 'first', week: null })).toMatch(/^First report/);
    });

    it('says why no change shows while either week is missing a unit report', () => {
        expect(baselineText({ kind: 'incomplete', week: '2026-09-26T00:00:00+00:00' })).toMatch(/^No change shown: .*the week ending 02OCT26 .*different units/);
    });
});

describe('readinessChecks', () => {
    describe('practice confirmed (#634)', () => {
        const content = { trainingSubject: 'Room clearing', unaccounted: [] };
        const confirmed = (practice) => readinessChecks({ isLeaf: true, troopers: [], content, reviewed: true, practice }).find((c) => c.id === 'confirmed');

        it('is a blocking check until the practice is confirmed, as held or not held', () => {
            expect(confirmed({ confirmed: false, held: null })).toMatchObject({ title: 'Practice confirmed', done: false, blocking: true, next: 'Confirm the practice in roll call' });
            expect(confirmed({ confirmed: true, held: true })).toMatchObject({ done: true, detail: 'Confirmed as held.' });
            expect(confirmed({ confirmed: true, held: false })).toMatchObject({ done: true, detail: 'Confirmed as not held.' });
        });

        it('waits for the platoon leader to keep or move the slot for a clock change (16NOV26)', () => {
            const check = (clockChange) => readinessChecks({ isLeaf: true, troopers: [], content, reviewed: true, practice: { confirmed: true, held: true, clockChange } }).find((c) => c.id === 'clockChange');

            expect(check(null)).toBeUndefined();
            expect(check({ at: '2026-11-01T06:00:00Z', confirmed: null })).toMatchObject({ done: false, blocking: true, detail: expect.stringContaining('Clocks change on 01NOV26') });
            expect(check({ at: '2026-11-01T06:00:00Z', confirmed: { moved: true, by: 'Pike.S' } })).toMatchObject({ done: true, detail: 'Pike.S moved the slot.' });
        });

        it('is not asked of a section with nobody to confirm for, nor of a roll-up', () => {
            expect(confirmed(null)).toBeUndefined();
            expect(readinessChecks({ isLeaf: false, children: [], content, reviewed: true, practice: { confirmed: false } }).map((c) => c.id)).toEqual(['children', 'reviewed']);
        });
    });

    describe('practice slot set', () => {
        const content = { trainingSubject: 'Room clearing', unaccounted: [] };
        const ids = (practice) => readinessChecks({ isLeaf: true, troopers: [], content, reviewed: true, practice }).map((c) => c.id);
        const slot = (practice) => readinessChecks({ isLeaf: true, troopers: [], content, reviewed: true, practice }).find((c) => c.id === 'slot');

        it('is a blocking check, before the confirmation, while the section needs a slot and has none, held week or not', () => {
            expect(slot({ confirmed: true, held: false, slotSet: false })).toMatchObject({ title: 'Practice slot set', done: false, blocking: true, next: 'Set the practice slot in roll call' });
            expect(ids({ confirmed: false, held: null, slotSet: false }).indexOf('slot')).toBe(ids({ confirmed: false, held: null, slotSet: false }).indexOf('confirmed') - 1);
        });

        it('is not listed once the section has a slot, or needs none', () => {
            expect(slot({ confirmed: false, held: null, slotSet: true })).toBeUndefined();
            expect(slot({ confirmed: false, held: null })).toBeUndefined();
            expect(slot(null)).toBeUndefined();
        });
    });

    const content = { trainingSubject: 'Room clearing', unaccounted: [] };

    it('reads the roster checks as not applicable for a section with no troopers', () => {
        const checks = readinessChecks({ isLeaf: true, troopers: [], content, reviewed: false });
        const roster = checks.filter((c) => ['rollcall', 'practice', 'unaccounted'].includes(c.id));

        expect(roster.map((c) => [c.na, c.done, c.count])).toEqual([[true, true, 'n/a'], [true, true, 'n/a'], [true, true, 'n/a']]);
        expect(checks.find((c) => c.id === 'reviewed').na).toBeUndefined();
    });

    it('passes every check for a fully marked, explained, reviewed section', () => {
        const checks = readinessChecks({ isLeaf: true, troopers: [trooper(1), trooper(2)], content, reviewed: true });

        expect(checks.map((c) => c.id)).toEqual(['rollcall', 'practice', 'unaccounted', 'subject', 'reviewed']);
        expect(checks.every((c) => c.done)).toBe(true);
    });

    it('flags unsigned, unmarked and unexplained troopers, leaving LOA out of the roll call count', () => {
        const troopers = [
            trooper(1, { rollcall: 'unsigned' }),
            trooper(2, { status: null }),
            trooper(3, { status: 'missed' }),
            trooper(4, { rollcall: 'unsigned', status: 'loa', onLoa: true }),
        ];
        const checks = Object.fromEntries(
            readinessChecks({ isLeaf: true, troopers, content: { trainingSubject: 'ab', unaccounted: [] }, reviewed: false }).map((c) => [c.id, c]),
        );

        expect(checks.rollcall).toMatchObject({ done: false, count: '2/3', detail: '1 not signed yet, 1 on LOA.' });
        expect(checks.practice).toMatchObject({ done: false, count: '2/3' });
        expect(checks.unaccounted).toMatchObject({ done: false, count: '0/1' });
        expect(checks.subject.done).toBe(false);
        expect(checks.reviewed.done).toBe(false);
    });

    it('counts a reason as explaining the miss', () => {
        const checks = readinessChecks({
            isLeaf: true,
            troopers: [trooper(3, { status: 'missed' })],
            content: { trainingSubject: '', unaccounted: [{ trooper_id: 3, reason: 'sick' }] },
            reviewed: false,
        });

        expect(checks.find((c) => c.id === 'unaccounted')).toMatchObject({ done: true, count: '1/1' });
    });

    it('checks a roll-up for its children instead', () => {
        const children = [
            { id: 1, callsign: '1/1/A', status: 'sent' },
            { id: 2, callsign: '2/1/A', status: 'draft' },
        ];
        const checks = readinessChecks({ isLeaf: false, children, content: {}, reviewed: true });

        expect(checks.map((c) => c.id)).toEqual(['children', 'reviewed']);
        expect(checks[0]).toMatchObject({ done: false, count: '1/2', detail: 'Waiting on 2/1/A.' });
    });
});

describe('defaultSendReason', () => {
    it('is a plain weekly report when nothing is open', () => {
        expect(defaultSendReason([])).toBe('Weekly report');
    });

    it('records open items and missing units so the audit log shows a knowing send', () => {
        expect(defaultSendReason([{ title: 'Training subject filled' }], ['3/1/A'])).toBe(
            'Weekly report, sent with open items: training subject filled; without 3/1/A',
        );
    });
});

describe('highlights', () => {
    it('writes facts from the data, including an at-risk trooper and their reason', () => {
        const list = highlights({
            kpis: { strength: 2, rc: { numerator: 8, denominator: 8 }, sp: { numerator: 6, denominator: 8 }, atRisk: 1, onLoa: 0, makeups: 0 },
            delta: { spBp: 500 },
            troopers: [trooper(1), trooper(2, { status: 'missed', atRisk: true, missed: 2 })],
            reasons: new Map([[2, 'sick']]),
            reasonLabels: { sick: 'Sick' },
            isLeaf: true,
        });
        const text = list.map((h) => h.text).join('\n');

        expect(text).toContain('SP up 5 pts to 75% over 30 days, 0 makeups this week.');
        expect(text).toContain('PFC T2 has missed 2 practices in 30 days and is at-risk. Reason: sick.');
        expect(text).toContain('Roll call signed by 2 of 2');
    });

    it('never counts leave as signed: two on LOA and nobody signed reads 0 of 3, 2 on LOA', () => {
        const kpis = { strength: 5, rc: { numerator: 0, denominator: 0 }, sp: { numerator: 0, denominator: 0 }, atRisk: 0, onLoa: 2, makeups: 0 };
        const troopers = [
            ...[1, 2, 3].map((id) => trooper(id, { rollcall: 'unsigned', status: null })),
            ...[4, 5].map((id) => trooper(id, { rollcall: 'unsigned', status: 'loa', onLoa: true })),
        ];
        const rc = (rows) => highlights({ kpis, delta: null, troopers: rows, reasons: new Map(), reasonLabels: {}, isLeaf: true }).find((h) => h.id === 'rc');

        expect(rc(troopers)).toMatchObject({ tone: 'neutral', text: 'Roll call signed by 0 of 3, 2 on LOA.' });
        expect(rc([...troopers.slice(3), trooper(6, { rollcall: 'excused' }), trooper(7)])).toMatchObject({ tone: 'good', text: 'Roll call signed by 1 of 1, 2 on LOA, 1 excused.' });
        expect(rc(troopers.slice(3)).text).toBe('Nobody due to sign the roll call, 2 on LOA.');
    });

    it('reads leave by the covering LOA too, so a signed or captured week on leave raises no miss or not marked line', () => {
        const kpis = { strength: 2, rc: { numerator: 1, denominator: 1 }, sp: { numerator: 1, denominator: 1 }, atRisk: 0, onLoa: 1, makeups: 0 };
        const covered = trooper(2, { rollcall: 'will_attend', status: 'missed', source: 'auto', loa: { state: 'covered' } });
        const text = highlights({ kpis, delta: null, troopers: [trooper(1), covered], reasons: new Map(), reasonLabels: {}, isLeaf: true })
            .map((h) => h.text)
            .join(' | ');

        expect(onLeave(covered)).toBe(true);
        expect(onLeave(trooper(3, { loa: { state: 'needs_review' } }))).toBe(false);
        expect(text).not.toContain('PFC T2 missed practice');
        expect(text).toContain('Roll call signed by 1 of 1, 1 on LOA, RC 100% over 30 days.');
    });

    it('reads the readiness roll call check over those due as well', () => {
        const troopers = [trooper(1), trooper(2, { rollcall: 'unsigned', status: 'loa', onLoa: true })];
        const check = readinessChecks({ isLeaf: true, troopers, content: { trainingSubject: 'ab', unaccounted: [] }, reviewed: true }).find((c) => c.id === 'rollcall');

        expect(check).toMatchObject({ done: true, count: '1/1', detail: 'Everyone due signed, 1 on LOA.' });
    });

    it('writes nothing when there are no KPIs', () => {
        expect(highlights({ kpis: null })).toEqual([]);
    });
});

describe('sentenceDiff', () => {
    it('marks added, removed and unchanged sentences', () => {
        expect(sentenceDiff('Good week. Comms weak.', 'Good week. Comms better.')).toEqual([
            { kind: 'same', text: 'Good week.' },
            { kind: 'added', text: 'Comms better.' },
            { kind: 'removed', text: 'Comms weak.' },
        ]);
    });
});
