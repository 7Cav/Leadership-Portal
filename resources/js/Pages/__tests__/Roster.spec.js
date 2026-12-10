import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { h } from 'vue';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { TooltipProvider } from '@/components/ui/tooltip';
import { pageTrail } from '@/composables/usePageTrail';
import Roster from '../Roster.vue';
import { CURRENT, roster, WEEKS } from '../../components/roster/__tests__/fixture';

const replace = vi.fn();
const visit = vi.fn();
const reload = vi.fn();
const toastSuccess = vi.fn();
const toastError = vi.fn();
vi.mock('vue-sonner', () => ({ toast: { success: (...a) => toastSuccess(...a), error: (...a) => toastError(...a) } }));
const post = vi.fn();
const mockPage = { url: '/roster/1', props: {} };

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { props: ['title'], template: '<head :data-title="title"></head>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { replace: (...a) => replace(...a), visit: (...a) => visit(...a), reload: (...a) => reload(...a), post: (...a) => post(...a), on: () => () => {} },
    usePage: () => mockPage,
}));

function props(over = {}) {
    const { units, troopers } = roster();

    return {
        unit: { id: 1, type: 'platoon', name: '1st Platoon', callsign: '1/A/1-7' },
        trail: [
            { id: 8, type: 'company', name: 'Alpha Company', callsign: 'A/1-7', inScope: false },
            { id: 1, type: 'platoon', name: '1st Platoon', callsign: '1/A/1-7', inScope: true },
        ],
        scopeOptions: [{ id: 1, type: 'platoon', name: '1st Platoon', callsign: '1/A/1-7', depth: 3 }],
        weeks: WEEKS,
        currentWeek: CURRENT,
        units,
        troopers,
        sync: { source: 'milpac', lastSuccessAt: '2026-10-08T09:14:00+00:00', stale: false, lastAttempt: null },
        loaSync: { source: 'Forum thread', lastSyncedAt: '2026-10-08T09:14:00+00:00', stale: false, neverSynced: false, latestStatus: 'success', latestFinishedAt: '2026-10-08T09:14:00+00:00' },
        can: { sync: false },
        links: { rollcall: '/rollcall/', trooper: '/troopers/' },
        ...over,
    };
}

// Unmounted after each test, so the shared relative-time clock (useNow) starts fresh.
enableAutoUnmount(afterEach);

// The shell's SidebarProvider supplies the tooltip context on a real page.
const factory = (over) => mount({ render: () => h(TooltipProvider, () => h(Roster, props(over))) }, { attachTo: document.body });

// The header's More menu renders in a portal on <body>, only while open.
async function openMore(wrapper) {
    await wrapper.get('[data-testid="roster-more"]').trigger('keydown', { key: 'Enter' });
    await flushPromises();
}
const inBody = (selector) => document.body.querySelector(selector);
async function choose(testid) {
    inBody(`[data-testid="${testid}"]`).click();
    await flushPromises();
}

describe('Roster page', () => {
    beforeEach(() => {
        replace.mockReset();
        reload.mockReset();
        post.mockReset();
        mockPage.url = '/roster/1';
        mockPage.props = {};
    });

    it('shows the guests panel when the server sends one, and none for a battalion or the regiment', () => {
        const guests = { criteria: { minVisits: 3, minOwnSpPercent: 75, windowWeeks: 12 }, rows: [] };

        const panel = factory({ guests }).find('[data-testid="practice-guests"]');
        expect(panel.text()).toContain('Guests at our practices');
        // The window comes from the criteria the server sent; the unit's name is in the JSAM criteria popover.
        expect(panel.text()).toContain('No guests in the last 12 Cav weeks.');
        expect(factory().find('[data-testid="practice-guests"]').exists()).toBe(false);
    });

    it('offers a way back up to the unit above, on the same tab, only when the reader can open it', async () => {
        mockPage.url = '/roster/1?view=matrix';
        const inScope = [{ id: 8, type: 'company', name: 'Alpha Company', callsign: 'A/1-7', inScope: true }, props().trail[1]];
        // It waits in the attendance view's More menu (Story 10.9 story match): the menu drawn in place to read it.
        const open = { template: '<div><slot /></div>' };
        const wrapper = mount({ render: () => h(TooltipProvider, () => h(Roster, props({ trail: inScope }))) }, { global: { stubs: { DropdownMenuContent: open, DropdownMenuItem: open, DropdownMenuCheckboxItem: open, DropdownMenuRadioGroup: open, DropdownMenuRadioItem: open, DropdownMenuLabel: open, DropdownMenuSeparator: true } } });
        const up = wrapper.find('[data-testid="roster-up"]');

        expect(up.text()).toBe('Return to A/1-7');
        expect(up.attributes('href')).toBe('/roster/8?view=matrix');
        expect(factory().find('[data-testid="roster-up"]').exists()).toBe(false);
    });

    it('opens on the order of battle and keeps the chosen view in the URL', async () => {
        const wrapper = factory();
        expect(wrapper.find('[data-testid="roster-orbat"]').exists()).toBe(true);

        // Reka's tab trigger activates on mousedown.
        await wrapper.find('[data-testid="view-matrix"]').trigger('mousedown', { button: 0 });

        expect(wrapper.find('[data-testid="roster-matrix"]').exists()).toBe(true);
        expect(replace).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/roster/1?view=matrix', preserveState: true }));
    });

    it('loads the Strength tab with a partial reload and keeps it in the URL', async () => {
        const wrapper = factory();

        await wrapper.find('[data-testid="view-strength"]').trigger('mousedown', { button: 0 });

        expect(wrapper.find('[data-testid="roster-strength"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="strength-loading"]').exists()).toBe(true);
        expect(replace).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/roster/1?view=strength' }));
        expect(reload).toHaveBeenCalledWith(expect.objectContaining({ only: ['strengthTrends'], data: { view: 'strength' } }));
    });

    it('opens on the Strength tab from the URL and asks for a new range', async () => {
        mockPage.url = '/roster/1?view=strength';
        const strengthTrends = {
            range: '12',
            weeks: [{ week: '2026-10-31', headcount: 5, strength: 4, in: null, out: null, source: 'live' }],
            change: { headcount: null, strength: null },
            children: [],
        };
        const wrapper = factory({ strengthTrends });

        expect(wrapper.find('[data-testid="roster-orbat"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="strength-change"]').exists()).toBe(true);
        expect(reload).not.toHaveBeenCalled();

        await wrapper.find('[data-range="52"]').trigger('click');

        expect(reload).toHaveBeenCalledWith(expect.objectContaining({ only: ['strengthTrends'], data: { view: 'strength', range: '52' } }));
    });

    it('shows a saved guidon next to the unit, and nothing for a unit with none (#446)', () => {
        const guidon = { primary: '#1f2a44', secondary: '#ffffff', topLeft: '2/7', bottomRight: 'A' };
        const withGuidon = factory({ unit: { id: 1, type: 'company', name: 'Alpha Company', callsign: 'A/2-7', guidon } });

        expect(withGuidon.find('h1 [data-testid="guidon"]').exists()).toBe(true);
        expect(factory().find('[data-testid="guidon"]').exists()).toBe(false);
    });

    it('offers Edit guidon on the Admin tab only when the server says the viewer may save it', () => {
        mockPage.url = '/roster/1?view=admin';
        expect(factory().find('[data-testid="roster-guidon"]').exists()).toBe(false);
        const company = { id: 1, type: 'company', name: 'Alpha Company', callsign: 'A/2-7', guidon: null };
        const admin = factory({ can: { sync: false, editGuidon: true, admin: true }, unit: company });
        expect(admin.get('[data-testid="roster-admin"] [data-testid="roster-guidon"]').text()).toBe('Edit guidon');
        expect(admin.find('[data-testid="accountability"]').exists()).toBe(false);
    });

    it('keeps the tab row to Order of battle, Attendance and Strength (Story 10.7 story match)', () => {
        const tabs = factory({ can: { sync: false, admin: true } }).findAll('[role="tablist"][aria-label="Roster view"] [role="tab"]');

        expect(tabs.map((tab) => tab.text())).toEqual(['Order of battle', 'Attendance', 'Strength']);
    });

    it('offers Admin in the More menu only with `can.admin`, and falls back to the order of battle without it', async () => {
        mockPage.url = '/roster/1?view=admin';
        const reader = factory();
        await openMore(reader);
        expect(inBody('[data-testid="view-admin"]')).toBeNull();
        expect(reader.find('[data-testid="roster-admin"]').exists()).toBe(false);
        reader.unmount();

        const accountability = { unitId: 1, type: 'platoon', kind: 'staff', options: ['ftx'], source: 'default', from: null, choices: [{ key: 'ftx', label: 'FTX' }], canEdit: true };
        const leader = factory({ can: { sync: false, admin: true }, accountability });
        await openMore(leader);
        expect(inBody('[data-testid="view-admin"]')).not.toBeNull();
        expect(leader.find('[data-testid="roster-admin"] [data-testid="accountability"]').exists()).toBe(true);
        expect(leader.find('[data-testid="accountability-sections"]').exists()).toBe(false);
        expect(leader.find('[data-testid="roster-guidon"]').exists()).toBe(false);
    });

    it('opens the Admin view from the More menu and keeps it in the URL', async () => {
        const wrapper = factory({ can: { sync: false, admin: true } });
        await openMore(wrapper);
        await choose('view-admin');

        expect(wrapper.find('[data-testid="roster-admin"]').exists()).toBe(true);
        expect(replace).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/roster/1?view=admin' }));
    });

    it('reads the unit in words on the picker, under the unit above it, with no icon before it', () => {
        const picker = factory().get('[data-testid="roster-scope"]');

        expect(picker.text()).toBe('Alpha Company › 1st Platoon');
        expect(picker.findAll('svg')).toHaveLength(1);
    });

    it('keeps the order of battle\'s folding, way up and New Recruits in the More menu', async () => {
        const { units, troopers } = roster();
        const recruits = { id: 7, type: 'section', kind: 'recruit', name: 'New Recruits', callsign: 'NR/1-7', parentId: 1, leader: null, kpis: units[1].kpis };
        const inScope = [{ id: 8, type: 'company', name: 'Alpha Company', callsign: 'A/1-7', inScope: true }, props().trail[1]];
        const wrapper = factory({ units: [...units, recruits], troopers: [...troopers, { ...troopers[1], id: 70, name: 'Recruit.N', displayName: 'PVT Recruit.N', sectionId: 7 }], trail: inScope });

        expect(wrapper.find('[data-testid="roster-orbat"] [data-testid="roster-up"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="trooper-70"]').exists()).toBe(false);
        await openMore(wrapper);
        expect(inBody('[data-testid="roster-up"]').textContent).toBe('Return to Alpha Company');
        expect(inBody('[data-testid="roster-up"]').getAttribute('href')).toBe('/roster/8?view=orbat');
        expect(inBody('[data-testid="expand-all"]')).not.toBeNull();

        await choose('collapse-all');
        expect(wrapper.find('[data-testid="trooper-10"]').exists()).toBe(false);

        await openMore(wrapper);
        // The switch keeps the menu open, so the next choice is in the same menu.
        await choose('show-recruits-menu');
        await choose('expand-all');
        expect(wrapper.find('[data-testid="trooper-70"]').exists()).toBe(true);
    });

    it('groups the platoons and sections under the unit on its Admin tab, each folded under its callsign', async () => {
        mockPage.url = '/roster/1?view=admin';
        const panel = (unitId, type, label) => ({ unitId, label, type, kind: type === 'section' ? 'makeup' : 'staff', options: ['sp_own_unit'], source: 'default', from: null, choices: [{ key: 'sp_own_unit', label: 'Section practice in own unit' }], canEdit: true });
        const wrapper = factory({
            can: { sync: false, admin: true },
            unit: { id: 1, type: 'company', name: 'Alpha Company', callsign: 'A/1-7', guidon: null },
            accountability: panel(1, 'company', 'A/1-7'),
            accountabilityUnits: { platoons: [panel(2, 'platoon', '1/A/1-7')], sections: [panel(3, 'section', '1/1/A/1-7'), panel(4, 'section', '2/1/A/1-7')] },
        });

        expect(wrapper.get('[data-testid="accountability-platoons"]').text()).toContain('Platoon HQ');
        expect(wrapper.get('[data-testid="accountability-unit-2"] [data-testid="accountability-toggle"]').text()).toBe('1/A/1-7');
        expect(wrapper.findAll('[data-testid="accountability-sections"] [data-testid="accountability-toggle"]')).toHaveLength(2);
        expect(wrapper.get('#accountability-body-3').attributes('style')).toContain('display: none');
        await wrapper.get('[data-testid="accountability-unit-3"] [data-testid="accountability-toggle"]').trigger('click');
        expect(wrapper.get('#accountability-body-3').attributes('style') ?? '').not.toContain('display: none');
        expect(wrapper.get('[data-testid="accountability-unit-3"]').text()).toContain('What counts as a makeup');
        expect(wrapper.findAll('[data-testid="roster-admin"] [data-testid="accountability"]')).toHaveLength(4);
    });

    it('titles the tab with the unit and the portal name', () => {
        expect(factory().find('head').attributes('data-title')).toBe('Roster 1/A/1-7 · 7Cav Leadership Portal');
    });

    it('starts on the view the URL asks for', () => {
        mockPage.url = '/roster/1?view=matrix';

        expect(factory().find('[data-testid="roster-matrix"]').exists()).toBe(true);
    });

    it('names the strength and the leave source in a platoon Attendance header, with no figures row (10.9 story match)', () => {
        mockPage.url = '/roster/1?view=matrix';
        const wrapper = factory();

        expect(wrapper.find('[data-testid="scope-line"]').text()).toMatch(/^\d+ troopers$/);
        expect(wrapper.find('[data-testid="loa-line"]').text()).toBe('LOA from Forum thread, synced 08OCT26 09\u200A14Z');
        expect(wrapper.find('[data-testid="roster-sync-stamp"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="matrix-figures"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="loa-sync"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="loa-stale"]').exists()).toBe(false);
    });

    it('warns on the Attendance tab when leave is stale, with the way to the LOA sync for an Admin, and says when it never synced (10.9)', () => {
        mockPage.url = '/roster/1?view=matrix';
        const stale = { ...props().loaSync, stale: true, latestStatus: 'failure' };

        const notice = factory({ loaSync: stale, can: { sync: true } }).find('[data-testid="loa-stale"]');
        expect(notice.text()).toContain('LOAs shown as of 08OCT26 09\u200A14Z');
        expect(notice.text()).toContain('did not succeed');
        expect(notice.find('[data-testid="loa-see-sync"]').attributes('href')).toBe('/settings/roster-sync?tab=loa');
        expect(factory({ loaSync: stale }).find('[data-testid="loa-see-sync"]').exists()).toBe(false);

        const never = factory({ loaSync: { ...props().loaSync, lastSyncedAt: null, neverSynced: true } });
        expect(never.find('[data-testid="loa-never"]').text()).toContain('LOAs have never been read from the forum');
        expect(never.find('[data-testid="loa-line"]').text()).toBe('LOA: never synced');
    });

    it('says the strength and sections on the order of battle, as the picked grid does, and the KPIs elsewhere', () => {
        expect(factory().find('[data-testid="scope-line"]').text()).toBe('4 active troopers in 2 sections');

        mockPage.url = '/roster/1?view=strength';
        expect(factory().find('[data-testid="scope-line"]').text()).toBe('1/A/1-7 · 4 active troopers in 2 sections · RC 30d 83% · SP 30d 80%');
    });

    it('shows the roster source and last successful sync, flagging a failed attempt (AD-20)', () => {
        expect(factory().find('[data-testid="roster-sync-stamp"]').text()).toContain('Cav roster, synced');

        const stale = factory({ sync: { source: 'milpac', lastSuccessAt: '2026-10-08T09:14:00+00:00', stale: true, lastAttempt: { status: 'failure', at: '2026-10-08T10:14:00+00:00' } } });
        expect(stale.find('[data-testid="roster-sync-stamp"]').text()).toContain('last attempt failed');

        const partial = factory({ sync: { source: 'milpac', lastSuccessAt: '2026-10-08T09:14:00+00:00', stale: true, lastAttempt: { status: 'partial', at: '2026-10-08T10:14:00+00:00' } } });
        expect(partial.find('[data-testid="roster-sync-stamp"]').text()).toContain('last attempt incomplete');

        // Stale only by age: the latest run succeeded, so there is no failed attempt to name.
        const overdue = factory({ sync: { source: 'milpac', lastSuccessAt: '2026-10-08T03:14:00+00:00', stale: true, lastAttempt: null } });
        expect(overdue.find('[data-testid="roster-sync-stamp"]').text()).toContain('overdue');
        expect(overdue.find('[data-testid="roster-sync-stamp"]').text()).not.toContain('failed');
    });

    it('names the leave source and last sync (4.3, AD-20)', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="loa-sync"]').text()).toBe('Leave from Forum thread, synced 08OCT26 09\u200A14Z');

        const stale = factory({ loaSync: { ...props().loaSync, stale: true, latestStatus: 'failure' } });
        expect(stale.get('[data-testid="loa-sync"]').attributes('role')).toBe('status');
    });

    it('words the order of battle stamp as the picked grid does: "Cav roster, synced 0914Z today"', () => {
        vi.useFakeTimers();
        try {
            vi.setSystemTime(new Date('2026-10-08T11:20:00Z'));
            expect(factory().find('[data-testid="roster-sync-stamp"]').text()).toBe('Cav roster, synced 09\u200A14Z today');

            vi.setSystemTime(new Date('2026-10-09T11:20:00Z'));
            expect(factory().find('[data-testid="roster-sync-stamp"]').text()).toBe('Cav roster, synced 08OCT26 09\u200A14Z');
        } finally {
            vi.useRealTimers();
        }
    });

    it('adds how long ago the last sync was on the other tabs, and keeps it current', async () => {
        mockPage.url = '/roster/1?view=strength';
        vi.useFakeTimers();
        try {
            vi.setSystemTime(new Date('2026-10-08T11:20:00Z'));
            const wrapper = factory({ sync: { source: 'milpac', lastSuccessAt: '2026-10-08T09:14:00+00:00', stale: false, lastAttempt: null } });
            expect(wrapper.find('[data-testid="roster-sync-stamp"]').text()).toBe('milpac, synced 09\u200A14Z (2 h ago)');

            await vi.advanceTimersByTimeAsync(60 * 60_000);
            expect(wrapper.find('[data-testid="roster-sync-stamp"]').text()).toBe('milpac, synced 09\u200A14Z (3 h ago)');
        } finally {
            vi.useRealTimers();
        }
    });

    it('offers Sync now in the More menu only to an Admin, posting to the roster sync route', async () => {
        const reader = factory();
        await openMore(reader);
        expect(inBody('[data-testid="roster-sync-now"]')).toBeNull();
        reader.unmount();

        const wrapper = factory({ can: { sync: true } });
        await openMore(wrapper);
        await choose('roster-sync-now');
        expect(post).toHaveBeenCalledWith('/settings/roster-sync', {}, expect.any(Object));
    });

    it('offers a unit leader a sync of just the echelon on screen, and an Admin keeps the whole-roster one', async () => {
        const leader = factory({ can: { sync: false, syncUnit: true } });
        await openMore(leader);
        expect(inBody('[data-testid="roster-sync-now"]').textContent).toContain('Sync this unit');
        await choose('roster-sync-now');
        expect(post).toHaveBeenCalledWith('/units/1/roster-sync', {}, expect.any(Object));
    });

    it('shows a unit leader the result of their own unit sync next to the roster stamp, on the order of battle only when it did not succeed', () => {
        mockPage.url = '/roster/1?view=strength';
        const base = { source: 'milpac', lastSuccessAt: '2026-10-08T09:14:00+00:00', stale: false, lastAttempt: null };
        expect(factory().find('[data-testid="roster-unit-sync"]').exists()).toBe(false);
        expect(factory({ sync: { ...base, unit: null } }).find('[data-testid="roster-unit-sync"]').exists()).toBe(false);

        const ok = factory({ sync: { ...base, unit: { status: 'success', at: '2026-10-08T10:20:00+00:00' } } });
        expect(ok.find('[data-testid="roster-unit-sync"]').text()).toContain('This unit synced');
        expect(ok.find('[data-testid="roster-unit-sync"]').text()).toContain('10\u200A20Z');
        // A clean sync reads as calm; anything else as a warning.
        expect(ok.find('[data-testid="roster-unit-sync"]').attributes('data-variant')).toBe('neutral');

        const partial = factory({ sync: { ...base, unit: { status: 'partial', at: '2026-10-08T10:20:00+00:00' } } });
        expect(partial.find('[data-testid="roster-unit-sync"]').text()).toContain('some rows skipped');
        expect(partial.find('[data-testid="roster-unit-sync"]').attributes('data-variant')).toBe('warn');

        const failed = factory({ sync: { ...base, unit: { status: 'failure', at: '2026-10-08T10:20:00+00:00' } } });
        expect(failed.find('[data-testid="roster-unit-sync"]').text()).toContain("This unit's sync failed");

        mockPage.url = '/roster/1';
        expect(factory({ sync: { ...base, unit: { status: 'success', at: '2026-10-08T10:20:00+00:00' } } }).find('[data-testid="roster-unit-sync"]').exists()).toBe(false);
        expect(factory({ sync: { ...base, unit: { status: 'failure', at: '2026-10-08T10:20:00+00:00' } } }).find('[data-testid="roster-unit-sync"]').text()).toContain("This unit's sync failed");
    });

    it('says why Sync now failed instead of showing a raw error page', async () => {
        const wrapper = factory({ can: { sync: true } });
        await openMore(wrapper);
        await choose('roster-sync-now');
        const options = post.mock.calls[0][2];

        expect(options.onHttpException({ status: 403 })).toBe(false);
        expect(toastError).toHaveBeenLastCalledWith('Could not start the roster sync', {
            description: 'Only an Admin or this unit\'s leader can start a roster sync.',
        });

        options.onNetworkError(new Error('offline'));
        expect(toastError.mock.calls.at(-1)[1].description).toContain('Could not reach the portal');

        options.onSuccess();
        expect(toastSuccess).toHaveBeenCalledWith('Roster sync started', expect.any(Object));
    });

    it('makes Sync now read-only while viewing as someone else', async () => {
        mockPage.props = { viewAs: { kind: 'unit', designation: '2/1/A/1-7', label: 'SGT Vasquez.R', admin: true } };
        const wrapper = factory({ can: { sync: true } });
        await openMore(wrapper);
        await choose('roster-sync-now');

        expect(inBody('[data-testid="roster-sync-now"]').hasAttribute('data-disabled')).toBe(true);
        expect(inBody('[data-testid="roster-sync-now"]').textContent).toContain('Sync now');
        expect(post).not.toHaveBeenCalled();
    });

    it('puts the unit trail in the shell breadcrumb by name, linking in-scope ancestors only, and titles the page by name', () => {
        const wrapper = factory();

        expect(wrapper.find('nav[aria-label="Breadcrumb"]').exists()).toBe(false);
        expect(pageTrail.value.map((step) => step.label)).toEqual(['Alpha Company', '1st Platoon']);
        expect(pageTrail.value.every((step) => step.href === null)).toBe(true);
        expect(wrapper.find('h1').text()).toContain('1st Platoon');
    });

    it('explains an empty scope', () => {
        const wrapper = factory({ unit: null, trail: [], scopeOptions: [], units: [], troopers: [] });

        expect(wrapper.text()).toContain('No roster in your scope yet');
    });

    it('explains a unit nobody is placed in yet', () => {
        const { units } = roster();
        const empty = units.map((u) => ({ ...u, kpis: { ...u.kpis, strength: 0 } }));

        expect(factory({ units: empty, troopers: [] }).text()).toContain('No troopers in 1/A/1-7 yet');
    });

    it('opens a trooper from the attendance grid on their page, and sends an old ?trooper= link there too (10.10)', async () => {
        mockPage.url = '/roster/1?view=matrix';
        const wrapper = factory();
        wrapper.findComponent({ name: 'MatrixView' }).vm.$emit('open', 11);
        expect(visit).toHaveBeenLastCalledWith('/troopers/11');

        // In place of the roster in the history, so Back does not land on the old link and forward again.
        mockPage.url = '/roster/1?view=orbat&trooper=12';
        factory();
        expect(visit).toHaveBeenLastCalledWith('/troopers/12', { replace: true });
    });

    it('offers All troopers, Leaders and Departed, and Unplaced with a warning count only when the server sends it (10.7)', async () => {
        // Underline tabs, as in the picked grid.
        const views = (wrapper) => wrapper.findAll('[data-slot="saved-views"] button').map((item) => item.text().replace(/\s+(\d)/, '$1').trim());
        expect(views(factory())).toEqual(['All troopers4', 'Leaders1', 'Departed0']);

        const unplaced = { rows: [{ id: 99, cav_id: 9001, username: 'Hollis.D', rank: 'PVT', mos: null, billet: null, position_id: null }], total: 1, units: [] };
        const admin = factory({ unplaced });
        expect(views(admin)).toEqual(['All troopers4', 'Leaders1', 'Departed0', 'Unplaced1']);
        expect(admin.find('[data-testid="view-unplaced"] .text-warning').text()).toBe('1');

        await admin.find('[data-testid="view-unplaced"]').trigger('mousedown', { button: 0 });
        expect(admin.find('[data-testid="roster-unplaced"]').exists()).toBe(true);
        expect(admin.find('[data-testid="roster-orbat"]').exists()).toBe(false);
    });

    it('puts a stale roster in the page notice, with the last good copy and what the last sync did', () => {
        const sync = { source: 'milpac', lastSuccessAt: '2026-10-08T09:14:00+00:00', stale: true, lastAttempt: { at: '2026-10-08T13:14:00+00:00', status: 'failure' } };
        const notice = factory({ sync }).find('[data-testid="roster-stale"]');

        expect(notice.text()).toContain('Showing the roster from');
        expect(notice.text()).toContain('failed');
        expect(factory({ sync }).find('[data-testid="roster-see-runs"]').exists()).toBe(false);
        expect(factory({ sync, can: { sync: true } }).find('[data-testid="roster-see-runs"]').attributes('href')).toBe('/settings/roster-sync');
        expect(factory().find('[data-testid="roster-stale"]').exists()).toBe(false);
    });
});
