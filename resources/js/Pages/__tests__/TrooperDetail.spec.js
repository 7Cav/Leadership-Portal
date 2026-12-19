import { afterEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import TrooperDetail from '../TrooperDetail.vue';
import { Badge } from '@/components/ui/badge';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { pageTrail } from '@/composables/usePageTrail';

// Stories 6.3 to 6.7, rebuilt in 10.10 as the record console: the page draws what the server shaped; it decides nothing
// about who may look.

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    // `<Head>` needs a real Inertia app instance; this unit test does not stand one up.
    Head: { template: '<head></head>' },
    usePage: () => ({ props: { forum: { baseUrl: 'https://7cav.us' } } }),
}));

const trooper = (overrides = {}) => ({
    id: 7,
    cavId: 4374,
    displayName: 'SPC Milkovic.D',
    username: 'Milkovic.D',
    rank: 'Specialist',
    rankShort: 'SPC',
    billet: 'Assistant Section Leader',
    mos: '11B',
    status: 'combat',
    departed: false,
    tis: '2025-01-14',
    tisMonths: 20,
    tig: '2026-04-08',
    tigMonths: 6,
    section: { id: 3, name: 'Nightriders', callsign: '1/1/E/2-7' },
    milpacUrl: 'https://7cav.us/rosters/profile/4374/',
    pmTo: 'Milkovic.D',
    discordId: '100000000000000001',
    ...overrides,
});

const courses = (overrides = {}) => ({
    groups: [
        { status: 'qualified', label: 'Qualified', courses: [{ code: 'BCT', name: 'Basic Combat Training', awardedAt: '2025-02-02' }, { code: 'NCOA-1', name: 'NCOA Phase I', awardedAt: null }] },
        { status: 'in_progress', label: 'In progress', courses: [{ code: 'NCOA-2', name: 'NCOA Phase II', awardedAt: null }] },
        { status: 'required', label: 'Required', courses: [{ code: 'ODS', name: 'Officer Development School', awardedAt: null }] },
    ],
    qualified: 2,
    total: 4,
    ...overrides,
});

const awards = (items = [], available = true) => ({ available, items });

const timeline = (entries = [], legend = []) => ({ entries, legend });

const sync = (overrides = {}) => ({ source: 'milpac', lastSuccessAt: '2026-10-08T09:30:00+00:00', stale: false, lastAttempt: null, ...overrides });

// A fact's value in the facts strip.
const fact = (wrapper, id) => wrapper.get(`[data-testid="${id}"] [data-slot="figure-value"]`).text();

// The More menu drawn in place, so its links can be read (Story 10.10 story match).
const inPlace = { template: '<div><slot /></div>' };
const page = (props = {}) =>
    mount(TrooperDetail, {
        props: { trooper: trooper(), courses: courses(), awards: awards(), timeline: timeline(), actions: [], sync: sync(), ...props },
        global: { stubs: { RowMenu: { template: '<div data-testid="trooper-more"><slot /></div>' }, DropdownMenuItem: inPlace } },
    });

describe('TrooperDetail', () => {
    describe('ID block (6.3)', () => {
        it('shows the name, billet, section, profile id and a link to the Cav milpac', () => {
            const wrapper = page();

            expect(wrapper.get('h1').text()).toBe('SPC Milkovic.D');
            expect(wrapper.get('[data-testid="trooper-subtitle"]').text()).toContain('Assistant Section Leader');
            // The unit in words, the callsign in its hover (Story 10.10 story match).
            expect(wrapper.get('[data-testid="unit-words"]').text()).toContain('Nightriders');
            expect(wrapper.get('[data-testid="unit-words"]').attributes('title')).toBe('1/1/E/2-7 Nightriders');
            expect(fact(wrapper, 'milpac-id')).toBe('4374');
            expect(wrapper.get('[data-testid="milpac-link"]').attributes('href')).toBe('https://7cav.us/rosters/profile/4374/');
            expect(wrapper.get('[data-testid="milpac-link"]').attributes('rel')).toContain('noopener');
            expect(wrapper.get('[data-testid="milpac-link"]').text()).toContain('opens in a new tab');
        });

        it('shows rank, MOS, join date in forum convention and the status', () => {
            const wrapper = page();

            expect(fact(wrapper, 'rank')).toBe('Specialist');
            expect(fact(wrapper, 'mos')).toBe('11B');
            expect(wrapper.get('[data-testid="joined"]').text()).toBe('14JAN25');
            expect(wrapper.get('[data-testid="status"]').text()).toBe('Active');
        });

        it('shows time in service and in grade as years and months', () => {
            const wrapper = page();

            expect(fact(wrapper, 'tis')).toBe('1y 8m');
            expect(fact(wrapper, 'tig')).toBe('6m');
        });

        it.each([
            [0, 'Under a month'],
            [12, '1y'],
            [25, '2y 1m'],
            [null, 'Unknown'],
        ])('reads %s months as "%s"', (months, text) => {
            expect(fact(page({ trooper: trooper({ tisMonths: months }) }), 'tis')).toBe(text);
        });

        it('says explicitly when the trooper is not placed in a section, in the facts and in an info notice', () => {
            const wrapper = page({ trooper: trooper({ section: null }) });

            expect(wrapper.get('[data-testid="unmapped"]').text()).toBe('Not placed yet');
            expect(wrapper.get('[data-testid="not-placed-notice"]').text()).toContain('Nothing here needs you yet');
            expect(wrapper.get('[data-testid="trooper-subtitle"]').text()).not.toContain('Nightriders');
        });

        it('says so when there is no billet, MOS or join date, rather than leaving a gap', () => {
            const wrapper = page({ trooper: trooper({ billet: null, mos: null, tis: null, tisMonths: null }) });

            expect(wrapper.get('[data-testid="billet"]').text()).toBe('No billet on record');
            expect(fact(wrapper, 'mos')).toBe('None yet');
            expect(wrapper.find('[data-testid="joined"]').exists()).toBe(false);
        });

        it('shows a departed trooper as departed', () => {
            expect(page({ trooper: trooper({ status: 'inactive', departed: true }) }).get('[data-testid="status"]').text()).toBe('Departed');
        });

        it('shows a departed trooper as a neutral label with a sign-out icon, not an error, and says so once', () => {
            const statusLabel = (wrapper) => wrapper.findAllComponents(StatusLabel).find((label) => label.attributes('data-testid') === 'status');
            const gone = page({ trooper: trooper({ status: 'inactive', departed: true }) });
            const departed = statusLabel(gone);
            const serving = statusLabel(page());

            expect(departed.props('tone')).toBe('neutral');
            expect(departed.find('svg').exists()).toBe(true);
            // The icon marks departure, so a serving trooper's label has none.
            expect(serving.props('tone')).toBe('good');
            expect(serving.find('svg').exists()).toBe(false);
            expect(gone.get('[data-testid="departed-notice"]').text()).toContain('No longer on any Cav roster');
            expect(gone.find('[data-testid="not-placed-notice"]').exists()).toBe(false);
        });

        it('shows reserve and ELOA troopers by their roster status', () => {
            expect(page({ trooper: trooper({ status: 'reserve' }) }).get('[data-testid="status"]').text()).toBe('Reserve');
            expect(page({ trooper: trooper({ status: 'eloa' }) }).get('[data-testid="status"]').text()).toBe('ELOA');
        });
    });

    // Decided 2026-10-27: the new leadership sees the trooper's history from before a transfer.
    describe('attendance across transfers', () => {
        const history = () =>
            Array.from({ length: 20 }, (_, i) => {
                const date = new Date(Date.UTC(2026, 4, 23 + i * 7)).toISOString().slice(0, 10);
                const base = { week: date, section: { id: 3, label: '1/1/E/2-7' }, rollcall: null, status: null, source: null, held: false, loa: false };
                if (i === 17) return { ...base, section: { id: 9, label: '2/1/A/1-7' }, rollcall: 'will_attend', status: 'present', source: 'manual', held: true };
                if (i === 16) return { ...base, section: { id: 9, label: '2/1/A/1-7' }, loa: true };
                if (i < 5) return { ...base, section: null };

                return base;
            });

        it('puts the move in the service record and lists every week newest first with its section, rollcall, practice, source and LOA', () => {
            const wrapper = page({ transfers: [{ at: '2026-09-30T18:00:00Z', from: '2/1/A/1-7', to: '1/1/E/2-7' }], attendance: history() });
            const rows = wrapper.findAll('[data-testid="attendance-week"]');

            expect(wrapper.get('li[data-testid="event-transfer"] [data-testid="event-title"]').text()).toBe('Moved from 2/1/A/1-7 to 1/1/E/2-7, 30SEP26');
            expect(wrapper.get('[data-testid="legend-transfer"]').text()).toBe('Transfer');
            expect(rows[2].text()).toContain('Manual, section leader');
            expect(rows).toHaveLength(20);
            expect(rows[0].text()).toContain('03OCT26');
            expect(rows[2].text()).toContain('19SEP26');
            // A week at another unit names it; their own weeks need no label (Story 10.10 story match).
            expect(rows[2].get('[data-testid="attendance-section"]').text()).toBe('2/1/A/1-7');
            expect(rows[0].find('[data-testid="attendance-section"]').exists()).toBe(false);
            expect(rows[2].text()).toContain('Signed');
            expect(rows[2].text()).toContain('Attended');
            expect(rows[3].text()).toContain('On LOA');
            expect(rows[19].text()).toContain('No section that week');
        });

        it('shows weeks before the join date as not in the unit yet, with no section (#623)', () => {
            const rows = page({ trooper: trooper({ tis: '2026-09-01' }), attendance: history() }).findAll('[data-testid="attendance-week"]');

            // 22AUG26 to 28AUG26 ends before the join date; 29AUG26 to 04SEP26 holds it.
            expect(rows[6].text()).toContain('Not in the unit yet');
            expect(rows[5].text()).not.toContain('Not in the unit yet');
        });

        it('shows the weeks from a departure on as left the Cav, keeping what was recorded in the week they left (#623)', () => {
            const rows = page({ trooper: trooper({ departed: true, departedAt: '2026-09-24' }), attendance: history() }).findAll('[data-testid="attendance-week"]');

            expect(rows[0].text()).toContain('Left the Cav');
            expect(rows[1].text()).toContain('Left the Cav');
            expect(rows[2].text()).toContain('Signed');
        });

        it('labels the field Unit and names it in words, the section then its platoon (#622, Story 10.10 story match)', () => {
            const placed = page({ trooper: trooper({ section: { id: 3, type: 'section', name: '2nd Section', callsign: '2/1/A/1-7' }, unitPath: ['2nd Section', '1st Platoon', 'Alpha Company'] }) });
            expect(placed.get('[data-testid="section-term"]').text()).toBe('Unit');
            expect(placed.get('[data-testid="section"] dd').text()).toBe('2nd Section, 1st Platoon');
            expect(placed.get('[data-testid="unit-words"]').text()).toContain('2nd Section, 1st Platoon, Alpha Company');
            expect(page({ trooper: trooper({ section: { id: 4, type: 'company', name: 'ELOA', callsign: 'ELOA' } }) }).get('[data-testid="section-term"]').text()).toBe('Unit');
        });

        it('leaves the transfers out for a trooper who never moved, and says so with no weeks yet', () => {
            expect(page({ attendance: history() }).find('[data-testid="event-transfer"]').exists()).toBe(false);
            expect(page().get('[data-testid="attendance-empty"]').text()).toBe('No weeks yet: not placed in a section.');
        });

        it('draws the 20 split weeks with the current one outlined, and the legend (10.10)', () => {
            const wrapper = page({ attendance: history() });
            const cells = wrapper.findAll('[data-testid="attendance-strip"] > span');

            expect(cells).toHaveLength(20);
            expect(cells[19].classes()).toContain('outline-primary');
            expect(wrapper.find('#roster-legend').exists()).toBe(true);
        });
    });

    describe('page structure', () => {
        it('puts attendance and the service record in the main column, courses and awards in the right rail', () => {
            const wrapper = page({ attendance: [{ week: '2026-10-26', section: null, rollcall: null, status: null, source: null, held: false, loa: false }] });
            const rail = wrapper.get('[data-testid="column-profile"]');
            const record = wrapper.get('[data-testid="column-record"]');

            expect(wrapper.get('[data-testid="trooper-columns"]').classes()).toContain('lg:grid-cols-[minmax(0,1fr)_340px]');
            for (const id of ['courses-panel', 'awards-panel']) expect(rail.find(`[data-testid="${id}"]`).exists()).toBe(true);
            for (const id of ['attendance-panel', 'timeline-panel']) expect(record.find(`[data-testid="${id}"]`).exists()).toBe(true);
            expect(wrapper.find('[data-testid="id-block"]').exists()).toBe(true);
        });

        it('names the person once, in the h1', () => {
            expect(page().findAll('h1')).toHaveLength(1);
        });

        it('links back to the roster of the trooper\'s section, or to the roster when unplaced, and names the unit in the shell breadcrumb', () => {
            expect(page().get('[data-testid="back-to-roster"]').attributes('href')).toBe('/roster/3');
            expect(page().get('[data-testid="back-to-roster"]').text()).toContain('Back to roster');
            expect(page({ trooper: trooper({ section: null }) }).get('[data-testid="back-to-roster"]').attributes('href')).toBe('/roster');
            page();
            expect(pageTrail.value).toEqual([{ label: 'Nightriders', href: '/roster/3' }]);
            page({ trooper: trooper({ section: null }) });
            expect(pageTrail.value).toEqual([{ label: 'Unplaced', href: '/roster' }]);
            expect(page().find('nav[aria-label="Breadcrumb"]').exists()).toBe(false);
        });

        it('leaves the link out on a trooper\'s own page opened outside their scope, whose roster they cannot open', () => {
            expect(page({ ownPage: true }).find('[data-testid="back-to-roster"]').exists()).toBe(false);
        });

        it('opens the Cav milpac as "7cav.us"', () => {
            expect(page().get('[data-testid="milpac-link"]').text()).toContain('7cav.us');
        });

        it('shows the leave ahead and an at-risk notice above Attendance, naming the missed weeks, with no figure tiles (10.10 story match)', () => {
            const kpis = { rc: [3, 4], sp: [2, 4], missed: 2, atRisk: true, onLoa: false, missedWeeks: ['2026-09-19', '2026-09-26'], makeupOwedWeeks: ['2026-09-26'] };
            const wrapper = page({ kpis, leaveFrom: '2026-10-12', attendance: [{ week: '2026-10-03', section: { id: 3, label: '1/1/E/2-7' }, rollcall: null, status: null, source: null, held: false, loa: false }] });

            expect(wrapper.find('[data-testid="attendance-kpis"]').exists()).toBe(false);
            const notice = wrapper.get('[data-testid="at-risk-notice"]');
            expect(notice.text()).toContain('At risk: missed 2 of the last 4 practices');
            expect(notice.text()).toContain('19SEP26 and 26SEP26.');
            expect(notice.text()).toContain('A make-up was requested for 26SEP26 and is not done yet.');
            const column = wrapper.get('[data-testid="column-record"]').element;
            expect(column.contains(notice.element)).toBe(true);
            expect(notice.element.compareDocumentPosition(wrapper.get('[data-testid="attendance-panel"]').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
            expect(wrapper.get('[data-testid="leave-from"]').text()).toBe('Leave from 12OCT26');
            expect(page().find('[data-testid="at-risk-notice"]').exists()).toBe(false);
        });
        it('shows a line HQ staff member\'s staff reports and each week\'s sent and met, as the roster Sheet did (10.10 review findings)', () => {
            const hqWeek = (week) => ({ week, section: { id: 7, label: '1/A/1-7' }, rollcall: null, status: null, source: null, held: false, loa: false });
            const attendance = [hqWeek('2026-09-19'), hqWeek('2026-09-26'), hqWeek('2026-10-03')];
            const staff = {
                weeks: [
                    ...Array.from({ length: 17 }, () => null),
                    { state: 'met', sent: true, hq: '1/A/1-7', report: null },
                    { state: 'notSent', sent: false, hq: '1/A/1-7', report: null },
                    { state: 'open', sent: false, hq: '1/A/1-7', report: null },
                ],
                reports: { met: 1, due: 2, weeks: 4 },
            };
            const wrapper = page({ staff, attendance });

            const figure = wrapper.get('[data-testid="staff-reports"]');
            expect(figure.text()).toContain('Staff reports, last 4 weeks');
            expect(figure.text()).toContain('1 of 2');
            expect(wrapper.get('[data-testid="staff-reports-note"]').classes()).toContain('text-warning');

            const rows = wrapper.findAll('[data-testid="attendance-week"]');
            expect(rows[0].get('[data-testid="trooper-staff-sent"]').text()).toContain('Not sent yet');
            expect(rows[1].get('[data-testid="trooper-staff-sent"]').text()).toContain('Not sent');
            expect(rows[1].get('[data-testid="trooper-staff-met"]').text()).toContain('Not met, no report sent');
            expect(rows[2].get('[data-testid="trooper-staff-sent"]').text()).toContain('Staff report, 1/A/1-7');
            expect(rows[2].get('[data-testid="trooper-staff-met"]').text()).toContain('Met the rule');
            expect(wrapper.get('[data-testid="attendance-history"]').text()).toContain('Roll call or staff report');
        });

        it('shows no staff reports for someone never on a line HQ', () => {
            const wrapper = page({ attendance: [{ week: '2026-10-03', section: { id: 3, label: '1/1/E/2-7' }, rollcall: null, status: null, source: null, held: false, loa: false }] });

            expect(wrapper.find('[data-testid="staff-reports"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="trooper-staff-sent"]').exists()).toBe(false);
        });
    });

    describe('source and freshness (AD-20)', () => {
        afterEach(() => vi.useRealTimers());

        it('names the source and the last successful sync in forum convention, with how long ago it was', () => {
            vi.setSystemTime(new Date('2026-10-08T10:15:00Z'));
            const wrapper = page();

            expect(wrapper.get('[data-testid="source-line"]').text()).toContain('milpac');
            expect(wrapper.get('[data-testid="last-synced"]').text()).toBe('08OCT26 09\u200A30Z (45 min ago)');
            expect(wrapper.find('[data-testid="stale-notice"]').exists()).toBe(false);
        });

        it('says the record is the last good copy when a later sync failed', () => {
            const wrapper = page({ sync: sync({ stale: true, lastAttempt: { status: 'failure', at: '2026-10-08T11:00:00+00:00' } }) });

            expect(wrapper.get('[data-testid="stale-notice"]').text()).toContain('failed on 08OCT26 11\u200A00Z');
            expect(wrapper.get('[data-testid="stale-notice"]').text()).toContain('last successful sync');
        });

        it('says a partial run was only partly applied', () => {
            const wrapper = page({ sync: sync({ stale: true, lastAttempt: { status: 'partial', at: '2026-10-08T11:00:00+00:00' } }) });

            expect(wrapper.get('[data-testid="stale-notice"]').text()).toContain('only partly applied');
        });

        it('says the sync is overdue when the last good copy is too old and nothing failed', () => {
            const wrapper = page({ sync: sync({ stale: true, lastAttempt: null }) });

            expect(wrapper.get('[data-testid="stale-notice"]').text()).toContain('has not synced recently');
            expect(wrapper.get('[data-testid="stale-notice"]').text()).not.toContain('failed');
        });

        it('says never synced, with a warning, when no sync has succeeded', () => {
            const wrapper = page({ sync: sync({ lastSuccessAt: null }) });

            expect(wrapper.get('[data-testid="source-line"]').text()).toContain('never synced');
            expect(wrapper.get('[data-testid="stale-notice"]').text()).toContain('No Cav roster sync has succeeded yet');
        });
    });

    describe('courses and qualifications (6.4)', () => {
        it('lists the groups in order, with each course by name and code', () => {
            const wrapper = page();
            const groups = wrapper.findAll('section[data-testid^="group-"]');

            expect(groups.map((group) => group.attributes('data-testid'))).toEqual(['group-qualified', 'group-in_progress', 'group-required']);
            expect(groups[0].text()).toContain('Basic Combat Training');
            expect(groups[2].text()).toContain('Officer Development School');
        });

        it('shows the award date of a qualified course in forum convention, and none when absent', () => {
            const wrapper = page();
            const rows = wrapper.get('[data-testid="group-qualified"]').findAll('[data-testid="course"]');

            expect(rows[0].get('[data-testid="awarded"]').text()).toBe('02FEB25');
            expect(rows[1].find('[data-testid="awarded"]').exists()).toBe(false);
        });

        it('shows how many courses are qualified out of those on record, not painted as a warning', () => {
            const count = page().get('[data-testid="courses-count"]');

            expect(count.text()).toBe('2 of 4 qualified');
            expect(count.classes().join(' ')).not.toContain('warning');
        });

        it('shows the code of a course with no award date in its place, and a readiness mark per course', () => {
            const rows = page().get('[data-testid="group-required"]').findAll('[data-testid="course"]');

            expect(rows[0].text()).toContain('ODS');
            expect(page().get('[data-testid="courses-panel"] h2').text()).toBe('Courses');
        });

        it('suppresses a group that has nothing in it', () => {
            const wrapper = page({ courses: courses({ groups: [courses().groups[0]], total: 2 }) });

            expect(wrapper.find('[data-testid="group-in_progress"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="group-required"]').exists()).toBe(false);
        });

        it('shows an explicit empty state, not a blank panel, when there are no courses', () => {
            const wrapper = page({ courses: courses({ groups: [], qualified: 0, total: 0 }) });

            expect(wrapper.get('[data-testid="courses-empty"]').text()).toBe('No courses on record.');
            expect(wrapper.find('[data-testid="courses-count"]').exists()).toBe(false);
        });
    });

    it('has no controls that write: the record is read-only', () => {
        const wrapper = page();

        expect(wrapper.findAll('input, select, textarea, form')).toHaveLength(0);
        // The Discord link's "open in browser or app" chooser (#1228) is a menu button that writes nothing.
        expect(wrapper.findAll('button').filter((b) => !b.attributes('data-slot')?.includes('status') && b.attributes('data-testid') !== 'contact-discord-ask')).toHaveLength(0);
    });

    describe('awards (6.5)', () => {
        const earned = [
            { name: 'Army Achievement Medal', awardedAt: '2026-01-18', citation: 'Sustained SP attendance and mentoring.' },
            { name: 'Good Conduct Medal', awardedAt: null, citation: null },
        ];

        it('lists the earned awards with their dates and citations', () => {
            const wrapper = page({ awards: awards(earned) });
            const rows = wrapper.findAll('[data-testid="award"]');

            expect(rows).toHaveLength(2);
            expect(rows[0].text()).toContain('Army Achievement Medal');
            expect(rows[0].get('[data-testid="award-date"]').text()).toBe('18JAN26');
            expect(rows[0].get('[data-testid="award-citation"]').text()).toBe('Sustained SP attendance and mentoring.');
            expect(wrapper.find('[data-testid="awards-empty"]').exists()).toBe(false);
        });

        // The same award can be held more than once, with no date on either (repeat Good Conduct Medals).
        it('lists a repeated award once per time it was earned, without a duplicate-key warning', async () => {
            const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
            const repeat = { name: 'Good Conduct Medal', awardedAt: null, citation: null };
            const wrapper = page({ awards: awards([{ name: 'Army Achievement Medal', awardedAt: '2026-01-18', citation: null }]) });
            // Vue checks keys when it patches a list, so update it rather than only mounting.
            await wrapper.setProps({ awards: awards([repeat, { ...repeat }]) });

            expect(wrapper.findAll('[data-testid="award"]')).toHaveLength(2);
            expect(warn.mock.calls.flat().join(' ')).not.toContain('Duplicate keys');
            warn.mockRestore();
        });

        it('leaves out the date and citation an award does not have', () => {
            const row = page({ awards: awards(earned) }).findAll('[data-testid="award"]')[1];

            expect(row.find('[data-testid="award-date"]').exists()).toBe(false);
            expect(row.find('[data-testid="award-citation"]').exists()).toBe(false);
        });

        it('says plainly when a source holds no awards for the trooper', () => {
            const wrapper = page();

            expect(wrapper.get('[data-testid="awards-empty"]').text()).toBe('No awards on record.');
            expect(wrapper.find('[data-testid="award"]').exists()).toBe(false);
        });

        it('says the awards are not synced, rather than none, when there is no source yet', () => {
            const wrapper = page({ awards: awards([], false) });

            expect(wrapper.find('[data-testid="awards-empty"]').exists()).toBe(false);
            expect(wrapper.get('[data-testid="awards-unavailable"]').text()).toContain('not synced from the Cav roster yet');
            expect(wrapper.get('[data-testid="awards-milpac-link"]').attributes('href')).toBe('https://7cav.us/rosters/profile/4374/');
        });

        it('says where the awards come from and never offers to change one', () => {
            const panel = page({ awards: awards(earned) }).get('[data-testid="awards-panel"]');

            expect(panel.text()).toContain('From the Cav roster');
            expect(panel.findAll('button, input, select, textarea, form, a[href]')).toHaveLength(0);
        });
    });

    describe('service record timeline (6.6)', () => {
        const entries = [
            { type: 'course', date: '2026-03-04', title: 'Squad Advanced Course', detail: 'SAC' },
            { type: 'promotion', date: '2025-11-22', title: 'Current rank: Specialist', detail: null },
        ];
        const legend = [
            { type: 'promotion', label: 'Rank' },
            { type: 'course', label: 'Course' },
        ];

        it('draws each event in the order it was given, with a forum-convention date', () => {
            const wrapper = page({ timeline: timeline(entries, legend) });
            const rows = wrapper.findAll('li[data-testid^="event-"]');

            expect(rows).toHaveLength(2);
            expect(rows[0].get('[data-testid="event-date"]').text()).toBe('04MAR26');
            expect(rows[0].get('[data-testid="event-title"]').text()).toBe('Squad Advanced Course');
            expect(rows[0].get('[data-testid="event-detail"]').text()).toBe('SAC');
            expect(rows[1].get('[data-testid="event-date"]').text()).toBe('22NOV25');
        });

        it('gives each event type its own colour, matching the legend', () => {
            const wrapper = page({ timeline: timeline(entries, legend) });

            expect(wrapper.get('li[data-testid="event-course"] span.rounded-full').classes()).toContain('bg-info');
            expect(wrapper.get('li[data-testid="event-promotion"] span.rounded-full').classes()).toContain('bg-primary');
            expect(wrapper.get('[data-testid="legend-course"] span').classes()).toContain('bg-info');
            expect(wrapper.get('[data-testid="legend-promotion"] span').classes()).toContain('bg-primary');
        });

        it('lists only the types present in the legend', () => {
            const wrapper = page({ timeline: timeline(entries, legend) });

            expect(wrapper.findAll('[data-testid="timeline-legend"] li')).toHaveLength(2);
            expect(wrapper.find('[data-testid="legend-award"]').exists()).toBe(false);
        });

        it('leaves out the detail line an event does not have', () => {
            const wrapper = page({ timeline: timeline(entries, legend) });

            expect(wrapper.get('li[data-testid="event-promotion"]').find('[data-testid="event-detail"]').exists()).toBe(false);
        });

        it('says plainly when there is nothing to show, with no legend', () => {
            const wrapper = page();

            expect(wrapper.get('[data-testid="timeline-empty"]').text()).toBe('No service record events on file.');
            expect(wrapper.find('[data-testid="timeline-legend"]').exists()).toBe(false);
        });

        it('labels each event with its type in words, since colour alone does not say', () => {
            const rows = page({ timeline: timeline(entries, legend) }).findAll('li[data-testid^="event-"]');

            expect(rows[0].get('[data-testid="event-type"]').text()).toBe('Course');
            expect(rows[1].get('[data-testid="event-type"]').text()).toBe('Rank');
        });

        it('gives a type it does not know a neutral dot and its own name, not a missing colour', () => {
            const odd = [{ type: 'operation', date: '2026-01-01', title: 'Operation Dawn', detail: null }];
            const row = page({ timeline: timeline(odd, []) }).get('li[data-testid="event-operation"]');

            expect(row.get('span.rounded-full').classes()).toContain('bg-muted-foreground');
            expect(row.get('[data-testid="event-type"]').text()).toBe('operation');
        });

        it('writes each date as a time element with its ISO value, in a keyboard-reachable scroll region', () => {
            const wrapper = page({ timeline: timeline(entries, legend) });

            expect(wrapper.get('[data-testid="event-date"]').element.tagName).toBe('TIME');
            expect(wrapper.get('[data-testid="event-date"]').attributes('datetime')).toBe('2026-03-04');
            expect(wrapper.get('[data-testid="timeline-list"]').attributes('tabindex')).toBe('0');
        });

        it('offers nothing to change in the timeline', () => {
            const panel = page({ timeline: timeline(entries, legend) }).get('[data-testid="timeline-panel"]');

            expect(panel.findAll('button, input, select, textarea, form, a[href]')).toHaveLength(0);
        });
    });

    describe('leadership quick actions (6.7)', () => {
        const actions = [
            { key: 'section-roster', label: 'Open section roster', href: '/roster/3' },
            { key: 'rollcall', label: 'Jump to roll call', href: '/rollcall/3?focus=7' },
        ];

        it('puts the roll call on the title row and the section roster with the way back in More (Story 10.10 story match)', () => {
            const wrapper = page({ actions });
            const ids = wrapper.findAll('[data-testid="quick-actions"] a').map((a) => a.attributes('data-testid'));

            expect(ids).toEqual(['action-rollcall', 'milpac-link', 'contact-pm', 'back-to-roster', 'action-section-roster']);
            expect(wrapper.get('[data-testid="trooper-more"] [data-testid="action-section-roster"]').attributes('href')).toBe('/roster/3');
            expect(wrapper.get('[data-testid="action-rollcall"]').attributes('href')).toBe('/rollcall/3?focus=7');
        });

        it('draws 7cav.us and the way back in More when the server sent no actions', () => {
            expect(page().findAll('[data-testid="quick-actions"] a').map((a) => a.attributes('data-testid'))).toEqual(['milpac-link', 'contact-pm', 'back-to-roster']);
        });

        it('is a plain row, not an amber warning bar: warning keeps its meaning for the stale notice', () => {
            const row = page({ actions }).get('[data-testid="quick-actions"]');

            expect(row.classes().join(' ')).not.toContain('warning');
        });

        it('offers nothing that changes a trooper', () => {
            const row = page({ actions }).get('[data-testid="quick-actions"]');

            // The Discord link's "open in browser or app" chooser (#1228) is a menu button, and changes nothing.
            expect(row.findAll('button, input, select, textarea, form').filter((el) => el.attributes('data-testid') !== 'contact-discord-ask')).toHaveLength(0);
            expect(row.text()).not.toMatch(/promot|medal|recommend|makeup|submit/i);
        });

        it('offers a makeup PM that opens the forum\'s own conversation form, pre-filled, in a new tab', () => {
            const wrapper = page({ actions, makeup: { username: 'Milkovic.D', missedWeeks: ['2026-10-03'] } });
            const link = wrapper.get('[data-testid="action-makeup-pm"]');

            expect(link.attributes('href')).toBe('https://7cav.us/conversations/add?to=Milkovic.D&title=Section%20practice%20makeup%3A%20week%2003OCT26%20to%2009OCT26');
            expect(link.attributes('target')).toBe('_blank');
            expect(link.attributes('rel')).toBe('noopener noreferrer');
            expect(link.text()).toContain('Send make-up PM');
            expect(link.text()).toContain('opens the forum in a new tab');
        });

        it('offers a plain forum PM and Discord beside the 7cav.us button, without a second milpac link (#1228)', () => {
            const links = page({ actions }).get('[data-testid="quick-actions"]').get('[data-testid="contact-links"]');

            expect(links.get('[data-testid="contact-pm"]').attributes('href')).toBe('https://7cav.us/conversations/add?to=Milkovic.D');
            expect(links.find('[data-testid="contact-discord-ask"]').exists()).toBe(true);
            expect(links.find('[data-testid="contact-milpac"]').exists()).toBe(false);
        });

        it('offers no plain PM or Discord for a trooper with no forum account or Discord id', () => {
            expect(page({ actions, trooper: trooper({ pmTo: null, discordId: null }) }).find('[data-testid="contact-links"]').exists()).toBe(false);
        });

        it('draws the row for a makeup PM alone, and no makeup PM when the server sent none', () => {
            expect(page({ makeup: { username: 'Milkovic.D', missedWeeks: ['2026-10-03'] } }).find('[data-testid="action-makeup-pm"]').exists()).toBe(true);
            expect(page({ actions }).find('[data-testid="action-makeup-pm"]').exists()).toBe(false);
        });
    });
});
