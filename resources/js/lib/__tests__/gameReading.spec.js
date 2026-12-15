import { describe, expect, it } from 'vitest';
import { failingNow, failureText, readingOf, fallbackInterface, STALE_AFTER_DAYS } from '../gameReading';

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
        const reading = readingOf(game([source({ lastSucceededAt: '2026-12-07T19:30:00Z' }), source({ interface: 'battlemetrics', lastSucceededAt: '2026-12-07T19:00:00Z' })]), new Date('2026-12-08T12:00:00Z'));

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
        // No server to read and no key to fetch one with (DCS Dragnet, #155): not set up, credentials not set.
        expect(readingOf(game([], { connections: [] }), new Date(), false)).toMatchObject({ state: 'not_set_up', missingCredentials: true });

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

describe('stale reading', () => {
    it('calls a good read older than the stale limit stale, not Reading', () => {
        const now = new Date('2026-12-11T10:00:00Z');

        expect(readingOf(game([source({ lastSucceededAt: '2026-11-15T21:48:00Z' })]), now).state).toBe('stale');
        expect(readingOf(game([source({ lastSucceededAt: '2026-12-10T04:00:00Z' })]), now).state).toBe('ok');
        expect(STALE_AFTER_DAYS).toBe(8);
    });
});

describe('failureText', () => {
    it('puts a reason into words and keeps the raw code as the detail', () => {
        expect(failureText('nightwatch: http_error (HTTP 401)')).toEqual({ words: 'The key was rejected.', raw: 'nightwatch: http_error (HTTP 401)' });
        expect(failureText('crcon: unreachable')).toEqual({ words: 'Could not connect to the service.', raw: 'crcon: unreachable' });
        expect(failureText('battlemetrics: http_error (HTTP 503)').words).toBe('The service had an error on its side.');
    });

    it('keeps a sentence the reason already carries as the words', () => {
        expect(failureText('nightwatch: http_error (HTTP 401). The key was rejected.')).toEqual({ words: 'The key was rejected.', raw: 'nightwatch: http_error (HTTP 401)' });
    });

    it('shows a reason in another shape as it is', () => {
        expect(failureText('Something odd')).toEqual({ words: 'Something odd', raw: null });
        expect(failureText(null)).toEqual({ words: null, raw: null });
    });
});
