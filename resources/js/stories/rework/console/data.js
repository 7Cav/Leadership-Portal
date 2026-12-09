// Synthetic demo data for the developer console mockup. Names, times, job IDs and log lines are illustrative. The shape
// follows the decisions for the ticket: a real `sh` in portal-app as www-data, opened after a fresh 7cav.us sign-in and a
// reason, closed after 30 minutes without input or 4 hours in all; the audit log keeps who, when, from where, the reason
// and every line entered, never the output. Logs come from the shared daily file under storage/app/logs, which
// portal-app, queue and scheduler all write.

// One terminal line is a list of segments: [text, tone]. Tones map to the terminal palette in TerminalPane.vue.
const prompt = (command) => [
    ['www-data@portal-app', 'user'],
    [':', 'dim'],
    ['/var/www/html', 'path'],
    ['$ ', 'dim'],
    [command, 'plain'],
];

export const session = {
    id: '8f2a',
    openedBy: 'CPT R. Hale',
    openedAt: '19:42Z',
    reason: 'LOA sync failed twice tonight',
    idle: '0:04',
    endsIn: '3h 41m',
    size: '132×36',
};

export const tabs = [
    { id: 1, label: 'sh', active: true },
    { id: 2, label: 'tinker', active: false },
];

export const scrollback = [
    [[`Console session ${session.id}, opened by ${session.openedBy} at ${session.openedAt}.`, 'dim']],
    [[`Reason: ${session.reason}`, 'dim']],
    [['Every line you enter is recorded in the audit log. What commands print is not.', 'dim']],
    [],
    prompt('php artisan queue:failed'),
    [],
    [['  2026-12-09 19:31:07 ', 'dim'], ['3f9c2a1e-6d0b-4f7e-9a51-0c2e8d4b7a10 ', 'plain'], ['.......... ', 'dim'], ['database@default App\\Jobs\\SyncLoasJob', 'plain']],
    [['  2026-12-09 18:31:04 ', 'dim'], ['b81d07c4-2e95-4a3c-8f16-5d7e0a9c1b42 ', 'plain'], ['.......... ', 'dim'], ['database@default App\\Jobs\\SyncLoasJob', 'plain']],
    [],
    prompt('grep -n "SyncLoasJob" storage/app/logs/laravel-2026-12-09.log | tail -n 3'),
    [['412', 'ok'], [':[2026-12-09 18:31:04] production.', 'dim'], ['ERROR', 'err'], [': SyncLoasJob failed: forum API answered 429 Too Many Requests on node 180 {"attempt":3}', 'plain']],
    [['977', 'ok'], [':[2026-12-09 19:31:07] production.', 'dim'], ['ERROR', 'err'], [': SyncLoasJob failed: forum API answered 429 Too Many Requests on node 540 {"attempt":3}', 'plain']],
    [['978', 'ok'], [':[2026-12-09 19:31:07] production.', 'dim'], ['WARNING', 'warn'], [': LOA sync gave up after 3 exceptions; next run 20:30Z', 'plain']],
    prompt('php artisan queue:retry 3f9c2a1e-6d0b-4f7e-9a51-0c2e8d4b7a10'),
    [],
    [['   INFO ', 'badge'], ['  The failed job [3f9c2a1e-6d0b-4f7e-9a51-0c2e8d4b7a10] has been pushed back onto the queue.', 'plain']],
    [],
    prompt(''),
];

// What the scrollback reads after the session closed: the same lines, then the bridge's own closing line.
export const closedLine = [['Session closed after 30 minutes without input. The scrollback stays here until you leave the page.', 'warn']];

// The Logs panel: the newest line last, as `tail -f` would show it. `source` is the container that wrote the line.
export const logs = {
    file: 'laravel-2026-12-09.log',
    counts: { all: 214, info: 188, warning: 17, error: 9 },
    lines: [
        { at: '19:30:00', level: 'info', source: 'scheduler', text: 'Running [App\\Jobs\\SyncLoasJob] on the database queue' },
        { at: '19:30:02', level: 'info', source: 'queue', text: 'Processing App\\Jobs\\SyncLoasJob' },
        { at: '19:31:07', level: 'error', source: 'queue', text: 'SyncLoasJob failed: forum API answered 429 Too Many Requests on node 540', detail: '{"attempt":3,"node":540,"retry_after":60}' },
        { at: '19:31:07', level: 'warning', source: 'queue', text: 'LOA sync gave up after 3 exceptions; next scheduled run 20:30Z' },
        { at: '19:35:00', level: 'info', source: 'scheduler', text: 'Running [App\\Jobs\\CaptureSectionPracticeJob] on the database queue' },
        { at: '19:35:04', level: 'info', source: 'queue', text: 'CaptureSectionPracticeJob done: 3 sections, 41 troopers seen on CRCON' },
        { at: '19:42:11', level: 'info', source: 'app', text: 'Console session 8f2a opened by CPT R. Hale' },
        { at: '19:44:38', level: 'info', source: 'app', text: 'Queued App\\Jobs\\SyncLoasJob again (queue:retry 3f9c2a1e)' },
        { at: '19:44:39', level: 'info', source: 'queue', text: 'Processing App\\Jobs\\SyncLoasJob' },
        { at: '19:44:52', level: 'info', source: 'queue', text: 'SyncLoasJob done: 6 leave threads read, 2 LOAs updated' },
    ],
};

// Ctrl+K: snippets you insert at the prompt. Nothing runs until you press Enter in the terminal.
export const palette = {
    query: 'queue',
    groups: [
        {
            label: 'Queue',
            items: [
                { command: 'php artisan queue:failed', does: 'List the jobs that failed', active: true },
                { command: 'php artisan queue:retry ', does: 'Push a failed job back onto the queue. Add its ID' },
                { command: 'php artisan queue:monitor database:default', does: 'Show how many jobs are waiting' },
            ],
        },
        {
            label: 'Logs',
            items: [{ command: 'grep -i "queue" storage/app/logs/laravel-$(date +%F).log | tail -n 50', does: "Search today's log for queue lines" }],
        },
    ],
};

// The gate: your last sign-in, and the sessions you opened lately.
export const gate = {
    lastSignIn: { stale: '2 h 14 min ago', fresh: '4 min ago' },
    recent: [
        { when: '8Dec26 21:05Z', reason: 'Check the roster sync after the 1-7 reorganisation', lasted: '18 min' },
        { when: '2Dec26 17:30Z', reason: 'Clear the view cache after release 1.4.1', lasted: '4 min' },
    ],
};

// Console history: every session, by day; the one open in the flyout has its lines in order.
export const history = {
    total: 37,
    filters: { who: 'Anyone', from: '2Dec26', to: '9Dec26' },
    days: [
        {
            day: 'Wed 9 Dec',
            sessions: [
                { id: '8f2a', at: '19:42Z', who: 'CPT R. Hale', reason: 'LOA sync failed twice tonight', lasted: '12 min so far', lines: 5, ended: 'open', focus: true },
                { id: '7c10', at: '08:15Z', who: '1LT D. Laine', reason: 'Look at the slow Reports page', lasted: '26 min', lines: 11, ended: 'by-user' },
            ],
        },
        {
            day: 'Tue 8 Dec',
            sessions: [
                { id: '6e44', at: '21:05Z', who: 'CPT R. Hale', reason: 'Check the roster sync after the 1-7 reorganisation', lasted: '18 min', lines: 9, ended: 'idle' },
                { id: '6b02', at: '12:40Z', who: '1LT D. Laine', reason: 'Retry the Google Drive uploads that failed overnight', lasted: '7 min', lines: 5, ended: 'by-user' },
            ],
        },
        {
            day: 'Wed 2 Dec',
            sessions: [{ id: '51d9', at: '17:30Z', who: 'CPT R. Hale', reason: 'Clear the view cache after release 1.4.1', lasted: '4 min', lines: 2, ended: 'by-user' }],
        },
    ],
    open: {
        id: '8f2a',
        who: 'CPT R. Hale',
        openedAt: '9Dec26 19:42Z',
        from: '203.0.113.48',
        reason: 'LOA sync failed twice tonight',
        signIn: 'Confirmed on 7cav.us at 19:41Z',
        lines: [
            { at: '19:42:30', tab: 1, line: 'php artisan queue:failed' },
            { at: '19:43:12', tab: 1, line: 'grep -n "SyncLoasJob" storage/app/logs/laravel-2026-12-09.log | tail -n 3' },
            { at: '19:43:50', tab: 2, line: 'php artisan tinker' },
            { at: '19:44:05', tab: 2, line: "App\\Models\\Loa::where('updated_at', '>', now()->subHour())->count()" },
            { at: '19:44:38', tab: 1, line: 'php artisan queue:retry 3f9c2a1e-6d0b-4f7e-9a51-0c2e8d4b7a10' },
        ],
    },
};
