import { LineCapture } from './lineCapture.js';
import { killSession as killProcessSession } from './processes.js';

// One console tab (#834): one `sh` in a PTY, one session in Laravel. Everything that keeps it honest lives here:
//
// - Every key that hands a line to the shell waits for Laravel to write its audit entry, and only then reaches the
//   shell. If the entry cannot be written the key is never sent and the session closes. Those keys are Enter (\r),
//   Ctrl+J (\n) and Ctrl+D on a line with text on it, each of which ends a line in the terminal's line mode. What a
//   program reading raw keys does with them, or a terminal reconfigured with `stty` (whose own line is recorded), is
//   beyond what the bridge can see.
// - It closes after 30 minutes without input (with a warning 2 minutes before) and whenever Laravel says it is over:
//   revoked access, the 4-hour limit, a sign-out or "End session" on the page. Laravel is asked every 2 seconds.
// - Each line is recorded as the screen showed it, and with the keys typed for it when those differ (an edited line, a
//   recalled one, or one typed with echo off), so a line the screen hides is still on record.
// - A line too long to record whole is not run: the session closes instead.
// - The PTY, and every process the shell started in its session, is killed whenever it closes, however it closes.

export const LIMITS = {
    idleMs: 30 * 60 * 1000,
    warnBeforeMs: 2 * 60 * 1000,
    aliveEveryMs: 2000,
    // Laravel unreachable for this many checks in a row: lines could not be recorded either, so the session ends.
    aliveFailures: 3,
    // How long the screen must stay quiet before a line is read off it, and the most an Enter waits for that.
    settleMs: 40,
    settleMaxMs: 400,
    // The longest line that can be recorded; a longer one is not run and the session closes.
    lineMax: 10000,
    // The longest wait for the screen to catch up with the shell; past it the session closes rather than guess.
    drawMaxMs: 3000,
};

// Keys that end a line in the terminal's line mode: recorded before they reach the shell. Ctrl+D ends one only when
// there is text before it (alone, it is end of input).
const SUBMITS = /[\r\n\x04]/;
const INTERRUPTS = /[\x03\x1c\x1a]/g;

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
    constructor({ id, send, laravel, spawnShell, cols = 80, rows = 24, onClosed = () => {}, log = () => {}, now = () => Date.now(), limits = LIMITS, killSession = killProcessSession }) {
        Object.assign(this, { id, send, laravel, spawnShell, onClosed, log, now, limits, killSession });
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
        // The keys typed since the last line went to the shell, for the record.
        this.typed = '';
    }

    start() {
        this.pty = this.spawnShell(this.cols, this.rows, this.id);
        this.pty.onData((data) => {
            if (this.closed) return;
            this.lastOutputAt = this.now();
            this.drawn = this.drawn.then(() => this.capture.write(data)).catch((error) => this.log(`session ${this.id}: the screen copy failed: ${error.message}`));
            this.send({ t: 'out', d: data });
        });
        this.pty.onExit(() => this.close('exited').catch((error) => this.log(`session ${this.id}: closing failed: ${error.message}`)));

        this.timers.push(setInterval(() => this.checkIdle(), 1000));
        this.timers.push(setInterval(() => this.checkAlive(), this.limits.aliveEveryMs));

        return this;
    }

    /** Keys from the browser, handled strictly in order. */
    input(data) {
        this.lastInputAt = this.now();
        this.warned = false;
        this.queue = this.queue
            .then(() => this.type(String(data)))
            .catch((error) => {
                this.log(`session ${this.id}: handling keys failed, closing: ${error.stack ?? error.message}`);

                return this.close('error', 'Something went wrong in the console, so the session closed. The last line may not have run.');
            });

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
            const enter = rest.search(SUBMITS);
            const keys = enter === -1 ? rest : rest.slice(0, enter);

            if (keys) {
                // Ctrl+C, Ctrl+\\ and Ctrl+Z drop the line typed so far (the terminal flushes its input): what comes after
                // the last one is a new line on screen, read on its own. The keys typed before stay in the record, though:
                // after `stty -isig` or `noflsh` nothing was dropped, and the screen line alone would hide them.
                const interrupt = Math.max(-1, ...[...keys.matchAll(INTERRUPTS)].map((match) => match.index));
                if (interrupt !== -1) {
                    await this.writeKeys(keys.slice(0, interrupt + 1));
                    // Let the shell draw its fresh prompt first, so the next line starts after it. (Were it slower, the
                    // screen line would carry the prompt; the keys typed are recorded beside it either way.)
                    await this.settle();
                    this.capture.forget();
                }
                await this.writeKeys(keys.slice(interrupt + 1));
            }

            if (enter === -1) return;

            const key = rest[enter];
            rest = rest.slice(enter + 1);
            await this.settle();
            // Nothing typed since the last line: an empty one, not whatever the prompt shows.
            const line = this.capture.awaitingStart && this.typed === '' ? '' : this.capture.capture();
            const typed = visibleKeys(this.typed);

            // Ctrl+D with nothing typed is end of input, not a line: it goes straight through (sh exits on it).
            if (key === '\x04' && line === '' && typed === '') {
                this.pty.write(key);
                this.capture.forget();
                continue;
            }

            if (line.length > this.limits.lineMax || typed.length > this.limits.lineMax) {
                // Fail closed: a line that cannot be recorded whole never runs.
                this.log(`session ${this.id}: a line too long to record (${Math.max(line.length, typed.length)} characters), closing`);
                await this.close('error', `That line is longer than ${this.limits.lineMax} characters, too long to record, so it was not run and the session closed.`);

                return;
            }

            // A copy in the container's own log (docker logs) first, which nothing in the shell can rewrite.
            this.log(`session ${this.id}: line ${JSON.stringify(line)}${typed === line ? '' : ` keys ${JSON.stringify(typed)}`}`);
            try {
                await this.laravel.line(this.id, line, typed === line ? null : typed);
            } catch (error) {
                // Fail closed: the line was not recorded, so it never runs.
                this.log(`session ${this.id}: could not record a line, closing: ${error.message}`);
                await this.close('error', 'The line could not be recorded in the audit log, so it was not run and the session closed.');

                return;
            }

            if (this.closed) return;
            this.pty.write(key);
            this.capture.forget();
            this.typed = '';
        }
    }

    /** Keys for the current line: the screen copy marks where it starts, and they are kept for the record. */
    async writeKeys(keys) {
        if (!keys) return;
        if (this.capture.awaitingStart) {
            await this.screenDrawn();
            this.capture.markStart();
        }
        this.pty.write(keys);
        this.typed += keys;
    }

    /** What the shell printed has reached the screen copy; a screen that never catches up closes the session. */
    async screenDrawn() {
        const settled = await within(this.drawn, this.limits.drawMaxMs);
        if (!settled) throw new Error(`the screen copy did not catch up within ${this.limits.drawMaxMs} ms`);
    }

    /** Wait until what the keys made the shell print has been drawn, so the screen shows the whole line. */
    async settle() {
        const started = this.now();
        await sleep(this.limits.settleMs);
        while (this.now() - this.lastOutputAt < this.limits.settleMs && this.now() - started < this.limits.settleMaxMs) {
            await sleep(this.limits.settleMs);
        }
        await this.screenDrawn();
    }

    checkIdle() {
        if (this.closed) return;
        const idle = this.now() - this.lastInputAt;

        if (idle >= this.limits.idleMs) {
            this.close('idle').catch((error) => this.log(`session ${this.id}: closing failed: ${error.message}`));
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
            if (answer?.ok === true) return;
            if (answer?.ok === false && typeof answer.ended === 'string') {
                // Laravel already closed it and recorded why: only the PTY is left to end.
                await this.close(answer.ended, null, { tellLaravel: false });
            } else {
                this.log(`session ${this.id}: the alive check gave an answer it cannot read, closing`);
                await this.close('error', 'The portal gave an answer the console could not read, so the session closed.');
            }
        } catch (error) {
            // A refusal (a 4xx: no such session, a signature it rejects) will not change on the next try.
            if (error.status >= 400 && error.status < 500) {
                this.log(`session ${this.id}: the alive check was refused (${error.status}), closing`);
                await this.close('error', 'The portal no longer accepts this session, so it closed.');

                return;
            }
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

        // A hangup first, so programs can tidy up, then a kill to whatever is left two seconds later: the shell and every
        // process it started in its session, background jobs included.
        const pid = this.pty?.pid;
        if (pid) {
            this.killSession(pid, 'SIGHUP');
            setTimeout(() => this.killSession(pid, 'SIGKILL'), 2000).unref?.();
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

/** Resolves true once `promise` settles, or false after `ms`. */
async function within(promise, ms) {
    let timer;
    const settled = await Promise.race([promise.then(() => true, () => true), new Promise((resolve) => (timer = setTimeout(() => resolve(false), ms)))]);
    clearTimeout(timer);

    return settled;
}

/** Keys as a person reads them: Enter as ⏎, other control keys in caret form (^C, ^[ for Escape), the rest as typed. */
export function visibleKeys(keys) {
    return [...keys]
        .map((char) => {
            const code = char.codePointAt(0);
            if (char === '\r' || char === '\n') return '⏎';
            if (code < 0x20) return `^${String.fromCharCode(code + 0x40)}`;
            if (code === 0x7f) return '^?';

            return char;
        })
        .join('');
}

function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}
