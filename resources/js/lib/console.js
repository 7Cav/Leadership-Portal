// The developer console's page logic that needs no terminal (#834): the terminal's colours, the Ctrl+K command list,
// the Logs panel's filters and the countdowns. The terminal stays dark in both portal themes: an olive-black field (the
// portal's neutral hue), the portal's gold on the prompt and cursor, and ANSI colours from the portal's status hues, so
// an ERROR here reads like Destructive everywhere else (the mockup's TerminalPane).

export const TERMINAL_THEME = {
    background: '#131410',
    foreground: '#dddfd5',
    cursor: '#f5c13d',
    cursorAccent: '#131410',
    selectionBackground: '#f5c13d55',
    black: '#131410',
    red: '#ef7372',
    green: '#64c491',
    yellow: '#f5af47',
    blue: '#7dbae8',
    magenta: '#c9a0dc',
    cyan: '#7dd3d8',
    white: '#dddfd5',
    brightBlack: '#919584',
    brightRed: '#f59594',
    brightGreen: '#8ad6ad',
    brightYellow: '#f5c13d',
    brightBlue: '#a5cff0',
    brightMagenta: '#dcbde9',
    brightCyan: '#a5e3e6',
    brightWhite: '#f4f5ef',
};

export const FONT_SIZES = { min: 10, max: 22, start: 13 };

// Ctrl+K: snippets put at the prompt. Nothing runs until Enter is pressed in the terminal. A trailing space leaves room
// for what the snippet still needs (a job's ID).
export const PALETTE = [
    {
        label: 'Queue',
        items: [
            { command: 'php artisan queue:failed', does: 'List the jobs that failed' },
            { command: 'php artisan queue:retry ', does: 'Push a failed job back onto the queue. Add its ID' },
            { command: 'php artisan queue:monitor database:default', does: 'Show how many jobs are waiting' },
            { command: 'php artisan queue:forget ', does: 'Remove one failed job. Add its ID' },
        ],
    },
    {
        label: 'Schedule',
        items: [
            { command: 'php artisan schedule:list', does: 'List the scheduled tasks and when each runs next' },
            { command: 'php artisan about', does: 'Show the environment, drivers and caches' },
        ],
    },
    {
        label: 'Logs',
        items: [
            { command: 'tail -n 100 storage/app/logs/laravel-$(date +%F).log', does: "The last 100 lines of today's log" },
            { command: 'grep -i "error" storage/app/logs/laravel-$(date +%F).log | tail -n 50', does: "Today's errors" },
            { command: 'grep -i "queue" storage/app/logs/laravel-$(date +%F).log | tail -n 50', does: "Search today's log for queue lines" },
        ],
    },
    {
        label: 'Cache',
        items: [
            { command: 'php artisan optimize:clear', does: 'Clear the config, route, view and event caches' },
            { command: 'php artisan config:clear', does: 'Clear the config cache' },
            { command: 'php artisan view:clear', does: 'Clear the compiled views' },
        ],
    },
];

/** The command list narrowed to what `query` finds in a command or its description; empty groups drop out. */
export function filterPalette(groups, query) {
    const words = String(query ?? '').toLowerCase().split(/\s+/).filter(Boolean);
    if (!words.length) return groups;

    return groups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => {
                const text = `${group.label} ${item.command} ${item.does}`.toLowerCase();
                return words.every((word) => text.includes(word));
            }),
        }))
        .filter((group) => group.items.length);
}

export const LOG_LEVELS = [
    { id: 'all', label: 'All' },
    { id: 'info', label: 'Info' },
    { id: 'warning', label: 'Warnings' },
    { id: 'error', label: 'Errors' },
];

/** How many entries of each level, for the level buttons. */
export function countLevels(entries) {
    const counts = { all: entries.length, info: 0, warning: 0, error: 0 };
    for (const entry of entries) counts[entry.level] = (counts[entry.level] ?? 0) + 1;

    return counts;
}

/** The entries the panel shows: by level, by source (null for all) and by text in the message or its context. */
export function filterLogs(entries, { level = 'all', source = null, text = '' } = {}) {
    const needle = text.trim().toLowerCase();

    return entries.filter(
        (entry) =>
            (level === 'all' || entry.level === level) &&
            (source === null || entry.source === source) &&
            (!needle || `${entry.text} ${entry.context ?? ''}`.toLowerCase().includes(needle)),
    );
}

/** "1:52" for a countdown in minutes and seconds. */
export function clock(ms) {
    const seconds = Math.max(0, Math.ceil(ms / 1000));

    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}

/** "3h 41m", or "12m" under an hour. */
export function hoursMinutes(ms) {
    const minutes = Math.max(0, Math.floor(ms / 60000));
    const hours = Math.floor(minutes / 60);

    return hours ? `${hours}h ${minutes % 60}m` : `${minutes}m`;
}

/** The bridge's address on this page's own origin. */
export function socketUrl(location = window.location) {
    return `${location.protocol === 'https:' ? 'wss:' : 'ws:'}//${location.host}/console/ws`;
}

/** How a session's end reads in the page's notice and the closing line of the scrollback. */
export const ENDINGS = {
    'by-user': 'Session ended.',
    idle: 'Session closed after 30 minutes without input.',
    limit: 'Session closed at its 4-hour limit.',
    revoked: 'Session closed: your console access was revoked.',
    'signed-out': 'Session closed: you signed out.',
    exited: 'The shell exited.',
    dropped: 'The connection to the console dropped.',
    unclaimed: 'The session never connected.',
    refused: 'The portal refused this session.',
    error: 'Session closed: a line could not be recorded, or the portal stopped answering.',
};

export const endingText = (ended) => ENDINGS[ended] ?? 'Session closed.';

// Control and direction-changing characters in a recorded line, made visible: a line kept as typed must not be able to
// hide part of itself or reorder how it reads (Trojan Source). Tab stays; each of the others shows as ⟨U+XXXX⟩.
const HIDDEN = /[\u0000-\u0008\u000a-\u001f\u007f-\u009f\u061c\u200b-\u200f\u202a-\u202e\u2060-\u2069\ufeff]/g;

export function visibleControls(text) {
    return String(text ?? '').replace(HIDDEN, (char) => `⟨U+${char.codePointAt(0).toString(16).toUpperCase().padStart(4, '0')}⟩`);
}

// The keys typed for a line, as the bridge records them (Enter as ⏎, control keys in caret form: ^? for Backspace,
// ^[[D for the left arrow), read back into what a person did: the characters they typed, the ones they then erased
// (`deleted`, shown struck through) and the other keys as named chips. The record itself is never changed; this only
// reads it. `final` is what the plain typing and erasing left, to tell whether the keys add anything to the line.
const ARROWS = { A: '↑', B: '↓', C: '→', D: '←', H: 'Home', F: 'End' };
export function readKeys(keys) {
    const parts = [];
    const text = String(keys ?? '');
    let cursorMoved = false;
    const live = () => parts.filter((part) => part.kind === 'char' && !part.deleted);
    const eraseLast = () => {
        const chars = live();
        if (cursorMoved || !chars.length) parts.push({ kind: 'key', label: '⌫' });
        else chars[chars.length - 1].deleted = true;
    };

    for (let i = 0; i < text.length; i++) {
        const char = text[i];
        if (char === '⏎') {
            parts.push({ kind: 'key', label: '⏎' });
            continue;
        }
        if (char !== '^' || i + 1 >= text.length) {
            parts.push({ kind: 'char', text: char, deleted: false });
            continue;
        }
        const next = text[i + 1];
        if (next === '?' || next === 'H') {
            eraseLast();
            i += 1;
        } else if (next === '[') {
            const csi = /^\^\[\[(\d*)([A-Za-z~])/.exec(text.slice(i));
            if (csi) {
                const label = csi[2] === '~' ? (csi[1] === '3' ? 'Del' : `Esc[${csi[1]}~`) : (ARROWS[csi[2]] ?? `Esc[${csi[2]}`);
                parts.push({ kind: 'key', label });
                cursorMoved = true;
                i += csi[0].length - 1;
            } else {
                parts.push({ kind: 'key', label: 'Esc' });
                i += 1;
            }
        } else if (next === 'I') {
            parts.push({ kind: 'key', label: 'Tab' });
            cursorMoved = true;
            i += 1;
        } else if (next === 'U') {
            live().forEach((part) => (part.deleted = true));
            parts.push({ kind: 'key', label: 'Ctrl+U' });
            i += 1;
        } else if (next === 'W') {
            const chars = live();
            let end = chars.length;
            while (end > 0 && chars[end - 1].text === ' ') chars[--end].deleted = true;
            while (end > 0 && chars[end - 1].text !== ' ') chars[--end].deleted = true;
            parts.push({ kind: 'key', label: 'Ctrl+W' });
            i += 1;
        } else if (/[@A-Z\\\]^_]/.test(next)) {
            parts.push({ kind: 'key', label: `Ctrl+${next}` });
            cursorMoved = true;
            i += 1;
        } else {
            parts.push({ kind: 'char', text: char, deleted: false });
        }
    }

    // Neighbouring characters of the same kind read as one run.
    const runs = [];
    for (const part of parts) {
        const last = runs[runs.length - 1];
        if (part.kind === 'char' && last?.kind === 'char' && last.deleted === part.deleted) last.text += part.text;
        else runs.push({ ...part });
    }
    const plain = !cursorMoved && parts.every((part) => part.kind === 'char' || part.label === '⏎');

    return { parts: runs, final: plain ? live().map((part) => part.text).join('') : null };
}
