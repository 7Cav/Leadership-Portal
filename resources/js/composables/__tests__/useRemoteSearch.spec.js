import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick } from 'vue';
import { flushPromises } from '@vue/test-utils';
import { useRemoteSearch } from '../useRemoteSearch';
import { DEBOUNCE_MS } from '../useTrooperSearch';

const mockReload = vi.hoisted(() => vi.fn());

vi.mock('@/lib/postJson', async (importOriginal) => ({
    ...(await importOriginal()),
    reloadPage: mockReload,
}));

const json = (body, status = 200) => Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(body) });

const urlFor = (q) => `/troopers/search?q=${q}`;

describe('useRemoteSearch', () => {
    let scope;

    function start(options) {
        scope = effectScope();

        return scope.run(() => useRemoteSearch(urlFor, options));
    }

    async function type(search, text) {
        search.query.value = text;
        await nextTick();
    }

    async function settle() {
        await vi.advanceTimersByTimeAsync(DEBOUNCE_MS);
        await flushPromises();
    }

    beforeEach(() => {
        vi.useFakeTimers();
        mockReload.mockReset();
    });

    afterEach(() => {
        scope?.stop();
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('waits for a pause in typing, then sends one search for the trimmed, encoded text', async () => {
        const fetchMock = vi.fn(() => json({ troopers: [{ id: 1 }], more: true }));
        vi.stubGlobal('fetch', fetchMock);
        const search = start();

        await type(search, 's');
        await type(search, 'sm');
        await type(search, 'smi');
        await type(search, ' smith & co ');
        expect(search.status.value).toBe('loading');
        await settle();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock.mock.calls[0][0]).toBe('/troopers/search?q=smith%20%26%20co');
        expect(fetchMock.mock.calls[0][1]).toMatchObject({ credentials: 'same-origin', headers: { Accept: 'application/json' } });
        expect(search.status.value).toBe('ready');
        expect(search.results.value).toEqual([{ id: 1 }]);
        expect(search.more.value).toBe(true);
    });

    it('sends nothing for fewer than two characters, counting an emoji as one', async () => {
        const fetchMock = vi.fn(() => json({ troopers: [] }));
        vi.stubGlobal('fetch', fetchMock);
        const search = start();

        await type(search, ' 🙂 ');
        await settle();

        expect(fetchMock).not.toHaveBeenCalled();
        expect(search.status.value).toBe('idle');
    });

    it('says too long instead of sending more than 64 characters', async () => {
        const fetchMock = vi.fn(() => json({ troopers: [] }));
        vi.stubGlobal('fetch', fetchMock);
        const search = start();

        await type(search, 'a'.repeat(65));
        await settle();

        expect(fetchMock).not.toHaveBeenCalled();
        expect(search.status.value).toBe('tooLong');
    });

    it('ignores an older answer that arrives after a newer one', async () => {
        const answers = {};
        // This fetch ignores the abort, as an answer already on its way can: only the latest-answer check is left.
        vi.stubGlobal(
            'fetch',
            vi.fn((url) => new Promise((resolve) => (answers[url] = resolve))),
        );
        const search = start();

        await type(search, 'sm');
        await settle();
        await type(search, 'smith');
        await settle();

        answers['/troopers/search?q=smith']({ ok: true, status: 200, json: () => Promise.resolve({ troopers: [{ id: 2, name: 'Smith.J' }], more: false }) });
        await flushPromises();
        answers['/troopers/search?q=sm']({ ok: true, status: 200, json: () => Promise.resolve({ troopers: [{ id: 1, name: 'Smalls.B' }], more: false }) });
        await flushPromises();

        expect(search.status.value).toBe('ready');
        expect(search.results.value).toEqual([{ id: 2, name: 'Smith.J' }]);
    });

    it('aborts the request a newer search replaces', async () => {
        const signals = [];
        vi.stubGlobal(
            'fetch',
            vi.fn((url, { signal }) => {
                signals.push(signal);
                return new Promise(() => {});
            }),
        );
        const search = start();

        await type(search, 'sm');
        await settle();
        await type(search, 'smith');

        expect(signals[0].aborted).toBe(true);
    });

    it('shows a rate-limit state on a 429, not an empty list, and drops the list from an earlier text', async () => {
        vi.stubGlobal(
            'fetch',
            vi
                .fn()
                .mockImplementationOnce(() => json({ troopers: [{ id: 1 }], more: true }))
                .mockImplementationOnce(() => json({ message: 'Too Many Attempts.' }, 429)),
        );
        const search = start();

        await type(search, 'sm');
        await settle();
        expect(search.results.value).toEqual([{ id: 1 }]);
        await type(search, 'smith');
        await settle();

        expect(search.status.value).toBe('throttled');
        expect(search.results.value).toEqual([]);
        expect(search.more.value).toBe(false);
    });

    it.each([
        ['the box is cleared', (search) => type(search, '')],
        ['a pick fills the box', async (search) => search.fill('SGT Smith.J')],
        ['its scope ends', async () => scope.stop()],
    ])('drops an answer still on its way when %s', async (when, act) => {
        const answers = {};
        // Ignores the abort, as an answer already on its way can.
        vi.stubGlobal(
            'fetch',
            vi.fn((url) => new Promise((resolve) => (answers[url] = resolve))),
        );
        const search = start();

        await type(search, 'smith');
        await settle();
        await act(search);
        await nextTick();
        answers['/troopers/search?q=smith']({ ok: true, status: 200, json: () => Promise.resolve({ troopers: [{ id: 2 }], more: false }) });
        await flushPromises();

        expect(search.status.value).not.toBe('ready');
        expect(search.results.value).toEqual([]);
    });

    it('reads a 422 as too long, not as a broken connection', async () => {
        vi.stubGlobal('fetch', vi.fn(() => json({ message: 'The q field must not be greater than 64 characters.' }, 422)));
        const search = start();

        await type(search, 'smith ');
        await settle();

        expect(search.status.value).toBe('tooLong');
        expect(search.results.value).toEqual([]);
    });

    it.each([401, 419])('reloads into sign-in when the session has ended (%i)', async (status) => {
        vi.stubGlobal('fetch', vi.fn(() => json({}, status)));
        const search = start();

        await type(search, 'smith');
        await settle();

        expect(mockReload).toHaveBeenCalledTimes(1);
    });

    it('says the search failed on a server error or a lost connection, and tries again on retry', async () => {
        const fetchMock = vi
            .fn()
            .mockImplementationOnce(() => json({}, 500))
            .mockImplementationOnce(() => Promise.reject(new TypeError('Failed to fetch')))
            .mockImplementationOnce(() => json({ troopers: [{ id: 3 }], more: false }));
        vi.stubGlobal('fetch', fetchMock);
        const search = start();

        await type(search, 'smith');
        await settle();
        expect(search.status.value).toBe('error');

        search.retry();
        expect(search.status.value).toBe('loading');
        await flushPromises();
        expect(search.status.value).toBe('error');

        search.retry();
        await flushPromises();
        expect(fetchMock).toHaveBeenCalledTimes(3);
        expect(search.status.value).toBe('ready');
        expect(search.results.value).toEqual([{ id: 3 }]);
    });

    it('lists what `map` makes of the answer', async () => {
        vi.stubGlobal('fetch', vi.fn(() => json({ troopers: [{ id: 1, departed: false }, { id: 2, departed: true }], more: false })));
        const search = start({ map: (body) => body.troopers.filter((trooper) => !trooper.departed) });

        await type(search, 'smith');
        await settle();

        expect(search.results.value).toEqual([{ id: 1, departed: false }]);
    });

    it('fills the box with a pick without searching for it, and drops a search still out', async () => {
        const fetchMock = vi.fn(() => new Promise(() => {}));
        vi.stubGlobal('fetch', fetchMock);
        const search = start();

        await type(search, 'smi');
        search.fill('SGT Smith.J');
        await nextTick();
        await settle();

        expect(fetchMock).not.toHaveBeenCalled();
        expect(search.query.value).toBe('SGT Smith.J');
        expect(search.status.value).toBe('idle');
        expect(search.results.value).toEqual([]);

        // Typing again searches as usual.
        await type(search, 'SGT Smith');
        await settle();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('drops a search waiting on the pause when its scope ends', async () => {
        const fetchMock = vi.fn(() => json({ troopers: [] }));
        vi.stubGlobal('fetch', fetchMock);
        const search = start();

        await type(search, 'smith');
        scope.stop();
        await settle();

        expect(fetchMock).not.toHaveBeenCalled();
    });
});
