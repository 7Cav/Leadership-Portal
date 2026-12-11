// @vitest-environment node
import { mkdirSync, mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { killSession, pidsInSession } from '../src/processes.js';

// A /proc with: the shell (100, its own session), a background job in another group of the same session (101), a
// process whose name holds spaces and a parenthesis (102), and one of another session (200).
function fakeProc() {
    const proc = mkdtempSync(join(tmpdir(), 'proc-'));
    const stat = { 100: '100 (sh) S 1 100 100 34816', 101: '101 (sleep) S 100 101 100 34816', 102: '102 (php artisan (x)) S 100 102 100 0', 200: '200 (php-fpm) S 1 200 200 0' };
    for (const [pid, line] of Object.entries(stat)) {
        mkdirSync(join(proc, pid));
        writeFileSync(join(proc, pid, 'stat'), `${line} 0 0 0\n`);
    }
    mkdirSync(join(proc, 'self'));

    return proc;
}

describe('processes', () => {
    it('finds every process in the shell’s session, background jobs included, and nothing else', () => {
        expect(pidsInSession(100, fakeProc()).sort()).toEqual([100, 101, 102]);
        expect(pidsInSession(100, '/no/such/proc')).toBeNull();
    });

    it('signals each of them, and the shell even where /proc cannot be read', () => {
        const killed = [];
        const kill = (pid, signal) => killed.push(`${pid} ${signal}`);

        killSession(100, 'SIGHUP', { list: () => [100, 101], kill });
        killSession(300, 'SIGKILL', { list: () => null, kill });

        expect(killed).toEqual(['100 SIGHUP', '101 SIGHUP', '300 SIGKILL']);
    });
});
