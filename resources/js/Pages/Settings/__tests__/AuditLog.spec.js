import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import AuditLog from '../AuditLog.vue';
import { chooseSearch, searchLabels, searchSelect, searchValue } from '@/testing/searchSelect';

const getSpy = vi.fn();
const copySpy = vi.fn();

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    router: { get: (...args) => getSpy(...args) },
}));

vi.mock('@/lib/clipboard', () => ({ copyText: (...args) => copySpy(...args) }));

const ENTRY = {
    id: 1,
    actor: 'jsmith',
    onBehalfOf: null,
    action: 'unit.created',
    target_type: 'Unit',
    target_id: '7',
    subject: null,
    changes: [],
    link: null,
    page: null,
    reason: 'Reorganizing the chain of command',
    content_digest: 'abc123def4567890fedcba',
    created_at: '2026-05-30T14:22:00Z',
};

const ENTRIES = { data: [ENTRY], total: 1, from: 1, to: 1, current_page: 1, last_page: 1, prev_page_url: null, next_page_url: null };

const ACTOR_OPTIONS = [{ id: 10, username: 'jsmith' }];
const ACTION_OPTIONS = ['unit.created', 'unit.moved', 'brand.new_thing'];

// The flyout renders its content in place while open, so the tests read it beside the list.
const RecordFlyout = {
    name: 'RecordFlyout',
    props: ['open', 'title', 'kind', 'path'],
    emits: ['update:open'],
    template: '<section v-if="open" data-testid="flyout"><h2 data-testid="flyout-title">{{ title }}</h2><p data-testid="flyout-kind">{{ kind }} · {{ path }}</p><slot /></section>',
};

function makeWrapper(overrides = {}) {
    return mount(AuditLog, {
        props: { entries: ENTRIES, filters: {}, actorOptions: ACTOR_OPTIONS, actionOptions: ACTION_OPTIONS, ...overrides },
        global: { stubs: { RecordFlyout } },
    });
}

const withEntries = (...data) => ({ entries: { ...ENTRIES, data } });

describe('Settings/AuditLog', () => {
    beforeEach(() => {
        getSpy.mockClear();
        copySpy.mockClear();
    });

    it('has Make-up checks as its second tab', () => {
        const wrapper = makeWrapper();
        const links = wrapper.get('[data-testid="audit-log-tabs"]').findAll('a').map((a) => [a.text(), a.attributes('href'), a.attributes('aria-current') ?? null]);
        expect(links).toEqual([
            ['Changes', '/settings/audit-log', 'page'],
            ['Make-up checks', '/settings/makeup-checks', null],
        ]);
    });

    it('reads each entry as a sentence: who, the action in words, and what it was done to, with its reason and Zulu time', () => {
        const row = makeWrapper().get('[data-testid="entry-row-1"]');

        expect(row.text()).toContain('jsmith created a unit');
        expect(row.get('[data-testid="subject-1"]').text()).toBe('Unit #7');
        expect(row.text()).toContain('Reorganizing the chain of command');
        expect(row.text()).toContain('14 22Z');
        expect(row.text()).not.toContain('unit.created');
    });

    it('groups the entries by day, newest first, under a day heading in the portal format', () => {
        const wrapper = makeWrapper(withEntries(ENTRY, { ...ENTRY, id: 2, created_at: '2026-05-30T09:00:00Z' }, { ...ENTRY, id: 3, created_at: '2026-05-29T22:00:00Z' }));

        expect(wrapper.findAll('th[scope="rowgroup"]').map((th) => th.text())).toEqual(['Sat 30MAY26', 'Fri 29MAY26']);
        expect(wrapper.get('[data-testid="day-2026-05-30"]').findAll('[data-testid^="entry-row-"]')).toHaveLength(2);
    });

    it('shows a raw action key it has no label for as it is', () => {
        expect(makeWrapper(withEntries({ ...ENTRY, action: 'brand.new_thing' })).get('[data-testid="entry-row-1"]').text()).toContain('jsmith brand.new_thing');
    });

    it('names the target by its subject, else the page that shows it', () => {
        const wrapper = makeWrapper(withEntries({ ...ENTRY, subject: 'Practice slot 1/2/B/2-7' }, { ...ENTRY, id: 2, link: { href: '/roster?unit=7', label: '1/A/1-7' } }));

        expect(wrapper.get('[data-testid="subject-1"]').text()).toBe('Practice slot 1/2/B/2-7');
        expect(wrapper.get('[data-testid="subject-2"]').text()).toBe('1/A/1-7');
    });

    it('says who an Admin was acting as, in red', () => {
        const flag = makeWrapper(withEntries({ ...ENTRY, onBehalfOf: 'Vasquez.R' })).get('[data-testid="on-behalf-of"]');

        expect(flag.text()).toBe('acting as Vasquez.R');
        expect(flag.classes()).toContain('text-destructive');
    });

    it('marks an entry with no reason without leaving the cell blank', () => {
        expect(makeWrapper(withEntries({ ...ENTRY, reason: null })).get('[data-testid="entry-row-1"]').text()).toContain('None given');
    });

    it('opens an entry in the flyout: target type and ID, the changes field by field, where to see it, where it was done, and the digest', async () => {
        const wrapper = makeWrapper(
            withEntries({
                ...ENTRY,
                onBehalfOf: 'Vasquez.R',
                subject: 'Practice slot 1/2/B/2-7',
                changes: [
                    { field: 'Slot', from: null, to: 'Wed 2359Z' },
                    { field: 'And 3 more', from: null, to: null },
                ],
                link: { href: '/rollcall/7?week=2026-10-03', label: '2/1/A/1-7 roll call' },
                page: { href: '/rollcall/7?week=2026-11-14', label: 'Roll call' },
            }),
        );
        expect(wrapper.find('[data-testid="flyout"]').exists()).toBe(false);

        await wrapper.get('[data-testid="entry-row-1"]').trigger('click');
        const flyout = wrapper.get('[data-testid="flyout"]');

        expect(flyout.get('[data-testid="flyout-title"]').text()).toBe('Created a unit');
        expect(flyout.get('[data-testid="flyout-kind"]').text()).toBe('jsmith · Sat 30MAY26 14 22Z');
        expect(flyout.get('[data-testid="flyout-target"]').text()).toBe('Practice slot 1/2/B/2-7Unit #7');
        expect(flyout.get('[data-testid="flyout-on-behalf-of"]').text()).toBe('Vasquez.R');
        expect(flyout.findAll('[data-testid="flyout-changes"] li').map((item) => item.text())).toEqual(['SlotnoneWed 2359Z', 'And 3 moreChanged']);
        expect(flyout.get('[data-testid="target-link"]').attributes('href')).toBe('/rollcall/7?week=2026-10-03');
        expect(flyout.get('[data-testid="page-link"]').text()).toBe('Roll call');
        expect(flyout.get('[data-testid="page-link"]').attributes('href')).toBe('/rollcall/7?week=2026-11-14');
        expect(flyout.get('[data-testid="flyout-digest"]').text()).toBe('abc123def4567890…');
        expect(flyout.text()).toContain('cannot be edited or deleted');
        expect(wrapper.get('[data-testid="entry-row-1"]').classes()).toContain('bg-primary/8');

        await flyout.get('[data-testid="copy-digest"]').trigger('click');
        expect(copySpy).toHaveBeenCalledWith('abc123def4567890fedcba', 'Digest copied');
    });

    it('leaves out See it on and Done on when the entry has neither', async () => {
        const wrapper = makeWrapper();
        await wrapper.get('[data-testid="open-entry-1"]').trigger('click');

        expect(wrapper.find('[data-testid="target-link"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="page-link"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="flyout-changes"]').exists()).toBe(false);
    });

    it('lists the actions in the Action filter in words, the key still searchable', () => {
        const wrapper = makeWrapper();

        expect(searchLabels(wrapper, 'filter-action')).toEqual(['Any action', 'brand.new_thing', 'Created a unit', 'Moved a unit']);
        expect(searchSelect(wrapper, 'filter-action').props('options').find((o) => o.value === 'unit.moved').keywords).toEqual(['unit.moved']);
        expect(wrapper.get('[data-testid="filter-action"]').text()).toBe('Action: Any action');
    });

    it('shows the User filter as a chip naming who is picked', () => {
        const wrapper = makeWrapper({ filters: { actor_id: 10 } });

        expect(wrapper.get('[data-testid="filter-actor_id"]').attributes('role')).toBe('combobox');
        expect(wrapper.get('[data-testid="filter-actor_id"]').text()).toBe('User: jsmith');
        expect(wrapper.text()).not.toMatch(/actor/i);
    });

    it('applies the filters as a GET to the audit-log route', async () => {
        const wrapper = makeWrapper();

        await wrapper.get('[data-testid="filter-form"]').trigger('submit');

        expect(getSpy).toHaveBeenCalledWith('/settings/audit-log', expect.any(Object), expect.objectContaining({ preserveState: true }));
    });

    it('names the applied dates on the chip, not a From typed in the fold and not yet applied', async () => {
        const wrapper = makeWrapper({ filters: {} });

        await wrapper.get('[data-testid="dates-chip"]').trigger('click');
        await wrapper.get('[data-testid="dates-fold"] input').setValue('2026-11-30');

        expect(wrapper.get('[data-testid="dates-chip"]').text()).toBe('Any date');
    });

    it('folds the dates and the target type and ID under their chips, and names what is set on the chip', async () => {
        const wrapper = makeWrapper({ filters: { date_from: '2026-11-30', date_to: '2026-12-07', target_type: 'Unit', target_id: '7' } });

        expect(wrapper.get('[data-testid="dates-chip"]').text()).toBe('30NOV26 – 07DEC26');
        expect(wrapper.get('[data-testid="more-chip"]').text()).toBe('More: Unit #7');
        expect(wrapper.get('[data-testid="dates-fold"]').attributes('style')).toContain('display: none');

        await wrapper.get('[data-testid="more-chip"]').trigger('click');
        expect(wrapper.get('[data-testid="more-fold"]').attributes('style') ?? '').not.toContain('display: none');
        expect(wrapper.get('[data-testid="more-chip"]').attributes('aria-expanded')).toBe('true');

        // A target typed applies on change (leaving the field, or Enter), and a date on change, at once.
        await wrapper.get('[data-testid="filter-target_id"]').setValue('9');
        await wrapper.get('[data-testid="filter-date_to"]').setValue('2026-12-08');

        expect(getSpy).toHaveBeenLastCalledWith(
            '/settings/audit-log',
            expect.objectContaining({ target_type: 'Unit', target_id: '9', date_from: '2026-11-30', date_to: '2026-12-08' }),
            expect.objectContaining({ preserveState: true }),
        );
    });

    it('applies a target typed in More on change, with no Apply', async () => {
        const wrapper = makeWrapper();
        await wrapper.get('[data-testid="more-chip"]').trigger('click');
        await wrapper.get('[data-testid="filter-target_type"]').setValue('Unit');
        expect(getSpy).toHaveBeenLastCalledWith('/settings/audit-log', expect.objectContaining({ target_type: 'Unit' }), expect.objectContaining({ preserveState: true }));
    });

    it('has no Apply (chips apply at once), and offers Clear filters only when the filters found nothing', async () => {
        expect(makeWrapper().find('[data-testid="apply-filters"]').exists()).toBe(false);
        expect(makeWrapper().find('[data-testid="clear-filters"]').exists()).toBe(false);
        expect(makeWrapper({ filters: { target_id: '7' } }).find('[data-testid="clear-filters"]').exists()).toBe(false);
        expect(makeWrapper({ entries: { ...ENTRIES, data: [], total: 0, from: null, to: null }, filters: { target_id: '7' } }).get('[data-testid="clear-filters"]').text()).toBe('Clear filters');
    });

    it('resets every filter and re-applies when Clear is clicked', async () => {
        const wrapper = makeWrapper({
            entries: { ...ENTRIES, data: [], total: 0, from: null, to: null },
            filters: { actor_id: 10, action: 'unit.created', unit_id: 3, target_type: 'Unit', target_id: '7', date_from: '2026-05-01', date_to: '2026-05-31' },
        });

        await wrapper.get('[data-testid="clear-filters"]').trigger('click');

        expect(getSpy).toHaveBeenCalledWith(
            '/settings/audit-log',
            { actor_id: null, action: null, unit_id: null, target_type: '', target_id: '', date_from: '', date_to: '' },
            expect.objectContaining({ preserveState: true }),
        );
    });

    it('filters by a unit chosen from the tree, indented under its parent', async () => {
        const wrapper = makeWrapper({
            unitOptions: [
                { id: 1, label: 'A/1-7 Alpha Company', depth: 0 },
                { id: 2, label: '1/A/1-7 1st Platoon', depth: 1 },
            ],
        });
        expect(searchLabels(wrapper, 'filter-unit_id')).toEqual(['Any unit', 'A/1-7 Alpha Company', '1/A/1-7 1st Platoon']);
        expect(searchSelect(wrapper, 'filter-unit_id').props('options').map((option) => option.depth)).toEqual([0, 1]);

        await chooseSearch(wrapper, 'filter-unit_id', 2);
        await wrapper.get('[data-testid="filter-form"]').trigger('submit');

        expect(getSpy).toHaveBeenLastCalledWith('/settings/audit-log', expect.objectContaining({ unit_id: 2 }), expect.objectContaining({ preserveState: true }));
    });

    it('opens with the unit filter it was given', () => {
        const wrapper = makeWrapper({ filters: { unit_id: 2 }, unitOptions: [{ id: 1, label: 'Alpha', depth: 0 }, { id: 2, label: 'Bravo', depth: 0 }] });

        expect(searchValue(wrapper, 'filter-unit_id')).toBe('2');
        expect(wrapper.get('[data-testid="filter-unit_id"]').text()).toBe('Unit: Bravo');
    });

    it('pages Newer and Older with the server-built links, disabled at the ends', async () => {
        const first = makeWrapper();
        expect(first.get('[data-testid="prev-page"]').text()).toBe('Newer');
        expect(first.get('[data-testid="prev-page"]').attributes('disabled')).toBeDefined();
        expect(first.get('[data-testid="next-page"]').attributes('disabled')).toBeDefined();

        const wrapper = makeWrapper({ entries: { ...ENTRIES, total: 60, from: 1, to: 25, next_page_url: '/settings/audit-log?page=2' } });
        expect(wrapper.get('[data-testid="page-range"]').text()).toBe('Showing 1–25 of 60');
        expect(wrapper.get('[data-testid="next-page"]').text()).toBe('Older');
        await wrapper.get('[data-testid="next-page"]').trigger('click');

        expect(getSpy).toHaveBeenCalledWith('/settings/audit-log?page=2', {}, expect.objectContaining({ preserveState: true }));
    });

    it('says nothing is recorded yet when the log is empty, and which filters found nothing when filtered', () => {
        const empty = { entries: { ...ENTRIES, data: [], total: 0, from: null, to: null } };

        expect(makeWrapper(empty).get('[data-testid="audit-empty"]').text()).toContain('Nothing recorded yet');

        const filtered = makeWrapper({ ...empty, filters: { actor_id: 10, action: 'unit.moved', date_from: '2026-11-30', date_to: '2026-12-07' } });
        expect(filtered.get('[data-testid="audit-empty"]').text()).toContain('Nothing matches these filters');
        expect(filtered.get('[data-testid="audit-empty"]').text()).toContain('No entries by jsmith for “Moved a unit” between 30NOV26 and 07DEC26.');
        expect(filtered.get('[data-testid="entry-count"]').text()).toBe('No entries');
    });
});
