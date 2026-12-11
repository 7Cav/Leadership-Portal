import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import Home from '../Home.vue';

// Why enrichment produced nothing this login (Story 1.7); null when enrichment succeeded or never
// ran degraded. Identity, rank, provenance and Sign out moved to the app shell in Story 1.15 and
// are covered by Layouts/__tests__/AppLayout.spec.js.
let mockProfileUnavailable = null;
const reload = vi.fn();

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    // `<Head>` needs a real Inertia app instance; this unit test does not stand one up.
    Head: { template: '<head></head>' },
    router: { reload: (...args) => reload(...args) },
    usePage: () => ({
        props: { auth: { user: { username: 'Hale.S' }, profile: null, profileUnavailable: mockProfileUnavailable } },
    }),
}));

// The week HomeController sends for Thu 08OCT26: it opened Sat 03OCT26 00:00Z and its report is
// due Sat 10OCT26 23:59Z (HomeWeekTest pins the server side).
const WEEK = { start: '2026-10-03T00:00:00+00:00', reportDue: '2026-10-10T23:59:00+00:00' };

describe('Home page', () => {
    const factory = (profileUnavailable = null) => {
        mockProfileUnavailable = profileUnavailable;

        return mount(Home, { props: { week: WEEK } });
    };

    beforeEach(() => {
        mockProfileUnavailable = null;
        reload.mockReset();
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-10-08T16:20:30Z'));
    });

    afterEach(() => vi.useRealTimers());

    it("lists this week's events, one box per game, and none without a game (moved from the roll call)", () => {
        const events = [
            { state: 'listed', game: 'Hell Let Loose', items: [{ name: 'HLL | Sunday Op', start: '2026-10-04T19:00:00Z', url: 'https://7cav.us/events/1/' }], readAt: null, lastReadFailed: false },
            { state: 'listed', game: 'Squad', items: [], readAt: null, lastReadFailed: false },
        ];
        const boxes = mount(Home, { props: { week: WEEK, events } }).findAll('[data-testid="week-events"]');

        expect(boxes).toHaveLength(2);
        expect(boxes[0].text()).toContain('Hell Let Loose events this week');
        expect(boxes[0].text()).toContain('HLL | Sunday Op');
        expect(boxes[1].text()).toContain('No Squad events on the 7Cav calendar this week.');
        expect(factory().find('[data-testid="home-week-events"]').exists()).toBe(false);
    });

    it('says once above the boxes, not in each, that the calendar could not be read at the last try', () => {
        const kept = { readAt: '2026-12-08T18:50:00Z', lastReadFailed: true };
        const events = [
            { state: 'listed', game: 'Hell Let Loose', items: [], ...kept },
            { state: 'listed', game: 'Squad', items: [], ...kept },
        ];
        const wrapper = mount(Home, { props: { week: WEEK, events } });

        expect(wrapper.findAll('[data-testid="home-week-events-stale"]')).toHaveLength(1);
        expect(wrapper.get('[data-testid="home-week-events-stale"]').text()).toMatch(/^The 7Cav calendar could not be read at the last try\. Events are listed as read 08DEC26 18\s50Z\.$/);
        expect(wrapper.find('[data-testid="week-events-stale"]').exists()).toBe(false);
    });

    it('says the figures include demo weeks while demo history is held, and not otherwise', () => {
        expect(mount(Home, { props: { week: WEEK, demoHistory: true } }).get('[data-testid="demo-history-notice"]').text()).toContain('These figures include demo weeks');
        expect(mount(Home, { props: { week: WEEK } }).find('[data-testid="demo-history-notice"]').exists()).toBe(false);
    });

    describe('week bar (real dates, no mock data)', () => {
        it('titles the page "This week" with its dates as the briefing gives them, and names the week in the week bar', () => {
            const wrapper = factory();

            expect(wrapper.find('h1').text()).toBe('This week');
            expect(wrapper.get('[data-testid="home-week"]').text()).toBe('Sat 3 Oct – Fri 9 Oct 2026');
            expect(wrapper.get('#week-title').text()).toBe('Week Ending 09OCT26 (03OCT26 to 09OCT26)');
        });

        it('lays out Saturday to Friday plus the Saturday the report is due', () => {
            const days = factory().findAll('ol[aria-label="Days of the week"] li');

            expect(days.map((day) => day.find('span').text())).toEqual(['Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']);
            expect(days[7].text()).toContain('10');
        });

        it('marks today, and only today', () => {
            const wrapper = factory();
            const todays = wrapper.findAll('ol[aria-label="Days of the week"] [aria-current="date"]');

            expect(todays).toHaveLength(1);
            expect(todays[0].text()).toContain('Thu');
            expect(wrapper.find('[data-testid="week-bar"]').text()).toContain('Today');
        });

        it('says how far off the report deadline is in whole days, in UTC', () => {
            const wrapper = factory();

            expect(wrapper.text()).toContain('Report due Sat 10OCT26 23\u200A59Z');
            expect(wrapper.find('[data-testid="countdown"]').text()).toBe('in 2 days');
        });

        it('keeps the time left current, in hours on the last day', async () => {
            const wrapper = factory();

            await vi.advanceTimersByTimeAsync(12 * 60 * 60 * 1000);
            expect(wrapper.find('[data-testid="countdown"]').text()).toBe('in 1 day');

            await vi.advanceTimersByTimeAsync(24 * 60 * 60 * 1000);
            expect(wrapper.find('[data-testid="countdown"]').text()).toBe('in 19 hours');
        });

        it('says the deadline has passed, never a negative time', () => {
            vi.setSystemTime(new Date('2026-10-11T00:00:30Z'));

            expect(factory().find('[data-testid="countdown"]').text()).toBe('Deadline passed');
        });

        it('fetches the next cycle once when the deadline passes in an open tab', async () => {
            vi.setSystemTime(new Date('2026-10-10T23:58:00Z'));
            factory();

            await vi.advanceTimersByTimeAsync(30_000);
            expect(reload).not.toHaveBeenCalled();

            await vi.advanceTimersByTimeAsync(90_000);
            expect(reload).toHaveBeenCalledTimes(1);
            // Every prop is that week's: the steps, worklist, KPIs and units come with it, not the week bar alone.
            expect(reload.mock.calls[0][0]).not.toHaveProperty('only');
        });
    });

    describe('weekly-cycle areas without data yet', () => {
        it('renders the step lanes, worklist, section progress and KPIs as empty states', () => {
            const text = factory().text();

            expect(text).toContain('Step tracking starts with roll calls');
            expect(text).toContain('Needs you');
            expect(text).toContain('No sections reporting yet');
            expect(text).toContain('No units in your scope yet');
        });

        it('shows no invented figures: the only numbers on the page are dates and the countdown', () => {
            const wrapper = factory();
            const emptyStates = wrapper.findAll('[data-slot="empty-state"]');

            expect(emptyStates).toHaveLength(5);
            for (const state of emptyStates) {
                expect(state.text()).not.toMatch(/\d/);
            }
        });

        it('keeps the section-progress columns so the empty table reads as the real one will', () => {
            const headers = factory().findAll('th').map((th) => th.text());

            expect(headers).toEqual(['Unit', 'Roll call posted', 'Roll call signed', 'SP held', 'Attendance marked', 'Report sent']);
        });
    });

    // Story 1.7: a Cav outage must never look like silence (AD-20/NFR8).
    describe('KPI tiles (Story 5.9)', () => {
        const kpis = {
            current: { strength: 7, rc: { numerator: 9, denominator: 12 }, sp: { numerator: 0, denominator: 0 }, atRisk: 1, onLoa: 0, makeups: 2 },
            history: [{ week: '2026-09-26', kpis: null }],
            roster: { source: 'milpac', syncedAt: null, state: 'never' },
        };

        it('renders the tiles and worklist instead of the empty states when the viewer has a scope', () => {
            const attention = { items: [], totals: { holding: 0, atRisk: 0 } };
            const units = [{ id: 1, designation: '1/A/1-7', name: '1st Platoon', type: 'platoon', status: 'sent', holding: false, live: false, coverage: null, href: '/reports/1/2026-10-03', kpis: { strength: 7, rc: { numerator: 9, denominator: 12 }, sp: { numerator: 0, denominator: 0 }, atRisk: 1, onLoa: 0, makeups: 2 } }];
            const wrapper = mount(Home, { props: { week: WEEK, kpis, attention, units, steps: [] } });

            expect(wrapper.find('[data-testid="kpi-tiles"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="all-clear"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="subordinate-units"] [data-unit]').exists()).toBe(true);
            expect(wrapper.text()).not.toContain('No units in your scope yet');
        });
    });

    describe('the briefing (Story 10.15)', () => {
        const step = (id, report) => ({ id, designation: `${id}/1/A/1-7`, name: `Section ${id}`, platoon: '1/A/1-7', strength: 5, postedAt: null, signed: 0, due: 5, onLoa: 0, excused: 0, held: false, marked: 0, report, sentAt: null, links: {} });
        const section = { id: 5, designation: '2/1/A/1-7', name: '2nd Section', type: 'section', status: 'draft', holding: false, live: true, coverage: null, href: '/reports/5/2026-10-03', kpis: null };
        const platoon = { ...section, id: 3, designation: '1/A/1-7', name: '1st Platoon', type: 'platoon' };

        it('says in one sentence how many section reports are still open, and in how many days they are due', () => {
            const steps = [step(1, 'sent'), step(2, 'draft'), step(3, 'not_started')];
            const status = mount(Home, { props: { week: WEEK, steps, units: [platoon] } }).get('[data-testid="home-status"]');

            expect(status.text()).toBe("This week's report is holding: 2 of 3 section reports are still open. They are due Sat 10OCT26 23\u200A59Z, in 2 days.");
            expect(status.get('strong').text()).toBe('holding');
        });

        it('names the unit in scope in words when there is one', () => {
            const steps = [step(1, 'sent'), step(2, 'draft')];
            const status = (unitName) => mount(Home, { props: { week: WEEK, steps, units: [platoon], unitName } }).get('[data-testid="home-status"]').text();

            expect(status('Alpha Company')).toMatch(/^Alpha Company's report is holding: 1 of 2 section reports are still open\./);
            expect(status('Headquarters')).toMatch(/^Headquarters' report is holding/);
        });

        it("speaks to a section leader about their own report", () => {
            const status = (report) => mount(Home, { props: { week: WEEK, steps: [step(5, report)], units: [section] } }).get('[data-testid="home-status"]').text();

            expect(status('draft')).toMatch(/^Your report is a draft\. It is due /);
            expect(status('not_started')).toMatch(/^Your report is not started\. It is due /);
            expect(status('sent')).toMatch(/^Your report is sent\. It is due /);
        });

        it('does not speak to a platoon leader of a one-section platoon as that section\'s leader (review findings)', () => {
            const status = mount(Home, { props: { week: WEEK, steps: [step(5, 'draft')], units: [section], ownSection: false } }).get('[data-testid="home-status"]').text();

            expect(status).not.toMatch(/^Your report/);
        });

        it('says when every section report is sent, and when there is none this week', () => {
            expect(mount(Home, { props: { week: WEEK, steps: [step(1, 'sent'), step(2, 'sent')], units: [platoon] } }).get('[data-testid="home-status"]').text()).toMatch(/^All 2 section reports are sent\./);
            expect(factory().get('[data-testid="home-status"]').text()).toMatch(/^No section reports this week yet\. Reports are due /);
        });

        it('folds the week step by step for a leader above a section, and opens it for a section leader', async () => {
            const above = mount(Home, { props: { week: WEEK, units: [platoon, { ...platoon, id: 4 }] } });
            const toggle = above.get('[data-testid="week-steps-toggle"]');

            expect(toggle.attributes('aria-expanded')).toBe('false');
            expect(above.get('#week-steps-panel').attributes('style')).toContain('display: none');
            await toggle.trigger('click');
            expect(toggle.attributes('aria-expanded')).toBe('true');
            expect(above.get('#week-steps-panel').attributes('style') ?? '').not.toContain('display: none');

            const own = mount(Home, { props: { week: WEEK, units: [section] } });
            expect(own.get('[data-testid="week-steps-toggle"]').attributes('aria-expanded')).toBe('true');
        });

        it('shows the page warnings one at a time, the most urgent first, the rest folded', () => {
            const staffReport = { week: '2026-10-03', due: '2026-10-10T23:59:00+00:00', href: '/staff-report/7/2026-10-03' };
            mockProfileUnavailable = 'unreachable';
            const wrapper = mount(Home, { props: { week: WEEK, staffReport, sectionsWithoutSlot: [{ id: 9, designation: '3/1/A/1-7' }] } });

            expect(wrapper.findAll('[data-slot="notice-stack"]')).toHaveLength(1);
            expect(wrapper.find('[data-testid="missing-slots-banner"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="degraded-notice"]').exists()).toBe(false);
            expect(wrapper.get('[data-testid="notice-stack-more"]').text()).toBe('2 more');
        });

        it('leaves out the identities warning for a game marked by hand, as before', () => {
            const wrapper = mount(Home, { props: { week: WEEK, missingIdentities: [{ game: 'Battlefield 6', count: 2, automatic: false, troopers: [] }] } });

            expect(wrapper.find('[data-slot="notice-stack"]').exists()).toBe(false);
        });
    });

    describe('staff report', () => {
        it('reminds a platoon or company HQ staff member of their unsent staff report, with a link to it', () => {
            const staffReport = { week: '2026-10-03', due: '2026-10-10T23:59:00+00:00', href: '/staff-report/7/2026-10-03' };
            const notice = mount(Home, { props: { week: WEEK, staffReport } }).find('[data-testid="home-staff-report"]');

            expect(notice.text()).toContain('Your staff report for the week ending 09OCT26 (03OCT26 to 09OCT26) is not sent yet. It is due 10OCT26 23\u200A59Z.');
            expect(notice.find('[data-testid="home-staff-report-link"]').attributes('href')).toBe('/staff-report/7/2026-10-03');
        });

        it('shows nothing when there is no staff report to send', () => {
            expect(factory().find('[data-testid="home-staff-report"]').exists()).toBe(false);
        });
    });

    describe('degraded roster enrichment', () => {
        it('shows no warning when enrichment succeeded or never ran degraded (AC #2)', () => {
            expect(factory(null).find('[role="alert"]').exists()).toBe(false);
        });

        it('shows no warning for a trooper who simply holds no milpac', () => {
            expect(factory('not_on_roster').find('[role="alert"]').exists()).toBe(false);
        });

        it('warns when the Cav roster is unavailable, without a dismiss control (AC #2)', () => {
            const banner = factory('unreachable').find('[role="alert"]');

            expect(banner.exists()).toBe(true);
            expect(banner.text().toLowerCase()).toContain('roster');
            expect(banner.find('button').exists()).toBe(false);
        });

        it.each(['record_unusable', 'http_error', 'malformed', 'missing_credential', 'link_failed', 'unexpected'])(
            'warns for every fault reason the server can report (%s)',
            (reason) => {
                expect(factory(reason).find('[role="alert"]').exists()).toBe(true);
            },
        );
    });

    it('shows the guidon of the unit in scope in the header, named, and nothing without one', () => {
        const withGuidon = mount(Home, { props: { week: WEEK, guidon: { format: 'diagonal', primary: '#f47a20', secondary: '#ffffff', topLeft: 'ACD', bottomRight: 'B', topAlign: 'left', bottomAlign: 'left', large: '7' }, guidonUnit: 'B/ACD' } });
        const flag = withGuidon.find('[data-testid="guidon"]');

        expect(flag.attributes('alt')).toBe('Guidon of B/ACD');
        expect(flag.attributes('height')).toBe('28');
        expect(withGuidon.find('h1 [data-testid="guidon"]').exists()).toBe(true);
        expect(decodeURIComponent(flag.attributes('src'))).toContain('data-text="ACD"');
        expect(mount(Home, { props: { week: WEEK } }).find('[data-testid="guidon"]').exists()).toBe(false);
    });
});
