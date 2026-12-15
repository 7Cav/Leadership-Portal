import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import NeedsYou from '../NeedsYou.vue';

const mockPage = { props: { forum: { baseUrl: 'https://7cav.us' } } };

vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => mockPage,
}));

const section = { id: 5, designation: '1/1/A/1-7', name: '1st Section', parent: '1st Platoon' };
const trooper = (id, name, username = 'x') => ({ id, displayName: name, rankShort: 'PFC', username });

const clock = { kind: 'clock_change', id: 'clock-change-5', unit: section, at: '2026-10-25T01:00:00Z', phase: 'before', href: '/rollcall/5?week=2026-10-24' };
const holding = (id, status, unit = '2/1/A/1-7') => ({
    kind: 'holding', id: `holding-${id}`, unit: { id, designation: unit, name: '2nd Section', parent: '1st Platoon' }, status, holds: { id: 99, designation: '1/A/1-7', name: '1st Platoon' }, href: `/reports/${id}/2026-10-03`,
});
const risk = (id, name, extra = {}) => ({ kind: 'at_risk', id: `at-risk-${id}`, trooper: trooper(id, name), section, missed: 3, windowWeeks: 4, href: `/roster/5?trooper=${id}`, ...extra });
const review = (id, name) => ({
    kind: 'loa_review', id: `loa-review-${id}`, trooper: trooper(id, name), section, typeLabel: 'LOA', reviewReason: 'The End Date could not be read.',
    sourceThread: 'https://7cav.us/threads/loa.9/', href: `/rollcall/5?week=2026-10-03&focus=${id}`,
});
const owed = (id, name) => ({ kind: 'makeup_owed', id: `makeup-owed-${id}`, trooper: trooper(id, name), section, weeks: ['2026-09-26'], href: `/rollcall/5?week=2026-09-26&focus=${id}` });

const totalsOf = (items) => ({
    clockChange: items.filter((i) => i.kind === 'clock_change').length,
    holding: items.filter((i) => i.kind === 'holding').length,
    atRisk: items.filter((i) => i.kind === 'at_risk').length,
    loaReview: items.filter((i) => i.kind === 'loa_review').length,
    makeupOwed: items.filter((i) => i.kind === 'makeup_owed').length,
});
const mountList = (items, totals = totalsOf(items)) => mount(NeedsYou, { props: { attention: { items, totals } } });

const FIVE = [clock, holding(1, 'draft'), risk(7, 'Brandt.L', { missedWeeks: ['2026-09-19'] }), review(8, 'Rossi.F'), owed(9, 'Milne.O')];

describe('NeedsYou', () => {
    it('says nothing needs you, with no list, when the worklist is empty', () => {
        const wrapper = mountList([]);

        expect(wrapper.get('[data-testid="all-clear"]').text()).toContain('All clear. Nothing needs you this week');
        expect(wrapper.find('ol').exists()).toBe(false);
        expect(wrapper.find('[data-testid="needs-you-more"]').exists()).toBe(false);
    });

    it('numbers the top four in the server order, each a sentence and a link to where it gets resolved', () => {
        const rows = mountList(FIVE).findAll('ol > li');

        expect(rows).toHaveLength(4);
        expect(rows.map((row) => row.find('a').attributes('data-item'))).toEqual(['clock_change', 'holding', 'at_risk', 'loa_review']);
        expect(rows.map((row) => row.find('a').attributes('href'))).toEqual(['/rollcall/5?week=2026-10-24', '/reports/1/2026-10-03', '/roster/5?trooper=7', '/rollcall/5?week=2026-10-03&focus=8']);
        expect(rows[0].text()).toContain('1');
        expect(rows[0].text()).toContain('1st Section, 1st Platoon: confirm the practice slot');
        expect(rows[0].text()).toContain('Open roll call');
        expect(rows[1].text()).toContain('2nd Section 2/1/A/1-7 report is a draft');
        expect(rows[1].text()).toContain('Holding up 1st Platoon 1/A/1-7');
        expect(rows[1].text()).toContain('Open report');
        expect(rows[2].text()).toContain('Brandt.L is at risk');
        expect(rows[2].text()).toContain('Missed 3 of the last 4 practices');
        expect(rows[2].text()).toContain('Open trooper');
        expect(rows[3].text()).toContain('Rossi.F: LOA post needs review');
        expect(rows[3].text()).toContain('in 1st Section, 1st Platoon');
    });

    it('says an LOA posted in the wrong forum in words, naming where it belongs', () => {
        const misfiled = { ...review(8, 'Rossi.F'), reviewReason: 'Posted in 2-7 LOA, but it belongs in 1-7 LOA.', wrongForum: { posted: '2-7 LOA', expected: '1-7 LOA' } };
        const row = mountList([misfiled]).get('ol > li');

        expect(row.text()).toContain('Rossi.F: LOA posted in the wrong forum');
        expect(row.text()).toContain('Posted in 2-7 LOA, but it belongs in 1-7 LOA. Ask them to repost it there');
        expect(row.text()).toContain('Open roll call');
    });

    it('says a not-started report in words, and keeps the side links off the numbered rows', () => {
        const rows = mountList([holding(2, 'not_started'), ...FIVE]).findAll('ol > li');

        expect(rows[0].text()).toContain('2nd Section 2/1/A/1-7 report not started');
        expect(rows.every((row) => row.findAll('a').length === 1)).toBe(true);
        expect(rows.some((row) => row.find('[data-testid="makeup-pm"]').exists() || row.find('[data-testid="loa-thread"]').exists())).toBe(false);
    });

    it('counts the rest as "N more", from the totals, and opens the full list grouped by kind', async () => {
        const wrapper = mountList(FIVE, { ...totalsOf(FIVE), atRisk: 12 });

        expect(wrapper.get('[data-testid="needs-you-more"]').text()).toBe('12 more');

        await wrapper.get('[data-testid="needs-you-more"]').trigger('click');

        expect(wrapper.find('ol').exists()).toBe(false);
        expect(wrapper.findAll('[data-group]').map((group) => group.attributes('data-group'))).toEqual(['clock_change', 'holding', 'at_risk', 'loa_review', 'makeup_owed']);

        await wrapper.get('[data-testid="needs-you-fewer"]').trigger('click');
        expect(wrapper.findAll('ol > li')).toHaveLength(4);
    });

    it('sums the reports still out per battalion on a regiment Home, in place of the single report rows', () => {
        const items = [clock, holding(1, 'draft'), holding(2, 'not_started'), holding(3, 'not_started'), risk(7, 'Brandt.L')];
        const groups = [
            { unit: { id: 20, designation: '1-7', name: '1st Battalion' }, holding: 40, drafts: 2, href: '/reports/20' },
            { unit: { id: 21, designation: '2-7', name: '2nd Battalion' }, holding: 1, drafts: 0, href: '/reports/21' },
        ];
        const wrapper = mount(NeedsYou, { props: { attention: { items, groups, totals: { ...totalsOf(items), holding: 41 } } } });
        const rows = wrapper.findAll('ol > li');

        expect(rows.map((row) => row.find('a').attributes('href'))).toEqual(['/rollcall/5?week=2026-10-24', '/reports/20', '/reports/21', '/roster/5?trooper=7']);
        expect(rows[1].text()).toContain('1st Battalion 1-7: 40 reports not sent');
        expect(rows[1].text()).toContain('2 drafts, 38 not started');
        expect(rows[1].text()).toContain('Open roll-up');
        expect(rows[2].text()).toContain('2nd Battalion 2-7: 1 report not sent');
        expect(wrapper.find('[data-testid="needs-you-more"]').exists()).toBe(false);
    });

    it('offers no "more" when four or fewer need you', () => {
        expect(mountList(FIVE.slice(0, 4)).find('[data-testid="needs-you-more"]').exists()).toBe(false);
    });

    it('lists a setup gap with its code in the grouped list (milestone 0.9.0)', async () => {
        const gap = { kind: 'setup_gap', id: 'setup-gap-RC-101', code: 'RC-101', short: 'No game set', sections: [section], href: '/rollcall/5' };
        const wrapper = mountList([...FIVE, gap], { ...totalsOf(FIVE), setupGap: 1 });

        await wrapper.get('[data-testid="needs-you-more"]').trigger('click');
        const group = wrapper.get('[data-group="setup_gap"]');

        expect(group.text()).toContain('Roll call setup to report to S6');
        expect(group.text()).toContain('No game set');
        expect(group.text()).toContain('1/1/A/1-7: contact S6 with code RC-101');
        expect(group.get('a').attributes('href')).toBe('/rollcall/5');
    });
});
