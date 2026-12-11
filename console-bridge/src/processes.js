import { readdirSync, readFileSync } from 'node:fs';

// Ending a console shell means ending everything it started (#834). node-pty starts `sh` as the leader of its own
// session, and a job sent to the background (`cmd &`) gets its own process group in that session, so a hangup to the
// shell alone does not reach it. Every process whose session is the shell's is signalled, read from /proc. A process
// that starts a session of its own (`setsid`) leaves it, which this cannot follow.

/** The pids in session `sid`, from /proc; null where /proc cannot be read (not Linux). */
export function pidsInSession(sid, proc = '/proc') {
    let entries;
    try {
        entries = readdirSync(proc);
    } catch {
        return null;
    }

    const pids = [];
    for (const entry of entries) {
        if (!/^\d+$/.test(entry)) continue;
        try {
            // `pid (comm) state ppid pgrp session ...`: the name may hold spaces and parentheses, so read after the last ')'.
            const stat = readFileSync(`${proc}/${entry}/stat`, 'utf8');
            const fields = stat.slice(stat.lastIndexOf(')') + 2).split(' ');
            if (Number(fields[3]) === sid) pids.push(Number(entry));
        } catch {
            // Gone while reading.
        }
    }

    return pids;
}

/** Signal every process in session `sid`; returns how many were signalled. */
export function killSession(sid, signal, { list = pidsInSession, kill = process.kill.bind(process) } = {}) {
    const pids = list(sid) ?? [sid];
    let signalled = 0;
    for (const pid of new Set([sid, ...pids])) {
        try {
            kill(pid, signal);
            signalled += 1;
        } catch {
            // Already gone.
        }
    }

    return signalled;
}
