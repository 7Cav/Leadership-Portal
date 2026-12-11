import pty from 'node-pty';
import { WebSocketServer } from 'ws';
import { handleConnection } from './connection.js';
import { createLaravel } from './laravel.js';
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

function spawnShell(cols, rows) {
    return pty.spawn('/bin/sh', [], {
        name: 'xterm-256color',
        cols,
        rows,
        cwd: '/var/www/html',
        env: { ...process.env, TERM: 'xterm-256color', COLORTERM: 'truecolor', PS1, HOME: process.env.HOME ?? '/var/www' },
    });
}

// A browser always says which page opened the socket: only the portal's own pages may, so another site cannot open one
// with a visitor's cookies (the single-use token is the main lock; this is a second one).
const verifyClient = ({ origin }) => origin === appUrl.origin;

const server = new WebSocketServer({ host: '127.0.0.1', port, path: '/console/ws', maxPayload: 1024 * 1024, verifyClient });
server.on('connection', (ws) => handleConnection(ws, { laravel, spawnShell, log }));
server.on('listening', () => log(`listening on 127.0.0.1:${port}`));

for (const signal of ['SIGTERM', 'SIGINT']) {
    process.on(signal, () => {
        // Each socket's close ends its session and kills its shell.
        for (const client of server.clients) client.close(1001, 'The console is restarting');
        server.close(() => process.exit(0));
        setTimeout(() => process.exit(0), 3000).unref();
    });
}
