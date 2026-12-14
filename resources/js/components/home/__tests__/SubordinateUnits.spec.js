import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import SubordinateUnits from '../SubordinateUnits.vue';

vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const unit = (id, designation, over = {}) => ({
    id,
    designation,
    name: `${designation} name`,
    type: 'platoon',
    status: 'sent',
    holding: false,
    live: false,
    coverage: null,
    href: `/reports/${id}/2026-10-03`,
    kpis: { strength: 10, rc: { numerator: 9, denominator: 10 }, sp: { numerator: 8, denominator: 10 }, atRisk: 0, onLoa: 0, makeups: 0 },
    ...over,
});

const rows = (wrapper) => wrapper.findAll('[data-unit]').map((row) => row.find('a').text().replace(' name', ''));
const mountTable = (units) => mount(SubordinateUnits, { props: { units } });

describe('SubordinateUnits', () => {
    it('lists each unit with its KPIs in words and links the row to its report', () => {
        const wrapper = mountTable([unit(1, '1/A/1-7', { kpis: { strength: 24, rc: { numerator: 22, denominator: 24 }, sp: { numerator: 0, denominator: 0 }, atRisk: 2, onLoa: 1, makeups: 0 } })]);
        const row = wrapper.get('[data-unit="1"]');

        expect(row.text()).toContain('1/A/1-7 name');
        // A rate with nothing eligible says so, never 0%.
        expect(row.get('[data-testid="unit-kpis-1"]').text()).toBe('24 in sections · RC 92% · no SP yet · 2 at risk · 1 on LOA');
        expect(row.find('a').attributes('href')).toBe('/reports/1/2026-10-03');
        expect(wrapper.find('[aria-label="Open the 1/A/1-7 report"]').attributes('href')).toBe('/reports/1/2026-10-03');
        // Nothing else on the row, as the story draws it: no strength-trends link, no sent count.
        expect(row.find('[data-testid="strength-link-1"]').exists()).toBe(false);
    });

    it('leaves out on LOA when nobody is on leave, and draws the unit\'s guidon when it has one', () => {
        const guidon = { format: 'diagonal', primary: '#f47a20', secondary: '#ffffff', topLeft: 'ACD', bottomRight: 'B', topAlign: 'left', bottomAlign: 'left', large: '7' };
        const wrapper = mountTable([unit(1, 'P1', { guidon }), unit(2, 'P2')]);

        expect(wrapper.get('[data-testid="unit-kpis-1"]').text()).toBe('10 in sections · RC 90% · SP 80% · 0 at risk');
        expect(wrapper.find('[data-unit="1"] [data-testid="guidon"]').exists()).toBe(true);
        expect(wrapper.find('[data-unit="2"] [data-testid="guidon"]').exists()).toBe(false);
    });

    it('says holding, draft, not started or sent, and no count of the children that sent', () => {
        const wrapper = mountTable([
            unit(1, 'P1', { status: 'draft', holding: true, live: true, coverage: { sent: 1, of: 2 } }),
            unit(2, 'P2', { status: 'draft', live: true, type: 'section' }),
            unit(3, 'P3', { status: 'not_started', live: true, type: 'section' }),
            unit(4, 'P4'),
        ]);

        expect(wrapper.findAll('[data-status]').map((badge) => badge.text())).toEqual(['Holding', 'Draft', 'Not started', 'Sent']);
        expect(wrapper.find('[data-unit="1"]').text()).not.toContain('1 of 2 sent');
    });

    it('lists the units in the server order, with no sort control', () => {
        const wrapper = mountTable([unit(1, 'P1'), unit(2, 'P2'), unit(3, 'P3')]);

        expect(rows(wrapper)).toEqual(['P1', 'P2', 'P3']);
        expect(wrapper.find('[data-sort]').exists()).toBe(false);
    });

    it('heads the rows by what they are: platoons, sections, or units when mixed', () => {
        expect(mountTable([unit(1, 'P1'), unit(2, 'P2')]).find('h2').text()).toBe('Platoons');
        expect(mountTable([unit(1, 'S1', { type: 'section' }), unit(2, 'S2', { type: 'section' })]).find('h2').text()).toBe('Sections');
        expect(mountTable([unit(1, 'P1'), unit(2, 'S2', { type: 'section' })]).find('h2').text()).toBe('Units');
    });

    it('calls a lone section the viewer\'s own instead of a subordinate unit', () => {
        const wrapper = mountTable([unit(5, '1/1/A/1-7', { type: 'section' })]);

        expect(wrapper.find('h2').text()).toBe('Your section');
        expect(wrapper.findAll('[data-unit]')).toHaveLength(1);
    });

    it('shows an empty state, not an empty table, when there are no units', () => {
        const wrapper = mountTable([]);

        expect(wrapper.find('[data-testid="no-units"]').exists()).toBe(true);
        expect(wrapper.find('[data-unit]').exists()).toBe(false);
    });

    it('marks a unit whose sent snapshot cannot be read as unavailable', () => {
        const wrapper = mountTable([unit(1, 'P1', { kpis: null }), unit(2, 'P2')]);

        expect(wrapper.find('[data-unit="1"] [data-testid="kpis-unavailable"]').text()).toContain('Unavailable');
        expect(wrapper.find('[data-unit="2"] [data-testid="kpis-unavailable"]').exists()).toBe(false);
    });

    it('puts the KPIs on a line of their own under a long unit name on a phone (13DEC26)', () => {
        const wrapper = mountTable([unit(1, 'ACD', { name: 'Auxiliary Combat Detachment', type: 'battalion', holding: true })]);
        const row = wrapper.get('[data-unit="1"]');

        // A grid on a phone: the name, status and caret on top, the KPI words across the full width below; one line from sm.
        expect(row.classes()).toEqual(expect.arrayContaining(['grid', 'sm:flex']));
        expect(row.get('[data-testid="unit-kpis-1"]').classes()).toEqual(expect.arrayContaining(['order-last', 'col-span-full', 'sm:order-none']));
    });
});
