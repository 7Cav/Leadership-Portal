import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import OrbatView from '../OrbatView.vue';
import GridToolbar from '@/components/patterns/GridToolbar.vue';
import { handleSlash } from '@/composables/useSlashShortcut';
import { CURRENT, roster, trooper, WEEKS } from './fixture';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    // The forum the PM beside each name opens (#1228).
    usePage: () => ({ props: { forum: { baseUrl: 'https://7cav.us' } } }),
}));

// TIS, TIG, the strip, RC, SP and Flags start hidden (10.7); most tests read them, so the Columns menu's stored choice
// shows every column unless a test clears it.
const SHOW_ALL = () => localStorage.setItem('portal.columns.roster', '[]');
beforeEach(SHOW_ALL);

// Every mounted table holds the `/` key while it lives, so each test's tables are unmounted after it.
const mounted = [];
afterEach(() => mounted.splice(0).forEach((wrapper) => wrapper.vm.$.isUnmounted || wrapper.unmount()));

function factory(props = {}) {
    const { units, troopers } = roster();
    const wrapper = mount(OrbatView, {
        props: { units, troopers, weeks: WEEKS, currentWeek: CURRENT, query: '', links: { trooper: '/troopers/', rollcall: '/rollcall/' }, ...props },
        attachTo: document.body,
    });
    mounted.push(wrapper);

    return wrapper;
}

describe('Order of battle (roster-s2)', () => {
    it('heads a section with its name, its count, then its callsign, its placed leader as a pinned row rather than a header line (Story 10.7 story match)', () => {
        const wrapper = factory();
        const header = wrapper.get('[data-testid="toggle-2"]');

        expect(header.text()).toMatch(/^1st Section\s*\(2\)\s*1\/1\/A\/1-7/);
        expect(header.get('[data-testid="section-count"]').element.nextElementSibling.dataset.testid).toBe('section-callsign');
        expect(header.find('[data-testid="section-leader"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="trooper-10"]').classes()).toContain('is-pin');

    });

    it("pins a unit's lead placed elsewhere, or nowhere, as the first row of its group, out of the group's count (11DEC26)", () => {
        const { units, troopers } = roster();
        const lead = trooper(10, 2, { name: 'Abernathy.L', rank: 'SGT', role: 'SL', billet: 'Rifleman', leads: true, placedIn: '2/1/A/1-7' });
        const withLead = units.map((unit) => (unit.id === 2 ? { ...unit, leaderRow: lead } : unit));
        const wrapper = factory({ units: withLead, troopers: troopers.filter((t) => t.id !== 10) });

        const section = wrapper.get('[data-testid="section-2"]').element;
        const first = section.nextElementSibling;
        expect(first.dataset.testid).toBe('lead-2');
        expect(first.classList).toContain('is-pin');
        expect(first.querySelector('[data-testid="billet"]').textContent).toBe('SL,');
        expect(first.querySelector('[data-testid="lead-placed-in"]').textContent).toBe('placed in 2/1/A/1-7');
        expect(wrapper.get('[data-testid="toggle-2"] [data-testid="section-count"]').text()).toBe('(1)');
        expect(wrapper.find('[data-testid="section-leader"]').exists()).toBe(false);

        // A platoon's lead with no staff placed on it gets its HQ group, the lead its one row.
        const pl = trooper(50, 1, { name: 'Brennan.J', rank: '1LT', role: 'PL', billet: null, leads: true, placedIn: null });
        const withPl = units.map((unit) => (unit.id === 1 ? { ...unit, leaderRow: pl } : unit));
        const platoon = factory({ units: [{ id: 9, type: 'company', name: 'Alpha Company', callsign: 'A/1-7', parentId: null, leader: null, kpis: units[0].kpis }, ...withPl], troopers });
        const hq = platoon.get('[data-testid="section-hq-1"]').element;
        expect(hq.nextElementSibling.dataset.testid).toBe('lead-1');
        expect(hq.nextElementSibling.querySelector('[data-testid="lead-placed-in"]')).toBeNull();
    });

    it('pins every slot of an empty HQ filled from the HQ above, in chain-of-command order, with where they come from (17DEC26)', () => {
        const { units, troopers } = roster();
        const co = trooper(60, 1, { name: 'Manser.N', rank: 'CPT', role: 'Acting PL', billet: 'DEVCOM 1IC', leads: true, placedIn: null, via: 'DEVCOM HQ' });
        const xo = trooper(61, 1, { name: 'Olson.DJ', rank: '2LT', role: 'Acting PSG', billet: 'DEVCOM 2IC', leads: true, placedIn: null, via: 'DEVCOM HQ' });
        const filled = units.map((unit) => (unit.id === 1 ? { ...unit, leaderRow: co, teamRows: [xo] } : unit));
        const wrapper = factory({ units: [{ id: 9, type: 'company', name: 'Alpha Company', callsign: 'A/1-7', parentId: null, leader: null, kpis: units[0].kpis }, ...filled], troopers });

        const hq = wrapper.get('[data-testid="section-hq-1"]').element;
        const first = hq.nextElementSibling;
        const second = first.nextElementSibling;
        expect(first.dataset.testid).toBe('lead-1');
        expect(second.dataset.testid).toBe('lead-1-1');
        expect(first.querySelector('[data-testid="billet"]').textContent).toBe('Acting PL,');
        expect(first.querySelector('[data-testid="lead-via"]').textContent).toBe('via DEVCOM HQ');
        expect(second.querySelector('[data-testid="billet"]').textContent).toBe('Acting PSG,');
        expect(second.classList).toContain('is-pin');
    });

    it("shows a section's nickname on its row in a platoon roster, and none across a battalion", () => {
        const { units } = roster();
        const named = units.map((unit) => (unit.id === 2 ? { ...unit, label: 'Jaegers' } : unit));

        expect(factory({ units: named }).find('[data-testid="label-2"]').text()).toBe('· Jaegers');

        const wide = [{ ...named[0], type: 'battalion' }, ...named.slice(1)];
        expect(factory({ units: wide }).find('[data-testid="label-2"]').exists()).toBe(false);
    });

    it('keeps the column headers in view, with the trooper header above the others', () => {
        const wrapper = factory();

        expect(wrapper.find('thead').element.parentElement.parentElement.dataset.stickyHead).toBeDefined();
        expect(wrapper.find('thead th').classes()).toContain('z-[4]');
    });

    it('groups troopers under section rows with the SL pinned first', () => {
        const wrapper = factory();
        const rows = wrapper.findAll('tbody tr').map((tr) => tr.attributes('data-testid'));

        expect(rows).toEqual(['section-2', 'trooper-10', 'trooper-11', 'section-3', 'trooper-13', 'trooper-12']);
        expect(wrapper.find('[data-testid="trooper-10"] [data-testid="billet"]').text()).toBe('SL');
    });

    // The billet with no short-name tag before it (Story 10.7 story match), a command billet by its short name and no
    // unit path, since the row already sits under its unit (live review 11DEC26). The full title stays on the hover.
    it("prints each trooper's billet short, with no tag before it and no unit path", () => {
        const wrapper = factory({ troopers: [
            trooper(10, 2, { name: 'Abernathy.L', rank: 'SGT', role: 'Acting SL', billet: 'Rifleman' }),
            trooper(11, 2, { name: 'Ferreira.D', rank: 'CPL', role: 'ASL', billet: 'Assistant Section Leader' }),
            trooper(14, 2, { name: 'Moss.K', billet: 'Rifleman' }),
            trooper(15, 1, { name: 'Hale.S', rank: 'SFC', role: 'PSG', billet: 'Platoon Sergeant 1/A/1-7' }),
        ] });
        const billet = (id) => wrapper.find(`[data-testid="trooper-${id}"] td:nth-child(2)`);

        expect(billet(10).text()).toBe('Acting SL');
        expect(billet(11).text()).toBe('ASL');
        expect(billet(14).text()).toBe('Rifleman');
        expect(billet(15).text()).toBe('PSG');
        expect(billet(15).find('[data-testid="billet"]').attributes('title')).toBe('Platoon Sergeant 1/A/1-7');
        expect(billet(10).find('[data-testid="billet"]').attributes('title')).toBe('Rifleman');
        expect(billet(14).find('[data-testid="billet"]').attributes('title')).toBeUndefined();
        expect(wrapper.findAll('tbody td:nth-child(2) .bg-foreground')).toHaveLength(0);
    });

    // 18DEC26: with the lead billet empty, the unit's own second acts. Their own row says so, not their billet.
    it("reads an acting lead's own row as Acting SL or Acting PL, keeping their billet on the hover", () => {
        const wrapper = factory({ troopers: [
            trooper(11, 2, { name: 'Ferreira.D', rank: 'PFC', role: 'Acting SL', billet: 'Assistant Section Leader 1/1/A/1-7' }),
            trooper(14, 2, { name: 'Moss.K', billet: 'Rifleman' }),
            trooper(15, 1, { name: 'Hale.S', rank: 'SFC', role: 'Acting PL', billet: 'Platoon Sergeant 1/A/1-7' }),
        ] });
        const billet = (id) => wrapper.find(`[data-testid="trooper-${id}"] [data-testid="billet"]`);

        expect(billet(11).text()).toBe('Acting SL');
        expect(billet(11).attributes('title')).toBe('Assistant Section Leader 1/1/A/1-7');
        expect(billet(15).text()).toBe('Acting PL');
        expect(billet(14).text()).toBe('Rifleman');
    });

    // #444: the default billet order lists a unit's command team in chain-of-command order.
    it('lists the platoon HQ as PL then PSG, and the section as SL then ASL, whatever their ranks', () => {
        const wrapper = factory({ troopers: [
            trooper(15, 1, { name: 'Hale.S', rank: 'SFC', role: 'PSG' }),
            trooper(16, 1, { name: 'Brennan.J', rank: '2LT', role: 'PL' }),
            trooper(11, 2, { name: 'Ferreira.D', rank: 'SSG', role: 'ASL' }),
            trooper(10, 2, { name: 'Abernathy.L', rank: 'SGT', role: 'SL' }),
        ] });
        const rows = wrapper.findAll('tbody tr').map((tr) => tr.attributes('data-testid'));

        expect(rows).toEqual(['section-hq-1', 'trooper-16', 'trooper-15', 'section-2', 'trooper-10', 'trooper-11', 'section-3']);
    });

    it("gathers a unit's own HQ staff under a foldable Platoon HQ group with its count and callsign", async () => {
        const { units, troopers } = roster();
        const wrapper = factory({ troopers: [...troopers, trooper(16, 1, { name: 'Brennan.J', rank: '2LT', role: 'PL', billet: 'Platoon Leader' }), trooper(17, 1, { name: 'Haas.L', billet: 'Platoon Medic' })], units });
        const header = wrapper.get('[data-testid="toggle-hq-1"]');

        expect(header.text()).toMatch(/^Platoon HQ\s*\(2\)\s*1\/A\/1-7 HQ/);
        expect(wrapper.get('[data-testid="trooper-16"]').classes()).toContain('is-pin');

        await header.trigger('click');
        expect(wrapper.find('[data-testid="trooper-16"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="trooper-10"]').exists()).toBe(true);
    });

    it('draws an 8-week strip with the current week outlined', () => {
        const strip = factory().find('[data-testid="trooper-11"]').findAll('.strip-wk');

        expect(strip).toHaveLength(8);
        expect(strip[7].classes()).toContain('is-now');
    });

    it("reads a line HQ staff member's strip from their staff reports, and sums the reports among the flags", () => {
        const at = (i) => ({ state: i === 19 ? 'open' : i === 18 ? 'met' : 'short', hq: '1/A/1-7', sent: i !== 19, report: null });
        const staff = trooper(15, 1, { name: 'Hale.S', rank: 'SFC', role: 'PSG', kpis: null, weeks: WEEKS.map(() => null), inSection: WEEKS.map(() => false), staffWeeks: WEEKS.map((w, i) => at(i)), staffReports: { met: 1, due: 4, weeks: 4 } });
        const row = factory({ troopers: [staff, ...roster().troopers] }).find('[data-testid="trooper-15"]');
        const strip = row.findAll('.strip-wk');

        expect(strip[6].find('[data-testid="staff-sent"]').classes()).toContain('roster-h--staff-sent');
        expect(strip[6].find('[data-testid="staff-accountability"]').classes()).toContain('roster-h--staff-met');
        expect(strip[5].find('[data-testid="staff-sent"]').classes()).toContain('roster-h--staff-sent');
        expect(strip[5].find('[data-testid="staff-accountability"]').classes()).toContain('roster-h--staff-short');
        expect(strip[7].find('[data-testid="staff-sent"]').classes()).toContain('roster-h--staff-open');
        expect(strip[7].find('[data-testid="staff-accountability"]').classes()).toContain('roster-h--staff-na');
        expect(row.find('[role="img"]').attributes('aria-label')).toBe('Last 8 weeks: staff report sent 7 of 7 weeks, met the rule 1.');
        expect(row.find('[data-testid="flag-staff-reports"]').text()).toBe('Reports 1 of 4 met');
    });

    it("labels the strip with the first and last week's end dates, as the matrix and the reports do, the ranges in the titles", () => {
        const ends = factory().find('[data-testid="strip-ends"]');

        expect(ends.findAll('span').map((s) => s.text())).toEqual(['21AUG', '09OCT']);
        expect(ends.findAll('span').map((s) => s.attributes('title'))).toEqual(['Week Ending 21AUG26 (15AUG26 to 21AUG26)', 'Week Ending 09OCT26 (03OCT26 to 09OCT26)']);
        expect(ends.classes()).toEqual(expect.arrayContaining(['justify-between', 'gap-2']));
    });

    it('shows the small plain guidon on a platoon header, as decoration beside its name', () => {
        const { units, troopers } = roster();
        const flag = { format: 'quartered', primary: '#1f2a44', secondary: '#ffffff', topLeft: '7', bottomRight: 'A', topAlign: 'left', bottomAlign: 'left', large: '2' };
        const company = { id: 9, type: 'company', name: 'Alpha Company', callsign: 'A/1-7', parentId: null, leader: null, kpis: units[0].kpis };
        const wrapper = factory({ units: [company, { ...units[0], headerGuidon: flag }, ...units.slice(1)], troopers });
        const img = wrapper.find('[data-testid="group-1"] [data-testid="guidon"]');

        expect(img.exists()).toBe(true);
        expect(img.attributes('alt')).toBe('');
        expect(img.attributes('height')).toBe('12');
        // Plain at 12px: no text drawn.
        expect(decodeURIComponent(img.attributes('src'))).not.toContain('data-text');
        expect(wrapper.find('[data-testid="section-2"] [data-testid="guidon"]').exists()).toBe(false);
    });

    it('flags at-risk from the server row, with the miss count, and LOA separately (4.9)', () => {
        const wrapper = factory();

        expect(wrapper.find('[data-testid="trooper-12"] [data-testid="flag-at-risk"]').text()).toContain('3 missed');
        expect(wrapper.find('[data-testid="trooper-13"]').text()).toContain('LOA');
        expect(wrapper.find('[data-testid="trooper-13"] [data-testid="flag-at-risk"]').exists()).toBe(false);
    });

    it('collapses and expands a section', async () => {
        const wrapper = factory();

        await wrapper.find('[data-testid="toggle-2"]').trigger('click');
        expect(wrapper.find('[data-testid="trooper-10"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="toggle-2"]').attributes('aria-expanded')).toBe('false');

        // Expand all and Collapse all live in the page's More menu, which calls them on the grid.
        wrapper.vm.expandAll();
        await wrapper.vm.$nextTick();
        expect(wrapper.find('[data-testid="trooper-10"]').exists()).toBe(true);
    });

    it('folds every section on Collapse all, keeping the section rows rather than showing the empty state', async () => {
        const wrapper = factory();

        wrapper.vm.collapseAll();
        await wrapper.vm.$nextTick();

        expect(wrapper.findAll('tbody tr').map((tr) => tr.attributes('data-testid'))).toEqual(['section-2', 'section-3']);
        expect(wrapper.text()).not.toContain('No troopers match this filter');
        expect(wrapper.get('#orbat-showing').text()).toBe('Showing 0 of 4 troopers · 2 sections folded');
    });

    it('highlights search hits and opens every section with a match, hiding the rest', async () => {
        const wrapper = factory();
        await wrapper.find('[data-testid="toggle-3"]').trigger('click');

        await wrapper.setProps({ query: 'reye' });

        expect(wrapper.find('[data-testid="section-2"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="trooper-12"] mark').text()).toBe('Reye');
        expect(wrapper.find('#orbat-showing').text()).toContain('1 of 4 troopers match in 1 section');
    });

    it('starts with Trooper, Billet, MOS and Status, the rest in the Columns menu', () => {
        localStorage.clear();
        const heads = factory().findAll('thead th').map((th) => th.text());

        expect(heads).toEqual([expect.stringContaining('Trooper'), 'Billet', 'MOS', 'Status', 'Actions']);
    });

    it('offers Section, MOS and Status as filters, At risk, On LOA and Joined recently among the statuses', () => {
        const { troopers } = roster();
        const filters = factory({ troopers: troopers.map((t) => ({ ...t, mos: '11B' })) }).findComponent(GridToolbar).props('filters');

        expect(filters.map((filter) => filter.label)).toEqual(['Section', 'MOS', 'Status']);
        expect(filters[2].options.map((option) => option.label)).toEqual(['Active', 'Reserve', 'ELOA', 'On LOA', 'At risk', 'Joined recently']);
    });

    it('turns folding off while a filter opens every section with a hit', async () => {
        const wrapper = factory();
        expect(wrapper.vm.canFold).toBe(true);

        await wrapper.setProps({ query: 'reye' });
        expect(wrapper.vm.canFold).toBe(false);
    });

    it('reads a trooper as the dim rank and the bold name in one link, the MOS as code and title, and the status with its chips', () => {
        const wrapper = factory({ troopers: [
            trooper(10, 2, { name: 'Abernathy.L', rank: 'SSG', role: 'SL', billet: 'Section Leader', mos: '11B' }),
            trooper(11, 2, { name: 'Iqbal.R', mos: '255N', placedByHand: true }),
            trooper(12, 2, { name: 'Dubois.C', rank: 'PV2', mos: '46U', departed: true, departedAt: '2026-12-03' }),
        ] });
        const link = wrapper.get('[data-testid="trooper-10"] [data-testid="trooper-link"]');

        expect(link.text()).toBe('SSG Abernathy.L');
        expect(link.get('[data-testid="trooper-rank"]').classes()).toContain('text-muted-foreground');
        expect(wrapper.get('[data-testid="trooper-10"] [data-testid="mos"]').text()).toBe('11B Infantryman');
        expect(wrapper.get('[data-testid="trooper-11"] [data-testid="mos"]').text()).toBe('255N Network Management Technician');
        expect(wrapper.get('[data-testid="trooper-11"] [data-testid="status"]').text()).toBe('ActivePlaced by hand');
        expect(wrapper.find('[data-testid="trooper-10"] [data-testid="placed-by-hand"]').exists()).toBe(false);

        const departed = factory({ preset: 'departed', troopers: [trooper(12, 2, { name: 'Dubois.C', rank: 'PV2', mos: '46U', departed: true, departedAt: '2026-12-03' })] });
        expect(departed.get('[data-testid="trooper-12"] [data-testid="mos"]').text()).toBe('46U');
        expect(departed.get('[data-testid="trooper-12"] [data-testid="status"]').text()).toBe('DepartedLeft 03DEC26');
    });

    it('filters to at-risk troopers', async () => {
        const wrapper = factory();
        wrapper.findComponent(GridToolbar).vm.$emit('update:values', { status: 'risk' });
        await wrapper.vm.$nextTick();

        expect(wrapper.findAll('[data-member]').map((tr) => tr.attributes('data-testid'))).toEqual(['trooper-12']);
    });

    it('draws the rank insignia before each trooper on the roster rows', () => {
        const row = factory().get('[data-testid="trooper-link"]').element.parentElement;

        expect(row.querySelector('[data-testid="rank-insignia"]')).not.toBeNull();
    });

    it('names every section with its platoon once two sections share a name, so the Section filter reads one way', () => {
        const { units, troopers } = roster();
        units.unshift({ id: 9, type: 'company', name: 'Alpha Company', callsign: 'A/1-7', parentId: null, leader: null, kpis: units[0].kpis });
        units.push({ id: 6, type: 'platoon', name: '2nd Platoon', callsign: '2/A/1-7', parentId: 9, leader: null, kpis: units[0].kpis });
        units.push({ id: 7, type: 'section', name: '1st Section', callsign: '1/2/A/1-7', parentId: 6, leader: null, kpis: units[0].kpis });
        const wrapper = factory({ units, troopers });
        const labels = wrapper.findComponent(GridToolbar).props('filters').find((filter) => filter.key === 'section').options.map((option) => option.label);

        expect(labels).toContain('2nd Section, 1st Platoon');
        expect(labels).toContain('1st Section, 2nd Platoon');
        expect(labels.filter((label) => /Section$/.test(label))).toEqual([]);
    });

    it('offers to clear a filter that matches nobody', async () => {
        const wrapper = factory({ query: 'nobody' });

        expect(wrapper.text()).toContain('No troopers match "nobody"');
        await wrapper.findAll('button').find((b) => b.text() === 'Clear filter').trigger('click');
        expect(wrapper.emitted('update:query').at(-1)).toEqual(['']);
    });

    it("links each trooper's name to their page, with the section's roll call in the row menu", () => {
        const wrapper = factory();

        expect(wrapper.find('[data-testid="trooper-10"] [data-testid="trooper-link"]').attributes('href')).toBe('/troopers/10');
        expect(wrapper.find('[data-testid="trooper-10"] [data-slot="row-menu"]').attributes('aria-label')).toContain('Actions for');
    });

    it('lists only the tagged leaders in the Leaders view, and the departed in their own', () => {
        const members = (wrapper) => wrapper.findAll('[data-member]').map((tr) => tr.attributes('data-testid'));

        expect(members(factory({ preset: 'leaders' }))).toEqual(['trooper-10']);
        expect(members(factory({ preset: 'departed' }))).toEqual([]);
    });

    it('focuses the search on /, but not while a dialog is open', () => {
        // The shell owns the `/` listener (useSlashShortcut); the table only claims the key.
        const shell = (event) => handleSlash(event, () => {});
        document.addEventListener('keydown', shell);
        const wrapper = factory();
        const search = wrapper.find('[data-testid="grid-search"]').element;

        const dialog = document.createElement('div');
        dialog.setAttribute('role', 'dialog');
        document.body.appendChild(dialog);
        document.body.dispatchEvent(new KeyboardEvent('keydown', { key: '/', bubbles: true }));
        expect(document.activeElement).not.toBe(search);

        dialog.remove();
        document.body.dispatchEvent(new KeyboardEvent('keydown', { key: '/', bubbles: true }));
        expect(document.activeElement).toBe(search);
        wrapper.unmount();
        document.removeEventListener('keydown', shell);
    });

    it('puts the milpac, forum PM and Discord links beside each trooper\'s name, outside the link to their page (#1228)', () => {
        const row = factory().get('[data-testid="trooper-11"]');
        const links = row.get('[data-testid="contact-links"]');

        expect(links.get('[data-testid="contact-milpac"]').attributes('href')).toBe('https://7cav.us/rosters/profile/4011/');
        expect(links.get('[data-testid="contact-pm"]').text()).toBe('Send Ferreira.D a forum PM (opens in a new tab)');
        expect(links.find('[data-testid="contact-discord-ask"]').exists()).toBe(true);
        expect(row.get('[data-testid="trooper-link"]').find('[data-testid="contact-links"]').exists()).toBe(false);
    });

    it('shows a skeleton while another unit loads', () => {
        const wrapper = factory({ loading: true });

        expect(wrapper.find('table').attributes('aria-busy')).toBe('true');
        expect(wrapper.find('[data-member]').exists()).toBe(false);
    });

    it("keeps / for its own filter while mounted, instead of the shell's trooper search", () => {
        const openSearch = vi.fn();
        const shell = (event) => handleSlash(event, openSearch);
        document.addEventListener('keydown', shell);
        const wrapper = factory();

        document.body.dispatchEvent(new KeyboardEvent('keydown', { key: '/', bubbles: true, cancelable: true }));
        expect(document.activeElement).toBe(wrapper.find('[data-testid="grid-search"]').element);
        expect(openSearch).not.toHaveBeenCalled();

        wrapper.unmount();
        document.body.dispatchEvent(new KeyboardEvent('keydown', { key: '/', bubbles: true, cancelable: true }));
        expect(openSearch).toHaveBeenCalledOnce();
        document.removeEventListener('keydown', shell);
    });
});

describe('sortable columns', () => {
    const memberOrder = (wrapper) =>
        wrapper.findAll('tbody tr').map((tr) => tr.attributes('data-testid')).filter(Boolean);
    const ariaSort = (wrapper, column) => wrapper.find(`[data-testid="th-${column}"]`).attributes('aria-sort');
    const DEFAULT = ['section-2', 'trooper-10', 'trooper-11', 'section-3', 'trooper-13', 'trooper-12'];

    function withDates() {
        const { units, troopers } = roster();
        const dates = {
            10: { joined: '2021-02-01', tig: '2026-05-01' },
            11: { joined: '2025-09-01', tig: '2025-09-01' },
            12: { joined: '2024-01-10', tig: '2024-11-01' },
            13: { joined: '2023-07-01', tig: null },
        };

        return { units, troopers: troopers.map((t) => ({ ...t, ...dates[t.id] })) };
    }

    beforeEach(() => {
        localStorage.clear();
        SHOW_ALL();
        vi.useFakeTimers({ toFake: ['Date'], now: new Date('2026-10-03T12:00:00Z') });
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
        localStorage.clear();
    });

    it('keeps the billet order until a header is clicked, with no column marked sorted', () => {
        const wrapper = factory();

        expect(memberOrder(wrapper)).toEqual(DEFAULT);
        for (const column of ['trooper', 'tis', 'tig', 'rc', 'sp']) expect(ariaSort(wrapper, column)).toBeUndefined();
        expect(wrapper.find('[data-testid="sort-reset"]').exists()).toBe(false);
    });

    it('puts every sort control in a button inside its column header', () => {
        const wrapper = factory();

        for (const key of ['rank', 'name', 'tis', 'tig', 'rc', 'sp']) {
            const control = wrapper.find(`[data-testid="sort-${key}"]`);
            expect(control.element.tagName).toBe('BUTTON');
            expect(control.attributes('type')).toBe('button');
            expect(control.element.closest('th')).not.toBeNull();
        }
    });

    it('sorts by name inside each section, reverses on a second click, and returns to the billet order on a third', async () => {
        const wrapper = factory();

        await wrapper.find('[data-testid="sort-name"]').trigger('click');
        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-10', 'trooper-11', 'section-3', 'trooper-12', 'trooper-13']);
        expect(ariaSort(wrapper, 'trooper')).toBe('ascending');

        await wrapper.find('[data-testid="sort-name"]').trigger('click');
        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-11', 'trooper-10', 'section-3', 'trooper-13', 'trooper-12']);
        expect(ariaSort(wrapper, 'trooper')).toBe('descending');

        await wrapper.find('[data-testid="sort-name"]').trigger('click');
        expect(memberOrder(wrapper)).toEqual(DEFAULT);
        expect(ariaSort(wrapper, 'trooper')).toBeUndefined();
    });

    it('sorts by rank, most senior first, then junior first', async () => {
        const wrapper = factory();

        await wrapper.find('[data-testid="sort-rank"]').trigger('click');
        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-10', 'trooper-11', 'section-3', 'trooper-13', 'trooper-12']);
        expect(ariaSort(wrapper, 'trooper')).toBe('descending');

        await wrapper.find('[data-testid="sort-rank"]').trigger('click');
        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-11', 'trooper-10', 'section-3', 'trooper-12', 'trooper-13']);
        expect(ariaSort(wrapper, 'trooper')).toBe('ascending');
    });

    it('sorts by RC 30d lowest first, keeping the billet order between equals', async () => {
        const wrapper = factory();

        await wrapper.find('[data-testid="sort-rc"]').trigger('click');

        // 1st Section are both at 100%, so the SL stays first; in 2nd Section the at-risk 25% leads.
        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-10', 'trooper-11', 'section-3', 'trooper-12', 'trooper-13']);
        expect(ariaSort(wrapper, 'rc')).toBe('ascending');
        expect(ariaSort(wrapper, 'trooper')).toBeUndefined();
    });

    it('sorts by SP 30d too', async () => {
        const wrapper = factory();

        await wrapper.find('[data-testid="sort-sp"]').trigger('click');
        await wrapper.find('[data-testid="sort-sp"]').trigger('click');

        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-10', 'trooper-11', 'section-3', 'trooper-13', 'trooper-12']);
        expect(ariaSort(wrapper, 'sp')).toBe('descending');
    });

    it('shows time in service and time in grade, and sorts by each, longest first', async () => {
        const wrapper = factory(withDates());

        expect(wrapper.find('[data-testid="trooper-10"] [data-testid="tis"]').text()).toBe('5y 8m');
        expect(wrapper.find('[data-testid="trooper-10"] [data-testid="tig"]').text()).toBe('5m');
        expect(wrapper.find('[data-testid="trooper-11"] [data-testid="tig"]').text()).toBe('1y 1m');
        expect(wrapper.find('[data-testid="trooper-13"] [data-testid="tig"]').text()).toBe('—');

        await wrapper.find('[data-testid="sort-tis"]').trigger('click');
        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-10', 'trooper-11', 'section-3', 'trooper-13', 'trooper-12']);
        expect(ariaSort(wrapper, 'tis')).toBe('descending');

        await wrapper.find('[data-testid="sort-tig"]').trigger('click');
        // An unknown TIG sorts last.
        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-11', 'trooper-10', 'section-3', 'trooper-12', 'trooper-13']);
        expect(ariaSort(wrapper, 'tig')).toBe('descending');
        expect(ariaSort(wrapper, 'tis')).toBeUndefined();

        await wrapper.find('[data-testid="sort-tig"]').trigger('click');
        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-10', 'trooper-11', 'section-3', 'trooper-12', 'trooper-13']);
        expect(ariaSort(wrapper, 'tig')).toBe('ascending');
    });

    it('stops pinning the SL on top while a column sort is on', async () => {
        const wrapper = factory();
        expect(wrapper.find('[data-testid="trooper-10"]').classes()).toContain('is-pin');

        await wrapper.find('[data-testid="sort-name"]').trigger('click');

        expect(wrapper.find('[data-testid="trooper-10"]').classes()).not.toContain('is-pin');
        expect(wrapper.find('[data-testid="trooper-10"] [data-testid="billet"]').text()).toBe('SL');
    });

    it('remembers the choice in this browser, and the reset clears it', async () => {
        const first = factory();
        await first.find('[data-testid="sort-name"]').trigger('click');
        await first.find('[data-testid="sort-name"]').trigger('click');
        first.unmount();

        expect(JSON.parse(localStorage.getItem('roster.orbat.sort'))).toEqual({ key: 'name', dir: 'desc' });

        const second = factory();
        expect(ariaSort(second, 'trooper')).toBe('descending');
        expect(memberOrder(second)).toEqual(['section-2', 'trooper-11', 'trooper-10', 'section-3', 'trooper-13', 'trooper-12']);

        await second.find('[data-testid="sort-reset"]').trigger('click');
        expect(memberOrder(second)).toEqual(DEFAULT);
        expect(localStorage.getItem('roster.orbat.sort')).toBeNull();
    });

    it('still sorts when the browser refuses storage', async () => {
        vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new Error('denied');
        });
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new Error('denied');
        });
        const wrapper = factory();

        await wrapper.find('[data-testid="sort-name"]').trigger('click');

        expect(ariaSort(wrapper, 'trooper')).toBe('ascending');
        expect(memberOrder(wrapper)).toEqual(['section-2', 'trooper-10', 'trooper-11', 'section-3', 'trooper-12', 'trooper-13']);
    });
});

// Live review 11DEC26: the missing-ID warning on every row became a count on the header, and a 0% on a unit that never
// posted a roll call reads quiet, not red.
describe('header counts and quiet figures', () => {
    it('counts troopers without their game ID on the section row, with a quiet mark on each row', () => {
        const { units, troopers } = roster();
        troopers.filter((t) => t.sectionId === 2).forEach((t) => Object.assign(t, { missingGame: 'Arma Reforger', missingGameAutomatic: false }));
        const wrapper = factory({ units, troopers });

        expect(wrapper.find('[data-testid="section-no-id"]').text()).toBe('2 without an Arma Reforger ID');
        const mark = wrapper.find('[data-testid="trooper-10"] [data-testid="missing-identity"]');
        expect(mark.classes()).toContain('text-muted-foreground');
        expect(mark.classes()).not.toContain('text-warning');
    });

    it('keeps the section counts on the same line as its name', () => {
        const wrapper = factory();
        const counts = wrapper.find('[data-testid="section-3"] [data-testid="section-counts"]');

        expect(counts.exists()).toBe(true);
        expect(counts.element.parentElement.classList).toContain('flex-nowrap');
    });

    it('shows a 0% quiet where no roll call was posted, and red where one was', () => {
        const { units, troopers } = roster();
        units.find((u) => u.id === 3).kpis.rc = [0, 8];
        troopers.filter((t) => t.sectionId === 3).forEach((t) => (t.weeks = t.weeks.map(() => null)));
        const quiet = factory({ units, troopers });
        const cell = quiet.find('[data-testid="section-3"] td.text-right');
        expect(cell.classes()).not.toContain('text-destructive');
        expect(cell.attributes('title')).toBe('No roll call posted for this unit in these weeks');

        const posted = roster();
        posted.units.find((u) => u.id === 3).kpis.rc = [0, 8];
        expect(factory(posted).find('[data-testid="section-3"] td.text-right').classes()).toContain('text-destructive');
    });

    it('sets fixed column widths, so headers stay put when a section opens', () => {
        expect(factory().findAll('colgroup col').length).toBe(factory().findAll('thead th').length);
    });
});

describe('Order of battle on a phone', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('puts the billet and MOS under the name in place of their own columns', () => {
        vi.stubGlobal('matchMedia', (query) => ({ matches: query.includes('max-width: 639px'), media: query, addEventListener() {}, removeEventListener() {} }));
        const wrapper = factory();
        const headers = wrapper.findAll('thead th').map((th) => th.text());

        expect(headers).not.toContain('Billet');
        expect(headers).not.toContain('MOS');
        expect(wrapper.find('[data-testid="trooper-10"] [data-testid="billet"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="trooper-10"] [data-testid="under-name"]').text()).toMatch(/^SL/);
    });

    it('shows no line under the name on a wider screen', () => {
        expect(factory().find('[data-testid="under-name"]').exists()).toBe(false);
    });
});
