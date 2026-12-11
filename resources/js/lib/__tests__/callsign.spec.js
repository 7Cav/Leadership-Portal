import { describe, expect, it } from 'vitest';
import { shownCallsign } from '../callsign';
import { unitLabel } from '../report';

describe('shownCallsign', () => {
    it('writes the regiment 7Cav and every other callsign as stored', () => {
        expect(shownCallsign('7CAV')).toBe('7Cav');
        expect(shownCallsign('1/A/1-7')).toBe('1/A/1-7');
        expect(shownCallsign(null)).toBe(null);
    });

    it('labels the regiment 7Cav in the roll-up', () => {
        expect(unitLabel({ callsign: '7CAV', name: '7th Cavalry Regiment' })).toBe('7Cav');
    });
});
