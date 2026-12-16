// Synthetic data for the tutorial mockup. The practice unit is 9-7, as in the hands-on tutorial (app/Tutorial); the
// guide steps and the coach card's words are the live ones (resources/docs/tutorial, app/Tutorial/TutorialSteps.php).

export const week = { label: 'Week Ending 11DEC26 (05DEC26 to 11DEC26)', practice: 'Wed 09DEC26 2000Z' };

// The getting started guide, as the docs list it for a section leader.
export const guide = [
    { id: 'sign-in', title: 'Sign in and find your unit', minutes: 3 },
    { id: 'practice-slot', title: 'Set your practice slot', minutes: 2 },
    { id: 'rollcall', title: 'Run roll call', minutes: 10 },
    { id: 'identities', title: 'Link game identities', minutes: 5 },
    { id: 'roster', title: 'Read the roster', minutes: 3 },
    { id: 'weekly-report', title: 'Send the weekly report', minutes: 10 },
    { id: 'staff-report', title: 'Send your staff report', minutes: 5 },
    { id: 'help', title: 'Where to get help', minutes: 2 },
];

// The guide's Run roll call step, cut down to its first two parts.
export const rollcallStep = {
    title: 'Run roll call',
    summary: 'Create the week’s roll call, post it, sign and mark, then close it for review.',
    minutes: 10,
    try: 'Open roll call',
    lead: 'Roll call is the weekly task the rest of the portal is built on. Your section’s report comes from it, so finish it every week. The steps are along the top: Create, Post, Sign and mark, Close for review.',
    parts: [
        {
            heading: 'Create the roll call',
            items: [
                'Choose Roll call in the sidebar. It opens on your section and this week, on step 1, Create.',
                'Check the Training date. It comes from your section’s practice slot; changing it moves this week’s practice only.',
                'Check the training topic. It comes from your platoon’s topic, and is locked when your platoon enforces it.',
                'Choose Create roll call.',
            ],
        },
        {
            heading: 'Post it',
            items: [
                'In step 2, Post, pick your Template and choose Copy BBCode.',
                'Start this week’s thread in the section’s roll call forum and paste it there. The portal never posts to the forum for you.',
                'Paste the thread’s link under Forum thread link, then choose Mark as posted, continue.',
            ],
        },
    ],
    note: 'Practice early in the week? Use the right arrow to open next week, then create and post its roll call days before.',
};

export const helpStep = {
    title: 'Where to get help',
    summary: 'Find the guide for the page you are on, search the docs, or open a ticket with S6.',
    minutes: 2,
    lead: 'Every page has a guide. The question mark in the header opens the one for the page you are on.',
    parts: [
        {
            heading: 'Find a guide',
            items: ['Choose the question mark in the header for this page’s guide.', 'Or open Docs in the sidebar and search, with / or Ctrl K.'],
        },
    ],
};

// The hands-on tutorial for a section leader: the steps of the coach card.
export const practice = {
    title: 'Getting started tutorial',
    steps: [
        {
            id: 'rollcall',
            title: 'Run roll call',
            body: 'Create this week’s roll call, then mark it posted. The practice game server already marked who played; SPC Demo.K has not answered the roll call yet and was not on the server. Pick their answer (for example Will attend) and set their practice mark, then confirm the practice.',
            note: 'In your real section, a mark you set by hand always wins over the game server.',
            checklist: [
                'Open the roll call of 1st Section',
                'Create the roll call',
                'Mark the roll call posted',
                'Pick an answer for SPC Demo.K',
                'Set the practice mark of SPC Demo.K',
                'Confirm the practice',
            ],
        },
        { id: 'report', title: 'Send the weekly report' },
        { id: 'staff', title: 'Send your staff report' },
        {
            id: 'roster',
            title: 'Read the roster',
            body: 'Look at your practice unit: who is on leave, who missed practice, and how strength moved over the last weeks.',
            note: null,
            checklist: ['Open the roster', 'Open the Strength tab', 'Open the milpac of a trooper'],
        },
    ],
};

// 1st Section of the practice unit, on the Sign and mark step.
export const section = {
    label: '1st Section, 1st Platoon',
    designation: '1/1/A/9-7',
    troopers: [
        { rank: 'SGT', name: 'Lead.T', billet: 'Section Leader', answer: 'Will attend', mark: 'Present', source: 'server' },
        { rank: 'CPL', name: 'Sample.R', billet: 'Team Leader', answer: 'Will attend', mark: 'Present', source: 'server' },
        { rank: 'SPC', name: 'Demo.K', billet: 'Rifleman', answer: null, mark: null, source: null, target: true },
        { rank: 'PFC', name: 'Trial.B', billet: 'Rifleman', answer: 'Will attend', mark: 'Absent', source: 'server' },
        { rank: 'PFC', name: 'Mock.J', billet: 'Automatic Rifleman', answer: 'Will attend', mark: 'Present', source: 'server' },
        { rank: 'PVT', name: 'Draft.S', billet: 'Rifleman', answer: 'Excused', mark: 'Excused', source: 'roll call' },
        { rank: 'PVT', name: 'Test.A', billet: 'Rifleman', answer: 'Will attend', mark: 'Present', source: 'server' },
        { rank: 'PVT', name: 'Stub.L', billet: 'Rifleman', answer: 'Will attend', mark: 'Present', source: 'server' },
    ],
};
