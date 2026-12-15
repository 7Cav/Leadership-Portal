import { afterEach, describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import OrgStructure from '../OrgStructure.vue';
import { DEBOUNCE_MS } from '@/composables/useTrooperSearch';

// The trooper pickers wait for a pause in typing before they search.
const afterPause = async () => {
    await new Promise((resolve) => setTimeout(resolve, DEBOUNCE_MS));
    await flushPromises();
};
import { searchLabels } from '@/testing/searchSelect';

// Staff, ELOA and New Recruit placement on the org page (decided 2026-10-24): HQ staff counted in their unit, New
// Recruits hidden until asked for, an ELOA trooper's "was", a unit's nickname and a vacant lead.

const labelPatch = vi.fn();
const routerPost = vi.fn();
const routerDelete = vi.fn();

vi.mock('vue-sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    router: { delete: (...args) => routerDelete(...args), post: (...args) => routerPost(...args) },
    useForm: (initial) => ({ ...initial, processing: false, errors: {}, post: vi.fn(), patch: 'label' in initial ? labelPatch : vi.fn(), clearErrors: vi.fn() }),
}));

const UNITS = [
    { id: 1, parent_id: null, type: 'regiment', kind: 'line', name: '7th Cavalry Regiment', callsign: '7CAV', label: null, path: '1/', own_count: 0, trooper_count: 4, lead: null, lead_vacant: false },
    { id: 2, parent_id: 1, type: 'platoon', kind: 'line', name: 'DEVCOM Platoon', callsign: '1/D/DEVCOM', label: 'WARDOGS', path: '1/2/', own_count: 1, trooper_count: 3, lead: null, lead_vacant: true },
    { id: 3, parent_id: 2, type: 'section', kind: 'line', name: '1st Section', callsign: '1/1/D/DEVCOM', label: null, path: '1/2/3/', own_count: 2, trooper_count: 2, lead: { displayName: 'SGT Abernathy.L', rank: 'SGT', billet: 'Section Leader 1/1/D/DEVCOM' }, lead_vacant: false },
    { id: 4, parent_id: 1, type: 'group', kind: 'eloa', name: 'Extended Leave of Absence', callsign: 'ELOA', label: null, path: '1/4/', own_count: 1, trooper_count: 1, lead: null, lead_vacant: false },
    { id: 5, parent_id: 1, type: 'group', kind: 'recruit', name: 'New Recruits', callsign: 'NR', label: null, path: '1/5/', own_count: 1, trooper_count: 1, lead: null, lead_vacant: false },
];

const MEMBERS = {
    4: [{ id: 40, displayName: 'SPC Marlowe.E', billet: 'ELOA', was: '1/1/D/DEVCOM' }],
    5: [{ id: 50, displayName: 'RCT Quill.R', billet: 'New Recruit', was: null }],
};

function mountPage(props = {}) {
    return mount(OrgStructure, { props: { units: UNITS, isAdmin: false, groupMembers: MEMBERS, ...props } });
}

describe('Settings/OrgStructure placement', () => {
    it('counts HQ staff in their unit: the platoon shows its own PSG plus its section', async () => {
        const wrapper = mountPage();

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        expect(wrapper.find('[data-testid="detail-panel"] header').text()).toContain('3 troopers');
        await wrapper.find('[data-testid="unit-row-3"]').trigger('click');
        expect(wrapper.find('[data-testid="detail-panel"] header').text()).toContain('2 troopers');
    });

    it('hides New Recruits by default and shows them on the toggle', async () => {
        const wrapper = mountPage();

        expect(wrapper.find('[data-testid="unit-row-5"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="unit-row-4"]').exists()).toBe(true);

        await wrapper.find('[data-testid="show-recruits"]').trigger('click');
        expect(wrapper.find('[data-testid="unit-row-5"]').text()).toContain('New Recruits');
    });

    it('offers no toggle when there is no New Recruits group', () => {
        const wrapper = mountPage({ units: UNITS.filter((unit) => unit.kind !== 'recruit') });

        expect(wrapper.find('[data-testid="show-recruits"]').exists()).toBe(false);
    });

    it('lists an ELOA trooper with the unit they were in', async () => {
        const wrapper = mountPage();

        await wrapper.find('[data-testid="unit-row-4"]').trigger('click');

        const member = wrapper.find('[data-testid="group-member"]');
        expect(member.text()).toContain('SPC Marlowe.E');
        expect(member.find('[data-testid="member-was"]').text()).toBe('was: 1/1/D/DEVCOM');
    });

    it('shows no "was" for a trooper with none', async () => {
        const wrapper = mountPage();

        await wrapper.find('[data-testid="show-recruits"]').trigger('click');
        await wrapper.find('[data-testid="unit-row-5"]').trigger('click');

        expect(wrapper.find('[data-testid="group-member"]').text()).toContain('RCT Quill.R');
        expect(wrapper.find('[data-testid="member-was"]').exists()).toBe(false);
    });

    it('keeps a unit\'s nickname out of the tree', () => {
        const wrapper = mountPage();

        expect(wrapper.find('[data-testid="unit-row-2"]').text()).not.toContain('WARDOGS');
        expect(wrapper.find('[data-testid="unit-label-2"]').exists()).toBe(false);
    });

    it('shows "Lead: vacant" for a unit whose lead billet nobody holds, and the holder otherwise', async () => {
        const wrapper = mountPage();

        expect(wrapper.find('[data-testid="lead-vacant-2"]').attributes('aria-label')).toBe('Lead: vacant');
        expect(wrapper.find('[data-testid="lead-vacant-3"]').exists()).toBe(false);

        await wrapper.find('[data-testid="unit-row-3"]').trigger('click');
        expect(wrapper.find('[data-testid="detail-lead"]').text()).toBe('SGT Abernathy.L');
        // The lead's rank insignia, decorative since the rank is written beside it.
        expect(wrapper.get('[data-testid="detail-lead"] [data-testid="rank-insignia"] img').attributes('src')).toBe('/assets/ranks/insignia/SGT.png');
    });

    it('labels a vacant lead in the tree and names the stand-in only in the detail panel, or says HQ vacant', async () => {
        const standin = { displayName: 'SSG Hollis.P', rank: 'SSG', billetShort: 'PSG', actingFor: 'PL' };
        const withLabel = (id, label, lead_standin = null) => UNITS.map((unit) => (unit.id === id ? { ...unit, lead_vacant_label: label, lead_standin } : unit));
        let wrapper = mountPage({ units: withLabel(2, 'PL vacant', standin) });

        expect(wrapper.find('[data-testid="lead-vacant-2"]').attributes('aria-label')).toBe('PL vacant');
        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        expect(wrapper.find('[data-testid="detail-lead"]').text()).toBe('SSG Hollis.P (PSG, acting PL)');

        wrapper = mountPage({ units: withLabel(2, 'HQ vacant') });
        expect(wrapper.find('[data-testid="lead-vacant-2"]').attributes('aria-label')).toBe('HQ vacant');
        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        expect(wrapper.find('[data-testid="detail-lead"]').text()).toBe('HQ vacant');
    });

    it('lets an Admin save a unit\'s label', async () => {
        const wrapper = mountPage({ isAdmin: true });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        await wrapper.find('[data-testid="label-form"]').trigger('submit');

        expect(labelPatch).toHaveBeenCalledWith('/settings/org-structure/2/label', expect.any(Object));
    });

    it('points an Admin to the roster\'s Unplaced view to place troopers the sync could not place', async () => {
        const wrapper = mountPage({ isAdmin: true, unplacedTroopers: [{ id: 9, cav_id: 9, username: 'Doe.J', rank: 'PFC', mos: null, billet: 'S1 Clerk', position_id: 1 }], unplacedTotal: 1 });

        await wrapper.find('[data-testid="needs-a-look"]').trigger('click');
        expect(wrapper.get('[data-testid="unplaced-count"]').text()).toBe('1 trooper the roster sync could not place');
        expect(wrapper.get('[data-testid="unplaced-link"]').attributes('href')).toBe('/roster?show=unplaced');
        expect(wrapper.find('[data-testid="assign-trooper"]').exists()).toBe(false);
    });

    describe('acting lead', () => {
        afterEach(() => {
            vi.unstubAllGlobals();
            routerPost.mockReset();
            routerDelete.mockReset();
        });

        it('shows an acting lead as the unit\'s lead, marked acting', async () => {
            const units = UNITS.map((unit) =>
                unit.id === 2 ? { ...unit, lead: { displayName: 'SGT Taylor.C', billet: 'DEVCOM Lead', source: 'acting' }, lead_vacant: false, acting_lead: { id: 7, displayName: 'SGT Taylor.C' } } : unit,
            );
            const wrapper = mountPage({ units });

            expect(wrapper.find('[data-testid="lead-vacant-2"]').exists()).toBe(false);
            await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
            expect(wrapper.find('[data-testid="detail-lead"]').text()).toBe('SGT Taylor.C (acting)');
            // Not an Admin: no acting-lead controls.
            expect(wrapper.find('[data-testid="acting-lead"]').exists()).toBe(false);
        });

        it('lets an Admin search for a trooper and make them acting lead, with a reason', async () => {
            vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, json: async () => ({ troopers: [{ id: 7, displayName: 'SGT Taylor.C', departed: false }, { id: 8, displayName: 'PVT Gone.X', departed: true }] }) })));
            const units = UNITS.map((unit) => (unit.id === 2 ? { ...unit, acting_lead_allowed: true } : unit));
            const wrapper = mountPage({ isAdmin: true, units });

            await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
            const panel = wrapper.find('[data-testid="acting-lead"]');
            expect(panel.text()).toContain('DEVCOM starter platoon');
            expect(panel.find('[data-testid="acting-assign"]').attributes('disabled')).toBeDefined();

            await panel.find('[data-testid="acting-search"]').setValue('Tay');
            await panel.find('[data-testid="acting-search"]').trigger('input');
            await afterPause();
            const results = wrapper.findAll('[data-testid="acting-result"]');
            // A departed trooper cannot lead, so is not offered.
            expect(results.map((result) => result.text())).toEqual(['SGT Taylor.C']);

            await results[0].trigger('click');
            // The pick shows in the box, as a combobox does.
            expect(wrapper.find('[data-testid="acting-search"]').element.value).toBe('SGT Taylor.C');
            await wrapper.find('[data-testid="acting-reason"]').setValue('Runs the 1st starter platoon.');
            await wrapper.find('[data-testid="acting-assign"]').trigger('click');

            expect(routerPost).toHaveBeenCalledWith('/settings/org-structure/2/acting-lead', { trooper_id: 7, reason: 'Runs the 1st starter platoon.' }, expect.any(Object));
        });

        it('hides an earlier list and says the search limit was hit, so nobody picks from a stale answer', async () => {
            vi.stubGlobal(
                'fetch',
                vi
                    .fn()
                    .mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ troopers: [{ id: 71, displayName: 'PVT Smalls.B', departed: false }], more: false }) })
                    .mockResolvedValueOnce({ ok: false, status: 429, json: async () => ({ message: 'Too Many Attempts.' }) }),
            );
            const units = UNITS.map((unit) => (unit.id === 2 ? { ...unit, acting_lead_allowed: true } : unit));
            const wrapper = mountPage({ isAdmin: true, units });

            await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
            const search = wrapper.find('[data-testid="acting-search"]');
            await search.setValue('sm');
            await afterPause();
            expect(wrapper.findAll('[data-testid="acting-result"]')).toHaveLength(1);
            await search.setValue('smith');
            await afterPause();

            expect(wrapper.find('[data-testid="acting-search-throttled"]').text()).toContain('Too many searches');
            expect(wrapper.find('[data-testid="acting-result"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="acting-search-empty"]').exists()).toBe(false);
        });

        it('says when the acting lead search failed, and tries again on request', async () => {
            const fetchMock = vi
                .fn()
                .mockRejectedValueOnce(new TypeError('Failed to fetch'))
                .mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ troopers: [{ id: 7, displayName: 'SGT Taylor.C', departed: false }], more: false }) });
            vi.stubGlobal('fetch', fetchMock);
            const units = UNITS.map((unit) => (unit.id === 2 ? { ...unit, acting_lead_allowed: true } : unit));
            const wrapper = mountPage({ isAdmin: true, units });

            await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
            await wrapper.find('[data-testid="acting-search"]').setValue('Tay');
            await afterPause();
            expect(wrapper.find('[data-testid="acting-search-error"]').exists()).toBe(true);

            await wrapper.find('[data-testid="acting-search-retry"]').trigger('click');
            await flushPromises();

            expect(fetchMock).toHaveBeenCalledTimes(2);
            expect(wrapper.findAll('[data-testid="acting-result"]').map((result) => result.text())).toEqual(['SGT Taylor.C']);
        });

        it('lets an Admin remove an acting lead only with a reason', async () => {
            const units = UNITS.map((unit) => (unit.id === 2 ? { ...unit, acting_lead: { id: 7, displayName: 'SGT Taylor.C' } } : unit));
            const wrapper = mountPage({ isAdmin: true, units });

            await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
            expect(wrapper.find('[data-testid="acting-lead-current"]').text()).toBe('SGT Taylor.C');
            expect(wrapper.find('[data-testid="acting-remove"]').attributes('disabled')).toBeDefined();

            await wrapper.find('[data-testid="acting-reason"]').setValue('Handed over.');
            await wrapper.find('[data-testid="acting-remove"]').trigger('click');

            expect(routerDelete).toHaveBeenCalledWith('/settings/org-structure/2/acting-lead', expect.objectContaining({ data: { reason: 'Handed over.' } }));
        });

        it('offers no acting lead form on a unit a serving billet holder leads', async () => {
            const units = UNITS.map((unit) =>
                unit.id === 2
                    ? { ...unit, lead: { displayName: 'COL Cameron.J', billet: 'Platoon Leader 1/D/DEVCOM', source: 'billet' }, lead_vacant: false, acting_lead: null, acting_lead_allowed: false }
                    : unit,
            );
            const wrapper = mountPage({ isAdmin: true, units });

            await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
            expect(wrapper.find('[data-testid="acting-lead"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="detail-lead"]').text()).toContain('COL Cameron.J');
        });

        it('offers no acting lead on a group or the regiment', async () => {
            const wrapper = mountPage({ isAdmin: true });

            await wrapper.find('[data-testid="unit-row-4"]').trigger('click');
            expect(wrapper.find('[data-testid="acting-lead"]').exists()).toBe(false);
            await wrapper.find('[data-testid="unit-row-1"]').trigger('click');
            expect(wrapper.find('[data-testid="acting-lead"]').exists()).toBe(false);
        });
    });
});
