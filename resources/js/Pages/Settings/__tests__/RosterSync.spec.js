import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import RosterSync from '../RosterSync.vue';
import { pageTrail } from '@/composables/usePageTrail';

const get = vi.fn();
const post = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: (...a) => get(...a), post: (...a) => post(...a) },
    usePage: () => ({ props: { forum: { baseUrl: 'https://forum.example' } } }),
}));
vi.mock('vue-sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

enableAutoUnmount(afterEach);

const run = (over = {}) => ({
    id: 412,
    source: 'roster',
    startedAt: '2026-12-07T17:02:00Z',
    finishedAt: '2026-12-07T17:02:41Z',
    seconds: 41,
    status: 'success',
    trigger: 'schedule',
    by: null,
    unit: null,
    inserted: 2,
    updated: 5,
    inactivated: 1,
    errored: 0,
    needsReview: 0,
    error: null,
    internal: false,
    ...over,
});
const sync = {
    roster: { source: 'milpac', lastSuccessAt: '2026-12-07T17:02:41+00:00', stale: false, lastAttempt: null },
    loa: { source: 'Forum thread', lastSyncedAt: '2026-12-07T17:00:00+00:00', stale: false, neverSynced: false, latestStatus: 'success' },
};

function factory(over = {}) {
    const runs = [run(), run({ id: 411, status: 'failure', error: 'The Cav roster did not answer within 30 seconds.', trigger: 'admin', by: 'Pike.S' })];

    return mount(RosterSync, {
        props: {
            tab: 'roster',
            filters: { period: '7', status: null },
            figures: { nextSyncAt: '2026-12-07T18:00:00Z', troopers: 1184, unplaced: 3 },
            runs: { data: runs, page: 1, lastPage: 1, total: runs.length },
            selected: { ...runs[0], changes: [{ kind: 'moved', trooperId: 7, trooper: 'PFC Brandt.L', from: '2/1/A/1-7', to: '1/1/A/1-7' }], loa: null },
            sync,
            ...over,
        },
        attachTo: document.body,
    });
}

describe('Roster sync page (10.8)', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        post.mockClear();
    });

    it('shows the figures strip: last good sync, next sync, troopers in the cache and those not placed', () => {
        const figures = factory().get('[data-testid="sync-figures"]').text();

        expect(figures).toContain('Last successful sync');
        expect(figures).toContain('Next sync');
        expect(figures).toContain('1,184');
        expect(figures).toContain('Not placed in a section3');
    });

    it('lists the runs in one table with status, changes, time taken, who started them and why one failed', () => {
        const rows = factory().findAll('[data-testid="runs"] tbody tr');

        expect(rows[0].text()).toContain('Succeeded');
        expect(rows[0].text()).toContain('8');
        expect(rows[0].text()).toContain('41 s');
        expect(rows[0].text()).toContain('Schedule');
        expect(rows[1].text()).toContain('Failed');
        expect(rows[1].text()).toContain('Pike.S');
        expect(rows[1].text()).toContain('The Cav roster did not answer within 30 seconds.');
        expect(rows[1].find('a').attributes('href')).toBe('/settings/roster-sync?run=411');
    });

    it('lists no Troopers read column, as the runs do not record it', () => {
        expect(factory().findAll('[data-testid="runs"] th').map((th) => th.text())).toEqual(['Started (Zulu)', 'Status', 'Changed', 'Took', 'Started by', 'Note']);
    });

    it('narrows the runs by a period button and a dashed Status chip, each a visit keeping the other filter', async () => {
        const wrapper = factory({ filters: { period: '30', status: null } });
        const inBody = (selector) => document.body.querySelector(selector);

        expect(wrapper.get('[data-testid="filter-period"]').text()).toBe('Last 30 days');
        const chip = wrapper.get('[data-testid="filter-status"]');
        expect(chip.text()).toBe('Status');
        expect(chip.classes()).toContain('border-dashed');

        await chip.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        inBody('[data-testid="filter-status-failure"]').click();
        await flushPromises();
        expect(get.mock.calls.at(-1)[0]).toBe('/settings/roster-sync?period=30&status=failure');

        await wrapper.get('[data-testid="filter-period"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();
        inBody('[data-testid="filter-period-7"]').click();
        await flushPromises();
        expect(get.mock.calls.at(-1)[0]).toBe('/settings/roster-sync');
    });

    it('hides the quiet runs by default, says how many, and shows them on a visit that keeps the filters', async () => {
        const wrapper = factory({ filters: { period: '30', status: null, quiet: null }, quietCount: 160 });

        expect(wrapper.get('[data-testid="quiet-runs"]').text()).toContain('160 quiet runs that changed nothing are hidden.');
        await wrapper.get('[data-testid="quiet-runs-toggle"]').trigger('click');
        expect(get.mock.calls.at(-1)[0]).toBe('/settings/roster-sync?period=30&quiet=shown');

        const shown = factory({ filters: { period: '7', status: null, quiet: 'shown' }, quietCount: 1 });
        expect(shown.get('[data-testid="quiet-runs"]').text()).toContain('Showing 1 quiet run that changed nothing.');
        await shown.get('[data-testid="quiet-runs-toggle"]').trigger('click');
        expect(get.mock.calls.at(-1)[0]).toBe('/settings/roster-sync');

        expect(factory().find('[data-testid="quiet-runs"]').exists()).toBe(false);
    });

    it('says when every run in the list was quiet', () => {
        const none = { runs: { data: [], page: 1, lastPage: 1, total: 0 }, selected: null, quietCount: 12 };

        expect(factory(none).get('[data-testid="no-runs"]').text()).toBe('Every run here succeeded and changed nothing.');
    });

    it('fills the Status chip in once set', () => {
        const chip = factory({ filters: { period: '7', status: 'failure' } }).get('[data-testid="filter-status"]');

        expect(chip.text()).toBe('Status: Failed');
        expect(chip.classes()).not.toContain('border-dashed');
    });

    it('opens the picked run in a flyout with its summary and the moves it wrote', async () => {
        factory();
        await flushPromises();
        const flyout = document.body.querySelector('[data-slot="record-flyout"]');

        expect(flyout.querySelector('[data-testid="run-summary"]').textContent).toBe('Succeeded in 41 s · 2 troopers added, 5 updated, 1 left · started by the schedule');
        expect(flyout.querySelector('[data-testid="run-changes"]').textContent).toContain('2/1/A/1-7 to 1/1/A/1-7');
    });

    it("shows a failed run's error in the flyout", async () => {
        const failed = run({ id: 411, status: 'failure', error: 'The Cav roster did not answer within 30 seconds.' });
        factory({ selected: { ...failed, changes: [], loa: null } });
        await flushPromises();

        expect(document.body.querySelector('[data-testid="run-error"]').textContent).toContain('did not answer within 30 seconds');
        expect(document.body.querySelector('[data-testid="no-changes"]').textContent.trim()).toBe('No placement moves recorded before the run stopped.');
    });

    it('says when no run has happened yet, and when the filters match none', () => {
        const none = { runs: { data: [], page: 1, lastPage: 1, total: 0 }, selected: null };

        expect(factory({ ...none, filters: { period: 'all', status: null } }).get('[data-testid="no-runs"]').text()).toBe('No roster sync has run yet.');
        expect(factory(none).get('[data-testid="no-runs"]').text()).toBe('No runs match these filters.');
    });

    it('shows the last org import, with the full report after an import run from here', () => {
        const lastImport = { at: '2026-12-06T10:00:00Z', by: 'Pike.S' };
        const importResult = { unitsCreated: 2, mappingsCreated: 14, mappingsRepointed: 1, skippedTitles: ['Ghost Position'] };

        expect(factory({ lastImport }).get('[data-testid="last-import"]').text()).toContain('by Pike.S');
        const card = factory({ lastImport, importResult }).get('[data-testid="last-import"]').text();
        expect(card).toContain('created 2 units and 14 billet mappings');
        expect(card).toContain('Skipped 1 position');
        expect(card).toContain('Ghost Position');
    });

    it('opens the LOA screen from a button, with no tab row, and the LOA screen adds its step under Roster sync', () => {
        const roster = factory();
        expect(roster.find('[role="tablist"]').exists()).toBe(false);
        expect(roster.find('[data-testid="tab-loa"]').attributes('href')).toBe('/settings/roster-sync?tab=loa');
        expect(roster.find('h1').text()).toBe('Roster sync');
        expect(pageTrail.value).toEqual([]);
        roster.unmount();

        const loa = run({ source: 'loa' });
        const wrapper = factory({ tab: 'loa', runs: { data: [loa], page: 1, lastPage: 1, total: 1 }, selected: { ...loa, changes: null, loa: null }, review: { rows: [], total: 0 } });
        expect(wrapper.find('h1').text()).toBe('LOA sync');
        expect(pageTrail.value).toEqual([{ label: 'LOA', href: null }]);
        expect(wrapper.find('[data-testid="run-detail"] h2').text()).toBe(`Run ${wrapper.find('[data-testid="run-412"] .font-mono').text()}`);
        expect(wrapper.find('[data-testid="run-412"]').text()).toContain('Schedule');
        expect(wrapper.find('[data-testid="run-412"]').text()).not.toContain('The schedule');
        expect(wrapper.find('[data-testid="run-detail"] [data-testid="loa-review"]').exists()).toBe(true);
    });

    it('lists the leave posts kept for review on the LOA tab, with the rule and a link to each thread', () => {
        const loa = run({ source: 'loa', inserted: 3, updated: 1, needsReview: 1 });
        const review = { rows: [{ id: 1, trooper: 'PVT Ferreira.N', matched: true, unit: '2/1/A/1-7', type: 'LOA', raw: 'after the holidays', why: 'No end date', threadId: 812, postedAt: null }], total: 3 };
        const wrapper = factory({ tab: 'loa', runs: { data: [loa], page: 1, lastPage: 1, total: 1 }, selected: { ...loa, changes: null, loa: { status: 'success', unread: 0, needsReview: 1, failure: null, problems: [] } }, review });
        const panel = wrapper.find('[data-testid="loa-review"]');

        expect(wrapper.find('[data-testid="run-summary"]').text()).toBe('3 new · 1 updated · 1 in review · took 41 s');
        expect(panel.text()).toContain('Never guessed, never counted as absence.');
        expect(panel.find('[data-testid="review-row"]').text()).toContain('PVT Ferreira.N');
        expect(panel.find('a').attributes('href')).toBe('https://forum.example/threads/812/');
        expect(panel.text()).toContain('2 more not listed.');
        expect(wrapper.find('[data-testid="roster-sync-now"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="loa-sync-now"]').text()).toBe('Sync now');
        expect(wrapper.find('[data-testid="loa-sync"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Leave from');
    });

    it("starts an LOA sync from the LOA screen's Sync now", async () => {
        const loa = run({ source: 'loa' });
        const wrapper = factory({ tab: 'loa', runs: { data: [loa], page: 1, lastPage: 1, total: 1 }, selected: { ...loa, changes: null, loa: null }, review: { rows: [], total: 0 } });
        await wrapper.get('[data-testid="loa-sync-now"]').trigger('click');

        expect(post.mock.calls.at(-1)[0]).toBe('/settings/loa-sync');
    });

    it('starts a sync and an import through the existing endpoints', async () => {
        const wrapper = factory();
        await wrapper.find('[data-testid="roster-sync-now"]').trigger('click');
        await wrapper.find('[data-testid="import-from-cav"]').trigger('click');

        expect(post.mock.calls.map((call) => call[0])).toEqual(['/settings/roster-sync', '/settings/org-structure/import']);
        expect(wrapper.find('[data-testid="import-from-cav"] svg').exists()).toBe(false);
    });
});
