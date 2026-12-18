import { describe, expect, it } from 'vitest';
import { NAV_GROUPS, isActive, locate, navTooltip, visibleGroups } from '../navigation';
import { resolveLayout } from '../resolveLayout';
import AppLayout from '../AppLayout.vue';

describe('navigation', () => {
    it.each([
        ['/home', '/home', true],
        ['/home/', '/home', true],
        ['/home?tab=inbox', '/home', true],
        ['/home#week', '/home', true],
        ['/settings/audit-log?page=2', '/settings/audit-log', true],
        ['/homework', '/home', false],
        ['/settings', '/settings/audit-log', false],
        [null, '/home', false],
        [undefined, '/home', false],
        ['/home', null, false],
    ])('isActive(%s, %s) is %s', (url, href, expected) => {
        expect(isActive(url, href)).toBe(expected);
    });

    it('locates a Settings page whatever the viewer can see (the breadcrumb relies on it)', () => {
        const found = locate('/settings/org-structure');

        expect(found.group.id).toBe('administration');
        expect(found.item.label).toBe('Org structure');
    });

    it('keeps Org structure active on its Placement changes tab', () => {
        expect(isActive('/settings/placement-changes?days=7', '/settings/org-structure')).toBe(true);
        expect(locate('/settings/placement-changes').item.label).toBe('Org structure');
    });

    it('keeps Staff grants active on Who can sign in, and Audit log on Make-up checks, neither in the sidebar itself', () => {
        expect(isActive('/settings/who-can-sign-in', '/settings/staff-grants')).toBe(true);
        expect(locate('/settings/who-can-sign-in').item.label).toBe('Staff grants');
        expect(isActive('/settings/makeup-checks?weeks=26', '/settings/audit-log')).toBe(true);
        expect(locate('/settings/makeup-checks').item.label).toBe('Audit log');
        const hrefs = NAV_GROUPS.flatMap((group) => group.items.map((item) => item.href));
        expect(hrefs).not.toContain('/settings/who-can-sign-in');
        expect(hrefs).not.toContain('/settings/makeup-checks');
    });

    it('keeps Games and servers active on its Server stats tab, which an Admin reaches there and an AO leader in the sidebar', () => {
        expect(isActive('/settings/server-stats?span=7', '/settings/games')).toBe(true);
        expect(locate('/settings/server-stats').item.label).toBe('Games and servers');
        // An AO leader's trail names their own sidebar link.
        expect(locate('/settings/server-stats', new Set(['/settings/server-stats'])).item.label).toBe('Server stats');

        const hrefs = (...args) => visibleGroups(...args).flatMap((group) => group.items.map((item) => item.href));
        // An AO leader: in Operations. Any other leader: nowhere.
        expect(hrefs(false, {}, { canSeeServerStats: true })).toContain('/settings/server-stats');
        expect(hrefs(false, {}, { canSeeServerStats: false })).not.toContain('/settings/server-stats');
        // An Admin: on Games and servers only, unless that page is out of the sidebar (demo mode).
        expect(hrefs(true, {}, { canSeeServerStats: true })).not.toContain('/settings/server-stats');
        expect(hrefs(true, { demoMode: true }, { canSeeServerStats: true })).toContain('/settings/server-stats');
        // An Admin viewing as a leader who is not AO leadership: hidden, as the page would refuse the preview.
        expect(hrefs(true, {}, { canSeeServerStats: false }, true)).not.toContain('/settings/server-stats');
    });

    it('treats a trooper page as a child of Roster: the item stays active and the trail continues', () => {
        expect(isActive('/troopers/12', '/roster')).toBe(true);
        expect(isActive('/troopers/12', '/home')).toBe(false);
        expect(isActive('/troopers', '/roster')).toBe(false);
        expect(isActive('/readiness/4', '/roster')).toBe(true);
        expect(locate('/readiness/4').nested).toBe(true);

        const found = locate('/troopers/12?tab=x');
        expect(found.item.label).toBe('Roster');
        expect(found.nested).toBe(true);
        expect(locate('/roster').nested).toBe(false);
    });

    it('locates nothing for a page outside the nav', () => {
        expect(locate('/somewhere-else')).toBeNull();
    });

    it('hides only the admin-only groups from a non-Admin', () => {
        expect(visibleGroups(false).map((group) => group.id)).toEqual(['home', 'operations', 'help']);
        expect(visibleGroups(true, { docs: true, demoTools: true }).map((group) => group.id)).toEqual(NAV_GROUPS.map((group) => group.id));
    });

    it('shows Help > Docs to every viewer only while the docs are on, and Help > Changelog always', () => {
        const ids = (isAdmin, features) => visibleGroups(isAdmin, features).map((group) => group.id);

        expect(ids(false, { docs: true })).toEqual(['home', 'operations', 'help']);
        expect(ids(true, { docs: true })).toContain('help');
        const helpItems = (features) => visibleGroups(false, features).find((group) => group.id === 'help').items.map((item) => item.label);
        expect(helpItems({ docs: true })).toEqual(['Docs', 'Changelog']);
        // The changelog is there for everyone, docs on or off.
        expect(helpItems({ docs: false })).toEqual(['Changelog']);
        expect(helpItems()).toEqual(['Changelog']);
    });

    it('keeps Docs active on every guide, with the guide as the last crumb', () => {
        expect(isActive('/docs', '/docs')).toBe(true);
        expect(isActive('/docs/weekly-rollcall/run-rollcall', '/docs')).toBe(true);
        expect(locate('/docs').nested).toBe(false);

        const found = locate('/docs/weekly-rollcall/run-rollcall');
        expect(found.item.label).toBe('Docs');
        expect(found.group.crumb).toBeNull();
        expect(found.nested).toBe(true);
    });

    it('shows Demo data under Developer, to Admins only, while the demoTools feature is on (#115)', () => {
        const settingsItems = (features) =>
            (visibleGroups(true, features).find((group) => group.id === 'developer')?.items ?? []).map((item) => item.label);

        expect(settingsItems(undefined)).not.toContain('Demo data');
        expect(settingsItems({ demoTools: false })).not.toContain('Demo data');
        expect(settingsItems({ demoTools: true })).toContain('Demo data');
        expect(visibleGroups(false, { demoTools: true }).map((group) => group.id)).toEqual(['home', 'operations', 'help']);
    });

    it('shows Administration > Templates alone to a non-Admin who may manage templates (canManageTemplates)', () => {
        const settings = (isAdmin, props) => visibleGroups(isAdmin, {}, props).find((group) => group.id === 'administration');

        expect(settings(false, {})).toBeUndefined();
        expect(settings(false, { canManageTemplates: false })).toBeUndefined();
        expect(settings(false, { canManageTemplates: true }).items.map((item) => item.label)).toEqual(['Templates']);
        expect(settings(false, { canManageTemplates: true }).label).toBe('Administration');
        expect(settings(true, {}).items.map((item) => item.label)).toContain('Org structure');
    });

    it('shows Settings > Org structure to Regimental HQ staff (canSetBattalionAccountability)', () => {
        const settings = (props) => visibleGroups(false, {}, props).find((group) => group.id === 'administration');

        expect(settings({ canSetBattalionAccountability: true }).items.map((item) => item.label)).toEqual(['Org structure']);
        expect(settings({ canSetBattalionAccountability: true, canManageTemplates: true }).items.map((item) => item.label)).toEqual(['Org structure', 'Templates']);
    });

    it('shows Staff report to HQ staff who read only their own, Staff reports to readers, and keeps it active on a week', () => {
        const leadership = (features) =>
            visibleGroups(false, features)
                .find((group) => group.id === 'operations')
                .items.map((item) => item.label);

        expect(leadership({})).not.toContain('Staff report');
        expect(leadership({ staffReports: null })).not.toContain('Staff reports');
        expect(leadership({ staffReports: 'own' })).toContain('Staff report');
        expect(leadership({ staffReports: 'own' })).not.toContain('Staff reports');
        expect(leadership({ staffReports: 'overview' })).toContain('Staff reports');
        expect(leadership({ staffReports: 'overview' })).not.toContain('Staff report');
        expect(isActive('/staff-reports?week=2026-10-03', '/staff-reports')).toBe(true);
        expect(isActive('/staff-report/12/2026-10-03', '/staff-report')).toBe(true);
    });

    it('lists Roadmap under Help only while canSeeRoadmap, which the server decides for Admins too', () => {
        const help = (isAdmin, props) => visibleGroups(isAdmin, { docs: true }, props).find((group) => group.id === 'help').items.map((item) => item.label);

        expect(help(true, {})).not.toContain('Roadmap');
        expect(help(true, { canSeeRoadmap: false })).not.toContain('Roadmap');
        expect(help(true, { canSeeRoadmap: true })).toContain('Roadmap');
        expect(help(false, { canSeeRoadmap: true })).toContain('Roadmap');
        expect(help(false, {})).not.toContain('Roadmap');
        expect(visibleGroups(true).find((group) => group.id === 'administration').items.map((item) => item.label)).not.toContain('Roadmap');
    });

    it('locates the Demo data page for its breadcrumb', () => {
        expect(locate('/settings/demo-data').item.label).toBe('Demo data');
    });
});

describe('demo mode', () => {
    it('leaves the pages with sign-in, feed and server details out of the sidebar', () => {
        const labels = (features) => visibleGroups(true, features).flatMap((group) => group.items.map((item) => item.label));
        const hidden = ['Roster sync', 'Games and servers', 'Audit log', 'Activity log'];

        expect(labels({ demoTools: true })).toEqual(expect.arrayContaining(hidden));
        expect(labels({ demoTools: true, demoMode: true }).filter((label) => hidden.includes(label))).toEqual([]);
        expect(labels({ demoTools: true, demoMode: true })).toEqual(expect.arrayContaining(['Org structure', 'Staff grants', 'Demo data']));
    });
});

describe('resolveLayout', () => {
    it.each(['Home', 'Settings/OrgStructure', 'Settings/StaffGrants', 'Settings/Templates', 'Settings/GamesAndServers', 'Settings/AuditLog', 'Settings/DemoData'])('wraps %s in the app shell', (name) => {
        expect(resolveLayout(name)).toBe(AppLayout);
    });

    it('keeps the login screen outside the shell', () => {
        expect(resolveLayout('Auth/Login')).toBeNull();
        // The error page stands outside the shell too (App\Http\ErrorPage).
        expect(resolveLayout('Error')).toBeNull();
    });

    it('does not treat a page that merely starts with "Auth" as an auth page', () => {
        expect(resolveLayout('Authorization/Overview')).toBe(AppLayout);
    });

    it('hides Administration whole while viewing as someone, even for an Admin', () => {
        expect(visibleGroups(true, {}, {}, true).map((group) => group.id)).toEqual(['home', 'operations', 'help']);
        expect(visibleGroups(true).map((group) => group.id)).toEqual(['home', 'operations', 'administration', 'help']);
    });

    it('gives the settings an Administration step before the page, and the day-to-day screens none', () => {
        expect(locate('/roster').group.crumb).toBeNull();
        expect(locate('/docs').group.crumb).toBeNull();
        expect(locate('/settings/audit-log').group.crumb).toBe('Administration');
        expect(locate('/home').group.crumb).toBeNull();
    });
});

describe('navTooltip', () => {
    const grants = NAV_GROUPS.flatMap((group) => group.items).find((item) => item.label === 'Staff grants');

    it('names the item, and its count while something waits, since the badge hides when the nav is collapsed', () => {
        expect(navTooltip(grants, { adminBilletsPending: 2 })).toBe('Staff grants, 2 waiting for an Admin');
        expect(navTooltip(grants, { adminBilletsPending: 0 })).toBe('Staff grants');
        expect(navTooltip({ label: 'Roster' }, {})).toBe('Roster');
    });
});
