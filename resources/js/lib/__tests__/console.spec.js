import { describe, expect, it } from 'vitest';
import { PALETTE, clock, countLevels, endingText, filterLogs, filterPalette, hoursMinutes, socketUrl, visibleControls } from '../console';

describe('console', () => {
    it('narrows the command list to every word typed, dropping empty groups', () => {
        const groups = filterPalette(PALETTE, 'queue fail');

        expect(groups.map((group) => group.label)).toEqual(['Queue']);
        expect(groups[0].items.map((item) => item.command)).toEqual(['php artisan queue:failed', 'php artisan queue:retry ', 'php artisan queue:forget ']);
        expect(filterPalette(PALETTE, '')).toBe(PALETTE);
        expect(filterPalette(PALETTE, 'nothing-like-this')).toEqual([]);
    });

    const entries = [
        { level: 'info', source: 'scheduler', text: 'Running the LOA sync', context: null },
        { level: 'error', source: 'queue', text: 'SyncLoasJob failed', context: '{"node":540}' },
        { level: 'warning', source: 'queue', text: 'LOA sync gave up', context: null },
        { level: 'info', source: 'app', text: 'Console session 8 opened', context: null },
    ];

    it('counts the entries of each level', () => {
        expect(countLevels(entries)).toEqual({ all: 4, info: 2, warning: 1, error: 1 });
    });

    it('filters by level, source and text, the context included', () => {
        expect(filterLogs(entries, { level: 'error' })).toHaveLength(1);
        expect(filterLogs(entries, { source: 'queue' }).map((entry) => entry.level)).toEqual(['error', 'warning']);
        expect(filterLogs(entries, { text: '540' })).toEqual([entries[1]]);
        expect(filterLogs(entries, { level: 'info', source: 'app', text: 'session' })).toEqual([entries[3]]);
    });

    it('reads countdowns and durations', () => {
        expect(clock(112000)).toBe('1:52');
        expect(clock(-5)).toBe('0:00');
        expect(hoursMinutes((3 * 60 + 41) * 60000)).toBe('3h 41m');
        expect(hoursMinutes(12 * 60000 + 500)).toBe('12m');
    });

    it('opens the socket on the page’s own origin', () => {
        expect(socketUrl({ protocol: 'https:', host: 'portal.7cav.us' })).toBe('wss://portal.7cav.us/console/ws');
        expect(socketUrl({ protocol: 'http:', host: 'localhost:8000' })).toBe('ws://localhost:8000/console/ws');
    });

    it('says how a session ended', () => {
        expect(endingText('idle')).toBe('Session closed after 30 minutes without input.');
        expect(endingText('something-new')).toBe('Session closed.');
    });

    it('shows control and direction-changing characters in a recorded line instead of letting them act', () => {
        expect(visibleControls('ls\u202e; txt.sh\u202c')).toBe('ls⟨U+202E⟩; txt.sh⟨U+202C⟩');
        expect(visibleControls('echo \x1b[2Kfake')).toBe('echo ⟨U+001B⟩[2Kfake');
        expect(visibleControls('a\tb é')).toBe('a\tb é');
        expect(visibleControls(null)).toBe('');
    });
});
