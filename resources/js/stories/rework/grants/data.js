// Synthetic demo data for the Staff grants rework variants. Names and dates are illustrative. The vocabulary is the
// app's own (pages/Settings/StaffGrants.vue, lib/grantExpiry.js): a grant gives a staff member scope over a unit their
// billet alone does not (staff department officers, dual-hatted leaders). It has no end, ends on a Zulu day, or lapses
// on a day until renewed (by 7, 30 or 90 days). Grants lapsing or ending within a week come first. Revoking, renewing
// and changing the end are audited with a reason. Admins come from approved Admin billets; a billet in an Admin group
// waits for an Admin to approve or reject it. Regimental HQ staff read the whole regiment from their placement.

export const today = 'Mon 7 Dec 2026';

// `mode`: none · ends · renew. `status`: how the end reads now; `soon`: within a week or past.
export const grants = [
    { id: 1, name: 'SFC D. Morrow', billet: 'S1 Personnel NCO', unit: 'Bravo Company', callsign: 'B/1-7', mode: 'renew', ends: '9Dec26', status: 'Renew by 9Dec26', tone: 'warn', soon: true, every: 30, reason: 'Covering Bravo Company personnel actions', by: 'MAJ P. Lund', since: '9Nov26' },
    { id: 2, name: 'CPT N. Arden', billet: 'S6 Officer', unit: '2nd Battalion', callsign: '2-7', mode: 'renew', ends: '2Dec26', status: 'Lapsed since 2Dec26', tone: 'bad', soon: true, past: true, every: 30, reason: 'Comms audit for 2nd Battalion', by: 'MAJ P. Lund', since: '2Nov26' },
    { id: 3, name: '1LT K. Ito', billet: 'Executive Officer, Alpha Company', unit: 'Charlie Company', callsign: 'C/1-7', mode: 'ends', ends: '31Dec26', status: 'Ends 31Dec26', tone: 'neutral', reason: 'Dual-hatted as acting Charlie Company commander', by: 'LTC M. Ward', since: '28Nov26' },
    { id: 4, name: 'MSG A. Quill', billet: 'S7 Training NCOIC', unit: '1st Battalion', callsign: '1-7', mode: 'none', reason: 'Runs training records for the battalion', by: 'COL J. Harker', since: '3Sep26' },
    { id: 5, name: 'SSG O. Brandt', billet: 'S1 Clerk', unit: 'DEVCOM', callsign: 'DEVCOM', mode: 'none', reason: 'DEVCOM in-processing', by: 'MAJ P. Lund', since: '14Oct26', inactive: true },
];

export const soonCount = grants.filter((grant) => grant.soon).length;

// The form, granting SGT R. Vance scope over 2nd Platoon.
export const draft = {
    user: 'SGT R. Vance',
    userBillet: 'S1 Clerk',
    unit: '2nd Platoon, Alpha Company',
    callsign: '2/A/1-7',
    mode: 'renew',
    days: 30,
    ends: '6Jan27',
    reason: '',
    sees: '34 troopers in 2nd Platoon and its two sections: their roster, roll calls and reports.',
};

export const revoking = grants[2];

export const regimentalHq = ['COL J. Harker', 'LTC H. Brooks', 'CSM T. Rowe'];

// Admins by billet: approved, and the ones waiting or rejected.
export const admins = [
    { id: 1, title: 'Regimental Commander', group: 'Regimental HQ', holder: 'COL J. Harker', approved: '1Jul26 by the first Admin' },
    { id: 2, title: 'S1 Officer in Charge', group: 'S1 Personnel', holder: 'MAJ P. Lund', approved: '4Jul26 by COL J. Harker', own: false },
    { id: 3, title: 'Portal Developer', group: 'S6 Communications', holder: 'CPT R. Hale', approved: '12Aug26 by COL J. Harker', own: true, renamed: { from: 'Web Developer' } },
];

export const waitingAdmins = [
    { id: 11, title: 'S6 Officer in Charge', group: 'S6 Communications', holder: 'CPT N. Arden', status: 'pending', note: 'New billet in an Admin group' },
    { id: 12, title: 'S1 Assistant OIC', group: 'S1 Personnel', holder: 'CPT G. Ferro', status: 'rejected', note: 'Rejected 20Nov26 by MAJ P. Lund' },
];

// Everyone with access beyond their own billet, for the per-person view: their own scope plus what they were given.
export const people = [
    { id: 'harker', name: 'COL J. Harker', billet: 'Regimental Commander', access: ['Admin, by billet', 'The whole regiment, by placement on Regimental HQ'] },
    { id: 'lund', name: 'MAJ P. Lund', billet: 'S1 Officer in Charge', access: ['Admin, by billet'] },
    { id: 'hale', name: 'CPT R. Hale', billet: 'Company Commander, Alpha Company', access: ['Admin, by billet (Portal Developer)', 'Alpha Company, by billet'], own: true },
    { id: 'morrow', name: 'SFC D. Morrow', billet: 'S1 Personnel NCO', grants: [1] },
    { id: 'arden', name: 'CPT N. Arden', billet: 'S6 Officer', grants: [2], waiting: true },
    { id: 'ito', name: '1LT K. Ito', billet: 'Executive Officer, Alpha Company', grants: [3], access: ['Alpha Company, by billet'] },
    { id: 'quill', name: 'MSG A. Quill', billet: 'S7 Training NCOIC', grants: [4] },
    { id: 'brandt', name: 'SSG O. Brandt', billet: 'S1 Clerk', grants: [5] },
];

export const grantById = (id) => grants.find((grant) => grant.id === id);
