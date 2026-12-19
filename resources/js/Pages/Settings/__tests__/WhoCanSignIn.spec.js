import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import WhoCanSignIn from '../WhoCanSignIn.vue';

const visitSpy = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    router: { visit: (...args) => visitSpy(...args) },
}));

const PEOPLE = [
    { key: 't1', trooperId: 1, name: 'SGT Pike.S', billet: 'Section Leader 1/1/A/1-7', account: true, reasons: [{ key: 'leads', detail: '1/1/A/1-7' }] },
    { key: 't2', trooperId: 2, name: 'CPL Hale.R', billet: 'DEVCOM Lead', account: false, reasons: [{ key: 'title', detail: 'DEVCOM Lead' }, { key: 'acting_lead', detail: '1/DEVCOM' }] },
    { key: 't3', trooperId: 3, name: 'PVT Quinn.J', billet: 'Rifleman', account: true, reasons: [] },
    { key: 't5', trooperId: 5, name: 'SGT Mercer.D', billet: 'Rifleman', secondaryBillets: ['NCOA Instructor', 'Lead Support Coordinator'], account: true, reasons: [{ key: 'title', detail: 'Lead Support Coordinator' }] },
    { key: 'u9', trooperId: null, name: 'Admin.A', billet: null, account: true, signsInAs: null, reasons: [{ key: 'admin', detail: null }] },
    { key: 't4', trooperId: 4, name: 'MAJ Vance.T', billet: 'S6 1IC', account: true, signsInAs: 'Vance.Tom', reasons: [{ key: 'admin_billet', detail: 'S6 1IC' }, { key: 's6_hq', detail: 'S6 1IC' }] },
];

const TITLES = [
    { title: 'S6 1IC', kind: 's6', holders: [{ trooperId: 5, name: 'MAJ Vance.T', billet: 'S6 1IC' }] },
    { title: 'Lead Support Coordinator', kind: 'listed', holders: [] },
    { title: 'RDC Commander', kind: 'listed', holders: [], confirmation: { reason: 'Vacant until the RDC is staffed', by: 'Admin.A', at: '2026-12-18T10:00:00Z' } },
];

function makeWrapper(overrides = {}, options = {}) {
    return mount(WhoCanSignIn, { props: { people: PEOPLE, titles: TITLES, servingCount: 5, ruleOn: true, ...overrides }, ...options });
}

const keys = (wrapper) => wrapper.findAll('tr[data-testid^="person-"]').map((row) => row.attributes('data-testid'));

describe('Settings/WhoCanSignIn', () => {
    it('sums up who can sign in, and lists them with each role that lets them in', () => {
        const wrapper = makeWrapper();

        expect(wrapper.get('[data-testid="summary"]').text()).toBe('4 of 5 serving troopers can sign in, by the roster the portal holds now. 1 more Admin signs in on the Admin flag alone.');
        expect(keys(wrapper)).toEqual(['person-t1', 'person-t2', 'person-t5', 'person-u9', 'person-t4']);
        expect(wrapper.get('[data-testid="person-t4"]').findAll('[data-testid="reason"]').map((r) => r.text())).toEqual(['Admin by billet', 'S6 HQ (S6 1IC)']);
        expect(wrapper.get('[data-testid="person-t4"] [data-testid="signs-in-as"]').text()).toBe('Signs in as Vance.Tom');
        expect(wrapper.get('[data-testid="person-t2"]').findAll('[data-testid="reason"]').map((r) => r.text())).toEqual(['Leadership billet (DEVCOM Lead)', 'Acting lead 1/DEVCOM']);
        expect(wrapper.get('[data-testid="person-t2"] [data-testid="never-signed-in"]').text()).toBe('Never signed in');
        expect(wrapper.get('[data-testid="person-t1"] [data-testid="person-name"]').attributes('href')).toBe('/troopers/1');
        expect(wrapper.find('[data-testid="person-t1"] [data-testid="never-signed-in"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="rule-off"]').exists()).toBe(false);
    });

    it('shows who holds each title that counts by name, and warns about one nobody holds', () => {
        const wrapper = makeWrapper();

        expect(wrapper.get('[data-testid="title-S6 1IC"] [data-testid="title-holder"]').text()).toBe('MAJ Vance.T');
        expect(wrapper.find('[data-testid="title-S6 1IC"] [data-testid="title-unheld"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="title-Lead Support Coordinator"] [data-testid="title-unheld"]').text()).toContain('Nobody serving holds this title');
    });

    it('finds someone by name, forum name or billet, and shows who the rule turns away', async () => {
        const wrapper = makeWrapper({}, { attachTo: document.body });

        await wrapper.get('[data-testid="search"]').setValue('devcom');
        expect(keys(wrapper)).toEqual(['person-t2']);

        await wrapper.get('[data-testid="search"]').setValue('vance.tom');
        expect(keys(wrapper)).toEqual(['person-t4']);

        await wrapper.get('[data-testid="search"]').setValue('quinn');
        expect(wrapper.get('[data-testid="people-empty"]').text()).toContain('Nobody matches');

        await wrapper.get('[data-testid="who-chip"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();
        document.body.querySelector('[data-testid="who-cannot"]').click();
        await flushPromises();
        expect(wrapper.get('[data-testid="who-chip"]').text()).toBe('Cannot sign in');
        expect(wrapper.get('[data-testid="person-t3"] [data-testid="no-role"]').text()).toBe('No leadership role');
        wrapper.unmount();
    });

    it('lists the holders of one role, and only roles someone holds', async () => {
        const wrapper = makeWrapper({}, { attachTo: document.body });

        await wrapper.get('[data-testid="reason-chip"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(document.body.querySelector('[data-testid="reason-oversight"]')).toBeNull();
        document.body.querySelector('[data-testid="reason-acting_lead"]').click();
        await flushPromises();
        expect(wrapper.get('[data-testid="reason-chip"]').text()).toBe('Role: Acting lead');
        expect(keys(wrapper)).toEqual(['person-t2']);
        wrapper.unmount();
    });

    it('shows secondary billets under the primary one, and finds someone by one', async () => {
        const wrapper = makeWrapper();

        expect(wrapper.get('[data-testid="person-t5"] [data-testid="person-billet"]').findAll('[data-testid="person-secondary-billet"]').map((row) => row.text())).toEqual([
            'Secondary: NCOA Instructor',
            'Secondary: Lead Support Coordinator',
        ]);
        expect(wrapper.find('[data-testid="person-t1"] [data-testid="person-secondary-billet"]').exists()).toBe(false);

        await wrapper.get('[data-testid="search"]').setValue('ncoa');
        expect(keys(wrapper)).toEqual(['person-t5']);
    });

    it('sits on Staff grants as its second tab', () => {
        const wrapper = makeWrapper();

        expect(wrapper.get('h1').text()).toBe('Staff grants');
        const tabs = wrapper.get('[data-testid="staff-grants-tabs"]');
        expect(tabs.findAll('a').map((a) => [a.text(), a.attributes('href'), a.attributes('aria-current') ?? null])).toEqual([
            ['Grants', '/settings/staff-grants', null],
            ['Who can sign in', '/settings/who-can-sign-in', 'page'],
        ]);
        expect(wrapper.get('[data-testid="reason-chip"]').text()).toBe('All roles');
    });

    it('lets an Admin confirm an unheld title with a reason, and shows the reason in place of the warning', async () => {
        visitSpy.mockClear();
        const wrapper = makeWrapper({}, { attachTo: document.body });

        expect(wrapper.get('[data-testid="title-Lead Support Coordinator"] [data-testid="title-unheld"]').text()).toContain('written differently from how the Cav writes the billet');
        expect(wrapper.get('[data-testid="title-RDC Commander"] [data-testid="title-confirmed"]').text()).toContain('Held by nobody: Vacant until the RDC is staffed');
        expect(wrapper.get('[data-testid="title-RDC Commander"] [data-testid="title-confirmed"]').text()).toContain('Admin.A, 18DEC26');
        expect(wrapper.find('[data-testid="title-RDC Commander"] [data-testid="title-unheld"]').exists()).toBe(false);

        await wrapper.get('[data-testid="title-Lead Support Coordinator"] [data-testid="title-confirm"]').trigger('click');
        await flushPromises();
        const dialog = document.body.querySelector('[data-testid="title-dialog"]');
        expect(dialog.textContent).toContain('Confirm nobody holds Lead Support Coordinator?');
        const textarea = dialog.querySelector('textarea');
        textarea.value = 'Billet retired';
        textarea.dispatchEvent(new Event('input'));
        await flushPromises();
        [...dialog.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Confirm').click();
        await flushPromises();
        expect(visitSpy).toHaveBeenCalledWith('/settings/who-can-sign-in/titles/confirm', expect.objectContaining({ method: 'post', data: { title: 'Lead Support Coordinator', reason: 'Billet retired' } }));
        wrapper.unmount();
    });

    it('says when the sign-in rule is off', () => {
        expect(makeWrapper({ ruleOn: false }).get('[data-testid="rule-off"]').text()).toContain('The sign-in rule is off on this portal');
    });
});
