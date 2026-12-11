// How a game's attendance reading stands, for Games and servers (Story 10.19). Derived from what the page already has:
// the game's interface and each source a capture would read for it, with how that source last went (#183). Nothing is
// probed on page load, so "failing" means the last recorded try failed and nothing has answered since.

export const READING = {
    ok: { label: 'Reading', tone: 'good' },
    failing: { label: 'Failing', tone: 'bad' },
    no_server: { label: 'No server selected', tone: 'warn' },
    not_set_up: { label: 'Not set up', tone: 'neutral', dashed: true },
    impossible: { label: 'Not applicable', tone: 'neutral', dashed: true },
};

// The env keys each interface reads its credentials from: named so an Admin knows what to replace, never shown.
export const ENV_KEYS = { crcon: 'CRCON_API_KEY', battlemetrics: 'BATTLEMETRICS_API_KEY' };

// A source's failure counts when it is newer than its last good read, so one that failed and then answered is working.
export const failingNow = (source) => source.lastFailedAt !== null && source.lastFailedAt !== undefined && (!source.lastSucceededAt || source.lastFailedAt > source.lastSucceededAt);

const latest = (values) => values.filter(Boolean).sort().at(-1) ?? null;

// `game` is the reading row from the servers data: `{ interface, captureConfigured, readsEnvServer, connections }`.
// Returns `{ state, lastRead, failingSince, reason, fallingBack, missingCredentials? }`.
export function readingOf(game) {
    const sources = (game?.connections ?? []).flatMap((connection) => connection.sources);
    const lastRead = latest(sources.map((source) => source.lastSucceededAt));
    const base = { lastRead, failingSince: null, reason: null, fallingBack: false };

    if (!game || game.interface === 'impossible') return { ...base, state: 'impossible' };
    if (game.interface === 'none') return { ...base, state: 'not_set_up' };

    const failing = sources.filter(failingNow);
    if (failing.length) {
        const first = [...failing].sort((a, b) => (a.lastFailedAt < b.lastFailedAt ? -1 : 1))[0];
        // A server whose own source failed but whose fallback answered since: attendance is still read, from the fallback.
        const fallingBack = (game.connections ?? []).some((connection) => connection.sources.some(failingNow) && connection.sources.some((source) => !failingNow(source) && source.lastSucceededAt));

        return { ...base, state: 'failing', failingSince: first.lastFailedAt, reason: first.lastFailureReason, fallingBack };
    }

    if (!sources.length || sources.some((source) => source.noServer)) return { ...base, state: 'no_server' };
    if (!game.captureConfigured || sources.some((source) => !source.configured)) return { ...base, state: 'not_set_up', missingCredentials: true };

    return { ...base, state: 'ok' };
}

// The interface attendance is read from while a game's own source fails: the first source that answered since, in a
// connection whose own source is failing (a CRCON server's BattleMetrics twin). Null when nothing stands in.
export function fallbackInterface(game) {
    for (const connection of game?.connections ?? []) {
        if (!connection.sources.some(failingNow)) continue;
        const standIn = connection.sources.find((source) => !failingNow(source) && source.lastSucceededAt);
        if (standIn) return standIn.interface;
    }

    return null;
}
