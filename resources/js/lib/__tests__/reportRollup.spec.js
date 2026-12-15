import { describe, expect, it } from 'vitest';
import {
    dayTime,
    defaultExpanded,
    displayStatus,
    indexTree,
    outlineLine,
    shortName,
    percent,
    points,
    progress,
    reminderText,
    unitLabel,
    visibleRows,
} from '../reportRollup';

const kpis = (rc = [3, 4]) => ({ strength: 4, rc: { numerator: rc[0], denominator: rc[1] }, sp: { numerator: 1, denominator: 2 }, atRisk: 0, onLoa: 0, makeups: 0 });
const node = (id, type, status, children = [], extra = {}) => ({
    id, type, status, children, name: `Unit ${id}`, callsign: `${id}/A`, holding: false, live: status !== 'sent',
    open: status !== 'sent' || children.some((c) => c.open), kpis: kpis(), delta: null, coverage: null, reportUrl: `/reports/${id}/2026-10-03`, ...extra,
});

// company 1 ─┬─ platoon 2 ─┬─ section 4 (sent)
//            │             └─ section 5 (draft)
//            └─ platoon 3 ─── section 6 (sent)
function tree() {
    const p2 = node(2, 'platoon', 'draft', [node(4, 'section', 'sent'), node(5, 'section', 'draft')], { holding: true });
    const p3 = node(3, 'platoon', 'sent', [node(6, 'section', 'sent')]);

    return [node(1, 'company', 'not_started', [p2, p3], { holding: true })];
}

describe('reportRollup helpers', () => {
    it('shows holding for an unsent unit waiting on the chain, otherwise its own status', () => {
        expect(displayStatus({ status: 'sent', holding: false })).toBe('sent');
        expect(displayStatus({ status: 'draft', holding: true })).toBe('holding');
        expect(displayStatus({ status: 'not_started', holding: false })).toBe('not_started');
    });

    it('formats ratios as whole percentages and n/a as null, never 0%', () => {
        expect(percent({ numerator: 2, denominator: 3 })).toBe(67);
        expect(percent({ numerator: 0, denominator: 0 })).toBeNull();
        expect(points(2080)).toBe(20.8);
        expect(points(-300)).toBe(-3);
        expect(points(null)).toBeNull();
    });

    it('formats timestamps in UTC with the forum date', () => {
        expect(dayTime('2026-10-10T23:59:00+00:00')).toBe('Sat 10OCT26 23\u200A59Z');
    });

    it('opens the top two levels by default', () => {
        expect([...defaultExpanded(tree())].sort()).toEqual([1, 2, 3]);
    });

    it('walks visible rows depth-first, hiding collapsed children and, when filtered, sent branches', () => {
        const roots = tree();
        const all = visibleRows(roots, { expanded: new Set([1, 2, 3]), filter: 'all' }).map((r) => r.node.id);
        const open = visibleRows(roots, { expanded: new Set([1, 2, 3]), filter: 'open' }).map((r) => r.node.id);
        const collapsed = visibleRows(roots, { expanded: new Set([1]), filter: 'all' });

        expect(all).toEqual([1, 2, 4, 5, 3, 6]);
        expect(open).toEqual([1, 2, 5]);
        expect(collapsed.map((r) => [r.node.id, r.level, r.parentId, r.expanded])).toEqual([[1, 1, null, true], [2, 2, 1, false], [3, 2, 1, false]]);
    });

    it('indexes every node with its parent and level', () => {
        const byId = indexTree(tree());

        expect(byId.get(5)).toMatchObject({ parentId: 2, level: 3 });
        expect(byId.get(1)).toMatchObject({ parentId: null, level: 1 });
    });

    it('counts sent leaves and each echelon between them and the top', () => {
        const result = progress(tree());

        expect(result.label).toBe('Sections sent 2 of 3');
        expect(result.segments).toEqual([
            { status: 'sent', label: 'Sent', count: 2 },
            { status: 'draft', label: 'Draft', count: 1 },
            { status: 'not_started', label: 'Not started', count: 0 },
        ]);
        expect(result.echelons).toEqual(['Platoons sent 1 of 2']);
        expect(result.rootStatus).toBe('holding');
    });

    it('writes a reminder naming the unit, week and deadline, and says when it is overdue', () => {
        const unit = node(5, 'section', 'draft', [], { name: '2nd Section', callsign: '2/1/A/1-7' });
        const week = { weekStart: '2026-10-03T00:00:00+00:00', reportDue: '2026-10-10T23:59:00+00:00', origin: 'https://portal.test' };

        expect(reminderText(unit, { ...week, now: Date.parse('2026-10-08T12:00:00Z') })).toBe(
            'Reminder: the 2nd Section (2/1/A/1-7) weekly report for the week ending 09OCT26 (03OCT26 to 09OCT26) is due Sat 10OCT26 2359Z. '
                + 'Send it from the Leadership Portal: https://portal.test/reports/5/2026-10-03',
        );
        expect(reminderText(unit, { ...week, now: Date.parse('2026-10-11T00:00:00Z') })).toContain('was due Sat 10OCT26 2359Z and is overdue');
    });

    it('counts mixed leaves as units rather than mislabelling them', () => {
        const roots = [node(1, 'company', 'not_started', [node(2, 'platoon', 'not_started'), node(3, 'platoon', 'draft', [node(4, 'section', 'sent')])])];

        expect(progress(roots).label).toBe('Units sent 1 of 2');
    });
});

describe('outlineLine (Story 10.16)', () => {
    const kpis = { strength: 9, rc: { numerator: 3, denominator: 4 }, sp: { numerator: 0, denominator: 0 }, atRisk: 2 };
    const leaf = (id, name, status, extra = {}) => ({ id, name, callsign: `${id}/1/A/1-7`, type: 'section', status, holding: false, kpis, coverage: null, children: [], ...extra });

    it('names who a unit is waiting on, with each one\'s state', () => {
        const a = leaf(11, '1st Section', 'draft');
        const b = leaf(12, '2nd Section', 'not_started');
        const platoon = { ...leaf(2, '1st Platoon', 'not_started'), holding: true, coverage: { sent: 0, of: 2, missing: [11, 12] }, children: [a, b] };

        expect(outlineLine(platoon, indexTree([platoon]))).toBe('Waiting on 1st Section (draft), 2nd Section (not started)');
        // The outline's top unit says it in a sentence when it waits on every unit under it.
        expect(outlineLine(platoon, indexTree([platoon]), { summary: true })).toBe('Waiting on both sections.');
        const c = leaf(13, '3rd Section', 'draft');
        const three = { ...platoon, coverage: { sent: 0, of: 3, missing: [11, 12, 13] }, children: [a, b, c] };
        expect(outlineLine(three, indexTree([three]), { summary: true })).toBe('Waiting on all 3 sections.');
        const some = { ...platoon, coverage: { sent: 1, of: 2, missing: [12] } };
        expect(outlineLine(some, indexTree([some]), { summary: true })).toBe('Waiting on 2nd Section (not started)');
    });

    it('shortens a company to its letter in a waiting list', () => {
        const a = leaf(21, 'Alpha Company', 'not_started', { type: 'company' });
        const b = leaf(22, 'Baker Company', 'draft', { type: 'company' });
        const p = leaf(23, '1st Platoon', 'draft', { type: 'platoon' });
        const unit = { ...leaf(3, 'Auxiliary Combat Detachment', 'not_started'), coverage: { sent: 0, of: 4, missing: [21, 22, 23] }, children: [a, b, p, leaf(24, 'Echo Company', 'sent')] };

        expect(outlineLine(unit, indexTree([unit]))).toBe('Waiting on A Co (not started), B Co (draft), 1st Platoon (draft)');
        expect(shortName('Headquarters Company')).toBe('H Co');
        expect(shortName('Company Headquarters')).toBe('Company Headquarters');
    });

    it('says when a report was sent and its figures, and an unsent one by its leader and state', () => {
        expect(outlineLine(leaf(1, 'A', 'sent', { sentAt: '2026-12-07T09:12:00Z' }), new Map())).toBe('Sent Mon 07DEC26 09 12Z · 9 troopers · RC 75% · SP n/a · 2 at risk');
        expect(outlineLine({ ...leaf(1, 'A', 'draft'), leader: 'SGT Miller.J' }, new Map())).toBe('SGT Miller.J · not sent yet');
        expect(outlineLine(leaf(1, 'A', 'not_started', { kpis: null }), new Map())).toBe('Leader vacant · not started');
    });
});

describe('unitLabel', () => {
    it('writes the regiment as 7Cav and every other callsign as stored', () => {
        expect(unitLabel({ callsign: '7CAV', name: '7th Cavalry Regiment' })).toBe('7Cav');
        expect(unitLabel({ callsign: 'A/1-7', name: 'Alpha Company' })).toBe('A/1-7');
        expect(unitLabel({ callsign: null, name: 'Alpha Company' })).toBe('Alpha Company');
    });
});
