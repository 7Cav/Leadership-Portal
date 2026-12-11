import { describe, it, expect, vi, beforeEach } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import DeveloperConsole from '../DeveloperConsole.vue';

const postSpy = vi.fn();
const postJsonSpy = vi.fn();

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { post: (...args) => postSpy(...args), get: vi.fn() },
}));
vi.mock('@/lib/postJson', () => ({ postJson: (...args) => postJsonSpy(...args) }));

// The terminal and the logs need a real browser (xterm) and the server; here they are stand-ins that report what the
// page hands them.
const bridge = { insert: vi.fn(), stay: vi.fn(), end: vi.fn(), find: vi.fn(), clearFind: vi.fn(), focus: vi.fn() };
const ConsoleTerminal = {
    name: 'ConsoleTerminal',
    props: ['session', 'token', 'fontSize', 'active'],
    emits: ['state', 'idle', 'input', 'palette'],
    setup: (_, { expose }) => expose(bridge),
    template: '<div data-testid="terminal-stub" :data-session="session" />',
};

const LIMITS = { idleMinutes: 30, warnMinutes: 2, limitHours: 4 };

function makeWrapper(overrides = {}) {
    return mount(DeveloperConsole, {
        props: { signIn: { at: '2026-12-11T20:00:00+00:00', fresh: true, freshMinutes: 15 }, recent: [], limits: LIMITS, ...overrides },
        global: { stubs: { ConsoleTerminal, LogsPanel: true, CommandPalette: true } },
    });
}

const OPENED = { ok: true, status: 200, data: { session: 41, token: 'x'.repeat(64), tab: 1, openedAt: '2026-12-11T20:05:00+00:00', expiresAt: '2026-12-12T00:05:00+00:00' } };

describe('Settings/DeveloperConsole', () => {
    beforeEach(() => {
        postSpy.mockClear();
        postJsonSpy.mockReset();
        Object.values(bridge).forEach((spy) => spy.mockClear());
    });

    it('needs a reason before a session opens', async () => {
        const wrapper = makeWrapper();

        expect(wrapper.get('[data-testid="console-open"]').attributes('disabled')).toBeDefined();
        await wrapper.get('[data-testid="console-reason"]').setValue('LOA sync failed');
        expect(wrapper.get('[data-testid="console-open"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.get('[data-testid="console-reason"]').attributes('maxlength')).toBe('200');
    });

    it('opens tab 1 straight away after a recent sign-in, and hands the terminal its session and token', async () => {
        postJsonSpy.mockResolvedValue(OPENED);
        const wrapper = makeWrapper();
        await wrapper.get('[data-testid="console-reason"]').setValue('LOA sync failed');
        await wrapper.get('[data-testid="console-gate"]').trigger('submit');
        await flushPromises();

        expect(postJsonSpy).toHaveBeenCalledWith('/settings/console/sessions', { reason: 'LOA sync failed', tab: 1 });
        expect(wrapper.get('[data-testid="terminal-stub"]').attributes('data-session')).toBe('41');
        expect(wrapper.text()).toContain('Every line you enter is recorded');
    });

    it('goes to 7cav.us first when the sign-in is older than 15 minutes, carrying the reason', async () => {
        const wrapper = makeWrapper({ signIn: { at: '2026-12-11T18:00:00+00:00', fresh: false, freshMinutes: 15 } });
        await wrapper.get('[data-testid="console-reason"]').setValue('Check the queue');

        expect(wrapper.get('[data-testid="console-open"]').text()).toBe('Confirm on 7cav.us and open');
        await wrapper.get('[data-testid="console-gate"]').trigger('submit');

        expect(postSpy).toHaveBeenCalledWith('/settings/console/confirm', { reason: 'Check the queue' });
        expect(postJsonSpy).not.toHaveBeenCalled();
    });

    it('opens with the reason brought back from 7cav.us, without asking again', async () => {
        postJsonSpy.mockResolvedValue(OPENED);
        const wrapper = makeWrapper({ resume: 'Check the queue' });
        await flushPromises();

        expect(postJsonSpy).toHaveBeenCalledWith('/settings/console/sessions', { reason: 'Check the queue', tab: 1 });
        expect(wrapper.find('[data-testid="terminal-stub"]').exists()).toBe(true);
    });

    it('goes to 7cav.us when the server says the sign-in went stale meanwhile', async () => {
        postJsonSpy.mockResolvedValue({ ok: false, status: 409, data: { refused: 'sign-in-stale', message: 'Confirm it is you.' } });
        const wrapper = makeWrapper();
        await wrapper.get('[data-testid="console-reason"]').setValue('Check');
        await wrapper.get('[data-testid="console-gate"]').trigger('submit');
        await flushPromises();

        expect(postSpy).toHaveBeenCalledWith('/settings/console/confirm', { reason: 'Check' });
    });

    it('warns before the idle close and stays connected on request', async () => {
        postJsonSpy.mockResolvedValue(OPENED);
        const wrapper = makeWrapper({ resume: 'Check' });
        await flushPromises();
        const terminal = wrapper.findComponent(ConsoleTerminal);
        terminal.vm.$emit('state', { status: 'open' });
        terminal.vm.$emit('idle', 120000);
        await flushPromises();

        expect(wrapper.get('[data-testid="console-idle"]').text()).toContain('Your session closes in 2:00');
        await wrapper.get('[data-testid="console-stay"]').trigger('click');
        expect(bridge.stay).toHaveBeenCalled();
        expect(wrapper.find('[data-testid="console-idle"]').exists()).toBe(false);
    });

    it('keeps the tab and says how it ended once the session closes', async () => {
        postJsonSpy.mockResolvedValue(OPENED);
        const wrapper = makeWrapper({ resume: 'Check' });
        await flushPromises();
        wrapper.findComponent(ConsoleTerminal).vm.$emit('state', { status: 'closed', ended: 'revoked' });
        await flushPromises();

        expect(wrapper.get('[data-testid="console-closed"]').text()).toContain('your console access was revoked');
        expect(wrapper.find('[data-testid="terminal-stub"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="console-end"]').exists()).toBe(false);
    });

    it('ends every open tab with End session, on the bridge and on the server', async () => {
        postJsonSpy.mockResolvedValue(OPENED);
        const wrapper = makeWrapper({ resume: 'Check' });
        await flushPromises();
        postJsonSpy.mockResolvedValue({ ok: true, status: 200, data: { ended: 'by-user' } });
        await wrapper.get('[data-testid="console-end"]').trigger('click');
        await flushPromises();

        expect(bridge.end).toHaveBeenCalled();
        expect(postJsonSpy).toHaveBeenLastCalledWith('/settings/console/sessions/41/end', {});
    });

    it('opens a second tab as its own session', async () => {
        postJsonSpy.mockResolvedValue(OPENED);
        const wrapper = makeWrapper({ resume: 'Check' });
        await flushPromises();
        postJsonSpy.mockResolvedValue({ ...OPENED, data: { ...OPENED.data, session: 42, tab: 2 } });
        await wrapper.get('[data-testid="console-new-tab"]').trigger('click');
        await flushPromises();

        expect(postJsonSpy).toHaveBeenLastCalledWith('/settings/console/sessions', { reason: 'Check', tab: 2 });
        expect(wrapper.findAll('[data-testid="terminal-stub"]').map((stub) => stub.attributes('data-session'))).toEqual(['41', '42']);
    });

    it('shows why a session could not open', async () => {
        postJsonSpy.mockResolvedValue({ ok: false, status: 500, data: null });
        const wrapper = makeWrapper();
        await wrapper.get('[data-testid="console-reason"]').setValue('Check');
        await wrapper.get('[data-testid="console-gate"]').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[data-testid="console-problem"]').text()).toContain('could not be opened');
    });
});
