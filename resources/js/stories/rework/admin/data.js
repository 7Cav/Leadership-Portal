// Synthetic demo data for the remaining admin pages, each built straight as the recommended design (no variant round,
// at Jens's request on 7 December 2026). Names, times and digests are illustrative. The vocabulary is the app's own:
// Settings/AuditLog.vue (who did what to what, with a reason, the changes and a content digest), ActivityLog.vue (the
// pages each user opened, kept for a set number of days), PlacementChanges.vue (moves between units by the roster sync
// or an Admin, with reversals), Templates.vue (roll call templates as versions with an active pointer) and DemoData.vue.

// Audit log -----------------------------------------------------------------------------------------------------------
export const audit = {
    total: 1284,
    filters: { user: 'Anyone', action: 'Any action', unit: 'Any unit', from: '30Nov26', to: '7Dec26' },
    days: [
        {
            day: 'Mon 7 Dec',
            entries: [
                { id: 901, at: '19:42Z', user: 'MAJ P. Lund', action: 'Revoked a staff grant', target: '1LT K. Ito at Charlie Company', reason: 'Charlie Company has its own commander again', focus: true },
                { id: 900, at: '19:31Z', user: 'CPT R. Hale', action: 'Tested a game connection', target: 'Hell Let Loose', reason: null },
                { id: 899, at: '18:05Z', user: 'SFC W. Brennan', action: 'Locked a roll call', target: '2/1/A/1-7, week of 5Dec26', reason: null },
                { id: 898, at: '16:20Z', user: 'CPT R. Hale', action: 'Moved a unit', target: '3rd Section 3/1/A/1-7 → 2nd Platoon', reason: 'Platoon rebalance agreed at the company meeting' },
            ],
        },
        {
            day: 'Sun 6 Dec',
            entries: [
                { id: 897, at: '22:40Z', user: 'SFC T. Wolfe', action: 'Sent a staff report', target: 'Week of 5Dec26', reason: null },
                { id: 896, at: '21:14Z', user: 'SGT J. Miller', action: 'Changed an SP mark', target: 'PFC L. Brandt, 2/1/A/1-7', reason: 'Was on the server, CRCON missed him' },
                { id: 895, at: '09:02Z', user: 'Roster sync', action: 'Placed a trooper', target: 'PV2 S. Haines → 2/1/A/1-7', reason: null, system: true },
            ],
        },
    ],
    // The entry open in the flyout.
    entry: {
        id: 901,
        at: 'Mon 7 Dec 2026 19:42:08Z',
        user: 'MAJ P. Lund',
        actingAs: null,
        action: 'Revoked a staff grant',
        target: '1LT K. Ito at Charlie Company',
        targetType: 'Staff grant',
        targetId: 3,
        reason: 'Charlie Company has its own commander again',
        changes: [
            { field: 'Status', from: 'Active', to: 'Revoked' },
            { field: 'Ends', from: '31Dec26', to: '7Dec26' },
        ],
        link: { label: 'Staff grants', href: '#' },
        page: { label: 'Settings › Staff grants › 1LT K. Ito', href: '#' },
        digest: '9f3c2a71e04b4d6a8c11d0b2e7f5a903b1c4e2d7',
    },
};

// Activity log ---------------------------------------------------------------------------------------------------------
export const activity = {
    retentionDays: 30,
    user: 'SGT J. Miller',
    days: [
        {
            day: 'Mon 7 Dec',
            visits: [
                { at: '20:14Z', page: 'Roll call › 2/1/A/1-7', url: '/rollcall/6' },
                { at: '20:12Z', page: 'Trooper › PFC L. Brandt', url: '/troopers/25' },
                { at: '20:11Z', page: 'Roster › 2nd Section', url: '/roster/6' },
                { at: '20:10Z', page: 'Home', url: '/' },
            ],
        },
        {
            day: 'Sun 6 Dec',
            visits: [
                { at: '21:16Z', page: 'Roll call › 2/1/A/1-7', url: '/rollcall/6', viewingAs: null },
                { at: '21:13Z', page: 'Roll call › 2/1/A/1-7', url: '/rollcall/6' },
                { at: '18:40Z', page: 'Reports › Staff report', url: '/staff-report', viewingAs: 'Viewing as SSG E. Mbeki' },
            ],
        },
    ],
};

// Placement changes ---------------------------------------------------------------------------------------------------
export const placements = {
    days: 14,
    spans: [7, 14, 30],
    groups: [
        {
            day: 'Mon 7 Dec',
            changes: [
                { at: '16:20Z', trooper: 'SSG E. Mbeki', from: '3/1/A/1-7', to: '3/2/A/1-7', by: 'CPT R. Hale', note: 'With 3rd Section’s move' },
                { at: '06:00Z', trooper: 'PFC R. Iqbal', from: '1/1/A/1-7', to: 'ELOA', by: 'Roster sync' },
            ],
        },
        {
            day: 'Sat 5 Dec',
            changes: [
                { at: '06:00Z', trooper: 'PV2 T. Kowalski', from: '2/1/A/1-7', to: '1/1/B/1-7', by: 'Roster sync' },
                { at: '06:00Z', trooper: 'PV2 C. Dubois', from: '1/1/A/1-7', to: '2/2/A/1-7', by: 'Roster sync', reversedAt: 'Sat 5 Dec 11:12Z' },
                { at: '11:12Z', trooper: 'PV2 C. Dubois', from: '2/2/A/1-7', to: '1/1/A/1-7', by: 'MAJ P. Lund', reverses: true },
            ],
        },
        {
            day: 'Thu 3 Dec',
            changes: [{ at: '06:00Z', trooper: 'PV2 S. Haines', from: 'New Recruits', to: '2/1/A/1-7', by: 'Roster sync' }],
        },
    ],
};

// Templates -----------------------------------------------------------------------------------------------------------
export const templates = {
    company: 'Alpha Company',
    companies: ['Alpha Company', 'Bravo Company', 'Charlie Company'],
    sections: ['1/1/A/1-7', '2/1/A/1-7', '3/1/A/1-7', '1/2/A/1-7', '2/2/A/1-7'],
    list: [
        { id: 1, name: 'Regiment default', regiment: true, version: 4, enabled: true },
        { id: 2, name: 'Alpha standard', version: 7, enabled: true, active: true, open: true },
        { id: 3, name: 'Alpha with fireteams', version: 2, enabled: true },
        { id: 4, name: 'FTX week', version: 1, enabled: false },
    ],
    body: `[center]
[b]{{unit}} ROLL CALL | {{week|upper}}[/b]
[/center]

[b]Roll Call Accountability[/b]
[table]
[tr][th]#[/th][th]Name[/th][th]Signed RC[/th][th]Attended SP[/th][/tr]
{{#troopers}}[tr][td]{{n}}[/td][td]{{rank}} {{name}}[/td][td]{{#rc_yes}}✓{{/rc_yes}}{{#rc_no}}✗{{/rc_no}}{{#rc_excused}}EX{{/rc_excused}}{{#rc_loa}}LOA{{/rc_loa}}[/td][td]{{#sp_present}}✓{{/sp_present}}{{#sp_missed}}✗{{/sp_missed}}{{#sp_excused}}EX{{/sp_excused}}[/td][/tr]
{{/troopers}}[/table]

[i]Section practice: {{practice_day}} {{practice_time}}Z[/i]`,
    edited: true,
    preview: {
        title: '2/1/A/1-7 ROLL CALL | WEEK OF 5DEC26',
        rows: [
            ['1', 'SGT J. Miller', '✓', '✓'],
            ['2', 'CPL A. Novak', '✓', '✓'],
            ['3', 'SPC R. Okafor', '✓', '✗'],
            ['4', 'PFC D. Castillo', 'EX', 'EX'],
            ['5', 'PFC L. Brandt', '✓', '✓'],
        ],
        footer: 'Section practice: Sun 19:00Z',
    },
    versions: [
        { v: 7, at: '2Dec26', by: 'CPT R. Hale', reason: 'Added the practice time line', active: true },
        { v: 6, at: '18Nov26', by: 'CPT R. Hale', reason: 'Dropped the Role column' },
        { v: 5, at: '4Nov26', by: '1SG D. Brooks', reason: 'LOA shown as LOA, not EX' },
        { v: 4, at: '21Oct26', by: '1SG D. Brooks', reason: 'First Alpha version from the regiment default' },
    ],
    codes: [
        { group: 'The unit and week', items: ['{{unit}}', '{{week}}', '{{practice_day}}', '{{practice_time}}'] },
        { group: 'Each trooper', items: ['{{#troopers}} … {{/troopers}}', '{{n}}', '{{rank}}', '{{name}}', '{{role}}'] },
        { group: 'Marks', items: ['{{#rc_yes}}', '{{#rc_no}}', '{{#rc_excused}}', '{{#rc_loa}}', '{{#sp_present}}', '{{#sp_missed}}'] },
    ],
};

// Demo data -----------------------------------------------------------------------------------------------------------
export const demo = {
    unit: 'Alpha Company · A/1-7',
    covers: '3 platoons, 8 sections, 118 troopers',
    weeks: 6,
    maxWeeks: 26,
    existing: [
        { unit: 'Alpha Company', weeks: '24Oct26 – 28Nov26', rollcalls: 48, marks: 3120, reports: 52 },
        { unit: 'Bravo Company', weeks: '7Nov26 – 28Nov26', rollcalls: 24, marks: 1460, reports: 30 },
    ],
    result: { action: 'generated', summary: 'Generated 6 weeks for Alpha Company: 48 roll calls, 3,120 SP marks and 52 staff reports, all marked as demo data.', at: 'Mon 7 Dec 20:31Z' },
};
