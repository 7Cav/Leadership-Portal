// How a game's attendance reading stands, for Games and servers (Story 10.19). Derived from what the page already has:
// the game's interface and each source a capture would read for it, with how that source last went (#183). Nothing is
// probed on page load, so "failing" means the last recorded try failed and nothing has answered since.

export const READING = {
    ok: { label: 'Reading', tone: 'good' },
    stale: { label: 'Stale', tone: 'warn' },
    failing: { label: 'Failing', tone: 'bad' },
    no_server: { label: 'No server selected', tone: 'warn' },
    not_set_up: { label: 'Not set up', tone: 'neutral', dashed: true },
    impossible: { label: 'Not applicable', tone: 'neutral', dashed: true },
};

// The env keys each interface reads its credentials from: named so an Admin knows what to replace, never shown.
export const ENV_KEYS = { crcon: 'CRCON_API_KEY', battlemetrics: 'BATTLEMETRICS_API_KEY' };

// A source's failure counts when it is newer than its last good read, so one that failed and then answered is working.
export const failingNow = (source) => source.lastFailedAt !== null && source.lastFailedAt !== undefined && (!source.lastSucceededAt || source.lastFailedAt > source.lastSucceededAt);

// A game read at practice reads at least weekly, so a last good read older than this is called stale, not Reading
// (a feed that stopped answering without recording a failure would otherwise stay green for weeks).
export const STALE_AFTER_DAYS = 8;

const latest = (values) => values.filter(Boolean).sort().at(-1) ?? null;

// `game` is the reading row from the servers data: `{ interface, captureConfigured, readsEnvServer, connections }`.
// Returns `{ state, lastRead, failingSince, reason, fallingBack, missingCredentials? }`. `now` is for tests.
// `credentialsSet` is false when the game's interface has no key set: a game with no server to read and no key (DCS
// Dragnet has no env server, #155) is not set up, not waiting for a server only a key can fetch.
export function readingOf(game, now = new Date(), credentialsSet = true) {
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

    if (!sources.length && !credentialsSet) return { ...base, state: 'not_set_up', missingCredentials: true };
    if (!sources.length || sources.some((source) => source.noServer)) return { ...base, state: 'no_server' };
    if (!game.captureConfigured || sources.some((source) => !source.configured)) return { ...base, state: 'not_set_up', missingCredentials: true };

    if (lastRead && now.getTime() - new Date(lastRead).getTime() > STALE_AFTER_DAYS * 86400000) return { ...base, state: 'stale' };

    return { ...base, state: 'ok' };
}

// What a recorded failure reason means, in words, with the raw reason kept as a detail. A reason reads like
// `nightwatch: http_error (HTTP 401)`, sometimes followed by a sentence of its own, which is then the words.
const STATUS_WORDS = { 401: 'The key was rejected.', 403: 'The key was rejected.', 404: 'The server was not found.', 429: 'Too many requests: the service is rate limiting the portal.' };
const CODE_WORDS = {
    misconfigured: 'Not configured: a key, address or server id is missing.',
    unreachable: 'Could not connect to the service.',
    malformed: 'The service answered with something the portal could not use.',
    truncated: 'The match list was cut short, so it may be incomplete.',
    behind: 'The service has not caught up with this window yet. Try again later.',
};
export function failureText(reason) {
    if (!reason) return { words: null, raw: null };
    const match = /^([a-z_]+):\s*([a-z_]+)(?:\s*\(HTTP (\d+)\))?\.?\s*(.*)$/s.exec(reason.trim());
    if (!match) return { words: reason, raw: null };
    const [, , code, status, rest] = match;
    const raw = reason.trim().slice(0, reason.trim().length - rest.length).replace(/[.\s]+$/, '');
    if (rest) return { words: rest, raw };
    const words = (status && (STATUS_WORDS[status] ?? (Number(status) >= 500 ? 'The service had an error on its side.' : null))) ?? CODE_WORDS[code] ?? (code === 'http_error' ? 'The service answered with an error.' : reason);

    return { words, raw };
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
