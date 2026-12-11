import pty from 'node-pty';
import { WebSocketServer } from 'ws';
import { handleConnection } from './connection.js';
import { createLaravel } from './laravel.js';
import { originCheck } from './origin.js';
import { signingKey } from './sign.js';

// The developer console's PTY bridge (#834), run by s6 inside portal-app. It listens on 127.0.0.1 only; the image's
// nginx proxies `/console/ws` to it, so it shares the portal's origin and nothing outside the container reaches it.
// Each tab gets `sh` as www-data in /var/www/html, the same as `docker compose exec portal-app sh`.

const port = Number(process.env.CONSOLE_BRIDGE_PORT ?? 8081);
const appUrl = new URL(process.env.APP_URL ?? 'http://localhost');
const laravel = createLaravel({
    baseUrl: process.env.CONSOLE_BRIDGE_LARAVEL_URL ?? 'http://127.0.0.1:8080',
    host: appUrl.host,
    key: signingKey(process.env.APP_KEY),
});

const log = (message) => process.stderr.write(`[console-bridge] ${message}\n`);

// The prompt: the user in the portal's gold, the directory in blue. dash expands $PWD in PS1 each time it prints it.
const PS1 = '\x1b[1;33mwww-data@portal-app\x1b[0m:\x1b[36m$PWD\x1b[0m$ ';

// PORTAL_CONSOLE_SESSION marks the shell as a console tab: `portal:admin` and `portal:console` refuse to grant in one.
function spawnShell(cols, rows, sessionId) {
    return pty.spawn('/bin/sh', [], {
        name: 'xterm-256color',
        cols,
        rows,
        cwd: '/var/www/html',
        env: { ...process.env, TERM: 'xterm-256color', COLORTERM: 'truecolor', PS1, HOME: process.env.HOME ?? '/var/www', PORTAL_CONSOLE_SESSION: String(sessionId) },
    });
}

// A key message is a few bytes and a paste a few KiB: 64 KiB is plenty, and keeps a flood of big frames cheap. The few
// people with access never need many sockets at once; more than MAX_SOCKETS is refused before it costs a claim.
const MAX_SOCKETS = 32;
const server = new WebSocketServer({ host: '127.0.0.1', port, path: '/console/ws', maxPayload: 64 * 1024, verifyClient: originCheck(appUrl) });
server.on('connection', (ws) => {
    if (server.clients.size > MAX_SOCKETS) return ws.close(1013, 'Too many console connections');
    handleConnection(ws, { laravel, spawnShell, log });
});
server.on('listening', () => log(`listening on 127.0.0.1:${port}`));
server.on('error', (error) => log(`the server failed: ${error.message}`));

// A promise nobody waited on must not take every other tab down with it: logged, and the tab it belonged to has already
// closed itself. An exception nothing caught leaves the bridge in a state it cannot vouch for: it exits, which hangs up
// every shell, and s6 starts it again.
process.on('unhandledRejection', (error) => log(`unhandled: ${error?.stack ?? error}`));
process.on('uncaughtException', (error) => {
    log(`fatal: ${error?.stack ?? error}`);
    process.exit(1);
});

for (const signal of ['SIGTERM', 'SIGINT']) {
    process.on(signal, () => {
        // Each socket's close ends its session and kills its shell and what it started.
        for (const client of server.clients) client.terminate();
        server.close(() => process.exit(0));
        setTimeout(() => process.exit(0), 3000).unref();
    });
}
