import { BridgeSession } from './session.js';

// One browser tab's WebSocket (#834). The first message must claim the session with the page's single-use token
// within 10 seconds; until then nothing is spawned. After that it carries keys, sizes, "Stay connected" and
// "End session" to the session, and output and notices back. A socket that stops answering pings, or closes, ends the
// session: a reload never reattaches.

export const AUTH_TIMEOUT_MS = 10000;
export const PING_EVERY_MS = 10000;

export function handleConnection(ws, { laravel, spawnShell, log = () => {}, limits } = {}) {
    let session = null;
    let claiming = false;
    let answeredPing = true;

    const send = (message) => {
        if (ws.readyState === 1) ws.send(JSON.stringify(message));
    };

    const authTimer = setTimeout(() => ws.close(4001, 'No session claimed in time'), AUTH_TIMEOUT_MS);
    const pinger = setInterval(() => {
        // Two pings without a pong: the connection is gone, even if TCP has not noticed (within 20 seconds).
        if (!answeredPing) return ws.terminate();
        answeredPing = false;
        ws.ping();
    }, PING_EVERY_MS);
    ws.on('pong', () => (answeredPing = true));

    ws.on('message', async (raw) => {
        let message;
        try {
            message = JSON.parse(String(raw));
        } catch {
            return ws.close(4000, 'Not a console message');
        }

        if (!session) {
            if (message?.t !== 'auth' || claiming) return ws.close(4000, 'Claim the session first');
            claiming = true;
            clearTimeout(authTimer);

            let claimed;
            try {
                claimed = await laravel.claim(Number(message.session), String(message.token ?? ''));
            } catch (error) {
                log(`claim refused: ${error.message}`);
                send({ t: 'closed', ended: 'refused', message: 'The portal refused this session. Open a new one from the page.' });

                return ws.close(4003, 'Refused');
            }

            if (ws.readyState !== 1) {
                // The tab went away while the claim was out: close the session it claimed.
                return laravel.close(claimed.id, 'dropped').catch(() => {});
            }

            session = new BridgeSession({
                id: claimed.id,
                send,
                laravel,
                spawnShell,
                cols: clamp(message.cols, 80),
                rows: clamp(message.rows, 24),
                log,
                ...(limits ? { limits } : {}),
                onClosed: () => ws.close(1000, 'Session closed'),
            }).start();
            send({ t: 'ready', session: claimed.id, expiresAt: claimed.expires_at });

            return;
        }

        switch (message?.t) {
            case 'in':
                return session.input(String(message.d ?? ''));
            case 'resize':
                return session.resize(clamp(message.cols, session.cols), clamp(message.rows, session.rows));
            case 'stay':
                return session.stay();
            case 'end':
                return session.close('by-user');
            default:
                return undefined;
        }
    });

    ws.on('close', () => {
        clearTimeout(authTimer);
        clearInterval(pinger);
        session?.close('dropped');
    });
}

function clamp(value, fallback) {
    const number = Math.floor(Number(value));

    return Number.isFinite(number) && number >= 2 && number <= 1000 ? number : fallback;
}
