import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import StaffReports from '../StaffReports.vue';

// The staff reports overview draws what the server sent; it decides nothing about who is listed.

const visit = vi.hoisted(() => vi.fn());
const pageProps = vi.hoisted(() => ({ value: {} }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { visit },
    usePage: () => ({ props: pageProps.value }),
}));

const WEEK = { date: '2026-10-03', start: '2026-10-03T00:00:00+00:00', due: '2026-10-10T23:59:00+00:00', previous: '2026-09-26', next: '2026-10-10', ended: true };

const row = (over) => ({
    trooperId: 7,
    name: 'SSG Brandt.L',
    billet: 'Platoon Sergeant',
    hq: '1/A/1-7',
    status: 'sent',
    attended: true,
    practices: ['1/1/A/1-7', '2/1/A/1-7'],
    metRule: true,
    href: '/staff-report/7/2026-10-03',
    ...over,
});

describe('StaffReports', () => {
    it('lists each HQ with its staff, status, practices and the rule, linked to the report', () => {
        const groups = [{ id: 4, label: '1/A/1-7', rows: [row(), row({ trooperId: 8, name: 'Mercer.J', status: 'notSent', attended: null, practices: [], metRule: null, href: '/staff-report/8/2026-10-03' })] }];
        const page = mount(StaffReports, { props: { week: WEEK, groups } });

        const sent = page.find('[data-testid="staff-reports-row-7"]');
        expect(sent.text()).toContain('Platoon Sergeant');
        expect(sent.text()).toContain('Sent');
        expect(sent.text()).toContain('Yes: 1/1/A/1-7, 2/1/A/1-7');
        expect(sent.find('[data-testid="row-rule"]').text()).toBe('Met');
        expect(sent.find('a').attributes('href')).toBe('/staff-report/7/2026-10-03');
        expect(page.find('[data-testid="staff-reports-row-8"]').text()).toContain('Not sent');
        expect(page.find('[data-testid="staff-reports-hq-4"]').text()).toContain('1/A/1-7 HQ');
        expect(page.find('a[aria-label^="Previous week"]').attributes('href')).toBe('/staff-reports?week=2026-09-26');
    });

    it('words the week and its due time as the picked overview, and names the neighbours by their dates (#568)', () => {
        const page = mount(StaffReports, { props: { week: WEEK, groups: [] } });

        expect(page.find('h1').text()).toBe('Staff reports');
        expect(page.get('[data-testid="week-heading"]').text()).toBe('Week Ending 09OCT26 (03OCT26 to 09OCT26)');
        expect(page.get('[data-testid="due-line"]').text()).toBe('due Sat 10OCT26 23\u200A59Z');
        expect(page.find('a[aria-label^="Previous week"]').attributes('aria-label')).toBe('Previous week, 26SEP26 to 02OCT26');
    });

    it('reads the running week as not due, with its due time, and offers the viewer to send theirs', () => {
        const groups = [{ id: 4, label: '1/A/1-7', rows: [row({ status: 'notDue', attended: null, practices: [], metRule: null })] }];
        const own = row({ status: 'notDue', attended: null, practices: [], metRule: null, href: '/staff-report/7/2026-10-10' });
        const page = mount(StaffReports, { props: { week: { ...WEEK, ended: false, next: null }, own, groups } });

        expect(page.find('[data-testid="staff-reports-row-7"]').text()).toContain('Not due yet');
        expect(page.find('[data-testid="due-line"]').text()).toContain('Sat 10OCT26 23\u200A59Z');
        expect(page.get('[data-testid="own-staff-report"]').text()).toContain('Not sent yet · due Sat 10OCT26 23\u200A59Z');
        expect(page.find('[data-testid="own-staff-report-send"]').attributes('href')).toBe('/staff-report/7/2026-10-10');
    });

    it('reads an unsent week before the portal was in use as not due, never not sent', () => {
        const groups = [{ id: 4, label: '1/A/1-7', rows: [row({ status: 'before', attended: null, practices: [], metRule: null })] }];
        const page = mount(StaffReports, { props: { week: WEEK, own: null, groups } });

        expect(page.get('[data-testid="staff-reports-row-7"]').text()).toContain('Not due');
        expect(page.get('[data-testid="staff-reports-row-7"]').text()).not.toContain('Not sent');
    });

    it('names nobody who owes a report while demo mode is on', () => {
        const running = { ...WEEK, date: '2026-10-10', start: '2026-10-10T00:00:00+00:00', previous: '2026-10-03', ended: false, next: null };
        const groups = [{ id: 4, label: '1/A/1-7', rows: [row({ status: 'notDue', owesPrevious: true })] }];
        pageProps.value = { features: { demoMode: true } };
        try {
            const page = mount(StaffReports, { props: { week: running, groups, owed: { week: '2026-10-03', count: 1 } } });

            expect(page.find('[data-testid="staff-owed-week"]').exists()).toBe(false);
            expect(page.find('[data-testid="row-owes-previous"]').exists()).toBe(false);
            expect(page.find('[data-testid="staff-reports-row-7"]').exists()).toBe(true);
        } finally {
            pageProps.value = {};
        }
    });

    it('marks the staff who still owe the report for last week on the running week, and says how many', () => {
        const running = { ...WEEK, date: '2026-10-10', start: '2026-10-10T00:00:00+00:00', previous: '2026-10-03', ended: false, next: null };
        const groups = [{ id: 4, label: '1/A/1-7', rows: [row({ status: 'notDue', owesPrevious: true }), row({ trooperId: 8, status: 'notDue', owesPrevious: false })] }];
        const page = mount(StaffReports, { props: { week: running, groups, owed: { week: '2026-10-03', count: 1 } } });

        expect(page.get('[data-testid="staff-owed-week"]').text()).toContain('1 staff member has not sent the report for 03OCT26 to 09OCT26.');
        expect(page.get('[data-testid="staff-owed-week"] [data-testid="owed-week-link"]').attributes('href')).toBe('/staff-reports?week=2026-10-03');
        expect(page.get('[data-testid="staff-reports-row-7"] [data-testid="row-owes-previous"]').text()).toBe('Last week not sent');
        expect(page.find('[data-testid="staff-reports-row-8"] [data-testid="row-owes-previous"]').exists()).toBe(false);
        expect(mount(StaffReports, { props: { week: running, groups, owed: { week: '2026-10-03', count: 3 } } }).get('[data-testid="staff-owed-week"]').text()).toContain('3 staff have not sent');
    });

    // Live review 11DEC26: 73 names in one paragraph. Past three, the names fold under the count.
    it('folds the names of who owes last week past three, and shows them on request', async () => {
        const running = { ...WEEK, date: '2026-10-10', start: '2026-10-10T00:00:00+00:00', previous: '2026-10-03', ended: false, next: null };
        const rows = [1, 2, 3, 4].map((n) => row({ trooperId: n, name: `SGT Owes.${n}`, status: 'notDue', owesPrevious: true }));
        const page = mount(StaffReports, { props: { week: running, groups: [{ id: 4, label: '1/A/1-7', rows }], owed: { week: '2026-10-03', count: 4 } } });
        const notice = () => page.get('[data-testid="staff-owed-week"]');

        expect(notice().text()).not.toContain('SGT Owes.1');
        expect(notice().text()).toContain('Show all 4 names');

        await page.get('[data-testid="staff-owed-names-toggle"]').trigger('click');
        expect(notice().text()).toContain('SGT Owes.1, SGT Owes.2, SGT Owes.3, SGT Owes.4, marked below.');
        expect(notice().text()).toContain('Hide the names');
    });

    it('flags a row whose report claims a practice the section marked as not held', () => {
        const groups = [{ id: 4, label: '1/A/1-7', rows: [row({ conflict: ['1/1/A/1-7'] }), row({ trooperId: 8, conflict: null })] }];
        const page = mount(StaffReports, { props: { week: WEEK, groups } });

        const flag = page.get('[data-testid="staff-reports-row-7"] [data-testid="staff-report-conflict"]');
        expect(flag.text()).toContain('Conflicting information');
        expect(flag.attributes('title')).toBe("SSG Brandt.L reports attending 1/1/A/1-7's practice, but the section marked it as not held.");
        expect(page.find('[data-testid="staff-reports-row-8"] [data-testid="staff-report-conflict"]').exists()).toBe(false);
    });

    it('tells the viewer when their own report for last week is not sent, and links to it', () => {
        const running = { ...WEEK, date: '2026-10-10', start: '2026-10-10T00:00:00+00:00', previous: '2026-10-03', ended: false, next: null };
        const own = row({ status: 'notDue', owesPrevious: true });
        const page = mount(StaffReports, { props: { week: running, own, groups: [] } });

        expect(page.get('[data-testid="own-owed-week"]').text()).toContain('Your report for 03OCT26 to 09OCT26 is not sent.');
        expect(page.get('[data-testid="own-owed-week"] [data-testid="owed-week-link"]').attributes('href')).toBe('/staff-report/7/2026-10-03');
        expect(mount(StaffReports, { props: { week: running, own: { ...own, owesPrevious: false }, groups: [] } }).find('[data-testid="own-owed-week"]').exists()).toBe(false);
    });

    it('puts the viewer\'s own unsent report on top with a link to send it', () => {
        const page = mount(StaffReports, { props: { week: WEEK, own: row({ status: 'notSent', attended: null, practices: [], metRule: null }), groups: [] } });

        expect(page.find('[data-testid="own-staff-report-send"]').attributes('href')).toBe('/staff-report/7/2026-10-03');
        expect(page.get('[data-testid="own-staff-report"]').text()).toContain('Your staff report, 1/A/1-7 HQ');
        // With nobody to read, one quiet panel follows: no table frame, no dashed box inside it.
        const none = page.get('[data-testid="staff-reports-none"]');
        expect(none.text()).toContain('No HQ staff to read this week');
        expect(none.find('table').exists()).toBe(false);
        expect(none.find('[data-slot="empty-state"]').exists()).toBe(false);
    });

    it('shows an FTX, other events, notes and the sheet marker on a row', () => {
        const ftx = row({ practiceType: 'ftx', ftx: { name: 'Operation Anvil', date: '2026-10-05' }, practices: [], otherEvents: 'Range day', notes: 'Ran OPFOR.', sheetPushedAt: null });
        const pushed = row({ trooperId: 8, practiceType: 'sp', sheetPushedAt: '2026-10-10T12:01:00+00:00' });
        const page = mount(StaffReports, { props: { week: WEEK, sheetConfigured: true, groups: [{ id: 4, label: '1/A/1-7', rows: [ftx, pushed] }] } });

        const first = page.find('[data-testid="staff-reports-row-7"]');
        expect(first.find('[data-testid="row-attended"]').text()).toBe('Yes, FTX Operation Anvil (05OCT26)');
        expect(first.find('[data-testid="row-other-events"]').text()).toBe('Other events: Range day');
        expect(first.find('[data-testid="row-notes"]').text()).toBe('Notes: Ran OPFOR.');
        expect(first.find('[data-testid="row-sheet"]').text()).toBe('Not sent to the sheet yet');
        expect(page.find('[data-testid="staff-reports-row-8"] [data-testid="row-sheet"]').text()).toBe('Sent to the sheet');
    });

    it('filters to who has not sent and who missed the rule, with counts, and says when nobody is left', async () => {
        const groups = [
            { id: 4, label: '1/A/1-7', rows: [row(), row({ trooperId: 8, status: 'notSent', attended: null, practices: [], metRule: null })] },
            { id: 5, label: '2/A/1-7', rows: [row({ trooperId: 9, attended: false, practices: [], metRule: false })] },
        ];
        const page = mount(StaffReports, { props: { week: WEEK, groups } });

        // Saved views (10.18): All, Not sent and Missed the rule, each with its count.
        expect(page.find('[data-testid="view-notSent"]').text()).toBe('Not sent1');
        expect(page.find('[data-testid="view-missed"]').text()).toBe('Missed the rule1');

        await page.find('[data-testid="view-notSent"]').trigger('mousedown', { button: 0 });
        expect(page.find('[data-testid="view-notSent"]').attributes('aria-selected')).toBe('true');
        expect(page.findAll('[data-testid^="staff-reports-row-"]').map((tr) => tr.attributes('data-testid'))).toEqual(['staff-reports-row-8']);
        expect(page.find('[data-testid="staff-reports-hq-5"]').exists()).toBe(false);

        await page.find('[data-testid="view-missed"]').trigger('mousedown', { button: 0 });
        expect(page.findAll('[data-testid^="staff-reports-row-"]').map((tr) => tr.attributes('data-testid'))).toEqual(['staff-reports-row-9']);
        expect(page.find('[data-testid="staff-reports-row-9"] [data-testid="row-rule"]').text()).toBe('Missed');

        const allSent = mount(StaffReports, { props: { week: WEEK, groups: [{ id: 4, label: '1/A/1-7', rows: [row()] }] } });
        await allSent.find('[data-testid="view-notSent"]').trigger('mousedown', { button: 0 });
        expect(allSent.find('[data-testid="staff-reports-filtered-none"]').text()).toContain('Everyone has sent theirs');
    });

    it('shows the game server warning on a row that has one, and none elsewhere', () => {
        const groups = [{ id: 4, label: '1/A/1-7', rows: [row({ discrepancy: { notSeen: [], seenElsewhere: ['3/1/A/1-7'] } }), row({ trooperId: 8, discrepancy: null })] }];
        const page = mount(StaffReports, { props: { week: WEEK, groups } });

        expect(page.find('[data-testid="staff-reports-row-7"] [data-testid="staff-report-discrepancy"]').attributes('aria-label'))
            .toContain('The game server saw them at the practice of 3/1/A/1-7, which they did not report.');
        expect(page.find('[data-testid="staff-reports-row-8"] [data-testid="staff-report-discrepancy"]').exists()).toBe(false);
    });

    it('opens the report from a click anywhere on the row, once, and leaves inner links and buttons alone', async () => {
        visit.mockReset();
        const groups = [{ id: 4, label: '1/A/1-7', rows: [row({ discrepancy: { notSeen: ['1/1/A/1-7'], seenElsewhere: [] } })] }];
        const page = mount(StaffReports, { props: { week: WEEK, groups }, attachTo: document.body });
        const tr = page.find('[data-testid="staff-reports-row-7"]');

        expect(tr.classes()).toContain('cursor-pointer');
        expect(tr.classes()).toContain('hover:bg-muted/50');
        await tr.find('[data-testid="row-attended"]').trigger('click');
        expect(visit).toHaveBeenCalledOnce();
        expect(visit).toHaveBeenCalledWith('/staff-report/7/2026-10-03');

        await tr.find('[data-testid="row-link"]').trigger('click');
        await tr.find('[data-testid="staff-report-discrepancy"]').trigger('click');
        expect(visit).toHaveBeenCalledOnce();
        page.unmount();
    });

    it('reaches each row by keyboard through its name link, with a visible focus ring', () => {
        const page = mount(StaffReports, { props: { week: WEEK, groups: [{ id: 4, label: '1/A/1-7', rows: [row()] }] } });
        const link = page.find('[data-testid="staff-reports-row-7"] [data-testid="row-link"]');

        expect(link.element.tagName).toBe('A');
        expect(link.attributes('href')).toBe('/staff-report/7/2026-10-03');
        expect(link.attributes('tabindex')).toBeUndefined();
        expect(link.classes()).toContain('focus-visible:ring-2');
        expect(page.find('[data-testid="staff-reports-row-7"]').classes()).toContain('focus-within:bg-muted/50');
    });

    it('gives every HQ table the same column widths so the columns line up down the page', () => {
        const groups = [
            { id: 4, label: '1/A/1-7', rows: [row()] },
            { id: 5, label: '2/A/1-7', rows: [row({ trooperId: 9, name: 'SGT Lee.K', href: '/staff-report/9/2026-10-03' })] },
        ];
        const page = mount(StaffReports, { props: { week: WEEK, groups } });

        const widths = ['4', '5'].map((id) => {
            const table = page.find(`[data-testid="staff-reports-hq-${id}"] table`);
            expect(table.classes()).toContain('sm:table-fixed');

            return table.findAll('colgroup col').map((col) => col.classes().join(' '));
        });
        expect(widths[0]).toEqual(['w-[26%]', 'w-[150px]', '', 'w-[120px]']);
        expect(widths[1]).toEqual(widths[0]);
    });

    it('shows the picked HQ unit health with its trend, and links to the other HQs', () => {
        const health = {
            unit: { id: 4, label: '1/A/1-7' },
            week: '2026-10-03',
            sp: { numerator: 1, denominator: 2 },
            rc: null,
            headcount: 14,
            inRollcall: 12,
            atRisk: 2,
            staff: { met: 1, total: 3 },
            trend: [
                { week: '2026-09-26', sp: { numerator: 2, denominator: 5 }, rc: null, headcount: 13, inRollcall: 11, atRisk: 1 },
                { week: '2026-10-03', sp: { numerator: 1, denominator: 2 }, rc: null, headcount: 14, inRollcall: 12, atRisk: 2 },
            ],
            hqs: [{ id: 4, label: '1/A/1-7' }, { id: 5, label: '2/A/1-7' }],
        };
        const page = mount(StaffReports, { props: { week: WEEK, groups: [{ id: 4, label: '1/A/1-7', rows: [row()] }], health } });
        const panel = page.find('[data-testid="staff-hq-health"]');

        expect(panel.find('[data-testid="health-sp"]').text()).toContain('50%');
        expect(panel.find('[data-testid="health-rc"]').text()).toContain('Not available');
        expect(panel.find('[data-testid="health-strength"]').text()).toContain('12 of 14');
        expect(panel.find('[data-testid="health-atRisk"]').text()).toContain('2');
        expect(panel.find('[data-testid="health-staff"]').text()).toContain('1 of 3');
        // RC has no week with a figure, so it draws no flat line (live review 11DEC26).
        expect(panel.findAll('[data-testid="sparkline"]')).toHaveLength(3);
        expect(panel.find('[data-testid="health-rc"] [data-testid="sparkline"]').exists()).toBe(false);
        expect(panel.find('[data-testid="health-sp"] [data-testid="sparkline"]').attributes('aria-label')).toBe('SP attendance by week: 26SEP26 to 02OCT26 40%, 03OCT26 to 09OCT26 50%');
        expect(panel.findAll('[data-testid="health-hqs"] a').map((a) => a.attributes('href'))).toEqual(['/staff-reports?week=2026-10-03&hq=4', '/staff-reports?week=2026-10-03&hq=5']);
    });

    it('says nothing about the sheet when none is set up', () => {
        const page = mount(StaffReports, { props: { week: WEEK, groups: [{ id: 4, label: '1/A/1-7', rows: [row()] }] } });

        expect(page.find('[data-testid="row-sheet"]').exists()).toBe(false);
    });

    it('shows each HQ\'s guidon beside its name, decorative, and nothing for an HQ with none', () => {
        const page = mount(StaffReports, { props: { week: WEEK, groups: [{ id: 4, label: '1/A/1-7', guidon: { format: 'diagonal', primary: '#f47a20', secondary: '#ffffff', topLeft: 'ACD', bottomRight: 'B', topAlign: 'left', bottomAlign: 'left', large: '7' }, rows: [row()] }, { id: 5, label: '2/A/1-7', guidon: null, rows: [row({ trooperId: 2 })] }] } });

        const flags = page.findAll('[data-testid="guidon"]');
        expect(flags).toHaveLength(1);
        expect(flags[0].attributes('alt')).toBe('');
        expect(flags[0].attributes('height')).toBe('14');
        expect(decodeURIComponent(flags[0].attributes('src'))).not.toContain('data-text');
    });

    it('says once per HQ that its game can never be read, in place of each row\'s no data alerts', () => {
        const noData = { presence: { check: 'no_data', source: 'game server' }, publicServer: { check: 'no_data', source: 'public server', minutes: null, reason: 'no_server' } };
        const groups = [
            { id: 4, label: 'C/ACD', selfReported: 'Battlefield 6', rows: [row(noData), row({ ...noData, trooperId: 8 })] },
            { id: 5, label: '1/A/1-7', selfReported: null, rows: [row({ ...noData, trooperId: 9 })] },
        ];
        const page = mount(StaffReports, { props: { week: WEEK, groups } });

        const bf6 = page.get('[data-testid="staff-reports-hq-4"]');
        expect(bf6.findAll('[data-testid="self-reported-notice"]')).toHaveLength(1);
        expect(bf6.get('[data-testid="self-reported-notice"]').text()).toBe("Server data can't be read automatically for Battlefield 6. All attendance is self-reported.");
        expect(bf6.find('[data-testid="staff-report-presence"]').exists()).toBe(false);
        expect(bf6.find('[data-testid="row-public-server"]').exists()).toBe(false);

        const hll = page.get('[data-testid="staff-reports-hq-5"]');
        expect(hll.find('[data-testid="self-reported-notice"]').exists()).toBe(false);
        expect(hll.get('[data-testid="row-public-server"]').text()).toBe('No game server data: no public server is set up yet');
    });

    it('counts down to the due time while the viewer has not sent theirs', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-10-10T17:59:00Z'));
        const own = row({ status: 'notSent', attended: null, practices: [], metRule: null });

        const unsent = mount(StaffReports, { props: { week: WEEK, own, groups: [] } });
        const sent = mount(StaffReports, { props: { week: WEEK, own: row(), groups: [] } });

        expect(unsent.find('[data-testid="due-line"]').text()).toMatch(/, in 6 hours$/);
        expect(sent.find('[data-testid="due-line"]').text()).not.toContain(', in');
        unsent.unmount();
        sent.unmount();
        vi.useRealTimers();
    });
});
