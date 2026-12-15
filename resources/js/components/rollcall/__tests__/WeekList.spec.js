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
        expect(wrapper.findAll('[data-testid="platoon-heading"]').map((h) => h.text())).toEqual(['1st Platoon 1/A/1-7', '2/A/1-7']);
        const open = wrapper.get('[data-section="12"]');
        expect(open.attributes('href')).toBe('/rollcall/12');
        expect(open.get('[data-testid="list-leader"]').text()).toBe('SGT Okafor.B');
        expect(wrapper.find('[data-section="13"] [data-testid="list-leader"]').exists()).toBe(false);
        expect(open.get('[data-testid="list-practice"]').text()).toBe('Thu 08OCT26 20\u200A00Z');
        expect(open.get('[data-testid="list-signed"]').text()).toBe('3/4');
        expect(open.get('[data-testid="list-marked"]').text()).toBe('1/4');
        expect(open.get('[data-stage]').text()).toBe('Posted · open');
        expect(wrapper.get('[data-section="13"] [data-stage]').text()).toBe('Not created');
        expect(wrapper.get('[data-section="13"] [data-testid="list-signed"]').text()).toBe('–');
        expect(wrapper.get('[data-section="14"] [data-stage]').text()).toBe('Closed · sent');
    });

    it('flags a section whose roll call post the reply reader found wanting, until the week is closed', () => {
        const wrapper = factory({
            sections: [
                row({ id: 12, name: '2nd Section', progress: { posted: true, postFlagged: true }, stage: 'open' }),
                row({ id: 13, name: '3rd Section', progress: { posted: true, postFlagged: false }, stage: 'open' }),
                row({ id: 14, name: '1st Section', progress: { posted: true, postFlagged: true }, stage: 'closed' }),
            ],
        });

        expect(wrapper.get('[data-section="12"] [data-testid="post-flagged"]').text()).toBe('Check the thread');
        expect(wrapper.find('[data-section="13"] [data-testid="post-flagged"]').exists()).toBe(false);
        expect(wrapper.find('[data-section="14"] [data-testid="post-flagged"]').exists()).toBe(false);
    });

    it('notes on each week of the rail what is left to do, and links it to the list for that week', () => {
        const items = factory().findAll('[data-testid="week-rail"] a');

        expect(items.map((a) => a.get('[data-testid="rail-note"]').text())).toEqual(['2 need action', '1 not closed', 'All closed']);
        expect(items[0].text()).toContain('This week');
        // An earlier week by its first day, in the portal's date style, its days under it (Story 10.12 story match).
        expect(items[1].text()).toContain('26SEP26');
        expect(items[1].get('[data-testid="rail-range"]').text()).toBe('Sat 26SEP to Fri 02OCT');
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

    it('keeps a week older than the rail on it, and leads on to the weeks before the rail', () => {
        const rail = ['2026-10-03', '2026-09-26', '2026-09-19', '2026-09-12', '2026-09-05'].map((date, index) => ({ date, needs: 0, current: !index }));
        const wrapper = factory({ rail, week: { ...WEEK, date: '2026-08-22' } });
        const items = wrapper.findAll('[data-testid="week-rail"] li a');

        expect(items.at(-1).attributes('aria-current')).toBe('page');
        expect(items.at(-1).text()).toContain('22AUG26');
        expect(wrapper.get('[data-testid="rail-older"]').attributes('href')).toBe('/rollcall?pick=1&week=2026-08-15');
        expect(factory().find('[data-testid="rail-older"]').exists()).toBe(false);
    });

    it('has no search for a short list, as the story, and finds a section by its designation or name in a long one', async () => {
        expect(factory().find('[data-testid="section-search"]').exists()).toBe(false);
        const many = [...SECTIONS, ...Array.from({ length: 10 }, (_, i) => row({ id: 100 + i, designation: `${i}/3/A/1-7`, name: `Section ${i}`, platoon: '3/A/1-7' }))];
        const wrapper = factory({ sections: many });
        await wrapper.get('[data-testid="section-search"]').setValue('1/2/a');

        expect(wrapper.findAll('[data-section]').map((a) => a.attributes('data-section'))).toEqual(['14']);
        await wrapper.get('[data-testid="section-search"]').setValue('nothing like it');
        expect(wrapper.find('[data-testid="search-empty"]').exists()).toBe(true);
    });

    it('explains an empty scope', () => {
        expect(factory({ sections: [] }).text()).toContain('No sections in your scope');
    });

    it('folds away the empty sections under a count, and heads each platoon by its company the first time it comes up (11DEC26)', async () => {
        const sections = [
            row({ id: 1, designation: '1/1/A/1-7', name: '1st Section', company: 'A/1-7', companyName: 'Alpha Company' }),
            row({ id: 2, designation: '2/1/A/1-7', name: '2nd Section', company: 'A/1-7', companyName: 'Alpha Company', empty: true }),
            row({ id: 3, designation: '1/1/B/1-7', name: '1st Section', platoon: '1/B/1-7', company: 'B/1-7', companyName: 'Bravo Company' }),
        ];
        const wrapper = factory({ sections });

        expect(wrapper.findAll('[data-section]').map((link) => link.attributes('data-section'))).toEqual(['1', '3']);
        expect(wrapper.findAll('[data-testid="company-heading"]').map((h) => h.text())).toEqual(['Alpha Company A/1-7', 'Bravo Company B/1-7']);
        // Under the page's h1: companies are h2, their platoons h3.
        expect(wrapper.findAll('[data-testid="company-heading"]').map((h) => h.element.tagName)).toEqual(['H2', 'H2']);
        expect(new Set(wrapper.findAll('[data-testid="platoon-heading"]').map((h) => h.element.tagName))).toEqual(new Set(['H3']));
        expect(wrapper.get('[data-testid="toggle-empty"]').text()).toBe('Show 1 empty section');

        await wrapper.get('[data-testid="toggle-empty"]').trigger('click');

        expect(wrapper.findAll('[data-section]').map((link) => link.attributes('data-section'))).toEqual(['1', '2', '3']);
        expect(wrapper.get('[data-testid="toggle-empty"]').text()).toBe('Hide the empty sections');
    });

    it('draws no company heading on one company\'s list, as the story does', () => {
        const sections = [row({ id: 1, company: 'A/1-7', companyName: 'Alpha Company' }), row({ id: 2, platoon: '2/A/1-7', company: 'A/1-7', companyName: 'Alpha Company' })];

        expect(factory({ sections }).find('[data-testid="company-heading"]').exists()).toBe(false);
    });

    it('names each figure on a phone, where the header row is hidden (13DEC26)', () => {
        const open = factory().get('[data-section="12"]');

        // The label comes from a data attribute drawn before the figure, so the figure's own text stays the figure alone.
        expect(open.get('[data-testid="list-signed"]').attributes('data-label')).toBe('Signed');
        expect(open.get('[data-testid="list-marked"]').attributes('data-label')).toBe('SP');
        expect(open.get('[data-testid="list-signed"]').classes()).toContain('max-md:before:content-[attr(data-label)]');
    });
});
