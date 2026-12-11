import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';

// xterm draws on a canvas jsdom lacks: a stand-in that keeps what the component wires to it.
const term = vi.hoisted(() => ({ current: null }));
vi.mock('@xterm/xterm', () => ({
    Terminal: class {
        constructor(options) {
            this.options = { ...options };
            this.cols = 80;
            this.rows = 24;
            this.written = '';
            term.current = this;
        }
        loadAddon() {}
        open() {}
        focus() {}
        dispose() {}
        write(data) {
            this.written += data;
        }
        onData(handler) {
            this.dataHandler = handler;
        }
        attachCustomKeyEventHandler(handler) {
            this.keyHandler = handler;
        }
        hasSelection() {
            return false;
        }
    },
}));
vi.mock('@xterm/addon-fit', () => ({ FitAddon: class { fit() {} } }));
vi.mock('@xterm/addon-search', () => ({ SearchAddon: class { findNext() { return true; } findPrevious() { return true; } clearDecorations() {} } }));
vi.mock('@xterm/xterm/css/xterm.css', () => ({}));

globalThis.ResizeObserver ??= class {
    observe() {}
    disconnect() {}
};

const { default: ConsoleTerminal } = await import('../ConsoleTerminal.vue');

function fakeSocket() {
    return { readyState: 1, sent: [], send(data) { this.sent.push(JSON.parse(data)); }, close: vi.fn() };
}

function makeWrapper() {
    const socket = fakeSocket();
    const connect = vi.fn(() => socket);
    const wrapper = mount(ConsoleTerminal, { props: { session: 41, token: 'tok', fontSize: 13, connect } });

    return { wrapper, socket, connect };
}

const message = (socket, body) => socket.onmessage({ data: JSON.stringify(body) });

describe('ConsoleTerminal', () => {
    beforeEach(() => (term.current = null));

    it('opens the socket on this origin and claims the session with its token first', () => {
        const { socket, connect } = makeWrapper();
        socket.onopen();

        expect(connect).toHaveBeenCalledWith(`ws://${window.location.host}/console/ws`);
        expect(socket.sent[0]).toEqual({ t: 'auth', session: 41, token: 'tok', cols: 80, rows: 24 });
    });

    it('sends keys to the shell and writes its output', () => {
        const { wrapper, socket } = makeWrapper();
        message(socket, { t: 'ready', session: 41, expiresAt: '2026-12-12T00:00:00Z' });
        term.current.dataHandler('ls\r');
        message(socket, { t: 'out', d: 'app\r\n' });

        expect(socket.sent).toContainEqual({ t: 'in', d: 'ls\r' });
        expect(term.current.written).toContain('app');
        expect(wrapper.emitted('state').at(-1)[0]).toMatchObject({ status: 'open', expiresAt: '2026-12-12T00:00:00Z' });
        expect(wrapper.emitted('input')).toHaveLength(1);
    });

    it('takes no more input once closed and keeps the scrollback with a closing line', () => {
        const { wrapper, socket } = makeWrapper();
        message(socket, { t: 'closed', ended: 'idle', message: null });
        term.current.dataHandler('whoami\r');

        expect(socket.sent.filter((sent) => sent.t === 'in')).toEqual([]);
        expect(term.current.options.disableStdin).toBe(true);
        expect(term.current.written).toContain('Session closed after 30 minutes without input.');
        expect(wrapper.emitted('state').at(-1)[0]).toMatchObject({ status: 'closed', ended: 'idle' });
    });

    it('reads a dropped socket as a closed session, once', () => {
        const { wrapper, socket } = makeWrapper();
        message(socket, { t: 'closed', ended: 'revoked', message: null });
        socket.onclose();

        expect(wrapper.emitted('state').filter(([state]) => state.status === 'closed')).toHaveLength(1);
    });

    it('passes on the idle warning, and stay and end to the bridge', () => {
        const { wrapper, socket } = makeWrapper();
        message(socket, { t: 'idle', closesInMs: 120000 });
        wrapper.vm.stay();
        wrapper.vm.end();

        expect(wrapper.emitted('idle')[0]).toEqual([120000]);
        expect(socket.sent).toContainEqual({ t: 'stay' });
        expect(socket.sent).toContainEqual({ t: 'end' });
    });

    it('opens the command list on Ctrl+K and keeps Ctrl+C for the shell', () => {
        const { wrapper } = makeWrapper();
        const key = (key, extra = {}) => term.current.keyHandler({ type: 'keydown', key, ctrlKey: true, shiftKey: false, metaKey: false, preventDefault() {}, ...extra });

        expect(key('k')).toBe(false);
        expect(wrapper.emitted('palette')).toHaveLength(1);
        expect(key('c')).toBe(true);
    });

    it('puts a snippet at the prompt without Enter', () => {
        const { wrapper, socket } = makeWrapper();
        wrapper.vm.insert('php artisan queue:failed');

        expect(socket.sent).toContainEqual({ t: 'in', d: 'php artisan queue:failed' });
        // Nothing that would hand the line to the shell.
        expect(socket.sent.filter((sent) => sent.t === 'in' && /[\r\n\x04]/.test(sent.d))).toEqual([]);
    });

    it('prints the bridge’s own reason when it gives one', () => {
        const { socket } = makeWrapper();
        message(socket, { t: 'closed', ended: 'error', message: 'That line is longer than 10000 characters, too long to record, so it was not run and the session closed.' });

        expect(term.current.written).toContain('too long to record, so it was not run');
    });
});
