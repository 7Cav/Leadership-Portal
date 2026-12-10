import { afterEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import RosterSync from '../RosterSync.vue';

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
            runs: { data: runs, page: 1, lastPage: 1, total: runs.length },
            selected: { ...runs[0], changes: [{ kind: 'moved', trooperId: 7, trooper: 'PFC Brandt.L', from: '2/1/A/1-7', to: '1/1/A/1-7' }], loa: null },
            sync,
            ...over,
        },
        attachTo: document.body,
    });
}

describe('Roster sync page (10.8)', () => {
    it('lists the runs newest first with who started them, a status and the changes or the failure', () => {
        const rows = factory().findAll('[data-testid="runs"] li');

        expect(rows[0].text()).toContain('the schedule · 8 changes');
        expect(rows[0].text()).toContain('Succeeded');
        expect(rows[1].text()).toContain('Pike.S · The Cav roster did not answer within 30 seconds.');
        expect(rows[1].text()).toContain('Failed');
        expect(rows[0].find('a').attributes('aria-current')).toBe('true');
        expect(rows[1].find('a').attributes('href')).toBe('/settings/roster-sync?run=411');
    });

    it('sums up the picked run and lists the moves it wrote', () => {
        const wrapper = factory();

        expect(wrapper.find('[data-testid="run-summary"]').text()).toBe('Succeeded in 41 s · 2 troopers added, 5 updated, 1 left · started by the schedule');
        expect(wrapper.find('[data-testid="run-changes"] tbody tr').text()).toContain('2/1/A/1-7 to 1/1/A/1-7');
    });

    it("shows a failed run's error", () => {
        const failed = run({ id: 411, status: 'failure', error: 'The Cav roster did not answer within 30 seconds.' });
        const wrapper = factory({ selected: { ...failed, changes: [], loa: null } });

        expect(wrapper.find('[data-testid="run-error"]').text()).toContain('did not answer within 30 seconds');
        expect(wrapper.find('[data-testid="no-changes"]').text()).toBe('The run stopped before it changed anything.');
    });

    it('says when no run has happened yet', () => {
        expect(factory({ runs: { data: [], page: 1, lastPage: 1, total: 0 }, selected: null }).find('[data-testid="no-runs"]').text()).toContain('No roster sync has run yet');
    });

    it('lists the leave posts kept for review on the LOA tab, with the rule and a link to each thread', () => {
        const loa = run({ source: 'loa', inserted: 3, updated: 1, needsReview: 1 });
        const review = { rows: [{ id: 1, trooper: 'PVT Ferreira.N', matched: true, unit: '2/1/A/1-7', type: 'LOA', raw: 'after the holidays', why: 'No end date', threadId: 812, postedAt: null }], total: 3 };
        const wrapper = factory({ tab: 'loa', runs: { data: [loa], page: 1, lastPage: 1, total: 1 }, selected: { ...loa, changes: null, loa: { status: 'success', unread: 0, needsReview: 1, failure: null, problems: [] } }, review });
        const panel = wrapper.find('[data-testid="loa-review"]');

        expect(wrapper.find('[data-testid="run-summary"]').text()).toContain('3 new · 1 updated · 1 in review');
        expect(panel.text()).toContain('never guessed and never counted as absence');
        expect(panel.find('[data-testid="review-row"]').text()).toContain('PVT Ferreira.N');
        expect(panel.find('a').attributes('href')).toBe('https://forum.example/threads/812/');
        expect(panel.text()).toContain('2 more not listed.');
        expect(wrapper.find('[data-testid="roster-sync-now"]').exists()).toBe(false);
    });

    it('starts a sync and an import through the existing endpoints', async () => {
        const wrapper = factory();
        await wrapper.find('[data-testid="roster-sync-now"]').trigger('click');
        await wrapper.find('[data-testid="import-from-cav"]').trigger('click');

        expect(post.mock.calls.map((call) => call[0])).toEqual(['/settings/roster-sync', '/settings/org-structure/import']);
    });
});
