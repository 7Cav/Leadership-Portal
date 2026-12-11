// @vitest-environment node
import { afterEach, describe, expect, it, vi } from 'vitest';
import WebSocket, { WebSocketServer } from 'ws';
import { handleConnection } from '../src/connection.js';

function fakeShell() {
    const handlers = [];
    return {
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
    server.on('connection', (ws) => handleConnection(ws, { laravel, spawnShell: () => shell }));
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
        const api = laravel({ claim: vi.fn(async () => Promise.reject(new Error('403'))) });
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
