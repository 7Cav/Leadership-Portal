import {
    PhArrowsClockwise,
    PhBookOpenText,
    PhClockCounterClockwise,
    PhClipboardText,
    PhEnvelopeSimple,
    PhFileCode,
    PhFileText,
    PhFlask,
    PhFootprints,
    PhGameController,
    PhHouse,
    PhJoystick,
    PhKanban,
    PhKey,
    PhListMagnifyingGlass,
    PhTerminalWindow,
    PhTreeStructure,
    PhUserCheck,
    PhUsersThree,
} from '@phosphor-icons/vue';

// The shell's primary navigation (Story 1.15; grouped as the picked Enterprise console since Story 10.5): Home on its own,
// then Operations, Administration, Developer and Help. An item with `href: null` has no screen yet: the sidebar renders it disabled
// with a "Soon" hint instead of a link that would 404. Give it an href when its story ships the page.
//
// `crumb` is the breadcrumb's step before the page: "Administration" for the settings, so a trail reads Administration >
// Audit log; none for the day-to-day screens, whose trail starts at the page (Roster > Alpha Company, Story 10.7 story
// match, as the Epic 1 shell draws it).
export const NAV_GROUPS = [
    {
        id: 'home',
        label: null,
        adminOnly: false,
        crumb: null,
        items: [{ label: 'Home', href: '/home', icon: PhHouse }],
    },
    {
        id: 'operations',
        label: 'Operations',
        adminOnly: false,
        crumb: null,
        items: [
            { label: 'Roll call', href: '/rollcall', icon: PhClipboardText },
            { label: 'Reports', href: '/reports', icon: PhFileText },
            // The weekly staff report item, by the shared `features.staffReports`: a platoon or company HQ staff member who
            // reads only their own gets "Staff report"; whoever reads some HQ's staff gets the "Staff reports" overview.
            { label: 'Staff report', href: '/staff-report', icon: PhUserCheck, feature: 'staffReports', featureValue: 'own' },
            { label: 'Staff reports', href: '/staff-reports', icon: PhUserCheck, feature: 'staffReports', featureValue: 'overview' },
            { label: 'Roster', href: '/roster', icon: PhUsersThree },
            { label: 'Game identities', href: '/game-identities', icon: PhGameController },
            // ICS: the welcome message a section sends each new trooper, and who has had it.
            { label: 'ICS', title: 'Initial Counseling Statement', href: '/ics', icon: PhEnvelopeSimple },
        ],
    },
    {
        // Shown to Admins, and to anyone else only for an item whose `allow` names a shared prop that is true for them
        // (Templates, for whoever may manage some unit's templates). This hides navigation, nothing more: every
        // Administration screen enforces its own server-side gate (AD-6). Hidden whole while viewing as someone.
        id: 'administration',
        label: 'Administration',
        adminOnly: true,
        crumb: 'Administration',
        items: [
            // The count: billets the Cav renamed, and new billets nothing places, waiting for an Admin there.
            { label: 'Org structure', href: '/settings/org-structure', icon: PhTreeStructure, allow: 'canSetBattalionAccountability', count: 'orgBilletsPending' },
            // The recorded roster and LOA sync runs (Story 10.8).
            { label: 'Roster sync', href: '/settings/roster-sync', icon: PhArrowsClockwise },
            // `count` names a shared prop whose number the sidebar shows beside the item while it is above zero: here the
            // Regimental HQ billets waiting for an Admin to confirm them.
            { label: 'Staff grants', href: '/settings/staff-grants', icon: PhKey, count: 'adminBilletsPending' },
            // Games and servers (Story 10.19): the servers are its second tab; /settings/servers redirects there.
            { label: 'Games and servers', href: '/settings/games', icon: PhJoystick },
            { label: 'Templates', href: '/settings/templates', icon: PhFileCode, allow: 'canManageTemplates' },
            { label: 'Audit log', href: '/settings/audit-log', icon: PhListMagnifyingGlass },
            { label: 'Activity log', href: '/settings/activity-log', icon: PhFootprints },
            // Every developer console session and its lines (#834), for every Admin: oversight never rests with the
            // people who hold console access.
            { label: 'Console history', href: '/settings/console-history', icon: PhListMagnifyingGlass },
        ],
    },
    {
        // The developer console (#834): only for the people given console access from the host shell. `require` names a
        // shared prop that must be true for anyone, an Admin included, to see the item.
        id: 'developer',
        label: 'Developer',
        adminOnly: false,
        crumb: 'Developer',
        items: [
            { label: 'Console', href: '/settings/console', icon: PhTerminalWindow, require: 'hasConsoleAccess' },
            // Demo history for a walkthrough (#115), kept under Developer: Admins only (`admin`), and only while DEMO_TOOLS is
            // on (`feature` names the shared `features` flag it needs).
            { label: 'Demo data', href: '/settings/demo-data', icon: PhFlask, feature: 'demoTools', admin: true },
        ],
    },
    {
        // The guides (#411), for every signed-in viewer while DOCS_ENABLED is on, and the changelog.
        id: 'help',
        label: 'Help',
        adminOnly: false,
        crumb: null,
        items: [
            { label: 'Docs', href: '/docs', icon: PhBookOpenText, feature: 'docs' },
            // The roadmap board: Admins, and the roadmap editors and S6 HQ who are not Admins (`allow`).
            { label: 'Roadmap', href: '/roadmap', icon: PhKanban, allow: 'canSeeRoadmap' },
            // `dot` names a shared prop that, while true, puts a dot beside the item: here an entry newer than when the
            // viewer last opened the changelog.
            { label: 'Changelog', href: '/changelog', icon: PhClockCounterClockwise, dot: 'changelogUnseen' },
        ],
    },
];

// An item's waiting count (a shared prop it names in `count`), while above zero; and its tooltip, which carries that
// count too, as the badge beside the name hides once the nav collapses to icons.
export function navCount(item, props = {}) {
    return item.count && props[item.count] > 0 ? props[item.count] : null;
}

export function navTooltip(item, props = {}) {
    const count = navCount(item, props);

    return count ? `${item.label}, ${count} waiting for an Admin` : item.label;
}

// The groups and items this viewer sees: admin-only groups for an Admin, and for anyone else only their items whose
// `allow` prop is true in `props` (the page's shared props), so no empty Administration heading is ever drawn; an item that needs an optional feature only while the
// shared `features` prop switches it on (is true, or equals the item's `featureValue`); an item with `require` only while
// that shared prop is true, whoever the viewer is.
// While viewing as someone the Administration group hides whole (`viewing`), as the preview is read only.
export function visibleGroups(isAdmin, features = {}, props = {}, viewing = false) {
    return NAV_GROUPS.filter((group) => !(viewing && group.adminOnly)).map((group) => ({
        ...group,
        items: group.items
            .filter((item) => isAdmin || !(group.adminOnly || item.admin || item.allow) || (item.allow && props[item.allow] === true))
            .filter((item) => !(viewing && item.admin))
            .filter((item) => !item.feature || features[item.feature] === (item.featureValue ?? true))
            .filter((item) => !item.require || props[item.require] === true),
    })).filter((group) => group.items.length);
}

function pathOf(url) {
    return (url ?? '').split(/[?#]/)[0].replace(/\/+$/, '') || '/';
}

// Pages that belong under a nav item without being one of its links: a trooper's milpac (`/troopers/12`) and a
// unit's training-readiness matrix (`/readiness/4`) are reached from the roster and read as children of it, so the Roster item stays active and the breadcrumb trail
// continues past it.
const CHILD_PAGES = [
    { prefix: '/troopers/', parent: '/roster' },
    { prefix: '/readiness/', parent: '/roster' },
    // A guide sits under Docs, and names itself as the last crumb.
    { prefix: '/docs/', parent: '/docs' },
    // Placement changes is a tab of Org structure.
    { prefix: '/settings/placement-changes', parent: '/settings/org-structure' },
];

function childOf(url, href) {
    const path = pathOf(url);

    return CHILD_PAGES.some((child) => child.parent === href && path.startsWith(child.prefix));
}

// Active when the page is the item itself or sits beneath it (`/settings/audit-log?page=2`).
export function isActive(url, href) {
    if (!href) return false;

    const path = pathOf(url);

    return path === href || path.startsWith(`${href}/`) || childOf(url, href);
}

// The group and item the current page belongs to, regardless of whether the viewer can see
// that group in the sidebar (a non-Admin may still open Org structure directly). `nested` is true for a
// child page, which adds its own last crumb after the item's.
export function locate(url) {
    for (const group of NAV_GROUPS) {
        const item = group.items.find((candidate) => isActive(url, candidate.href));
        if (item) return { group, item, nested: childOf(url, item.href) };
    }

    return null;
}
