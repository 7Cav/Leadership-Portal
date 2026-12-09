// Synthetic demo data for the Games and servers rework variants. Names, IDs and times are illustrative. The vocabulary
// is the app's own (pages/Settings/Games.vue, Servers.vue): a game says which kinds of player ID it asks for (the first
// is the default, some are shape-checked), which telemetry interface reads its attendance (CRCON, BattleMetrics, none
// yet, or none possible), and which calendar tags mark a 7Cav event as its own. A game in use is retired, not deleted.
// Servers are fetched from each interface that has credentials; an Admin selects the ones the portal knows, gives each
// a game and a type, and only a selected training server is read. A CRCON server can fall back to its BattleMetrics
// twin. Each source's last success and failure come from capture runs and Test connection, never probed on load.

export const INTERFACES = {
    crcon: { label: 'CRCON', credentials: true },
    battlemetrics: { label: 'BattleMetrics', credentials: true },
    none: { label: 'None yet' },
    impossible: { label: 'None possible' },
};

// `reading`: how attendance reading stands for the game, derived from its servers and their sources.
//   ok · failing · not_set_up (interface none) · no_server (an interface but no training server) · impossible
export const games = [
    {
        id: 1,
        slug: 'hll',
        name: 'Hell Let Loose',
        abbreviation: 'HLL',
        idKinds: ['Steam ID', 'Epic ID', 'Xbox ID', 'PlayStation ID'],
        checkedKinds: ['Steam ID', 'Epic ID'],
        interface: 'crcon',
        eventTags: ['[HLL]', 'HLL |'],
        inUse: true,
        identities: 214,
        sections: 18,
        reading: 'ok',
        lastRead: 'Sun 6 Dec 20:41Z',
    },
    {
        id: 2,
        slug: 'reforger',
        name: 'Arma Reforger',
        abbreviation: 'ARF',
        idKinds: ['Reforger ID', 'Xbox ID', 'PlayStation ID'],
        checkedKinds: ['Reforger ID'],
        interface: 'battlemetrics',
        eventTags: ['[ARF]', 'Reforger'],
        inUse: true,
        identities: 96,
        sections: 7,
        reading: 'ok',
        lastRead: 'Sat 5 Dec 21:12Z',
    },
    {
        id: 3,
        slug: 'squad',
        name: 'Squad',
        abbreviation: 'SQD',
        idKinds: ['Steam ID', 'Epic ID'],
        checkedKinds: ['Steam ID', 'Epic ID'],
        interface: 'battlemetrics',
        eventTags: ['[SQUAD]'],
        inUse: true,
        identities: 12,
        sections: 2,
        reading: 'no_server',
        accounts: ['Steam', 'Epic'],
        pendingAccountLinks: 31,
    },
    {
        id: 4,
        slug: 'arma3',
        name: 'Arma 3',
        abbreviation: 'A3',
        idKinds: ['Steam ID'],
        checkedKinds: ['Steam ID'],
        interface: 'impossible',
        eventTags: [],
        inUse: true,
        identities: 140,
        sections: 0,
        reading: 'impossible',
        retired: true,
    },
];

export const READING = {
    ok: { label: 'Reading', tone: 'good' },
    failing: { label: 'Failing', tone: 'bad' },
    no_server: { label: 'No server selected', tone: 'warn' },
    not_set_up: { label: 'Not set up', tone: 'neutral' },
    impossible: { label: 'Marked by hand', tone: 'neutral' },
};

// What a game's reading rests on, for the detail views: each selected server and how its source last went.
export const connections = {
    hll: [
        { server: '7Cav HLL #1', type: 'training', interface: 'crcon', lastRead: 'Sun 6 Dec 20:41Z', fallback: '7Cav HLL #1 (BattleMetrics)' },
        { server: '7Cav HLL #2', type: 'training', interface: 'crcon', lastRead: 'Sun 6 Dec 19:58Z', fallback: '7Cav HLL #2 (BattleMetrics)' },
        { server: '7Cav HLL Public', type: 'public', interface: 'crcon', lastRead: null, note: 'Public: never read for attendance' },
    ],
    reforger: [{ server: '7Cav Reforger #1', type: 'training', interface: 'battlemetrics', lastRead: 'Sat 5 Dec 21:12Z' }],
    squad: [],
    arma3: [],
};

// The same HLL connections with the CRCON feed down since Sat: BattleMetrics, the fallback, still answers.
export const down = {
    game: 'hll',
    since: 'Sat 5 Dec 22:05Z',
    reason: 'CRCON answered 401 Unauthorized: the API key was refused.',
    sources: [
        { server: '7Cav HLL #1', interface: 'crcon', lastRead: 'Sat 5 Dec 21:58Z', lastFailed: 'Mon 7 Dec 19:30Z', failing: true },
        { server: '7Cav HLL #1', interface: 'battlemetrics', lastRead: 'Mon 7 Dec 19:30Z', fallback: true },
        { server: '7Cav HLL #2', interface: 'crcon', lastRead: 'Sat 5 Dec 21:40Z', lastFailed: 'Mon 7 Dec 19:30Z', failing: true },
        { server: '7Cav HLL #2', interface: 'battlemetrics', lastRead: 'Mon 7 Dec 19:30Z', fallback: true },
    ],
    test: [
        { server: '7Cav HLL #1', interface: 'crcon', ok: false, reason: '401 Unauthorized' },
        { server: '7Cav HLL #1', interface: 'battlemetrics', ok: true },
        { server: '7Cav HLL #2', interface: 'crcon', ok: false, reason: '401 Unauthorized' },
        { server: '7Cav HLL #2', interface: 'battlemetrics', ok: true },
    ],
    testedAt: 'Mon 7 Dec 19:31Z',
    affected: 'Roll calls for 18 HLL sections are read from BattleMetrics until it is fixed.',
};

// Identities saved before the ID checks existed (#450) that break their game's rules: fixed on Game identities.
export const toCheck = [
    { id: 1, trooper: 'PFC J. Ortega', game: 'Hell Let Loose', idKind: 'Steam ID', platformId: '76561198O4417320', problems: ['A letter O where a digit belongs'] },
    { id: 2, trooper: 'SPC W. Tran', game: 'Arma Reforger', idKind: 'Reforger ID', platformId: 'b2e1-77c0-4d1a␠', problems: ['Too short for a Reforger ID', 'Ends in a space'] },
];

// The form, editing Hell Let Loose.
export const editing = { ...games[0] };

// The servers the interfaces listed, as an Admin sees them after Fetch servers.
// `changed`: edited in place but not yet saved.
export const servers = [
    { id: 11, name: '7Cav HLL #1', interface: 'crcon', externalId: 'crcon-1', game: 'hll', type: 'training', selected: true, fallback: 21 },
    { id: 12, name: '7Cav HLL #2', interface: 'crcon', externalId: 'crcon-2', game: 'hll', type: 'training', selected: true, fallback: 22 },
    { id: 13, name: '7Cav HLL Public', interface: 'crcon', externalId: 'crcon-3', game: 'hll', type: 'public', selected: true },
    { id: 21, name: '7Cav HLL #1', interface: 'battlemetrics', externalId: '23419876', game: 'hll', type: 'training', selected: true },
    { id: 22, name: '7Cav HLL #2', interface: 'battlemetrics', externalId: '23419877', game: 'hll', type: 'training', selected: true },
    { id: 23, name: '7Cav Reforger #1', interface: 'battlemetrics', externalId: '28801433', game: 'reforger', type: 'training', selected: true },
    { id: 24, name: '7Cav Squad Training', interface: 'battlemetrics', externalId: '30012245', game: 'squad', type: 'training', selected: false, changed: true, isNew: true },
    { id: 25, name: '7Cav Reforger #2 (old)', interface: 'battlemetrics', externalId: '25507710', game: 'reforger', type: 'training', selected: false, missing: true },
];

export const fetched = {
    at: 'Mon 7 Dec 19:24Z',
    lines: [
        { interface: 'crcon', listed: 3 },
        { interface: 'battlemetrics', listed: 5, added: 1, missing: 1 },
    ],
};

export const credentials = [
    { interface: 'crcon', set: true },
    { interface: 'battlemetrics', set: true },
];

// A fresh portal: no games, nothing fetched, only the CRCON key in env.
export const firstRun = {
    credentials: [
        { interface: 'crcon', set: true },
        { interface: 'battlemetrics', set: false },
    ],
};

export const serverName = (id) => servers.find((server) => server.id === id)?.name;
export const gameName = (slug) => games.find((game) => game.slug === slug)?.name ?? 'No game';
