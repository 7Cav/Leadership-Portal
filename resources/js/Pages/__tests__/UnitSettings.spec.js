import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { h } from 'vue';
import { mount } from '@vue/test-utils';
import { TooltipProvider } from '@/components/ui/tooltip';
import UnitSettings from '../UnitSettings.vue';

const replace = vi.fn();
const mockPage = { url: '/unit-settings/1', props: {} };

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    usePage: () => mockPage,
    router: { replace: (...args) => replace(...args), visit: vi.fn(), reload: vi.fn() },
}));

const company = { id: 1, type: 'company', kind: 'line', name: 'Alpha Company', callsign: 'A/1-7', label: null, guidon: null };
const panel = (unitId, type, label, canEdit = true) => ({ unitId, label, type, kind: type === 'section' ? 'makeup' : 'staff', options: ['sp_own_unit'], source: 'default', from: null, choices: [{ key: 'sp_own_unit', label: 'Section practice in own unit' }], canEdit });

const props = (over = {}) => ({
    unit: company,
    options: [{ ...company, depth: 2 }, { id: 2, type: 'platoon', name: '1st Platoon', callsign: '1/A/1-7', guidon: null, depth: 3 }],
    settings: {
        accountability: panel(1, 'company', 'A/1-7'),
        accountabilityUnits: { platoons: [panel(2, 'platoon', '1/A/1-7')], sections: [panel(3, 'section', '1/1/A/1-7'), panel(4, 'section', '2/1/A/1-7')] },
        presenceMinimum: null,
        fireteamPolicy: { id: 1, designation: 'A/1-7', show: null, order: null, slAslLead: false, flights: null, sectionId: 3 },
        airframes: { own: null, inherited: null, canEdit: true },
        patch: { address: 'https://portal.invalid/patches/1.png', current: null },
    },
    can: { editGuidon: true, editPatch: true },
    ...over,
});

let wrapper;
const factory = (over) => (wrapper = mount({ render: () => h(TooltipProvider, () => h(UnitSettings, props(over))) }, { attachTo: document.body }));

describe('UnitSettings', () => {
    beforeEach(() => {
        mockPage.url = '/unit-settings/1';
        replace.mockClear();
    });
    afterEach(() => wrapper?.unmount());

    it('opens on Make-ups and attendance, with the unit and the units under it each folded', async () => {
        factory();
        const tabs = wrapper.findAll('[role="tablist"][aria-label="Unit settings"] [role="tab"]').map((tab) => tab.text());
        expect(tabs).toEqual(['Make-ups and attendance', 'Roll call', 'Unit look']);

        expect(wrapper.findAll('[data-testid="accountability"]')).toHaveLength(4);
        expect(wrapper.get('[data-testid="accountability-platoons"]').text()).toContain('Platoon HQ');
        expect(wrapper.get('[data-testid="accountability-unit-3"] [data-testid="accountability-toggle"]').text()).toContain('1/1/A/1-7');
        expect(wrapper.get('#accountability-body-3').attributes('style')).toContain('display: none');
        await wrapper.get('[data-testid="accountability-unit-3"] [data-testid="accountability-toggle"]').trigger('click');
        expect(wrapper.get('#accountability-body-3').attributes('style') ?? '').not.toContain('display: none');
    });

    it('opens the tab the URL names, and keeps a picked tab in the URL', async () => {
        mockPage.url = '/unit-settings/1?tab=look';
        factory();
        expect(wrapper.find('[data-testid="edit-guidon"]').text()).toBe('Make a guidon');
        expect(wrapper.find('[data-testid="accountability"]').exists()).toBe(false);

        await wrapper.get('[data-testid="unit-settings-tab-rollcall"]').trigger('mousedown', { button: 0 });
        expect(wrapper.find('[data-testid="fireteam-policy"]').text()).toContain('every section in A/1-7');
        expect(replace).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/unit-settings/1?tab=rollcall' }));
    });

    it('shows the airframes list once a tick on what the unit flies or drives gives it one', async () => {
        mockPage.url = '/unit-settings/1?tab=rollcall';
        factory({ settings: { ...props().settings, arms: { aviation: false, armor: false, combinedArms: false, inherited: null, dcs: false, canEdit: true }, airframes: null } });
        expect(wrapper.find('[data-testid="unit-arms"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="airframe-list"]').exists()).toBe(false);

        wrapper.findComponent({ name: 'UnitArmsPanel' }).vm.$emit('saved', { arms: {}, airframes: { own: null, inherited: null, canEdit: true } });
        await wrapper.vm.$nextTick();
        expect(wrapper.find('[data-testid="airframe-list"]').exists()).toBe(true);
    });

    it('lists every setting at a glance beside the tab, and a line opens its tab', async () => {
        factory({ settings: { ...props().settings, arms: { aviation: false, armor: true, combinedArms: true, inherited: null, dcs: false, canEdit: true }, airframes: { own: { kind: 'vehicle', items: ['M1A2 Abrams', 'M2A3 Bradley'] }, inherited: null, canEdit: true } } });
        const overview = wrapper.get('[data-testid="unit-settings-overview"]');
        expect(overview.text()).toContain('Company');
        expect(wrapper.get('[data-testid="overview-counts"]').text()).toContain('Section practice in own unit · the default');
        expect(wrapper.get('[data-testid="overview-under"]').text()).toContain('1 platoon HQ, 2 sections · all on the default');
        expect(wrapper.get('[data-testid="overview-grouping"]').text()).toContain('Each section chooses');
        expect(wrapper.get('[data-testid="overview-arms"]').text()).toContain('Armor, Combined arms');
        expect(wrapper.get('[data-testid="overview-airframes"]').text()).toContain('Approved vehicles');
        expect(wrapper.get('[data-testid="overview-airframes"]').text()).toContain('M1A2 Abrams, M2A3 Bradley · own list');
        expect(wrapper.get('[data-testid="overview-patch"]').text()).toContain('None yet');

        await wrapper.get('[data-testid="overview-airframes"]').trigger('click');
        expect(replace).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/unit-settings/1?tab=rollcall' }));
        expect(wrapper.find('[data-testid="airframe-list"]').exists()).toBe(true);
    });

    it('leaves out a tab with nothing on it, and says so when no tab is left', () => {
        factory({ settings: { ...props().settings, fireteamPolicy: null, airframes: null } });
        expect(wrapper.find('[data-testid="unit-settings-tab-rollcall"]').exists()).toBe(false);
        wrapper.unmount();

        factory({ settings: { accountability: null, accountabilityUnits: { platoons: [], sections: [] }, presenceMinimum: null, fireteamPolicy: null, airframes: null, patch: null }, can: { editGuidon: false, editPatch: false } });
        expect(wrapper.get('[data-testid="unit-settings-empty"]').text()).toContain('Nothing to set for A/1-7');
    });

    it('shows read-only rules as a list, without Save', () => {
        factory({ settings: { ...props().settings, accountability: panel(1, 'section', '1/1/A/1-7', false), accountabilityUnits: { platoons: [], sections: [] } } });
        expect(wrapper.find('[data-testid="accountability-list"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="accountability"] button[type="submit"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="accountability-who"]').text()).toContain('battalion\'s HQ staff');
    });

    it('lists the units the viewer may change in the picker, linking each on the same tab', async () => {
        mockPage.url = '/unit-settings/1?tab=rollcall';
        factory();
        await wrapper.get('[data-testid="unit-settings-picker"]').trigger('keydown', { key: 'Enter' });
        await new Promise((resolve) => setTimeout(resolve));
        expect(document.body.querySelector('[data-testid="unit-settings-option-2"]').getAttribute('href')).toBe('/unit-settings/2?tab=rollcall');
    });

    it('has no picker when there is only one unit to set', () => {
        factory({ options: [{ ...company, depth: 2 }] });
        expect(wrapper.find('[data-testid="unit-settings-picker"]').exists()).toBe(false);
    });
});
