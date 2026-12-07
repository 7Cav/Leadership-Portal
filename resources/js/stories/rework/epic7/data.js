// Synthetic demo data for the Epic 7 (Automatic SP attendance capture) rework variants. Names and IDs are illustrative.
// The vocabulary is the app's own (pages/GameIdentities.vue, Rollcall.vue): a trooper holds one identity per game
// (AD-19), matched by its ID, never by a player name (#174); a game may ask for several kinds of ID (#428); each
// identity says how it was made. Capture reads who was on the server in the practice window (CRCON for Hell Let Loose,
// BattleMetrics for Arma Reforger), pre-marks them Attended as auto, never overrides a manual mark, and never assigns
// an unmatched player: a leader links or dismisses it. When the server cannot be read, marking is manual.
import { practice, troopers } from '../epic3/data.js';

export const games = [
    { value: 'hll', label: 'Hell Let Loose', short: 'HLL', kinds: ['Steam ID', 'Epic ID', 'Xbox ID', 'PlayStation ID'], capture: 'CRCON', server: '7Cav HLL #2' },
    { value: 'reforger', label: 'Arma Reforger', short: 'Reforger', kinds: ['Reforger ID', 'Xbox ID', 'PlayStation ID'], capture: 'BattleMetrics', server: '7Cav Reforger #1' },
];

export const HINT = {
    'Steam ID': '17 digits, starting 7656119. The server checks it with Steam.',
    'Epic ID': '32 letters and digits.',
    'Reforger ID': 'A UUID, as the Reforger server log shows it.',
};

export const SOURCE = { typed: 'Typed', from_account: 'From account', from_rollcall: 'From roll call', imported: 'Imported' };

const steam = (tail) => `7656119804${tail}`;

// The troopers in CPT R. Hale's scope this page lists (1st Platoon, Alpha Company plays HLL), by section.
// `ids`: per game, { id, kind, source, gamertag? }.
export const people = [
    { id: 11, name: 'SSG B. Ruiz', billet: 'Section Leader', section: '1st Section', ids: { hll: { id: steam('4117320'), kind: 'Steam ID', source: 'typed' }, reforger: { id: 'c41f…9e02', kind: 'Reforger ID', source: 'typed' } } },
    { id: 12, name: 'SGT P. Lindgren', billet: 'Assistant Section Leader', section: '1st Section', ids: { hll: { id: steam('2290518'), kind: 'Steam ID', source: 'imported' } } },
    { id: 14, name: 'PFC O. Milne', billet: 'Rifleman', section: '1st Section', ids: { hll: { id: '2533274812094417', kind: 'Xbox ID', source: 'typed', gamertag: 'MilneyOW' } } },
    { id: 21, name: 'SGT J. Miller', billet: 'Section Leader', section: '2nd Section', ids: { hll: { id: steam('1186204'), kind: 'Steam ID', source: 'from_account' }, reforger: { id: '7a90…b1c4', kind: 'Reforger ID', source: 'typed' } } },
    { id: 22, name: 'CPL A. Novak', billet: 'Assistant Section Leader', section: '2nd Section', ids: { hll: { id: steam('3360147'), kind: 'Steam ID', source: 'typed' } } },
    { id: 23, name: 'SPC R. Okafor', billet: 'Rifleman', section: '2nd Section', ids: { hll: { id: steam('4120931'), kind: 'Steam ID', source: 'from_rollcall' } } },
    { id: 24, name: 'PFC D. Castillo', billet: 'Rifleman', section: '2nd Section', ids: { hll: { id: '9f3c2a71e04b4d6a8c11d0b2e7f5a903', kind: 'Epic ID', source: 'typed', gamertag: 'Casti11o' } } },
    { id: 25, name: 'PFC L. Brandt', billet: 'Automatic Rifleman', section: '2nd Section', ids: { hll: { id: steam('0458812'), kind: 'Steam ID', source: 'typed' } } },
    { id: 27, name: 'PV2 S. Haines', billet: 'Rifleman', section: '2nd Section', note: 'Joined Thu 3 Dec', ids: { hll: { id: steam('5512096'), kind: 'Steam ID', source: 'from_rollcall' } } },
    { id: 28, name: 'PVT N. Ferreira', billet: 'Rifleman', section: '2nd Section', ids: {} },
    { id: 31, name: 'SSG E. Mbeki', billet: 'Section Leader', section: '3rd Section', ids: { hll: { id: steam('0921733'), kind: 'Steam ID', source: 'typed' } } },
    { id: 33, name: 'PFC H. Nakamura', billet: 'Grenadier', section: '3rd Section', ids: {} },
    { id: 34, name: 'PFC M. Haddad', billet: 'Grenadier', section: '3rd Section', ids: { reforger: { id: '0be2…44f1', kind: 'Reforger ID', source: 'typed' } } },
];

export const MAIN = 'hll';
export const missingMain = people.filter((person) => !person.ids[MAIN]);
export const missingAny = people.filter((person) => games.some((game) => !person.ids[game.value]));
export const coverage = Object.fromEntries(games.map((game) => [game.value, { linked: people.filter((person) => person.ids[game.value]).length, total: people.length }]));

// The trooper the link panel is open on, and the ID that collides with someone else's.
export const focus = people.find((person) => person.id === 28);
export const collision = { typed: steam('4120931'), owner: 'SPC R. Okafor', ownerSection: '2nd Section', since: '14Sep26' };

// This week's capture for 2nd Section's practice (7.5): the window, what was read and what it resolved to.
export const capture = {
    source: 'CRCON',
    server: '7Cav HLL #2',
    window: 'Sun 6 Dec 19:00–21:00Z',
    capturedAt: practice.capturedAt,
    seen: 6,
    matched: 4,
    marked: 4,
    keptManual: 1,
    unmatched: 2,
};

// Players on the server in the window whose ID links to nobody. The leader links or dismisses; the system only suggests.
export const unmatched = [
    { name: 'Hawk_77', id: steam('6670342'), kind: 'Steam ID', seen: '1 h 42 min', suggest: { name: 'PVT N. Ferreira', why: 'no HLL identity yet, and signed nothing this week' } },
    { name: 'ghost.ru', id: steam('7781205'), kind: 'Steam ID', seen: '12 min', suggest: null },
];

// The server could not be read (7.9): nothing auto, signings still from the thread, manual marks untouched.
export const down = {
    title: 'The HLL server could not be read',
    reason: 'CRCON did not answer: timed out after 30 s.',
    attempted: 'Sun 6 Dec 21:12Z',
    retried: 'Sun 6 Dec 21:42Z',
    next: 'Mon 7 Dec 00:12Z',
};
export const troopersDown = troopers.map((trooper) => (trooper.source === 'auto' ? { ...trooper, status: null, source: null } : trooper));

// Dismissed players: not members, kept out of later unmatched lists until someone links the ID.
export const dismissed = [{ name: 'xX_Recon_Xx', id: steam('8810033'), by: 'SGT J. Miller', at: '29Nov26' }];

// After the leader links Hawk_77 to Ferreira: he is marked Attended as auto (a manual mark would have stayed).
export const troopersLinked = troopers.map((trooper) => (trooper.id === 9 ? { ...trooper, status: 'present', source: 'auto' } : trooper));
