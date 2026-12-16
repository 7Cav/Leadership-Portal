import { describe, expect, it } from 'vitest';
import { emptyForm, formOf, instants, missing, payload, readLabel, replacesLine, weekOf } from '../platoonFtx';

// 13DEC26: a platoon FTX scheduled on the platoon's training plan page.
describe('platoonFtx', () => {
    it('places a day in its Cav week, Saturday to Friday', () => {
        expect(weekOf('2026-11-14')).toBe('2026-11-14');
        expect(weekOf('2026-11-20')).toBe('2026-11-14');
        expect(weekOf('2026-11-21')).toBe('2026-11-21');
        expect(weekOf('nope')).toBeNull();
    });

    it('reads the day and Zulu times as instants, an early end running into the next day', () => {
        expect(instants({ date: '2026-11-15', start: '19:00', end: '21:30' })).toEqual({ start: '2026-11-15T19:00:00.000Z', end: '2026-11-15T21:30:00.000Z', minutes: 150 });
        expect(instants({ date: '2026-11-15', start: '23:00', end: '01:00' })).toEqual({ start: '2026-11-15T23:00:00.000Z', end: '2026-11-16T01:00:00.000Z', minutes: 120 });
        expect(instants({ date: '', start: '19:00', end: '20:00' })).toBeNull();
    });

    it('says what is missing before the form is sent', () => {
        const form = { ...emptyForm('1st Platoon FTX', '2026-11-15') };
        expect(missing(form)).toBeNull();
        expect(missing({ ...form, title: ' ' })).toBe('Give the FTX a name.');
        expect(missing({ ...form, end: '19:10' })).toBe('An FTX lasts at least 30 minutes.');
        expect(missing({ ...form, start: '07:00', end: '20:00' })).toBe('An FTX lasts at most 12 hours.');
        expect(missing({ ...form, threadUrl: 'thread 12' })).toBe('The forum thread link has to be a web address.');
    });

    it('sends the instants and the ticked sections', () => {
        expect(payload({ ...emptyForm('Night raid', '2026-11-15'), threadUrl: ' ', replaces: [4] })).toEqual({
            title: 'Night raid',
            starts_at: '2026-11-15T19:00:00.000Z',
            ends_at: '2026-11-15T21:00:00.000Z',
            thread_url: null,
            replaces: [4],
        });
    });

    it('fills the form from a listed FTX', () => {
        const ftx = { id: 3, title: 'Night raid', start: '2026-11-15T23:00:00Z', end: '2026-11-16T01:30:00Z', threadUrl: null, sections: [{ id: 4, replaced: true }, { id: 5, replaced: false }] };
        expect(formOf(ftx)).toEqual({ id: 3, title: 'Night raid', date: '2026-11-15', start: '23:00', end: '01:30', threadUrl: '', replaces: [4] });
    });

    it('words what it replaces and where its read stands', () => {
        expect(replacesLine([{ name: '1/1/A/1-7', replaced: true }, { name: '2/1/A/1-7', replaced: false }])).toBe("In place of 1/1/A/1-7's practice");
        expect(replacesLine([])).toBe('No practice replaced');
        expect(readLabel({ state: 'read', seen: 9 })).toEqual({ label: 'Read, 9 seen', tone: 'good' });
        expect(readLabel({ state: 'failed' }).tone).toBe('warn');
        expect(readLabel({ state: 'scheduled' }).label).toBe('Scheduled');
    });
});
