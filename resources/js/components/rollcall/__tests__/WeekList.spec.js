import { afterEach, describe, expect, it } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import WeekList from '../WeekList.vue';

enableAutoUnmount(afterEach);

const WEEK = { date: '2026-10-03', current: '2026-10-03', reporting: '2026-10-03' };
const row = (extra) => ({ designation: '', name: '', platoon: '1/A/1-7', platoonName: '1st Platoon', label: null, progress: {}, practiceAt: null, signed: null, marked: null, stage: 'open', ...extra });
const SECTIONS = [
    row({ id: 12, designation: '2/1/A/1-7', name: '2nd Section', leader: 'SGT Okafor.B', practiceAt: '2026-10-08T20:00:00+00:00', signed: [3, 4], marked: [1, 4], stage: 'open' }),
    row({ id: 13, designation: '3/1/A/1-7', name: '3rd Section', stage: 'not_created' }),
    row({ id: 14, designation: '1/2/A/1-7', name: '1st Section', platoon: '2/A/1-7', platoonName: null, stage: 'closed' }),
];
const RAIL = [
    { date: '2026-10-03', needs: 2, current: true },
    { date: '2026-09-26', needs: 1, current: false },
    { date: '2026-09-19', needs: 0, current: false },
];

const factory = (props = {}) => mount(WeekList, { props: { sections: SECTIONS, week: WEEK, rail: RAIL, ...props } });

describe('WeekList (Story 10.12)', () => {
    it('groups the sections by platoon with their practice, tallies and stage', () => {
        const wrapper = factory();

        // By name with the callsign beside it; a platoon with no name keeps its callsign.
        expect(wrapper.findAll('h3').map((h) => h.text())).toEqual(['1st Platoon 1/A/1-7', '2/A/1-7']);
        const open = wrapper.get('[data-section="12"]');
        expect(open.attributes('href')).toBe('/rollcall/12');
        expect(open.get('[data-testid="list-leader"]').text()).toBe('SGT Okafor.B');
        expect(wrapper.find('[data-section="13"] [data-testid="list-leader"]').exists()).toBe(false);
        expect(open.get('[data-testid="list-practice"]').text()).toBe('Thu 20 00Z');
        expect(open.get('[data-testid="list-signed"]').text()).toBe('3/4');
        expect(open.get('[data-testid="list-marked"]').text()).toBe('1/4');
        expect(open.get('[data-stage]').text()).toBe('Posted · open');
        expect(wrapper.get('[data-section="13"] [data-stage]').text()).toBe('Not created');
        expect(wrapper.get('[data-section="13"] [data-testid="list-signed"]').text()).toBe('–');
        expect(wrapper.get('[data-section="14"] [data-stage]').text()).toBe('Closed · sent');
    });

    it('notes on each week of the rail what is left to do, and links it to the list for that week', () => {
        const items = factory().findAll('[data-testid="week-rail"] a');

        expect(items.map((a) => a.get('[data-testid="rail-note"]').text())).toEqual(['2 need action', '1 not closed', 'All closed']);
        expect(items[0].text()).toContain('This week');
        expect(items[1].text()).toContain('Last week');
        expect(items[0].attributes('aria-current')).toBe('page');
        expect(items[0].attributes('href')).toBe('/rollcall?pick=1');
        expect(items[1].attributes('href')).toBe('/rollcall?pick=1&week=2026-09-26');
    });

    it('calls last week due, not late, while its report is not overdue yet (Story 10.12 review findings)', () => {
        const rail = RAIL.map((item, index) => (index === 1 ? { ...item, overdue: false } : item));
        const notes = factory({ rail }).findAll('[data-testid="rail-note"]').map((note) => note.text());

        expect(notes[1]).toBe('1 to close');
    });

    it('names the week in a section link when it is not the running one', () => {
        const wrapper = factory({ week: { ...WEEK, date: '2026-09-26' } });

        expect(wrapper.get('[data-section="12"]').attributes('href')).toBe('/rollcall/12?week=2026-09-26');
    });

    it('opens the first section with no roll call yet from "New roll call", counting them', () => {
        const button = factory().get('[data-testid="new-rollcall"]');

        expect(button.text()).toBe('New roll call (1)');
        expect(button.attributes('href')).toBe('/rollcall/13');
        expect(factory({ sections: [SECTIONS[0]] }).find('[data-testid="new-rollcall"]').exists()).toBe(false);
    });

    it('finds a section by its designation or name', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="section-search"]').setValue('1/2/a');

        expect(wrapper.findAll('[data-section]').map((a) => a.attributes('data-section'))).toEqual(['14']);
        await wrapper.get('[data-testid="section-search"]').setValue('nothing like it');
        expect(wrapper.find('[data-testid="search-empty"]').exists()).toBe(true);
    });

    it('explains an empty scope', () => {
        expect(factory({ sections: [] }).text()).toContain('No sections in your scope');
    });
});
