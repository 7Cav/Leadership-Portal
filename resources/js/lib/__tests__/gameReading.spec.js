import { describe, expect, it } from 'vitest';
import { failingNow, readingOf, fallbackInterface } from '../gameReading';

const source = (extra = {}) => ({ interface: 'crcon', configured: true, noServer: false, lastSucceededAt: null, lastFailedAt: null, lastFailureReason: null, ...extra });
const game = (sources, extra = {}) => ({ interface: 'crcon', readsEnvServer: false, captureConfigured: true, connections: [{ label: 'HLL #1', sources }], ...extra });

describe('failingNow', () => {
    it('counts a failure only when it is newer than the last good read', () => {
        expect(failingNow(source({ lastFailedAt: '2026-12-05T22:05:00Z' }))).toBe(true);
        expect(failingNow(source({ lastFailedAt: '2026-12-05T22:05:00Z', lastSucceededAt: '2026-12-05T21:00:00Z' }))).toBe(true);
        expect(failingNow(source({ lastFailedAt: '2026-12-05T20:00:00Z', lastSucceededAt: '2026-12-05T21:00:00Z' }))).toBe(false);
        expect(failingNow(source())).toBe(false);
    });
});

describe('readingOf', () => {
    it('reads a game by hand when its interface is none or impossible', () => {
        expect(readingOf({ interface: 'none', connections: [] }).state).toBe('not_set_up');
        expect(readingOf({ interface: 'impossible', connections: [] }).state).toBe('impossible');
        expect(readingOf(undefined).state).toBe('impossible');
    });

    it('is ok with the latest good read across its sources', () => {
        const reading = readingOf(game([source({ lastSucceededAt: '2026-12-07T19:30:00Z' }), source({ interface: 'battlemetrics', lastSucceededAt: '2026-12-07T19:00:00Z' })]));

        expect(reading.state).toBe('ok');
        expect(reading.lastRead).toBe('2026-12-07T19:30:00Z');
    });

    it('is failing since the first source that fails now, with its reason, and says when the fallback still answers', () => {
        const reading = readingOf(
            game([
                source({ lastSucceededAt: '2026-12-05T21:58:00Z', lastFailedAt: '2026-12-07T19:30:00Z', lastFailureReason: 'crcon: http_error (HTTP 401)' }),
                source({ interface: 'battlemetrics', lastSucceededAt: '2026-12-07T19:30:00Z' }),
            ]),
        );

        expect(reading.state).toBe('failing');
        expect(reading.failingSince).toBe('2026-12-07T19:30:00Z');
        expect(reading.reason).toBe('crcon: http_error (HTTP 401)');
        expect(reading.fallingBack).toBe(true);
        expect(readingOf(game([source({ lastFailedAt: '2026-12-07T19:30:00Z' })])).fallingBack).toBe(false);
    });

    it('has no server when nothing is selected, and is not set up when the credentials are missing', () => {
        expect(readingOf(game([], { connections: [] })).state).toBe('no_server');
        expect(readingOf(game([source({ configured: false, noServer: true })], { captureConfigured: false })).state).toBe('no_server');

        const missing = readingOf(game([source({ configured: false })], { captureConfigured: false }));
        expect(missing.state).toBe('not_set_up');
        expect(missing.missingCredentials).toBe(true);
    });
});

describe('fallbackInterface', () => {
    const at = (h) => `2026-12-07T${h}:00:00+00:00`;

    it('names the source that answered since a failing one, and null when nothing stands in', () => {
        const failing = { interface: 'crcon', lastSucceededAt: at('10'), lastFailedAt: at('12') };
        const twin = { interface: 'battlemetrics', lastSucceededAt: at('12'), lastFailedAt: null };

        expect(fallbackInterface({ connections: [{ sources: [failing, twin] }] })).toBe('battlemetrics');
        expect(fallbackInterface({ connections: [{ sources: [failing] }] })).toBeNull();
        expect(fallbackInterface(null)).toBeNull();
    });
});
