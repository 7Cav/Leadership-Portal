// @vitest-environment node
import { describe, expect, it } from 'vitest';
import { originCheck } from '../src/origin.js';

describe('originCheck', () => {
    const allowed = originCheck(new URL('https://portal.7cav.us'));

    it('lets only the portal’s own pages open the console', () => {
        expect(allowed({ origin: 'https://portal.7cav.us' })).toBe(true);
        expect(allowed({ origin: 'https://evil.example' })).toBe(false);
        expect(allowed({ origin: 'http://portal.7cav.us' })).toBe(false);
        expect(allowed({ origin: 'https://portal.7cav.us.evil.example' })).toBe(false);
        expect(allowed({ origin: undefined })).toBe(false);
        expect(allowed({ origin: 'null' })).toBe(false);
    });
});
