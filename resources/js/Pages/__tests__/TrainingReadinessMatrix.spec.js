import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import TrainingReadinessMatrix from '../TrainingReadinessMatrix.vue';
import { pageTrail } from '@/composables/usePageTrail';

// Story 6.9, rebuilt in 10.11: the matrix draws what the server shaped; it decides nothing about who may look.

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    // `<Head>` needs a real Inertia app instance; this unit test does not stand one up.
    Head: { template: '<head></head>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { replace: (...a) => replace(...a) },
    usePage: () => mockPage,
}));
const replace = vi.fn();
const mockPage = { url: '/readiness/4' };

const unit = { id: 4, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon' };
const courses = [
    { id: 1, code: 'BCT', name: 'Basic Combat Training' },
    { id: 2, code: 'NCOA-1', name: 'NCOA Phase I' },
    { id: 3, code: 'AIR', name: 'Air Assault' },
];
const trooper = (id, displayName, rankShort, statuses, billet = 'Trooper', role = null) => ({ id, displayName, rankShort, billet, role, statuses });
const troopers = [
    trooper(10, 'PFC Svensson.A', 'PFC', { 1: 'qualified', 2: 'required', 3: 'none' }),
    trooper(11, 'SGT Jay.JH', 'SGT', { 1: 'qualified', 2: 'in_progress', 3: 'none' }, 'Section Leader', 'SL'),
    trooper(12, 'SPC Crooks.A', 'SPC', { 1: 'qualified', 2: 'none', 3: 'none' }),
];
const coverage = [
    { courseId: 1, qualified: 3, total: 3, percent: 100 },
    { courseId: 2, qualified: 0, total: 3, percent: 0 },
    { courseId: 3, qualified: 0, total: 3, percent: 0 },
];

const page = (props = {}) => mount(TrainingReadinessMatrix, { props: { unit, courses, troopers, coverage, ...props } });
const sections = [
    { id: 20, name: '1st Section', callsign: '1/1/A/1-7', type: 'section' },
    { id: 21, name: '2nd Section', callsign: '2/1/A/1-7', type: 'section' },
];
const grouped = [
    { ...trooper(30, 'PFC Brandt.L', 'PFC', { 1: 'qualified', 2: 'qualified', 3: 'none' }), sectionId: 21 },
    { ...trooper(31, 'SGT Okafor.B', 'SGT', { 1: 'qualified', 2: 'required', 3: 'none' }, 'Section Leader', 'SL'), sectionId: 20 },
    { ...trooper(32, 'PVT Novak.E', 'PVT', { 1: 'qualified', 2: 'none', 3: 'qualified' }), sectionId: 20 },
];

describe('TrainingReadinessMatrix', () => {
    it('titles the page with the unit, and counts the troopers and courses in its meta', () => {
        expect(page().get('h1').text()).toBe('Training readiness, 1st Platoon');
        expect(page().get('[data-testid="matrix-meta"]').text()).toBe('1/A/1-7 · 3 troopers · 3 courses');
    });

    it('has a column for every course, with the full name reachable without a mouse', () => {
        const columns = page().findAll('[data-testid="course-column"]');

        expect(columns.map((c) => c.text())).toEqual(['BCT (Basic Combat Training)', 'NCOA-1 (NCOA Phase I)', 'AIR (Air Assault)']);
        expect(columns[1].get('.sr-only').text()).toBe('(NCOA Phase I)');
        expect(columns[1].get('[tabindex="0"]').exists()).toBe(true);
        expect(columns[1].get('[tabindex="0"]').classes()).not.toContain('font-mono');
    });

    it('draws each trooper with the rank dim and inline and the name bold', () => {
        const link = page().findAll('[data-testid="trooper-link"]')[0];

        expect(link.text()).toBe('SGT Jay.JH');
        expect(link.get('[data-testid="trooper-rank"]').text()).toBe('SGT');
        expect(link.get('[data-testid="trooper-rank"]').classes()).toContain('text-muted-foreground');
        expect(link.get('.font-semibold').text()).toBe('Jay.JH');
    });

    it('keeps the course header and the trooper column sticky inside a focusable, labelled scroll region', () => {
        const wrapper = page();
        const region = wrapper.get('[role="region"]');

        expect(region.attributes('aria-labelledby')).toBe('matrix-caption');
        expect(region.attributes('tabindex')).toBe('0');
        // The shared sticky-header box (lib/stickyHead.js) caps its height below the top bar.
        expect(region.attributes('data-sticky-head')).toBe('box');
        expect(region.attributes('style')).toContain('--sticky-box-gap');
        expect(wrapper.get('[data-testid="course-column"]').classes()).toContain('sticky');
        expect(wrapper.get('[data-testid="course-column"]').classes()).toContain('top-0');
        expect(wrapper.get('[data-testid="trooper-row"] th').classes()).toContain('border-r');
    });

    it('lists the leader first, then the assistant leader, then everyone by rank, as the mockup does', () => {
        const wrapper = page({
            troopers: [
                trooper(1, 'PFC Svensson.A', 'PFC', { 1: 'none', 2: 'none', 3: 'none' }),
                trooper(2, 'SPC Milkovic.D', 'SPC', { 1: 'none', 2: 'none', 3: 'none' }, 'Assistant Section Leader', 'ASL'),
                trooper(3, 'CPL Flanagan.L', 'CPL', { 1: 'none', 2: 'none', 3: 'none' }),
                trooper(4, 'SGT Jay.JH', 'SGT', { 1: 'none', 2: 'none', 3: 'none' }, 'Section Leader', 'SL'),
            ],
        });

        expect(wrapper.findAll('[data-testid="trooper-link"]').map((a) => a.text())).toEqual(['SGT Jay.JH', 'SPC Milkovic.D', 'CPL Flanagan.L', 'PFC Svensson.A']);
    });

    it('takes the leader from the server\'s role, not from the words of a billet', () => {
        const wrapper = page({
            troopers: [
                trooper(1, 'SGT Train.Er', 'SGT', { 1: 'none', 2: 'none', 3: 'none' }, 'Training Leader'),
                trooper(2, 'PFC Real.Lead', 'PFC', { 1: 'none', 2: 'none', 3: 'none' }, 'Rifleman', 'SL'),
            ],
        });

        expect(wrapper.findAll('[data-testid="trooper-link"]').map((a) => a.text())).toEqual(['PFC Real.Lead', 'SGT Train.Er']);
    });

    it('lists the troopers senior first, then by name', () => {
        const names = page().findAll('[data-testid="trooper-link"]').map((a) => a.text());

        expect(names).toEqual(['SGT Jay.JH', 'SPC Crooks.A', 'PFC Svensson.A']);
    });

    it('links each trooper to their milpac, and shows their billet', () => {
        const row = page().findAll('[data-testid="trooper-row"]')[0];

        expect(row.get('[data-testid="trooper-link"]').attributes('href')).toBe('/troopers/11');
        expect(row.text()).toContain('Section Leader');
    });

    it('says no billet on record rather than leave the line blank', () => {
        const wrapper = page({ troopers: [trooper(10, 'PFC Svensson.A', 'PFC', { 1: 'none', 2: 'none', 3: 'none' }, null)] });

        expect(wrapper.get('[data-testid="trooper-row"]').text()).toContain('No billet on record');
    });

    it('marks each cell by status, in the courses\' order', () => {
        const cells = page().findAll('[data-testid="trooper-row"]')[0].findAll('[data-testid="cell"] [data-status]');

        expect(cells.map((c) => c.attributes('data-status'))).toEqual(['qualified', 'in_progress', 'none']);
    });

    it('gives a screen reader the words, not just the glyph', () => {
        const row = page().findAll('[data-testid="trooper-row"]')[2];

        expect(row.text()).toContain('Qualified');
        expect(row.text()).toContain('Required, not held');
        expect(row.text()).toContain('Not held');
    });

    it('treats a status it does not know as not held, not a broken cell', () => {
        const wrapper = page({ troopers: [trooper(10, 'PFC Svensson.A', 'PFC', { 1: 'banana', 2: 'none', 3: 'none' })] });

        expect(wrapper.findAll('[data-testid="cell"]')[0].get('[data-status]').attributes('data-status')).toBe('none');
    });

    it('shows each course\'s coverage under its column', () => {
        const footer = page().findAll('[data-testid="coverage"]').map((c) => c.text());

        expect(footer).toEqual(['100%', '0%', '0%']);
    });

    it('keeps a course nobody holds as a column with 0%', () => {
        const wrapper = page();

        expect(wrapper.findAll('[data-testid="course-column"]')).toHaveLength(3);
        expect(wrapper.findAll('[data-testid="coverage"]')[2].text()).toBe('0%');
    });

    it('explains every mark in a legend', () => {
        const legend = page().get('[data-testid="legend"]').text();

        expect(legend).toContain('Qualified');
        expect(legend).toContain('In progress');
        expect(legend).toContain('Required, not held');
        expect(legend).toContain('Not held');
    });

    it('says coverage is a plain ratio, not a reported figure', () => {
        expect(page().get('[data-testid="coverage-note"]').text()).toContain('not a reported figure');
    });

    it('with no troopers keeps the column headers, says so, and draws no coverage row', () => {
        const wrapper = page({ troopers: [], coverage: courses.map((c) => ({ courseId: c.id, qualified: 0, total: 0, percent: null })) });

        expect(wrapper.findAll('[data-testid="course-column"]')).toHaveLength(3);
        expect(wrapper.get('[data-testid="matrix-empty"]').text()).toContain('No troopers in 1st Platoon yet');
        expect(wrapper.get('[data-testid="matrix-empty"]').text()).toContain('courses stay as columns');
        expect(wrapper.find('[data-testid="coverage-row"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('NaN');
    });

    it('with no courses in the catalog says so, rather than draw a lone Trooper column', () => {
        const wrapper = page({ courses: [], coverage: [] });

        expect(wrapper.get('[data-testid="matrix-no-courses"]').text()).toContain('No courses in the catalog yet');
        expect(wrapper.get('[data-testid="matrix-no-courses"]').text()).toContain('Courses appear as columns once developed by S6.');
        expect(wrapper.get('[data-testid="matrix-no-courses"]').text()).not.toContain('Admin adds');
        expect(wrapper.find('table').exists()).toBe(false);
    });

    it('hides the not-held dash in the legend from assistive tech, and does not read each mark twice', () => {
        const legend = page().get('[data-testid="legend"]');

        expect(legend.findAll('.sr-only')).toHaveLength(0);
        expect(legend.findAll('[data-status]')).toHaveLength(4);
    });

    it('puts the unit and Training in the shell breadcrumb, the unit linking back to its roster, and keeps Back to roster', () => {
        const wrapper = page();
        expect(pageTrail.value).toEqual([
            { label: '1st Platoon', href: '/roster/4' },
            { label: 'Training', href: null },
        ]);
        expect(wrapper.get('[data-testid="back-to-roster"]').attributes('href')).toBe('/roster/4');
    });

    it('offers nothing that changes a trooper: its only controls filter the view', () => {
        const wrapper = page();

        expect(wrapper.findAll('input, textarea, form')).toHaveLength(0);
        expect(wrapper.findAll('button').map((b) => b.attributes('data-testid'))).toEqual(['filter-gaps']);
    });

    describe('sections and filters (10.11)', () => {
        const grid = (props = {}) => page({ troopers: grouped, sections, ...props });
        const names = (wrapper) => wrapper.findAll('[data-testid="trooper-link"]').map((a) => a.text());

        it('groups the rows by section in tree order, leader first inside each', () => {
            const wrapper = grid();

            expect(wrapper.findAll('th[scope="rowgroup"]').map((th) => th.text())).toEqual(['1st Section1/1/A/1-7', '2nd Section2/1/A/1-7']);
            expect(names(wrapper)).toEqual(['SGT Okafor.B', 'PVT Novak.E', 'PFC Brandt.L']);
        });

        it('narrows to one section and keeps it in the URL without a visit', async () => {
            const wrapper = grid();
            await wrapper.get('[data-testid="filter-section"]').setValue('21');

            expect(names(wrapper)).toEqual(['PFC Brandt.L']);
            expect(replace).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/readiness/4?section=21', preserveState: true }));
        });

        it('shows only troopers with a gap, and computes coverage from the rows shown, red under 30%', async () => {
            const wrapper = grid();
            expect(wrapper.findAll('[data-testid="coverage"]').map((c) => c.text())).toEqual(['100%', '33%', '33%']);

            await wrapper.get('[data-testid="filter-gaps"]').trigger('click');
            expect(names(wrapper)).toEqual(['SGT Okafor.B']);
            expect(wrapper.findAll('[data-testid="coverage"]').map((c) => c.text())).toEqual(['100%', '0%', '0%']);
            expect(wrapper.findAll('[data-testid="coverage"]')[1].get('span').classes()).toContain('text-destructive');
            expect(replace).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/readiness/4?gaps=1' }));
        });

        it('reads the filters back from the URL', () => {
            mockPage.url = '/readiness/4?section=20&gaps=1';
            expect(names(grid())).toEqual(['SGT Okafor.B']);
            mockPage.url = '/readiness/4';
        });

        it('offers the units in scope in a picker, the current one marked', () => {
            const unitOptions = [
                { id: 4, name: '1st Platoon', callsign: '1/A/1-7', depth: 3 },
                { id: 20, name: '1st Section', callsign: '1/1/A/1-7', depth: 4 },
            ];
            const wrapper = grid({ unitOptions });

            expect(wrapper.get('[data-testid="matrix-unit"]').text()).toBe('1st Platoon');
            expect(wrapper.get('[data-testid="matrix-unit"]').findAll('svg')).toHaveLength(1);
            expect(page().find('[data-testid="matrix-unit"]').exists()).toBe(false);
        });
    });
});
