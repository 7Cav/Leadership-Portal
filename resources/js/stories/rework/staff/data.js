// Synthetic demo data for the Staff report rework variants. Names are illustrative. The vocabulary is the app's own
// (pages/StaffReports.vue, StaffReport.vue, lib/staffReport.js): every platoon, company and battalion HQ staff member
// sends one staff report a Cav week. Accountability: did they attend a section practice in their unit (or an FTX; at
// battalion an operation, a class or another official event); presence: a public server hour, an office hour or
// neither; then other events and notes. The rule is one SP a week. What the game server saw is a hint and a check,
// never an answer. Sent reports go to the Google Sheet; past the deadline a report locks until a leader above unlocks it.

export const week = { label: 'Week of Sat 5 Dec', forum: '05Dec26', range: 'Sat 5 Dec – Fri 11 Dec 2026', due: 'Fri 11 Dec 23:59Z', dueIn: '4 days', previous: '28Nov26' };

export const STATUS = {
    sent: { label: 'Sent', tone: 'good' },
    notSent: { label: 'Not sent', tone: 'warn' },
    notDue: { label: 'Not due yet', tone: 'neutral' },
};

// The viewer, CPT R. Hale, is on Alpha Company HQ: he sends his own report and reads every HQ below him.
export const own = { name: 'CPT R. Hale', billet: 'Company Commander', hq: 'Alpha Company HQ', status: 'notSent' };

// The HQs he reads, down the tree. `attended`: the answer as it reads once sent; `rule`: one SP a week met or missed.
export const groups = [
    {
        id: 'a',
        label: 'Alpha Company HQ',
        rows: [
            { id: 1, name: 'CPT R. Hale', billet: 'Company Commander', status: 'notSent', own: true },
            { id: 2, name: '1SG D. Brooks', billet: 'First Sergeant', status: 'sent', attended: 'Yes: 2/1/A/1-7', presence: 'Public server hour', presenceCheck: { tone: 'good', text: '75 minutes of server data' }, rule: true, sentAt: 'Mon 7 Dec 18:02Z' },
            { id: 3, name: '1LT K. Ito', billet: 'Executive Officer', status: 'notSent', owesPrevious: true },
        ],
    },
    {
        id: 'a1',
        label: '1st Platoon HQ',
        rows: [
            { id: 4, name: '1LT S. Varga', billet: 'Platoon Leader', status: 'notSent' },
            {
                id: 5,
                name: 'SFC T. Wolfe',
                billet: 'Platoon Sergeant',
                status: 'sent',
                attended: 'Yes: 1/1/A/1-7, 3/1/A/1-7',
                presence: 'Public server hour',
                presenceCheck: { tone: 'bad', text: '12 minutes of server data' },
                discrepancy: 'Reported at 3/1/A/1-7, but the game server capture of that practice did not see them.',
                rule: true,
                notes: 'Ran the 3rd Section practice while SSG Mbeki was away.',
                sentAt: 'Sun 6 Dec 22:40Z',
                focus: true,
            },
            { id: 6, name: 'SSG R. Dunn', billet: 'Platoon Medic', status: 'sent', attended: 'No', presence: 'Office hour (08Dec26)', rule: false, sentAt: 'Tue 8 Dec 21:15Z' },
        ],
    },
    {
        id: 'a2',
        label: '2nd Platoon HQ',
        rows: [
            { id: 7, name: '2LT M. Okeke', billet: 'Platoon Leader', status: 'sent', attended: 'Yes, FTX Anvil (05Dec26)', presence: 'I did not', rule: true, sentAt: 'Sat 5 Dec 23:30Z' },
            { id: 8, name: 'SFC J. Park', billet: 'Platoon Sergeant', status: 'sent', attended: 'Yes: 2/2/A/1-7', presence: 'Public server hour', presenceCheck: { tone: 'good', text: '64 minutes of server data' }, conflict: 'SFC J. Park reports attending 2/2/A/1-7\'s practice, but the section marked it as not held.', rule: true, sentAt: 'Mon 7 Dec 07:55Z' },
        ],
    },
];
export const rows = groups.flatMap((group) => group.rows.map((row) => ({ ...row, hq: group.label })));
export const counts = { all: rows.length, notSent: rows.filter((row) => row.status === 'notSent').length, missed: rows.filter((row) => row.rule === false).length, sent: rows.filter((row) => row.status === 'sent').length };
export const owed = { week: '28Nov26', count: 1 };

// One HQ's unit health that week (StaffHqHealth): the last 8 weeks behind each figure.
export const health = {
    unit: '1st Platoon',
    tiles: [
        { key: 'sp', label: 'SP attendance', value: '79%', series: [86, 88, 84, 85, 83, 81, 80, 79] },
        { key: 'rc', label: 'Roll call', value: '80%', series: [90, 89, 88, 86, 85, 84, 82, 80] },
        { key: 'strength', label: 'In roll call', value: '18 of 21', series: [19, 19, 20, 20, 19, 19, 18, 18], steps: true },
        { key: 'atRisk', label: 'At risk', value: '3', series: [1, 1, 1, 2, 2, 2, 3, 3], steps: true, worse: true },
        { key: 'staff', label: 'Staff on 1 SP', value: '2 of 3', series: [3, 3, 2, 3, 3, 2, 2, 2], steps: true },
    ],
};

// The report form for CPT R. Hale, Alpha Company HQ. Accountability types a company HQ reports: SP or an FTX.
export const TYPES = [
    { value: 'sp', label: 'Section practice', hint: 'Pick the sections' },
    { value: 'ftx', label: 'FTX', hint: 'Its name and date' },
];
export const PRESENCE = [
    { value: 'public_server', label: 'Public server hour', hint: 'An hour on the public server' },
    { value: 'office_hour', label: 'Office hour', hint: 'An hour in Discord voice' },
    { value: 'none', label: 'I did not', hint: 'Not this week' },
];
export const STEPS = ['Accountability', 'What', 'Practices', 'Presence', 'Notes'];

// The sections the picker offers, by platoon, each saying where its practice stands (heldNote). `seen`: the game server
// saw him there, a hint only, never ticked for him.
export const HELD = {
    held: { short: 'Held', claimable: true },
    unmarked: { short: 'Not marked yet', claimable: true },
    not_held: { short: 'Marked not held', claimable: true, warn: 'The section marked this practice as not held. If you tick it, your report shows conflicting information.' },
    upcoming: { short: "Hasn't happened yet", claimable: false },
    no_slot: { short: 'No practice time set', claimable: false },
};
export const picker = [
    {
        platoon: '1st Platoon',
        sections: [
            { id: 's11', label: '1/1/A/1-7', name: '1st Section', when: 'Sat 5 Dec 20:00Z', held: 'held' },
            { id: 's21', label: '2/1/A/1-7', name: '2nd Section', when: 'Sun 6 Dec 19:00Z', held: 'held', seen: true, picked: true },
            { id: 's31', label: '3/1/A/1-7', name: '3rd Section', when: 'Thu 10 Dec 20:00Z', held: 'upcoming' },
        ],
    },
    {
        platoon: '2nd Platoon',
        sections: [
            { id: 's12', label: '1/2/A/1-7', name: '1st Section', when: 'Tue 8 Dec 19:30Z', held: 'unmarked' },
            { id: 's22', label: '2/2/A/1-7', name: '2nd Section', when: 'Sun 6 Dec 18:00Z', held: 'not_held' },
        ],
    },
];

// His report once sent (Mon 7 Dec), as it reads back, with the game server's checks frozen on it.
export const sent = {
    sentAt: 'Mon 7 Dec 20:40Z',
    attended: 'Yes: 2/1/A/1-7',
    attendedCheck: { tone: 'good', text: 'Seen on CRCON' },
    presence: 'Office hour (09Dec26)',
    officeHour: 'NCO questions on the new roll call flow',
    otherEvents: 'Battalion staff call, Wed 9 Dec',
    notes: 'Covering 1st Platoon while 1LT Varga is on shift work this week.',
    sheet: 'Sent to the sheet',
    editableUntil: 'Fri 11 Dec 23:59Z',
};

// Last week's report, sent and locked past its deadline, with his request to unlock it waiting on the leader above.
export const locked = {
    week: '28Nov26',
    range: 'Sat 28 Nov – Fri 4 Dec 2026',
    sentAt: 'Fri 4 Dec 22:10Z',
    lockedAt: 'Fri 4 Dec 23:59Z',
    attended: 'Yes: 1/1/A/1-7',
    attendedCheck: { tone: 'good', text: 'Seen on CRCON' },
    presence: 'I did not',
    notes: '',
    request: { by: 'CPT R. Hale', to: 'MAJ P. Lund', toBillet: 'Battalion XO', at: 'Mon 7 Dec 09:10Z', reason: 'Forgot to add the FTX on Thu 3 Dec; I was at FTX Hammer as well.' },
};

// His own weeks, newest first (the left list in the workspace variant).
export const ownWeeks = [
    { week: '05Dec26', range: 'Sat 5 – Fri 11 Dec', status: 'sent', note: 'Editable until Fri 23:59Z' },
    { week: '28Nov26', range: 'Sat 28 Nov – Fri 4 Dec', status: 'sent', note: 'Locked · unlock asked', locked: true },
    { week: '21Nov26', range: 'Sat 21 – Fri 27 Nov', status: 'sent', note: 'Locked', locked: true },
    { week: '14Nov26', range: 'Sat 14 – Fri 20 Nov', status: 'sent', note: 'Locked', locked: true },
];
