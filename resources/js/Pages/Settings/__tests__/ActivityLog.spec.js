import { describe, it, expect, vi, beforeEach } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import ActivityLog from '../ActivityLog.vue';

const getSpy = vi.fn();

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    router: { get: (...args) => getSpy(...args) },
}));

const VISIT = {
    id: 1,
    user: 'Hale.S',
    url: '/roster?unit=4',
    actingAs: null,
    viewingAs: null,
    visited_at: '2026-10-28T14:05:09+00:00',
};

const VISITS = { data: [VISIT], total: 1, per_page: 50, current_page: 1, last_page: 1, prev_page_url: null, next_page_url: null };

function makeWrapper(overrides = {}, options = {}) {
    return mount(ActivityLog, {
        props: {
            visits: VISITS,
            filters: {},
            userOptions: [{ id: 10, username: 'Hale.S' }],
            retentionDays: 30,
            ...overrides,
        },
        ...options,
    });
}

describe('Settings/ActivityLog', () => {
    beforeEach(() => {
        getSpy.mockClear();
        vi.useRealTimers();
    });

    it('lists each visit under its day: the Zulu time, the page by name with its address and, while no user is picked, who', () => {
        const wrapper = makeWrapper();
        const row = wrapper.get('[data-testid="visit-row-1"]');

        expect(wrapper.get('th[scope="rowgroup"]').text()).toBe('Wed 28OCT26');
        expect(row.get('[data-testid="visit-page"]').text()).toBe('Roster');
        expect(row.get('[data-testid="visit-page"]').attributes('href')).toBe('/roster?unit=4');
        expect(row.get('[data-testid="visit-url"]').text()).toBe('/roster?unit=4');
        expect(row.text()).toContain('14 05Z');
        expect(row.get('[data-testid="visit-user"]').text()).toBe('Hale.S');
    });

    it('groups visits by day, newest first', () => {
        const wrapper = makeWrapper({ visits: { ...VISITS, data: [VISIT, { ...VISIT, id: 2, visited_at: '2026-10-28T09:00:00Z' }, { ...VISIT, id: 3, visited_at: '2026-10-27T23:59:00Z' }] } });

        expect(wrapper.findAll('th[scope="rowgroup"]').map((th) => th.text())).toEqual(['Wed 28OCT26', 'Tue 27OCT26']);
        expect(wrapper.get('[data-testid="day-2026-10-28"]').findAll('[data-testid^="visit-row-"]')).toHaveLength(2);
    });

    it('drops the user column once a user is picked', () => {
        const wrapper = makeWrapper({ filters: { user_id: 10 } });

        expect(wrapper.find('[data-testid="visit-user"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="filter-user_id"]').text()).toBe('User: Hale.S');
    });

    it('renders the address as text, never as markup, and links only a portal address', () => {
        const wrapper = makeWrapper({ visits: { ...VISITS, data: [{ ...VISIT, url: '/roster?q=<b>x</b>' }, { ...VISIT, id: 2, url: '//evil.example/x' }] } });

        expect(wrapper.get('[data-testid="visit-row-1"] [data-testid="visit-url"]').text()).toBe('/roster?q=<b>x</b>');
        expect(wrapper.find('[data-testid="visit-url"] b').exists()).toBe(false);
        expect(wrapper.get('[data-testid="visit-row-2"] [data-testid="visit-page"]').element.tagName).toBe('SPAN');
        expect(wrapper.get('[data-testid="visit-row-2"] [data-testid="visit-page"]').text()).toBe('//evil.example/x');
    });

    it('names a page under a sidebar item by both, and an Administration page by its own name', () => {
        const wrapper = makeWrapper({
            visits: { ...VISITS, data: [{ ...VISIT, url: '/troopers/25' }, { ...VISIT, id: 2, url: '/settings/templates?type=ics_new_trooper&company=3' }, { ...VISIT, id: 3, url: '/no-such-page' }] },
        });

        expect(wrapper.get('[data-testid="visit-row-1"] [data-testid="visit-page"]').text()).toBe('Roster › Trooper');
        expect(wrapper.get('[data-testid="visit-row-2"] [data-testid="visit-page"]').text()).toBe('Templates');
        expect(wrapper.get('[data-testid="visit-row-2"] [data-testid="visit-url"]').text()).toBe('/settings/templates?type=ics_new_trooper&company=3');
        // A page the sidebar does not know shows as its address alone.
        expect(wrapper.get('[data-testid="visit-row-3"] [data-testid="visit-page"]').text()).toBe('/no-such-page');
        expect(wrapper.get('[data-testid="visit-row-3"] [data-testid="visit-url"]').text()).toBe('');
    });

    it('tags a view-as quietly and an act-as in red', () => {
        const wrapper = makeWrapper({
            visits: { ...VISITS, data: [{ ...VISIT, actingAs: 'SGT Vasquez.R' }, { ...VISIT, id: 2, viewingAs: '1/A/1-7' }] },
        });

        const acting = wrapper.get('[data-testid="visit-row-1"] [data-testid="acting-as"]');
        expect(acting.text()).toBe('Acting as SGT Vasquez.R');
        expect(acting.classes()).toContain('text-destructive');
        expect(wrapper.find('[data-testid="visit-row-1"] [data-testid="viewing-as"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="visit-row-2"] [data-testid="viewing-as"]').text()).toBe('Viewing as 1/A/1-7');
    });

    it('states how long visits are kept', () => {
        expect(makeWrapper().get('[data-testid="retention"]').text()).toContain('Kept for 30 days');
    });

    it('says who opened nothing in the span, and that older visits are gone', () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-12-07T12:00:00Z'));
        const empty = makeWrapper({ visits: { ...VISITS, data: [], total: 0 }, filters: { user_id: 10, date_from: '2026-12-01' } }).get('[data-testid="activity-empty"]');

        expect(empty.text()).toContain('Hale.S opened no pages in the last 7 days');
        expect(empty.text()).toContain('Visits older than 30 days are gone.');
        expect(makeWrapper({ visits: { ...VISITS, data: [], total: 0 } }).get('[data-testid="activity-empty"]').text()).toContain('No pages were opened');
    });

    it('applies a user at once, and dates picked in the fold at once, with a GET to the activity-log route', async () => {
        const wrapper = makeWrapper({}, { attachTo: document.body });

        await wrapper.get('[data-testid="filter-user_id"]').trigger('click');
        await nextTick();
        document.body.querySelector('[data-testid="user-filter-popover"] [data-option="10"]').click();
        await nextTick();
        expect(getSpy).toHaveBeenLastCalledWith('/settings/activity-log', { user_id: 10, date_from: '', date_to: '' }, expect.objectContaining({ preserveState: true }));
        await wrapper.get('[data-testid="span-chip"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();
        document.body.querySelector('[data-testid="span-dates"]').click();
        await flushPromises();
        expect(wrapper.get('[data-testid="dates-fold"]').attributes('style') ?? '').not.toContain('display: none');
        await wrapper.get('[data-testid="filter-date_from"]').setValue('2026-10-01');
        await wrapper.get('[data-testid="filter-date_to"]').setValue('2026-10-28');
        // The props are not reloaded here, so the chip still names what the list shows: the applied dates.
        expect(wrapper.get('[data-testid="span-chip"]').text()).toBe('Any time');
        expect(wrapper.find('[data-testid="apply-filters"]').exists()).toBe(false);

        expect(getSpy).toHaveBeenLastCalledWith(
            '/settings/activity-log',
            { user_id: 10, date_from: '2026-10-01', date_to: '2026-10-28' },
            expect.objectContaining({ preserveState: true }),
        );
        wrapper.unmount();
    });

    it('names the span on its chip, and a span sets From that many days back and applies', async () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-12-07T12:00:00Z'));

        expect(makeWrapper().get('[data-testid="span-chip"]').text()).toBe('Any time');
        expect(makeWrapper({ filters: { date_from: '2026-12-01' } }).get('[data-testid="span-chip"]').text()).toBe('Last 7 days');
        expect(makeWrapper({ filters: { date_from: '2026-11-01', date_to: '2026-11-20' } }).get('[data-testid="span-chip"]').text()).toBe('01NOV26 – 20NOV26');

        const wrapper = makeWrapper({ filters: { user_id: 10 } }, { attachTo: document.body });
        await wrapper.get('[data-testid="span-chip"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();
        document.body.querySelector('[data-testid="span-30"]').click();
        await flushPromises();
        wrapper.unmount();

        expect(getSpy).toHaveBeenLastCalledWith('/settings/activity-log', { user_id: 10, date_from: '2026-11-08', date_to: '' }, expect.objectContaining({ preserveState: true }));
    });

    it('opens with the filters it was given; the chips reset themselves (Anyone, Any time), so there is no Clear', async () => {
        const wrapper = makeWrapper({ filters: { user_id: 10, date_from: '2026-10-01', date_to: '2026-10-28' } });

        expect(wrapper.get('[data-testid="filter-user_id"]').attributes('data-value')).toBe('10');
        expect(wrapper.find('[data-testid="clear-filters"]').exists()).toBe(false);
    });

    it('pages through the server with the applied filters, and hides the pager on one page', async () => {
        expect(makeWrapper().find('[data-slot="pagination"]').exists()).toBe(false);

        const wrapper = makeWrapper({ visits: { ...VISITS, total: 120, last_page: 3 }, filters: { user_id: 10, date_from: null } });
        expect(wrapper.get('[data-testid="page-range"]').text()).toBe('1–50 of 120');
        await wrapper.get('[data-testid="page-next"]').trigger('click');

        expect(getSpy).toHaveBeenLastCalledWith('/settings/activity-log', { user_id: 10, page: 2 }, expect.objectContaining({ preserveState: true }));
    });
});
