// Synthetic demo data for the Epic 2 (Roster & trooper sync) rework variants. Names are illustrative only.

export const unit = { label: '1st Platoon', path: ['Alpha Company', '1st Platoon'], designation: '1/A/1-7' };

export const sync = {
    lastSuccess: '17:02Z today',
    lastSuccessShort: '17:02Z',
    staleSince: '09:02Z today',
    failedAt: '17:02Z',
    failure: 'The Cav roster did not answer within 30 seconds.',
};

// Sections of 1st Platoon with their troopers. `status`: active | departed. `source`: cav | manual.
export const sections = [
    {
        id: 'hq',
        label: 'Platoon HQ',
        designation: '1/A/1-7 HQ',
        troopers: [
            { rank: '1LT', name: 'S. Varga', billet: 'Platoon Leader', mos: '11A Infantry Officer', status: 'active', source: 'cav', leader: true },
            { rank: 'SFC', name: 'W. Brennan', billet: 'Platoon Sergeant', mos: '11B Infantryman', status: 'active', source: 'cav', leader: true },
            { rank: 'SPC', name: 'L. Haas', billet: 'Platoon Medic', mos: '68W Combat Medic', status: 'active', source: 'cav' },
        ],
    },
    {
        id: 's1',
        label: '1st Section',
        designation: '1/1/A/1-7',
        troopers: [
            { rank: 'SSG', name: 'B. Ruiz', billet: 'Section Leader', mos: '11B Infantryman', status: 'active', source: 'cav', leader: true },
            { rank: 'SGT', name: 'P. Lindgren', billet: 'Assistant Section Leader', mos: '11B Infantryman', status: 'active', source: 'cav' },
            { rank: 'CPL', name: 'Y. Tanaka', billet: 'Team Leader', mos: '11B Infantryman', status: 'active', source: 'cav' },
            { rank: 'PFC', name: 'O. Milne', billet: 'Rifleman', mos: '11B Infantryman', status: 'active', source: 'cav' },
            { rank: 'PFC', name: 'R. Iqbal', billet: 'Automatic Rifleman', mos: '11B Infantryman', status: 'active', source: 'manual' },
            { rank: 'PV2', name: 'C. Dubois', billet: 'Rifleman', mos: '11B Infantryman', status: 'departed', departed: 'Discharged Thu 3 Dec', source: 'cav' },
        ],
    },
    {
        id: 's2',
        label: '2nd Section',
        designation: '2/1/A/1-7',
        troopers: [
            { rank: 'SGT', name: 'J. Miller', billet: 'Section Leader', mos: '11B Infantryman', status: 'active', source: 'cav', leader: true },
            { rank: 'CPL', name: 'A. Novak', billet: 'Assistant Section Leader', mos: '11B Infantryman', status: 'active', source: 'cav' },
            { rank: 'SPC', name: 'R. Okafor', billet: 'Rifleman', mos: '11B Infantryman', status: 'active', source: 'cav' },
            { rank: 'PFC', name: 'D. Castillo', billet: 'Rifleman', mos: '11B Infantryman', status: 'active', source: 'cav' },
            { rank: 'PFC', name: 'L. Brandt', billet: 'Automatic Rifleman', mos: '11B Infantryman', status: 'active', source: 'cav' },
            { rank: 'PV2', name: 'T. Kowalski', billet: 'Rifleman', mos: '11B Infantryman', status: 'departed', departed: 'Transferred to Bravo Company, Sat 5 Dec', source: 'cav' },
        ],
    },
    {
        id: 's3',
        label: '3rd Section',
        designation: '3/1/A/1-7',
        troopers: [
            { rank: 'SSG', name: 'E. Mbeki', billet: 'Section Leader', mos: '11B Infantryman', status: 'active', source: 'cav', leader: true },
            { rank: 'CPL', name: 'F. Rossi', billet: 'Team Leader', mos: '11B Infantryman', status: 'active', source: 'cav' },
            { rank: 'PFC', name: 'H. Nakamura', billet: 'Grenadier', mos: '11B Infantryman', status: 'active', source: 'cav' },
            { rank: 'PFC', name: 'M. Haddad', billet: 'Grenadier', mos: '11B Infantryman', status: 'active', source: 'cav' },
        ],
    },
];

export const strength = { active: 17, departed: 2, placedByHand: 1 };

// Troopers the sync could not place: `reported` is the Cav position the roster gave, `why` the reason it did not map.
export const unplaced = [
    { id: 1, rank: 'PVT', name: 'D. Hollis', cavId: '20481', reported: 'Trooper 4/1/A/1-7', why: 'No 4th Section exists in 1st Platoon', suggested: '3rd Section' },
    { id: 2, rank: 'PFC', name: 'G. Abara', cavId: '19977', reported: 'Rifleman, 1/A/1-7', why: 'The position names the platoon, not a section', suggested: null },
    { id: 3, rank: 'PV2', name: 'K. Sorensen', cavId: '20512', reported: 'Trooper 2/1/A/1–7', why: 'The designation could not be read (unexpected dash)', suggested: '2nd Section' },
];

export const sectionOptions = ['Platoon HQ', '1st Section', '2nd Section', '3rd Section'];

// Roster sync runs (2.3), newest first.
export const runs = [
    { id: 412, at: 'Mon 7 Dec 17:02Z', status: 'success', trooper: 1184, changed: 6, duration: '41 s', trigger: 'Schedule' },
    { id: 411, at: 'Mon 7 Dec 13:02Z', status: 'success', trooper: 1183, changed: 2, duration: '39 s', trigger: 'Schedule' },
    { id: 410, at: 'Mon 7 Dec 09:02Z', status: 'partial', trooper: 1102, changed: 0, duration: '2 min 10 s', trigger: 'Schedule', note: '82 troopers skipped: page 12 of the roster timed out' },
    { id: 409, at: 'Mon 7 Dec 05:02Z', status: 'failed', trooper: 0, changed: 0, duration: '30 s', trigger: 'Schedule', note: 'The Cav roster did not answer within 30 seconds' },
    { id: 408, at: 'Mon 7 Dec 01:02Z', status: 'success', trooper: 1183, changed: 1, duration: '40 s', trigger: 'Schedule' },
    { id: 407, at: 'Sun 6 Dec 21:40Z', status: 'success', trooper: 1183, changed: 14, duration: '44 s', trigger: 'CPT R. Hale' },
];

export const RUN_STATUS = {
    success: { label: 'Succeeded', tone: 'good' },
    partial: { label: 'Partial', tone: 'warn' },
    failed: { label: 'Failed', tone: 'bad' },
};

// The last org import from the Cav position groups (2.9).
export const lastImport = {
    at: 'Mon 7 Dec 09:12Z',
    by: 'CPT R. Hale',
    created: { units: 2, mappings: 9 },
    unchanged: { units: 61, mappings: 412 },
    skipped: [
        { title: 'Trooper 4/1/A/1-7', why: 'No such section; the import adds units only from recognised groups' },
        { title: 'Asst. Sec. Ldr 2/2/B/1-7', why: 'Title not recognised' },
    ],
};
