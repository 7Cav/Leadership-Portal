// Synthetic demo data for the Org structure rework variants. Names, callsigns and counts are illustrative. The
// vocabulary is the app's own (pages/Settings/OrgStructure.vue, OrgTreeNode.vue, components/org/*): two trees from one
// flat list, the chain of command (regiment down to section) and the regimental staff (portfolios, departments and the
// holding groups ELOA, Reservists, New Recruits). Each unit has a callsign, a headcount, a lead (from a billet, acting,
// or vacant), sometimes an overseer and a nickname. A battalion sets the game the units under it play and what counts
// for its accountability. Billets land troopers in a unit by a rule or an Admin's placement; the ones that need an
// Admin (renamed by the Cav, in two units at once, new and unplaced) wait at the top. A move renames the designation.

// `depth` gives the indent; `children` ids keep the order. `empty`: nobody serving in or under it (hidden by default).
export const units = [
    { id: 1, name: '7th Cavalry Regiment', callsign: '7CAV', type: 'regiment', depth: 0, count: 1840, lead: 'COL J. Harker' },
    { id: 2, name: '1st Battalion', callsign: '1-7', type: 'battalion', depth: 1, count: 412, lead: 'LTC M. Ward', game: 'HLL', gameSet: true },
    { id: 3, name: 'Alpha Company', callsign: 'A/1-7', type: 'company', depth: 2, count: 118, lead: 'CPT R. Hale' },
    { id: 4, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon', depth: 3, count: 38, lead: '1LT S. Varga', label: 'Jaegers', oversight: 'CPT R. Hale' },
    { id: 5, name: '1st Section', callsign: '1/1/A/1-7', type: 'section', depth: 4, count: 12, lead: 'SSG B. Ruiz' },
    { id: 6, name: '2nd Section', callsign: '2/1/A/1-7', type: 'section', depth: 4, count: 14, lead: 'SGT J. Miller' },
    { id: 7, name: '3rd Section', callsign: '3/1/A/1-7', type: 'section', depth: 4, count: 9, lead: 'SSG E. Mbeki' },
    { id: 8, name: '2nd Platoon', callsign: '2/A/1-7', type: 'platoon', depth: 3, count: 34, leadVacant: 'Platoon Leader vacant' },
    { id: 9, name: '1st Section', callsign: '1/2/A/1-7', type: 'section', depth: 4, count: 11, lead: 'SSG T. Abbott' },
    { id: 10, name: '2nd Section', callsign: '2/2/A/1-7', type: 'section', depth: 4, count: 12, lead: 'SGT K. Lowe' },
    { id: 11, name: '3rd Platoon', callsign: '3/A/1-7', type: 'platoon', depth: 3, count: 0, empty: true },
    { id: 12, name: 'Bravo Company', callsign: 'B/1-7', type: 'company', depth: 2, count: 104, lead: 'CPT A. Fischer', collapsed: true },
    { id: 13, name: 'Charlie Company', callsign: 'C/1-7', type: 'company', depth: 2, count: 96, lead: '1LT D. Osei', actingLead: true, collapsed: true },
    { id: 14, name: '2nd Battalion', callsign: '2-7', type: 'battalion', depth: 1, count: 301, lead: 'LTC E. Novak', game: 'ARF', gameSet: true, collapsed: true },
    { id: 15, name: '3rd Battalion', callsign: '3-7', type: 'battalion', depth: 1, count: 88, lead: 'MAJ S. Brandt', game: 'SQD', gameSet: true, collapsed: true },
    { id: 16, name: 'DEVCOM', callsign: 'DEVCOM', type: 'battalion', depth: 1, count: 40, lead: 'CPT L. Ferris', collapsed: true },
];

export const staff = [
    { id: 30, name: 'Office of the Chief of Staff', callsign: 'CoS', type: 'portfolio', depth: 0, count: 31, lead: 'LTC H. Brooks' },
    { id: 31, name: 'S1 Personnel', callsign: 'S1', type: 'department', depth: 1, count: 22, lead: 'MAJ P. Lund' },
    { id: 32, name: 'S6 Communications', callsign: 'S6', type: 'department', depth: 1, count: 9, lead: 'CPT N. Arden' },
    { id: 33, name: 'ELOA', type: 'holding', depth: 0, count: 61 },
    { id: 34, name: 'Reservists', type: 'holding', depth: 0, count: 214 },
];

export const hidden = { empty: 6, inactive: 2, recruits: 37 };

// The selected platoon, in full.
export const platoon = {
    ...units[3],
    parent: 'Alpha Company',
    gameFrom: '1st Battalion',
    billets: [
        { title: 'Platoon Leader', holders: 1, why: 'Commands this unit' },
        { title: 'Platoon Sergeant', holders: 1, why: 'Rule: Platoon Sergeant, 1/A/1-7' },
        { title: 'Platoon Medic', holders: 1, why: 'Placed by an Admin', admin: true, renamed: 'Platoon Combat Medic' },
    ],
};

// The selected battalion: where the game is set, and what counts for accountability.
export const battalion = {
    ...units[1],
    parent: '7th Cavalry Regiment',
    game: 'Hell Let Loose',
    games: ['Hell Let Loose', 'Arma Reforger', 'Squad'],
    under: 'Alpha, Bravo and Charlie Company and their 9 platoons play it',
    accountability: [
        { key: 'sp_own_unit', label: 'Section practice in own unit', on: true },
        { key: 'sp_battalion', label: 'Section practice elsewhere in the battalion', on: true },
        { key: 'ftx', label: 'FTX', on: true },
        { key: 'operation', label: 'Operation', on: true },
        { key: 'class', label: 'S7 class', on: false },
        { key: 'event', label: 'Other official event', on: false },
        { key: 'server_hour', label: 'Public or training server hour with a leader present', on: false },
        { key: 'sp_other_game', label: 'Section practice in another game', on: false },
    ],
    accountabilitySource: 'Set for this battalion · the regiment default is the first four',
};

// The billets waiting for an Admin (the count the sidebar shows).
export const waiting = [
    {
        id: 'renamed',
        kind: 'renamed',
        title: 'Platoon Medic is now Platoon Combat Medic',
        detail: 'The Cav renamed a billet placed in 1st Platoon, Alpha Company. Check the unit still fits.',
        unit: '1/A/1-7',
        actions: ['Still fits', 'Move it'],
    },
    {
        id: 'conflict',
        kind: 'rule',
        title: 'Recruiting NCO is in two units',
        detail: 'An Admin placed it in S1 Personnel; the rule places it in Alpha Company HQ. SGT F. Lacroix holds it.',
        unit: 'S1 · A/1-7',
        actions: ['Keep in S1', 'Keep in Alpha Company HQ'],
    },
    {
        id: 'new',
        kind: 'new',
        title: 'Battalion Signal NCO, new',
        detail: 'A new Cav billet nothing places. SSG O. Ruiz holds it and counts nowhere until it is placed.',
        unit: 'Unplaced',
        actions: ['Place it', 'Leave unplaced'],
    },
];

// Moving 3rd Section from 1st to 2nd Platoon: what the designation becomes and what changes.
export const move = {
    unit: units[6],
    from: '1st Platoon, Alpha Company',
    to: '2nd Platoon, Alpha Company',
    newName: '3rd Section',
    newCallsign: '3/2/A/1-7',
    outcome: [
        '9 troopers move with it and show on 2nd Platoon’s roster and roll call from now on.',
        'It becomes 3/2/A/1-7. The roster sync places troopers by the Cav’s positions, so update them there or it moves them back.',
        'Past roll calls and reports stay where they were written, under 3/1/A/1-7.',
    ],
    clash: null,
};

// The import from the Cav roster, on a fresh portal.
export const importResult = { units: 214, mappings: 486, skipped: ['Trooper 4/1/A/1-7', 'S-1 Clerk (Acting)'] };

// Troopers the sync could not place: the count links to Roster sync, where they are assigned (Epic 2).
export const unplaced = 3;

// The rows a tree shows: everything under a collapsed or empty unit is left out, and the empty unit itself too.
export function visible(list) {
    const out = [];
    let skipBelow = null;
    for (const unit of list) {
        if (skipBelow !== null && unit.depth > skipBelow) continue;
        skipBelow = null;
        if (unit.empty) {
            skipBelow = unit.depth;
            continue;
        }
        out.push(unit);
        if (unit.collapsed) skipBelow = unit.depth;
    }
    return out;
}

// Whether a row has children in the full list (for the caret).
export const hasChildren = (list, unit) => {
    const index = list.indexOf(unit);
    return index >= 0 && list[index + 1]?.depth > unit.depth;
};
