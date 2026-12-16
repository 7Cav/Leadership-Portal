import { describe, expect, it } from 'vitest';
import { emptyBasis, eventsFor, evidenceOf, ftxIdOf, missing, payload, sourceLine } from '../makeups';

// #661: what a make-up marked by hand stands for, as the roll call and the report send post it.
const EVENTS = [
    { id: 1, name: 'Operation Paper Trail', kind: 'operation' },
    { id: 2, name: 'Basic Rifleman', kind: 'class' },
    { id: 3, name: 'SQUAD | Squad Saturday', kind: null },
];

describe('make-up sources', () => {
    it('offers the events of the kind picked, and every event as another official event', () => {
        expect(eventsFor('operation', EVENTS).map((e) => e.id)).toEqual([1]);
        expect(eventsFor('class', EVENTS).map((e) => e.id)).toEqual([2]);
        expect(eventsFor('event', EVENTS).map((e) => e.id)).toEqual([1, 2, 3]);
        expect(eventsFor('sp', EVENTS)).toEqual([]);
    });

    it('says what is still missing before a make-up can be sent', () => {
        expect(missing(emptyBasis())).toBe('Pick what the make-up was.');
        expect(missing({ ...emptyBasis('sp') })).toBe("Pick which section's practice.");
        expect(missing({ ...emptyBasis('operation') })).toBe('Pick the operation.');
        expect(missing({ ...emptyBasis('server_hour'), note: '  ' })).toBe('Say which server and which leader was present.');
        expect(missing({ ...emptyBasis('class'), event_id: 2 })).toBe('Confirm the class with S7, or check the graduation post.');
        expect(missing({ ...emptyBasis('class'), event_id: 2, confirmed: 'graduation_post', link: 'not a link' })).toBe('Paste the link to the graduation post.');
        expect(missing({ ...emptyBasis('class'), note: 'Basic Rifleman', confirmed: 's7' })).toBeNull();
    });

    it('posts only the fields the kind uses', () => {
        expect(payload({ ...emptyBasis('sp'), section_id: '12', note: 'stray' })).toEqual({ kind: 'sp', section_id: 12 });
        expect(payload({ ...emptyBasis('operation'), event_id: 1 })).toEqual({ kind: 'operation', event_id: 1 });
        expect(payload({ ...emptyBasis('class'), event_id: 2, confirmed: 'graduation_post', link: ' https://7cav.us/threads/1/ ' })).toEqual({
            kind: 'class',
            event_id: 2,
            confirmed: 'graduation_post',
            link: 'https://7cav.us/threads/1/',
        });
        expect(payload({ ...emptyBasis('server_hour'), note: ' Training server ' })).toEqual({ kind: 'server_hour', note: 'Training server' });
    });

    it('names a make-up and its evidence on the roll call', () => {
        expect(sourceLine({ kind: 'operation', label: 'Operation: Paper Trail' })).toBe('Make-up: Operation: Paper Trail');
        expect(sourceLine({ kind: null, label: 'No source recorded' })).toBe('Make-up: no source recorded');
        expect(evidenceOf({ evidence: 'not_seen' })).toEqual({ label: 'Not seen on the game server', tone: 'warn' });
        expect(evidenceOf({ evidence: 'unknown' })).toBeNull();
    });
});

// 13DEC26: a platoon FTX is picked as `ftx:{id}` and sent as `ftx_id`.
describe('makeups with a platoon FTX', () => {
    it('sends a picked platoon FTX as ftx_id', () => {
        expect(ftxIdOf('ftx:12')).toBe(12);
        expect(ftxIdOf(12)).toBeNull();
        expect(payload({ kind: 'ftx', event_id: 'ftx:12', note: '' })).toEqual({ kind: 'ftx', ftx_id: 12 });
        expect(payload({ kind: 'ftx', event_id: 4, note: '' })).toEqual({ kind: 'ftx', event_id: 4 });
    });
});
