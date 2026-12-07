// Synthetic demo data for the Epic 1 (Access & shell) rework variants. Names and units are illustrative only.

export const me = {
    rank: 'CPT',
    name: 'R. Hale',
    initials: 'RH',
    billet: 'Alpha Company Commander',
    scope: 'Alpha Company',
    scopeSource: 'From your billet on the Cav roster',
    admin: true,
};

export const viewedAs = { rank: 'SGT', name: 'J. Miller', billet: '2nd Squad Leader', scope: '2nd Squad' };

// The leader's command, for the scope switcher and the unit-first navigation.
export const myUnits = [
    { id: 'a', label: 'Alpha Company', depth: 0 },
    { id: 'a1', label: '1st Platoon', depth: 1 },
    { id: 'a11', label: '1st Squad', depth: 2 },
    { id: 'a12', label: '2nd Squad', depth: 2 },
    { id: 'a2', label: '2nd Platoon', depth: 1 },
    { id: 'a21', label: '1st Squad', depth: 2 },
    { id: 'a22', label: '2nd Squad', depth: 2 },
];

// The org tree, as Settings › Org structure shows it.
export const orgTree = [
    { id: 'r', label: '7th Cavalry Regiment', kind: 'Regiment', depth: 0, leader: 'COL T. Brandt', game: null, troopers: 1184, open: true },
    { id: 'b1', label: '1st Battalion', kind: 'Battalion', depth: 1, leader: 'LTC P. Duarte', game: 'Arma Reforger', troopers: 412, open: true },
    { id: 'a', label: 'Alpha Company', kind: 'Company', depth: 2, leader: 'CPT R. Hale', game: 'Arma Reforger', troopers: 96, open: true, selected: true },
    { id: 'a1', label: '1st Platoon', kind: 'Platoon', depth: 3, leader: '1LT S. Varga', game: 'Arma Reforger', troopers: 31, open: false },
    { id: 'a2', label: '2nd Platoon', kind: 'Platoon', depth: 3, leader: 'Vacant', game: 'Arma Reforger', troopers: 28, open: false, vacant: true },
    { id: 'b', label: 'Bravo Company', kind: 'Company', depth: 2, leader: 'CPT M. Okoye', game: 'Arma Reforger', troopers: 104, open: false },
    { id: 'b2', label: '2nd Battalion', kind: 'Battalion', depth: 1, leader: 'LTC A. Fischer', game: 'Hell Let Loose', troopers: 388, open: false },
    { id: 'b3', label: '3rd Battalion', kind: 'Battalion', depth: 1, leader: 'MAJ K. Lindqvist', game: 'Squad', troopers: 301, open: false },
];

export const selectedUnit = {
    label: 'Alpha Company',
    path: '7th Cavalry Regiment › 1st Battalion',
    kind: 'Company',
    leader: 'CPT R. Hale',
    leaderBillet: 'Company Commander',
    game: 'Arma Reforger',
    practice: 'Sunday 20:00Z',
    troopers: 96,
    children: ['1st Platoon', '2nd Platoon', 'Company HQ'],
    template: 'Alpha Company roll call v4',
};

export const billetsPending = 2;

export const grants = [
    { id: 1, person: 'SGT K. Moreau', unit: 'Alpha Company', reason: 'Acting platoon sergeant, 2nd Platoon', ends: 'Sat 12 Dec', status: 'ending', daysLeft: 5 },
    { id: 2, person: 'SSG D. Petrov', unit: '1st Battalion', reason: 'S1 personnel staff', ends: 'Fri 29 Jan', status: 'active' },
    { id: 3, person: 'CPL E. Santos', unit: '2nd Platoon', reason: 'Covers vacant platoon leader', ends: 'Sat 2 Jan', status: 'active' },
    { id: 4, person: 'SFC H. Laine', unit: 'Bravo Company', reason: 'Training NCO', ends: 'No end date', status: 'active' },
    { id: 5, person: 'SPC N. Ward', unit: '1st Squad', reason: 'Roll call cover during LOA', ends: 'Fri 27 Nov', status: 'expired' },
];

export const GRANT_STATUS = {
    ending: { label: 'Ends in 5 days', tone: 'warn' },
    active: { label: 'Active', tone: 'good' },
    expired: { label: 'Expired', tone: 'neutral' },
};

// Audit entries: `sentence` is the plain-language line, `action` the stored identifier.
export const audit = [
    { id: 1, day: 'Today, Mon 7 Dec', time: '18:22Z', who: 'SGT J. Miller', action: 'rollcall.posted', sentence: 'posted the roll call for', target: '2nd Squad, week 49', unit: '2nd Squad', digest: '9f2c41ab07de' },
    { id: 2, day: 'Today, Mon 7 Dec', time: '17:48Z', who: 'CPT R. Hale', action: 'act_as.started', sentence: 'started viewing as', target: 'SGT J. Miller', unit: 'Alpha Company', digest: '3a91be0c55f1' },
    { id: 3, day: 'Today, Mon 7 Dec', time: '16:05Z', who: 'SGT J. Miller', action: 'attendance.marked', sentence: 'marked PV2 T. Kowalski as missed for', target: 'Sunday SP', unit: '2nd Squad', digest: 'c07d1e88a2b4', before: 'Not marked', after: 'Missed' },
    { id: 4, day: 'Today, Mon 7 Dec', time: '09:12Z', who: 'System', action: 'org_structure.imported', sentence: 'imported the org structure from', target: 'the Cav roster', unit: '7th Cavalry Regiment', digest: '51be0f9d3c20' },
    { id: 5, day: 'Sun 6 Dec', time: '22:41Z', who: '1LT S. Varga', action: 'billet.assigned', sentence: 'placed CPL A. Novak in', target: '1st Platoon, 2nd Squad', unit: '1st Platoon', digest: 'e4a07c19bb36' },
    { id: 6, day: 'Sun 6 Dec', time: '20:31Z', who: 'SGT J. Miller', action: 'game_identity.account_linked', sentence: 'linked a game account to', target: 'PFC D. Castillo', unit: '2nd Squad', digest: '7d3fa2e6019c' },
];
