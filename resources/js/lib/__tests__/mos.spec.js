import { describe, expect, it } from 'vitest';
import { mosLabel, mosParts } from '../mos';

describe('mos', () => {
    it('adds the title to a known code, in any case', () => {
        expect(mosLabel('11B')).toBe('11B Infantryman');
        expect(mosParts('68w')).toEqual({ code: '68w', title: 'Combat Medic' });
    });

    it('shows an unknown code or a value with words as sent', () => {
        expect(mosLabel('46U')).toBe('46U');
        expect(mosLabel('11B Infantryman')).toBe('11B Infantryman');
        expect(mosLabel(null)).toBe('');
    });
});
