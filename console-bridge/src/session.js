import { LineCapture } from './lineCapture.js';

// One console tab (#834): one `sh` in a PTY, one session in Laravel. Everything that keeps it honest lives here:
//
// - Every Enter waits for Laravel to write its audit entry, and only then reaches the shell. If the entry cannot be
//   written the line is never sent and the session closes: nothing runs unrecorded.
// - It closes after 30 minutes without input (with a warning 2 minutes before) and whenever Laravel says it is over:
//   revoked access, the 4-hour limit, a sign-out or "End session" on the page. Laravel is asked every 2 seconds.
// - The PTY is killed whenever it closes, however it closes.

export const LIMITS = {
    idleMs: 30 * 60 * 1000,
    warnBeforeMs: 2 * 60 * 1000,
    aliveEveryMs: 2000,
    // Laravel unreachable for this many checks in a row: lines could not be recorded either, so the session ends.
    aliveFailures: 3,
    // How long the screen must stay quiet before a line is read off it, and the most an Enter waits for that.
    settleMs: 40,
    settleMaxMs: 400,
    // The longest line recorded; anything longer is cut there, and says so.
    lineMax: 10000,
};

const INTERRUPTS = /[\x03\x04]/;

export class BridgeSession {
    /**
     * @param {object} deps
     * @param {number} deps.id the Laravel session id this tab claimed
     * @param {(message: object) => void} deps.send to the browser
     * @param {{ line: Function, alive: Function, close: Function }} deps.laravel
     * @param {(cols: number, rows: number) => { write: Function, resize: Function, kill: Function, onData: Function, onExit: Function }} deps.spawnShell
     * @param {() => void} [deps.onClosed]
     * @param {(message: string) => void} [deps.log]
     */
    constructor({ id, send, laravel, spawnShell, cols = 80, rows = 24, onClosed = () => {}, log = () => {}, now = () => Date.now(), limits = LIMITS }) {
        Object.assign(this, { id, send, laravel, spawnShell, onClosed, log, now, limits });
        this.cols = cols;
        this.rows = rows;
        this.capture = new LineCapture(cols, rows);
        this.closed = false;
        this.queue = Promise.resolve();
        this.drawn = Promise.resolve();
        this.lastOutputAt = 0;
        this.lastInputAt = now();
        this.warned = false;
        this.aliveFailures = 0;
        this.timers = [];
    }

    start() {
        this.pty = this.spawnShell(this.cols, this.rows);
        this.pty.onData((data) => {
            this.lastOutputAt = this.now();
            this.drawn = this.drawn.then(() => this.capture.write(data));
            if (!this.closed) this.send({ t: 'out', d: data });
        });
        this.pty.onExit(() => this.close('exited'));

        this.timers.push(setInterval(() => this.checkIdle(), 1000));
        this.timers.push(setInterval(() => this.checkAlive(), this.limits.aliveEveryMs));

        return this;
    }

    /** Keys from the browser, handled strictly in order. */
    input(data) {
        this.lastInputAt = this.now();
        this.warned = false;
        this.queue = this.queue.then(() => this.type(String(data))).catch((error) => this.close('error', error.message));

        return this.queue;
    }

    resize(cols, rows) {
        if (this.closed || !(cols > 0 && rows > 0)) return;
        this.cols = cols;
        this.rows = rows;
        this.pty.resize(cols, rows);
        this.capture.resize(cols, rows);
    }

    /** "Stay connected": counts as input for the idle timer, and nothing reaches the shell. */
    stay() {
        this.lastInputAt = this.now();
        this.warned = false;
    }

    async type(data) {
        let rest = data;

        while (rest.length > 0 && !this.closed) {
            const enter = rest.indexOf('\r');
            const keys = enter === -1 ? rest : rest.slice(0, enter);

            if (keys) {
                if (this.capture.awaitingStart) {
                    await this.drawn;
                    this.capture.markStart();
                }
                this.pty.write(keys);
                if (INTERRUPTS.test(keys)) this.capture.forget();
            }

            if (enter === -1) return;

            await this.settle();
            let line = this.capture.capture();
            if (line.length > this.limits.lineMax) line = `${line.slice(0, this.limits.lineMax)} [cut at ${this.limits.lineMax} characters]`;

            try {
                await this.laravel.line(this.id, line);
            } catch (error) {
                // Fail closed: the line was not recorded, so it never runs.
                this.log(`session ${this.id}: could not record a line, closing: ${error.message}`);
                await this.close('error', 'The line could not be recorded in the audit log, so it was not run and the session closed.');

                return;
            }

            if (this.closed) return;
            this.pty.write('\r');
            this.capture.forget();
            rest = rest.slice(enter + 1);
        }
    }

    /** Wait until what the keys made the shell print has been drawn, so the screen shows the whole line. */
    async settle() {
        const started = this.now();
        await sleep(this.limits.settleMs);
        while (this.now() - this.lastOutputAt < this.limits.settleMs && this.now() - started < this.limits.settleMaxMs) {
            await sleep(this.limits.settleMs);
        }
        await this.drawn;
    }

    checkIdle() {
        if (this.closed) return;
        const idle = this.now() - this.lastInputAt;

        if (idle >= this.limits.idleMs) {
            this.close('idle');
        } else if (idle >= this.limits.idleMs - this.limits.warnBeforeMs && !this.warned) {
            this.warned = true;
            this.send({ t: 'idle', closesInMs: this.limits.idleMs - idle });
        }
    }

    async checkAlive() {
        if (this.closed || this.checking) return;
        this.checking = true;
        try {
            const answer = await this.laravel.alive(this.id);
            this.aliveFailures = 0;
            // Laravel already closed it and recorded why: only the PTY is left to end.
            if (answer?.ok !== true) await this.close(answer?.ended ?? 'revoked', null, { tellLaravel: false });
        } catch (error) {
            this.aliveFailures += 1;
            this.log(`session ${this.id}: the alive check failed (${this.aliveFailures}): ${error.message}`);
            if (this.aliveFailures >= this.limits.aliveFailures) await this.close('error', 'The portal stopped answering, so the session closed.');
        } finally {
            this.checking = false;
        }
    }

    /** Ends it once, however it ends: the PTY is killed, the browser told, Laravel told unless it decided. */
    async close(ended, message = null, { tellLaravel = true } = {}) {
        if (this.closed) return;
        this.closed = true;
        this.timers.forEach(clearInterval);

        try {
            this.pty?.kill('SIGHUP');
            const pty = this.pty;
            setTimeout(() => {
                try {
                    pty?.kill('SIGKILL');
                } catch {
                    // Already gone.
                }
            }, 2000).unref?.();
        } catch {
            // Already gone.
        }

        this.send({ t: 'closed', ended, message });

        if (tellLaravel) {
            try {
                await this.laravel.close(this.id, ended);
            } catch (error) {
                // Laravel's sweep closes a session the bridge stopped checking; the PTY is gone either way.
                this.log(`session ${this.id}: could not record the close (${ended}): ${error.message}`);
            }
        }

        this.capture.dispose();
        this.onClosed();
    }
}

function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}
