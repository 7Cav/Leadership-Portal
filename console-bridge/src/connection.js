import { BridgeSession } from './session.js';

// One browser tab's WebSocket (#834). The first message must claim the session with the page's single-use token
// within 10 seconds; until then nothing is spawned. Keys and sizes that arrive while the claim is out wait for it. After
// that it carries keys, sizes, "Stay connected" and "End session" to the session, and output and notices back. A socket
// that stops answering pings, errors or closes ends the session: a reload never reattaches. Nothing a socket sends can
// take the bridge down for the other tabs: every failure ends this tab's session alone.

export const AUTH_TIMEOUT_MS = 10000;
export const PING_EVERY_MS = 10000;
// The most messages kept while the claim is out; a client sending more is not a browser typing.
const PENDING_MAX = 1000;

export function handleConnection(ws, { laravel, spawnShell, log = () => {}, limits, killSession } = {}) {
    let session = null;
    let claiming = false;
    let answeredPing = true;
    const pending = [];

    const send = (message) => {
        if (ws.readyState === 1) ws.send(JSON.stringify(message));
    };
    const closeSession = (ended, message) => session?.close(ended, message).catch((error) => log(`session ${session.id}: closing failed: ${error.message}`));

    const authTimer = setTimeout(() => ws.close(4001, 'No session claimed in time'), AUTH_TIMEOUT_MS);
    const pinger = setInterval(() => {
        // A ping still unanswered at the next one: the connection is gone, even if TCP has not noticed. That is at most
        // two intervals (20 seconds) after the last answer.
        if (!answeredPing) return ws.terminate();
        answeredPing = false;
        ws.ping();
    }, PING_EVERY_MS);
    ws.on('pong', () => (answeredPing = true));

    function dispatch(message) {
        switch (message?.t) {
            case 'in':
                return session.input(String(message.d ?? ''));
            case 'resize':
                return session.resize(clamp(message.cols, session.cols), clamp(message.rows, session.rows));
            case 'stay':
                return session.stay();
            case 'end':
                return closeSession('by-user');
            default:
                return undefined;
        }
    }

    async function claim(message) {
        claiming = true;
        clearTimeout(authTimer);

        let claimed;
        try {
            claimed = await laravel.claim(Number(message.session), String(message.token ?? ''));
            if (!Number.isInteger(claimed?.id)) throw new Error('Laravel answered the claim without a session');
        } catch (error) {
            // A 403 is Laravel saying no (a used, expired or foreign token); anything else is the console not working.
            const refused = error.status === 403;
            log(`claim ${refused ? 'refused' : 'failed'}: ${error.message}`);
            send(
                refused
                    ? { t: 'closed', ended: 'refused', message: 'The portal refused this session. Open a new one from the page.' }
                    : { t: 'closed', ended: 'error', message: 'The console is not available right now. Try again in a minute.' },
            );

            return ws.close(refused ? 4003 : 4500, refused ? 'Refused' : 'Unavailable');
        }

        if (ws.readyState !== 1) {
            // The tab went away while the claim was out: close the session it claimed.
            return laravel.close(claimed.id, 'dropped').catch((error) => log(`session ${claimed.id}: could not record the drop: ${error.message}`));
        }

        try {
            session = new BridgeSession({
                id: claimed.id,
                send,
                laravel,
                spawnShell,
                cols: clamp(message.cols, 80),
                rows: clamp(message.rows, 24),
                log,
                ...(limits ? { limits } : {}),
                ...(killSession ? { killSession } : {}),
                onClosed: () => ws.close(1000, 'Session closed'),
            }).start();
        } catch (error) {
            log(`session ${claimed.id}: the shell could not start: ${error.message}`);
            send({ t: 'closed', ended: 'error', message: 'The shell could not start. Try again in a minute.' });
            await laravel.close(claimed.id, 'error').catch((closeError) => log(`session ${claimed.id}: could not record the error: ${closeError.message}`));

            return ws.close(4500, 'Unavailable');
        }

        send({ t: 'ready', session: claimed.id, expiresAt: claimed.expires_at });
        for (const waiting of pending.splice(0)) dispatch(waiting);
    }

    ws.on('message', async (raw) => {
        try {
            let message;
            try {
                message = JSON.parse(String(raw));
            } catch {
                return ws.close(4000, 'Not a console message');
            }

            if (session) return await dispatch(message);
            if (claiming) {
                if (message?.t === 'auth' || pending.length >= PENDING_MAX) return ws.close(4000, 'Claim the session once');

                return pending.push(message);
            }
            if (message?.t !== 'auth') return ws.close(4000, 'Claim the session first');

            return await claim(message);
        } catch (error) {
            log(`a console message failed: ${error.stack ?? error.message}`);
            await closeSession('error', 'Something went wrong in the console, so the session closed.');
            ws.close(4500, 'Error');
        }
    });

    // An oversized or malformed frame: this tab ends, and its shell with it.
    ws.on('error', (error) => {
        log(`a console socket failed: ${error.message}`);
        closeSession('error', 'The connection to the console failed.');
    });

    ws.on('close', () => {
        clearTimeout(authTimer);
        clearInterval(pinger);
        closeSession('dropped');
    });
}

function clamp(value, fallback) {
    const number = Math.floor(Number(value));

    return Number.isFinite(number) && number >= 2 && number <= 1000 ? number : fallback;
}
