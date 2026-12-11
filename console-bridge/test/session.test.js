// @vitest-environment node
import { afterEach, describe, expect, it, vi } from 'vitest';
import { BridgeSession, LIMITS } from '../src/session.js';

// A shell that echoes what it is sent, as a PTY would, and prints a prompt after each Enter.
function fakeShell() {
    const shell = { written: [], killed: [], dataHandlers: [], exitHandlers: [] };
    shell.write = (data) => {
        shell.written.push(data);
        for (const handler of shell.dataHandlers) handler(data === '\r' ? '\r\n$ ' : data);
    };
    shell.resize = vi.fn();
    shell.kill = (signal) => shell.killed.push(signal);
    shell.onData = (handler) => shell.dataHandlers.push(handler);
    shell.onExit = (handler) => shell.exitHandlers.push(handler);
    shell.print = (data) => shell.dataHandlers.forEach((handler) => handler(data));

    return shell;
}

function fakeLaravel(overrides = {}) {
    return {
        lines: [],
        closes: [],
        line: vi.fn(async function (id, line) {
            this.lines.push(line);
        }),
        alive: vi.fn(async () => ({ ok: true })),
        close: vi.fn(async function (id, ended) {
            this.closes.push(ended);
        }),
        ...overrides,
    };
}

const fast = { ...LIMITS, settleMs: 2, settleMaxMs: 20, aliveEveryMs: 10 };

function open({ laravel = fakeLaravel(), limits = fast, now } = {}) {
    const shell = fakeShell();
    const sent = [];
    const session = new BridgeSession({ id: 7, send: (message) => sent.push(message), laravel, spawnShell: () => shell, limits, now, onClosed: vi.fn() }).start();
    shell.print('$ ');

    return { session, shell, laravel, sent };
}

let session;
afterEach(async () => {
    await session?.close('by-user');
});

describe('BridgeSession', () => {
    it('records each line before the shell gets its Enter', async () => {
        const order = [];
        const laravel = fakeLaravel({
            line: vi.fn(async (id, line) => order.push(`recorded ${line}`)),
        });
        let shell;
        ({ session, shell } = open({ laravel }));
        const write = shell.write;
        shell.write = (data) => {
            if (data === '\r') order.push('enter');
            write(data);
        };

        await session.input('php artisan about\r');

        expect(order).toEqual(['recorded php artisan about', 'enter']);
        expect(laravel.line).toHaveBeenCalledWith(7, 'php artisan about');
    });

    it('records every line of a paste, in order, each before it runs', async () => {
        const laravel = fakeLaravel();
        ({ session } = open({ laravel }));

        await session.input('php artisan queue:failed\rphp artisan schedule:list\r');

        expect(laravel.lines).toEqual(['php artisan queue:failed', 'php artisan schedule:list']);
    });

    it('never sends a line it could not record, and closes with an error', async () => {
        const laravel = fakeLaravel({ line: vi.fn(async () => Promise.reject(new Error('500'))) });
        let shell, sent;
        ({ session, shell, sent } = open({ laravel }));

        await session.input('rm -rf storage\r');

        expect(shell.written).toEqual(['rm -rf storage']);
        expect(shell.killed).toContain('SIGHUP');
        expect(sent.at(-1)).toMatchObject({ t: 'closed', ended: 'error' });
        expect(laravel.closes).toEqual(['error']);
        // Keys after the close go nowhere.
        await session.input('ls\r');
        expect(shell.written).toEqual(['rm -rf storage']);
    });

    it('starts a new line after Ctrl+C, so the next one is read on its own', async () => {
        const laravel = fakeLaravel();
        let shell;
        ({ session, shell } = open({ laravel }));

        await session.input('php artisan tin');
        await session.input('\x03');
        shell.print('^C\r\n$ ');
        await session.input('ls\r');

        expect(laravel.lines).toEqual(['ls']);
    });

    it('warns 2 minutes before the idle close, then closes as idle', async () => {
        let clock = 0;
        const laravel = fakeLaravel();
        let sent, shell;
        ({ session, sent, shell } = open({ laravel, now: () => clock }));

        clock = LIMITS.idleMs - LIMITS.warnBeforeMs;
        session.checkIdle();
        expect(sent.at(-1)).toEqual({ t: 'idle', closesInMs: LIMITS.warnBeforeMs });

        session.stay();
        clock += LIMITS.idleMs - 1000;
        session.checkIdle();
        expect(session.closed).toBe(false);

        clock += 1000;
        session.checkIdle();
        await vi.waitFor(() => expect(laravel.closes).toEqual(['idle']));
        expect(shell.killed).toContain('SIGHUP');
    });

    it('kills the shell when Laravel says the session is over, without telling Laravel back', async () => {
        const laravel = fakeLaravel({ alive: vi.fn(async () => ({ ok: false, ended: 'revoked' })) });
        let sent, shell;
        ({ session, sent, shell } = open({ laravel }));

        await vi.waitFor(() => expect(session.closed).toBe(true));

        expect(shell.killed).toContain('SIGHUP');
        expect(sent.at(-1)).toMatchObject({ t: 'closed', ended: 'revoked' });
        expect(laravel.close).not.toHaveBeenCalled();
    });

    it('closes when Laravel stops answering the alive check', async () => {
        const laravel = fakeLaravel({ alive: vi.fn(async () => Promise.reject(new Error('down'))) });
        ({ session } = open({ laravel }));

        await vi.waitFor(() => expect(laravel.closes).toEqual(['error']));
        expect(laravel.alive).toHaveBeenCalledTimes(LIMITS.aliveFailures);
    });

    it('closes as exited when the shell exits, once', async () => {
        const laravel = fakeLaravel();
        let shell;
        ({ session, shell } = open({ laravel }));

        shell.exitHandlers.forEach((handler) => handler({ exitCode: 0 }));
        await session.close('by-user');

        await vi.waitFor(() => expect(laravel.closes).toEqual(['exited']));
    });

    it('cuts a line longer than the limit and says so', async () => {
        const laravel = fakeLaravel();
        ({ session } = open({ laravel, limits: { ...fast, lineMax: 5 } }));

        await session.input('echo 1234567\r');

        expect(laravel.lines).toEqual(['echo  [cut at 5 characters]']);
    });
});
