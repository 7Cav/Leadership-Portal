// @vitest-environment node
import { afterEach, describe, expect, it, vi } from 'vitest';
import WebSocket, { WebSocketServer } from 'ws';
import { handleConnection } from '../src/connection.js';

function fakeShell() {
    const handlers = [];
    return {
        pid: 4242,
        written: [],
        killed: [],
        write(data) {
            this.written.push(data);
            handlers.forEach((handler) => handler(data));
        },
        resize: vi.fn(),
        kill(signal) {
            this.killed.push(signal);
        },
        onData: (handler) => handlers.push(handler),
        onExit: () => {},
    };
}

let server;
afterEach(() => server?.close());

async function bridge(laravel) {
    const shell = fakeShell();
    server = new WebSocketServer({ host: '127.0.0.1', port: 0 });
    // Killing the shell's process session is recorded on the fake, by signal.
    const killSession = (pid, signal) => shell.killed.push(signal);
    server.on('connection', (ws) => handleConnection(ws, { laravel, spawnShell: () => shell, killSession }));
    await new Promise((resolve) => server.on('listening', resolve));

    const client = new WebSocket(`ws://127.0.0.1:${server.address().port}`);
    const messages = [];
    client.on('message', (raw) => messages.push(JSON.parse(String(raw))));
    await new Promise((resolve) => client.on('open', resolve));
    const closed = new Promise((resolve) => client.on('close', (code) => resolve(code)));

    return { shell, client, messages, closed };
}

const laravel = (overrides = {}) => ({
    claim: vi.fn(async (session) => ({ id: session, expires_at: '2026-12-11T12:00:00Z' })),
    line: vi.fn(async () => {}),
    alive: vi.fn(async () => ({ ok: true })),
    close: vi.fn(async () => {}),
    ...overrides,
});

describe('handleConnection', () => {
    it('spawns nothing until the session is claimed, then carries keys to the shell', async () => {
        const api = laravel();
        const { shell, client, messages } = await bridge(api);

        client.send(JSON.stringify({ t: 'auth', session: 12, token: 'abc', cols: 100, rows: 30 }));
        await vi.waitFor(() => expect(messages[0]).toEqual({ t: 'ready', session: 12, expiresAt: '2026-12-11T12:00:00Z' }));
        expect(api.claim).toHaveBeenCalledWith(12, 'abc');

        client.send(JSON.stringify({ t: 'in', d: 'ls' }));
        await vi.waitFor(() => expect(shell.written).toEqual(['ls']));
        client.close();
    });

    it('refuses a token Laravel refuses, and spawns no shell', async () => {
        const spawn = vi.fn();
        const api = laravel({ claim: vi.fn(async () => Promise.reject(Object.assign(new Error('Laravel answered 403'), { status: 403 }))) });
        server = new WebSocketServer({ host: '127.0.0.1', port: 0 });
        server.on('connection', (ws) => handleConnection(ws, { laravel: api, spawnShell: spawn }));
        await new Promise((resolve) => server.on('listening', resolve));
        const client = new WebSocket(`ws://127.0.0.1:${server.address().port}`);
        const messages = [];
        client.on('message', (raw) => messages.push(JSON.parse(String(raw))));
        const code = new Promise((resolve) => client.on('close', resolve));
        await new Promise((resolve) => client.on('open', resolve));

        client.send(JSON.stringify({ t: 'auth', session: 12, token: 'reused' }));

        expect(await code).toBe(4003);
        expect(messages).toEqual([expect.objectContaining({ t: 'closed', ended: 'refused' })]);
        expect(spawn).not.toHaveBeenCalled();
    });

    it('says the console is unavailable, not refused, when the claim fails for another reason', async () => {
        const api = laravel({ claim: vi.fn(async () => Promise.reject(new Error('Laravel could not be reached'))) });
        const { client, messages, closed } = await bridge(api);

        client.send(JSON.stringify({ t: 'auth', session: 12, token: 'abc' }));

        expect(await closed).toBe(4500);
        expect(messages).toEqual([expect.objectContaining({ t: 'closed', ended: 'error' })]);
    });

    it('keeps keys and sizes sent while the claim is out, and applies them once it is in', async () => {
        let release;
        const api = laravel({ claim: vi.fn(() => new Promise((resolve) => (release = resolve))) });
        const { shell, client, messages } = await bridge(api);

        client.send(JSON.stringify({ t: 'auth', session: 5, token: 'abc' }));
        client.send(JSON.stringify({ t: 'resize', cols: 120, rows: 40 }));
        client.send(JSON.stringify({ t: 'in', d: 'ls' }));
        await vi.waitFor(() => expect(api.claim).toHaveBeenCalled());
        release({ id: 5, expires_at: '2026-12-11T12:00:00Z' });

        await vi.waitFor(() => expect(shell.written).toEqual(['ls']));
        expect(messages[0].t).toBe('ready');
        expect(shell.resize).toHaveBeenCalledWith(120, 40);
        client.close();
    });

    it('ends the session and kills the shell when a client stops answering pings', async () => {
        vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval'] });
        try {
            const api = laravel();
            const { shell, client, messages } = await bridge(api);
            client.send(JSON.stringify({ t: 'auth', session: 6, token: 'abc' }));
            await vi.waitFor(() => expect(messages[0]?.t).toBe('ready'));
            // The client goes silent: its pongs stop.
            client.pong = () => {};
            client._receiver.removeAllListeners('ping');
            client._receiver.on('ping', () => {});

            vi.advanceTimersByTime(10000);
            vi.advanceTimersByTime(10000);

            await vi.waitFor(() => expect(api.close).toHaveBeenCalledWith(6, 'dropped'));
            expect(shell.killed).toContain('SIGHUP');
        } finally {
            vi.useRealTimers();
        }
    });

    it('closes a socket whose first message is not a claim', async () => {
        const { client, closed } = await bridge(laravel());

        client.send(JSON.stringify({ t: 'in', d: 'id\r' }));

        expect(await closed).toBe(4000);
    });

    it('ends the session and kills the shell when the socket closes', async () => {
        const api = laravel();
        const { shell, client, messages } = await bridge(api);
        client.send(JSON.stringify({ t: 'auth', session: 3, token: 'abc' }));
        await vi.waitFor(() => expect(messages[0]?.t).toBe('ready'));

        client.close();

        await vi.waitFor(() => expect(api.close).toHaveBeenCalledWith(3, 'dropped'));
        expect(shell.killed).toContain('SIGHUP');
    });

    it('ends the session as by-user on End session', async () => {
        const api = laravel();
        const { client, messages, closed } = await bridge(api);
        client.send(JSON.stringify({ t: 'auth', session: 4, token: 'abc' }));
        await vi.waitFor(() => expect(messages[0]?.t).toBe('ready'));

        client.send(JSON.stringify({ t: 'end' }));

        expect(await closed).toBe(1000);
        expect(api.close).toHaveBeenCalledWith(4, 'by-user');
        expect(api.close).toHaveBeenCalledTimes(1);
    });
});
