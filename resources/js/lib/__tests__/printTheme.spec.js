import { describe, expect, it } from 'vitest';
import { printLight, printedStamp, printedTitle } from '../printTheme';

describe('printTheme', () => {
    it('prints a dark page light and puts the theme back after', () => {
        document.documentElement.classList.add('dark');
        const stop = printLight(window);

        window.dispatchEvent(new Event('beforeprint'));
        expect(document.documentElement.classList.contains('dark')).toBe(false);

        window.dispatchEvent(new Event('afterprint'));
        expect(document.documentElement.classList.contains('dark')).toBe(true);

        stop();
        window.dispatchEvent(new Event('beforeprint'));
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        document.documentElement.classList.remove('dark');
    });

    it('restores the theme after a second beforeprint during the same print', () => {
        document.documentElement.classList.add('dark');
        const stop = printLight(window);

        window.dispatchEvent(new Event('beforeprint'));
        window.dispatchEvent(new Event('beforeprint'));
        window.dispatchEvent(new Event('afterprint'));
        window.dispatchEvent(new Event('afterprint'));

        expect(document.documentElement.classList.contains('dark')).toBe(true);
        stop();
        document.documentElement.classList.remove('dark');
    });

    it('leaves a light page light', () => {
        const stop = printLight(window);
        window.dispatchEvent(new Event('beforeprint'));
        window.dispatchEvent(new Event('afterprint'));
        expect(document.documentElement.classList.contains('dark')).toBe(false);
        stop();
    });

    it('stamps the print in the portal format, in UTC', () => {
        expect(printedStamp(new Date(Date.UTC(2026, 11, 13, 14, 5)))).toBe('Printed 13DEC26 1405Z');
        expect(printedStamp(new Date(Date.UTC(2027, 0, 8, 0, 0)))).toBe('Printed 08JAN27 0000Z');
    });

    it('names the page without the portal suffix', () => {
        expect(printedTitle('1/1/A/1-7 report, week of 03OCT26 · 7Cav Leadership Portal')).toBe('1/1/A/1-7 report, week of 03OCT26');
        expect(printedTitle(undefined)).toBe('');
    });
});
