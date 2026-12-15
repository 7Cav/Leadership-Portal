import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import StaffHqHealth from '../StaffHqHealth.vue';

// The HQ unit health card draws what the server sent. These cover its layout and the weeks line.

const visit = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { visit },
}));

const weeks = ['2026-09-19', '2026-09-26', '2026-10-03', '2026-10-10', '2026-10-17', '2026-10-24', '2026-10-31', '2026-11-07'];

const health = (over = {}) => ({
    unit: { id: 3, label: '1-7' },
    week: '2026-11-07',
    sp: { numerator: 6, denominator: 10 },
    rc: { numerator: 8, denominator: 10 },
    headcount: 17,
    inRollcall: 10,
    atRisk: 2,
    staff: { met: 3, total: 5 },
    trend: weeks.map((week) => ({ week, sp: { numerator: 6, denominator: 10 }, rc: { numerator: 8, denominator: 10 }, headcount: 17, inRollcall: 10, atRisk: 2 })),
    ...over,
});

describe('StaffHqHealth', () => {
    it('names the weeks it covers plainly, first day to last', () => {
        const card = mount(StaffHqHealth, { props: { health: health() } });

        expect(card.find('[data-testid="staff-hq-health"]').text()).toContain('Figures for this week; lines over the last 8 weeks, 19SEP26 to 13NOV26');
        expect(card.text()).not.toContain('weeks from the week');
    });

    it('says nothing about the weeks when there is no trend', () => {
        const card = mount(StaffHqHealth, { props: { health: health({ trend: [] }) } });

        expect(card.text()).not.toContain('Last');
    });

    it('rounds a rate halves up from its parts, as the report does (#1025)', () => {
        const half = { numerator: 23, denominator: 40 };
        const card = mount(StaffHqHealth, { props: { health: health({ sp: half, rc: { numerator: 113, denominator: 200 }, trend: [{ week: weeks[7], sp: half, rc: null, headcount: 17, inRollcall: 10, atRisk: 2 }] }) } });

        expect(card.find('[data-testid="health-sp"] dd > span').text()).toBe('58%');
        expect(card.find('[data-testid="health-rc"] dd > span').text()).toBe('57%');
        expect(card.find('[data-testid="health-sp"] [data-testid="sparkline"]').attributes('aria-label')).toContain('58%');
    });

    it('reads a rate with nothing eligible as not available, never 0%', () => {
        const card = mount(StaffHqHealth, { props: { health: health({ rc: { numerator: 0, denominator: 0 } }) } });

        expect(card.find('[data-testid="health-rc"]').text()).toContain('Not available');
        expect(card.find('[data-testid="health-rc"]').text()).not.toContain('0%');
    });

    it('keeps each value on one line, over its sparkline', () => {
        const card = mount(StaffHqHealth, { props: { health: health() } });
        const strength = card.find('[data-testid="health-strength"]');
        const value = strength.find('dd > span');

        expect(value.text()).toBe('10 of 17');
        expect(value.classes()).toContain('whitespace-nowrap');
        // The sparkline sits in its own line under the value (Figure's trend slot), not beside it.
        expect(strength.findAll('dd')[1].find('[data-testid="sparkline"]').exists()).toBe(true);
        expect(card.find('[data-testid="health-staff"] dd').classes()).toContain('whitespace-nowrap');
    });

    it('sets its columns by the card width, so a narrow card stacks two to a row', () => {
        const card = mount(StaffHqHealth, { props: { health: health() } });

        expect(card.find('[data-testid="staff-hq-health"]').classes()).toContain('@container');
        expect(card.find('dl').classes()).toEqual(expect.arrayContaining(['grid-cols-2', '@2xl:grid-cols-5']));
        expect(card.find('dl').classes().some((c) => c.startsWith('sm:'))).toBe(false);
    });

    // Live review 11DEC26: an Admin reads over 40 HQs, three rows of chips. Past eight they are a picker.
    it('lists a few HQs as links and many as a picker that opens the one chosen', async () => {
        const hqHref = (id) => `/staff-reports?hq=${id}`;
        const few = mount(StaffHqHealth, { props: { health: health({ hqs: [{ id: 3, label: '1-7' }, { id: 4, label: 'A/1-7' }] }), hqHref } });
        expect(few.find('[data-testid="health-hqs"]').exists()).toBe(true);
        expect(few.find('[data-testid="health-hq-picker"]').exists()).toBe(false);

        const hqs = Array.from({ length: 12 }, (_, i) => ({ id: i + 3, label: `HQ ${i}` }));
        const many = mount(StaffHqHealth, { props: { health: health({ hqs }), hqHref } });
        expect(many.find('[data-testid="health-hqs"]').exists()).toBe(false);
        const picker = many.get('[data-testid="health-hq-picker"]');
        expect(picker.findAll('option')).toHaveLength(12);

        await picker.setValue('9');
        expect(visit).toHaveBeenCalledWith('/staff-reports?hq=9', { preserveScroll: true });
    });
});
