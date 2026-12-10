import { describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { mount } from '@vue/test-utils';
import MatrixView from '../MatrixView.vue';
import { CURRENT, roster, trooper, WEEKS } from './fixture';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

// Section scope (the story's "section" screen: figures, toolbar, split week cells): the fixture's root read as a section.
function sectionRoster() {
    const { units, troopers } = roster();

    return { units: [{ ...units[0], type: 'section' }, ...units.slice(1)], troopers };
}

function factory({ section = false, ...props } = {}) {
    const { units, troopers } = section ? sectionRoster() : roster();

    return mount(MatrixView, {
        props: { units, troopers, weeks: WEEKS, currentWeek: CURRENT, query: '', filter: 'all', expandAll: true, ...props },
        attachTo: document.body,
    });
}

describe('Attendance matrix (roster-s3)', () => {
    it('scrolls in its own box with the week headers in view, at every width', () => {
        expect(factory().find('thead').element.parentElement.parentElement.dataset.stickyHead).toBe('box');
    });

    it('names a trooper by rank and name only, without the billet, and dims the weeks before the last eight (Story 10.9)', () => {
        const wrapper = factory({ section: true });
        const row = wrapper.get('[data-testid="matrix-trooper-11"]');

        expect(row.get('td.sl').text()).not.toContain('Combat Medic');
        const cells = row.findAll('td.wk .roster-cc');
        expect(cells.slice(0, 12).every((c) => c.classes('opacity-55'))).toBe(true);
        expect(cells.slice(12).some((c) => c.classes('opacity-55'))).toBe(false);
    });

    it('shows the status, RC and SP 30d, then 20 week columns with month ticks and the current week outlined', () => {
        const head = factory({ section: true }).findAll('thead th');

        // The trooper, status, RC and SP, 20 weeks, and the filler that keeps the cells their size.
        expect(head).toHaveLength(1 + 3 + 20 + 1);
        expect(head.slice(1, 4).map((th) => th.text())).toEqual(['Status', 'RC 30d', 'SP 30d']);
        expect(head[23].classes()).toContain('is-now');
        expect(head[23].text()).toContain('Week ending 09OCT');
        // The first week is a week before June starts, so its May is left out rather than touch JUN.
        const ticks = head.slice(4, 24).map((th) => th.find('.tick').text());
        expect(ticks[0]).toBe('');
        expect(ticks.filter(Boolean)[0]).toMatch(/^[A-Z]{3}$/);
    });

    it('drops RC and SP 30d in the 8-week view, as the mockup does', async () => {
        const wrapper = factory({ section: true });
        await wrapper.find('[data-testid="window-8"]').trigger('click');

        expect(wrapper.findAll('thead th').map((th) => th.text()).slice(0, 2)).toEqual(['Trooper', 'Status']);
        expect(wrapper.findAll('thead th.sum')).toHaveLength(0);
    });

    it('rolls sections into folded summary rows at platoon scope, each opening on its own', async () => {
        const wrapper = factory({ expandAll: false });

        expect(wrapper.find('[data-testid="agg-2"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="matrix-toggle-2"]').attributes('aria-expanded')).toBe('false');
        expect(wrapper.find('[data-testid="matrix-trooper-10"]').exists()).toBe(false);
        await wrapper.find('[data-testid="matrix-toggle-2"]').trigger('click');
        expect(wrapper.find('[data-testid="matrix-trooper-10"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="matrix-toggle-3"]').attributes('aria-expanded')).toBe('false');
    });

    it("counts everyone in the week's roll call on a section row, an open roll call's unsigned too, and leaves LOA out", () => {
        const { units, troopers } = roster();
        // Section 3 this week: Reyes.M has not signed yet, Tanaka.H signed, and a third trooper is on LOA.
        const away = { ...troopers[3], id: 14, name: 'Okafor.B', displayName: 'PFC Okafor.B', loaWeeks: [CURRENT], weeks: WEEKS.map(() => ({ rollcall: 'unsigned', status: null, source: null, held: true })) };
        const wrapper = mount(MatrixView, { props: { units, troopers: [...troopers, away], weeks: WEEKS, currentWeek: CURRENT, query: '', filter: 'all', expandAll: true }, attachTo: document.body });
        const cells = wrapper.find('[data-testid="agg-3"]').findAll('.cc-focus');

        expect(cells[19].attributes('aria-label')).toContain('Roll call 1 of 2 signed.');
        expect(wrapper.find('[data-testid="matrix-trooper-14"]').findAll('.cc-focus')[19].attributes('aria-label')).toContain('Roll call: On LOA. SP: On LOA.');
    });

    it('slashes missed and unsigned cells so colour is not the only cue', () => {
        const row = factory({ section: true }).find('[data-testid="matrix-trooper-12"]');
        // The state class on each half of a week's cell, top (rollcall) then bottom (SP).
        // `roster-h--bad` is the one WeekCell draws with the slash.
        const halves = (i) => row.findAll('.roster-cc')[i].findAll('.roster-h').map((half) => half.classes().find((c) => c.startsWith('roster-h--')));

        // Week 17: unsigned and missed. Both halves are slashed, and the cell names both states in words.
        expect(halves(17)).toEqual(['roster-h--bad', 'roster-h--bad']);
        expect(row.findAll('.cc-focus')[17].attributes('aria-label')).toContain('Roll call: Unsigned. SP: Not attended.');
        // Week 16: signed and present, so neither half is slashed.
        expect(halves(16)).toEqual(['roster-h--ok', 'roster-h--ok']);
    });

    it('shows HQ staff as no section that week and a departed trooper as left, not unsigned (#623)', () => {
        const { units, troopers } = roster();
        const blank = (t) => ({ ...t, weeks: t.weeks.map(() => null) });
        const changed = troopers.map((t) => (t.id === 12 ? { ...blank(t), inSection: t.weeks.map(() => false) } : t.id === 10 ? { ...blank(t), departed: true, departedAt: '2026-09-01' } : t));
        const mountWith = (filter) => mount(MatrixView, { props: { units, troopers: changed, weeks: WEEKS, currentWeek: CURRENT, query: '', filter, expandAll: true }, attachTo: document.body });

        const staff = mountWith('all').find('[data-testid="matrix-trooper-12"]').findAll('.cc-focus');
        expect(staff[19].attributes('aria-label')).toContain('Roll call: No section that week. SP: No section that week.');
        const gone = mountWith('departed').find('[data-testid="matrix-trooper-10"]').findAll('.cc-focus');
        expect(gone[19].attributes('aria-label')).toContain('Roll call: Left the Cav. SP: Left the Cav.');
    });

    it("reads a line HQ staff member's weeks from their staff reports, with the reports in place of at-risk", async () => {
        const { units, troopers } = sectionRoster();
        const report = { attended: true, practiceType: 'sp', presenceType: 'office_hour', officeHour: { date: '2026-09-29' }, practices: ['1/1/A/1-7'] };
        const at = (i) => (i === 19 ? { state: 'open', hq: '1/A/1-7', sent: false, report: null } : i === 18 ? { state: 'met', hq: '1/A/1-7', sent: true, report } : i === 17 ? { state: 'loa', hq: '1/A/1-7', sent: false, report: null } : { state: 'notSent', hq: '1/A/1-7', sent: false, report: null });
        const staff = { ...troopers[2], kpis: null, weeks: WEEKS.map(() => null), inSection: WEEKS.map(() => false), staffWeeks: WEEKS.map((w, i) => at(i)), staffReports: { met: 1, due: 3, weeks: 4 } };
        const wrapper = mount(MatrixView, { props: { units, troopers: [troopers[0], troopers[1], staff, troopers[3]], weeks: WEEKS, currentWeek: CURRENT, query: '', filter: 'all', expandAll: true }, attachTo: document.body });
        const row = wrapper.find('[data-testid="matrix-trooper-12"]');
        const cells = row.findAll('.cc-focus');

        const halves = (i) => cells[i].findAll('.roster-h').map((h) => h.classes().find((c) => c.startsWith('roster-h--')));

        expect(cells[18].attributes('aria-label')).toContain('Staff report from 1/A/1-7: Sent. Accountability: Met the rule.');
        expect(cells[16].attributes('aria-label')).toContain('Staff report from 1/A/1-7: Not sent. Accountability: Not met, no report sent.');
        expect(halves(18)).toEqual(['roster-h--staff-sent', 'roster-h--staff-met']);
        expect(halves(16)).toEqual(['roster-h--staff-notSent', 'roster-h--staff-short']);
        expect(halves(19)).toEqual(['roster-h--staff-open', 'roster-h--staff-na']);
        expect(halves(17)).toEqual(['roster-h--loa', 'roster-h--staff-na']);
        expect(cells[18].find('[data-testid="staff-sent"]').exists()).toBe(true);
        expect(cells[18].find('[data-testid="staff-accountability"]').exists()).toBe(true);
        expect(row.find('[data-testid="matrix-staff-reports"]').text()).toBe('Reports 1 of 3 met');
        expect(wrapper.find('[data-testid="legend-staff-sent"]').text()).toContain('Not sent');
        expect(wrapper.find('[data-testid="legend-staff-met"]').text()).toContain('Not applicable');

        await nextTick();
        wrapper.find('[data-tip="m:12:18"]').element.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
        await nextTick();
        const tip = document.body.querySelector('[data-testid="roster-tip"]').textContent;
        expect(tip).toContain('Sent');
        expect(tip).toContain('Met the rule');
        expect(tip).toContain('Yes: 1/1/A/1-7');
        expect(tip).toContain('Office hour (29SEP26)');
        wrapper.unmount();
    });

    it('narrows to 8 weeks', async () => {
        const wrapper = factory({ section: true });
        await wrapper.find('[data-testid="window-8"]').trigger('click');

        expect(wrapper.findAll('thead th.wk')).toHaveLength(8);
    });

    it('keeps the week window when the active button is pressed again', async () => {
        const wrapper = factory({ section: true });
        await wrapper.find('[data-testid="window-20"]').trigger('click');

        expect(wrapper.findAll('thead th.wk')).toHaveLength(20);
        expect(wrapper.find('[data-testid="window-20"]').attributes('data-state')).toBe('on');
    });

    it('sorts worst first inside each section, keeping the sections in org order, and back to it from the status header', async () => {
        const wrapper = factory();
        // At platoon scope the sort waits in the More menu (Story 10.9 story match).
        wrapper.vm.$.setupState.sortKey = 'status';
        await nextTick();

        const order = wrapper.findAll('tbody tr').map((tr) => tr.attributes('data-testid')).filter(Boolean);
        expect(order.indexOf('agg-2')).toBeLessThan(order.indexOf('agg-3'));
        expect(order[order.indexOf('agg-3') + 1]).toBe('matrix-trooper-12');
    });

    it('puts the at-risk section on top only for At-risk first (review findings)', async () => {
        const wrapper = factory();
        wrapper.vm.$.setupState.sortKey = 'risk';
        await nextTick();

        const order = wrapper.findAll('tbody tr').map((tr) => tr.attributes('data-testid')).filter(Boolean);
        expect(order[0]).toBe('agg-3');
        expect(order[1]).toBe('matrix-trooper-12');
    });

    it('moves focus between cells with the arrow keys and opens on Enter', async () => {
        const wrapper = factory();
        const first = wrapper.find('[data-nav][data-r="0"][data-c="0"]');
        first.element.focus();

        await first.trigger('keydown', { key: 'ArrowRight' });
        expect(document.activeElement.dataset.c).toBe('1');
        await wrapper.find('[data-nav][data-r="0"][data-c="1"]').trigger('keydown', { key: 'End' });
        expect(document.activeElement.dataset.c).toBe('20');
        await wrapper.find('[data-nav][data-r="0"][data-c="20"]').trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement.dataset.r).toBe('1');

        await wrapper.find('[data-nav][data-r="1"][data-c="20"]').trigger('keydown', { key: 'Enter' });
        // Worst first inside the first section in org order.
        expect(wrapper.emitted('open')).toEqual([[10]]);
        wrapper.unmount();
    });

    it('shows a tooltip with status and source for a cell', async () => {
        const wrapper = factory();
        await nextTick();
        wrapper.find('[data-tip="m:12:19"]').element.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
        await nextTick();

        const tip = document.body.querySelector('[data-testid="roster-tip"]');
        expect(tip.textContent).toContain('Reyes.M, week 03OCT26 to 09OCT26 (this week)');
        expect(tip.textContent).toContain('Not attended');
        expect(tip.textContent).toContain('Manual, section leader');
        wrapper.unmount();
    });

    it('shows flat rows plus a section average at section scope', () => {
        const { units, troopers } = roster();
        const wrapper = mount(MatrixView, {
            props: { units: [units[1]], troopers: troopers.filter((t) => t.sectionId === 2), weeks: WEEKS, currentWeek: CURRENT, query: '', filter: 'all' },
        });

        expect(wrapper.text()).toContain('Section average');
        expect(wrapper.find('[data-testid="agg-2"]').classes()).toContain('tr-avg');
    });

    it('names one status per trooper: at risk, leave in review, leave with its end, joined, make-up, all clear', () => {
        const { units, troopers } = roster();
        const makeup = { rollcall: 'will_attend', status: 'makeup', source: 'manual', held: true };
        const rows = [
            troopers[0],
            { ...troopers[1], joined: '2026-09-20' },
            troopers[2],
            { ...troopers[3], loa: { state: 'covered', typeLabel: 'ELOA', endsAt: '2026-10-21', ended: false } },
            trooper(14, 3, { name: 'Okafor.N', loa: { state: 'needs_review', typeLabel: 'LOA', endsAt: null } }),
            trooper(15, 3, { name: 'Lind.K', weeks: WEEKS.map((w, i) => (i === 18 ? makeup : { rollcall: 'will_attend', status: 'present', source: 'manual', held: true })) }),
        ];
        const loaSync = { source: 'the forum LOA threads', lastSyncedAt: '2026-10-08T11:00:00+00:00', stale: false, neverSynced: false };
        const wrapper = mount(MatrixView, { props: { units, troopers: rows, weeks: WEEKS, currentWeek: CURRENT, query: '', filter: 'all', loaSync, expandAll: true }, attachTo: document.body });
        const status = (id) => wrapper.find(`[data-testid="matrix-trooper-${id}"] [data-testid="matrix-status"]`);

        expect(status(12).text()).toBe('At risk · 3 missed');
        expect(status(14).text()).toBe('LOA · needs review');
        expect(status(14).find('[data-slot="status-label"]').attributes('title')).toContain('From the forum LOA threads, synced 08OCT26');
        expect(status(13).text()).toBe('ELOA · ends 21OCT26');
        expect(status(11).text()).toBe('Joined 20SEP26');
        expect(status(15).text()).toBe('Make-up logged');
        expect(status(10).text()).toBe('All clear');
        expect(wrapper.find('[data-testid="matrix-trooper-12"]').classes()).toContain('is-risk');

        // Worst first inside a section: at risk, then the leave in review, then the leave.
        const order = wrapper.findAll('tbody tr').map((tr) => tr.attributes('data-testid')).filter((id) => id?.startsWith('matrix-trooper-'));
        expect(order.slice(order.indexOf('matrix-trooper-12'), order.indexOf('matrix-trooper-12') + 3)).toEqual(['matrix-trooper-12', 'matrix-trooper-14', 'matrix-trooper-13']);
        wrapper.unmount();
    });

    it('shows the figures over the unit, with leave in review beside On LOA, and an en dash before any LOA sync', async () => {
        const { units, troopers } = sectionRoster();
        const rows = [...troopers, trooper(14, 3, { loa: { state: 'needs_review', typeLabel: 'LOA', endsAt: null } })];
        const wrapper = mount(MatrixView, { props: { units: [{ ...units[0], kpis: { ...units[0].kpis, onLoa: 1 } }, ...units.slice(1)], troopers: rows, weeks: WEEKS, currentWeek: CURRENT, query: '', filter: 'all', loaSync: { neverSynced: false } } });
        const figures = wrapper.find('[data-testid="matrix-figures"]');

        expect(figures.findAll('dt').map((dt) => dt.text())).toEqual(['Strength', 'RC 30d', 'SP 30d', 'On LOA', 'At risk']);
        expect(wrapper.find('[data-testid="figure-loa"]').text()).toContain('1');
        expect(wrapper.find('[data-testid="figure-loa-review"]').text()).toBe('+1 in review');

        await wrapper.setProps({ loaSync: { neverSynced: true } });
        expect(wrapper.find('[data-testid="figure-loa"]').text()).toContain('–');
        expect(wrapper.find('[data-testid="figure-loa-review"]').exists()).toBe(false);
    });

    it('notes that Platoon HQ files a staff report at platoon scope, in the one-line legend', () => {
        expect(factory().find('[data-testid="matrix-hq-note"]').text()).toBe('Green 90% and up, light green 75%, amber 60%, red below. Platoon HQ files a staff report instead of a roll call.');
    });

    it('draws platoon scope as the story: plain number columns, no figures or toolbar, the section name and callsign only (Story 10.9 story match)', () => {
        const wrapper = factory({ expandAll: false });

        expect(wrapper.find('[data-testid="matrix-figures"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="matrix-toolbar"]').isVisible()).toBe(false);
        expect(wrapper.findAll('thead th').slice(0, 7).map((th) => th.text())).toEqual(['Section', 'Strength', 'RC 30d', 'SP 30d', 'On LOA', 'At risk', 'SP attended, last 20 weeks']);
        expect(wrapper.find('[data-testid="matrix-toggle-2"]').text()).toBe('1st Section1/1/A/1-7');
        expect(wrapper.find('[data-testid="agg-strength-2"]').text()).toBe('2');
        expect(wrapper.find('[data-testid="agg-2"]').findAll('[data-share]')).toHaveLength(20);
    });

    it('lists the section leader as a row of the open section (Story 10.9 story match)', async () => {
        const wrapper = factory({ expandAll: false });
        await wrapper.find('[data-testid="matrix-toggle-2"]').trigger('click');

        expect(wrapper.find('[data-testid="matrix-trooper-10"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="matrix-trooper-10"] [data-testid="matrix-status"]').attributes('colspan')).toBe('5');
    });
});
