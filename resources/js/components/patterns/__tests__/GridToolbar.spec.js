import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { flushPromises, enableAutoUnmount, mount } from '@vue/test-utils';
import GridToolbar from '../GridToolbar.vue';

enableAutoUnmount(afterEach);

const FILTERS = [
    { key: 'kind', label: 'Kind', options: [{ value: 'platoon', label: 'Platoon' }, { value: 'section', label: 'Section' }] },
    { key: 'game', label: 'Game', options: [{ value: 'hll', label: 'Hell Let Loose' }] },
];
const COLUMNS = ['unit', 'leader', 'game', 'troopers', 'rc', 'sp', 'updated'].map((key) => ({ key, label: key.toUpperCase() }));
const toolbar = (props = {}) => mount(GridToolbar, { props: { filters: FILTERS, ...props }, attachTo: document.body });
const inBody = (selector) => document.body.querySelector(selector);

describe('GridToolbar', () => {
    beforeEach(() => window.localStorage.clear());
    beforeEach(() => (document.body.innerHTML = ''));

    it('shows no clear-all control with no filter set and no search', () => {
        expect(toolbar().find('[data-testid="grid-clear-all"]').exists()).toBe(false);
        expect(toolbar({ search: '   ' }).find('[data-testid="grid-clear-all"]').exists()).toBe(false);
    });

    it('moves focus to the search field when clear-all removes itself', async () => {
        const wrapper = toolbar({ search: 'Pike' });
        await wrapper.get('[data-testid="grid-clear-all"]').trigger('click');

        expect(document.activeElement).toBe(wrapper.get('[data-testid="grid-search"]').element);
    });

    it('offers Columns by the whole table width when only some columns can hide', () => {
        expect(toolbar({ columns: COLUMNS.slice(0, 3), columnCount: 9 }).find('[data-testid="grid-columns"]').exists()).toBe(true);
        expect(toolbar({ columns: COLUMNS.slice(0, 3), columnCount: 6 }).find('[data-testid="grid-columns"]').exists()).toBe(false);
    });

    it('offers clear-all for a search alone or a filter alone', () => {
        expect(toolbar({ search: 'Pike' }).find('[data-testid="grid-clear-all"]').exists()).toBe(true);
        expect(toolbar({ values: { kind: 'section' } }).find('[data-testid="grid-clear-all"]').exists()).toBe(true);
    });

    it('shows a hidden column again from the Columns menu', async () => {
        const wrapper = toolbar({ columns: COLUMNS, hidden: ['game'] });
        await wrapper.get('[data-testid="grid-columns"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();

        inBody('[data-testid="grid-column-game"]').click();
        await flushPromises();
        expect(wrapper.emitted('update:hidden').at(-1)).toEqual([[]]);
    });

    it('neither reads nor keeps columns for a narrow table, and drops a stored value it cannot read', () => {
        window.localStorage.setItem('portal.columns.narrow', JSON.stringify(['game']));
        expect(toolbar({ columns: COLUMNS.slice(0, 6), columnsKey: 'narrow' }).emitted('update:hidden')).toBeUndefined();

        window.localStorage.setItem('portal.columns.broken', '{not json');
        expect(() => toolbar({ columns: COLUMNS, columnsKey: 'broken' })).not.toThrow();
        expect(window.localStorage.getItem('portal.columns.broken')).toBeNull();
    });

    it('draws an unset filter as a dashed "+" chip and a set one filled with its choice', () => {
        const wrapper = toolbar({ values: { kind: 'section', game: null } });

        const kind = wrapper.get('[data-testid="filter-chip-kind"]');
        expect(kind.attributes('data-set')).toBe('true');
        expect(kind.text()).toBe('Kind: Section');
        expect(wrapper.get('[data-testid="filter-chip-game"]').classes()).toContain('border-dashed');
    });

    it('sets a filter from its chip', async () => {
        const wrapper = toolbar();
        await wrapper.get('[data-testid="filter-chip-kind"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();

        inBody('[data-testid="filter-option-kind-platoon"]').click();
        await flushPromises();

        expect(wrapper.emitted('update:values').at(-1)).toEqual([{ kind: 'platoon' }]);
    });

    it('clears the search and every filter at once', async () => {
        const wrapper = toolbar({ search: 'Pike', values: { kind: 'section' } });

        await wrapper.get('[data-testid="grid-clear-all"]').trigger('click');

        expect(wrapper.emitted('update:search').at(-1)).toEqual(['']);
        expect(wrapper.emitted('update:values').at(-1)).toEqual([{ kind: null, game: null }]);
    });

    it('offers Columns only on a table with more than 6 columns', () => {
        expect(toolbar({ columns: COLUMNS.slice(0, 6) }).find('[data-testid="grid-columns"]').exists()).toBe(false);
        expect(toolbar({ columns: COLUMNS }).find('[data-testid="grid-columns"]').exists()).toBe(true);
    });

    it('remembers the hidden columns per page in local storage', async () => {
        const wrapper = toolbar({ columns: COLUMNS, columnsKey: 'org-structure', hidden: [] });
        await wrapper.get('[data-testid="grid-columns"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();

        inBody('[data-testid="grid-column-game"]').click();
        await flushPromises();
        expect(wrapper.emitted('update:hidden').at(-1)).toEqual([['game']]);

        await wrapper.setProps({ hidden: ['game'] });
        expect(JSON.parse(window.localStorage.getItem('portal.columns.org-structure'))).toEqual(['game']);

        // The page comes back: the stored choice is read, and a column that is gone is dropped.
        window.localStorage.setItem('portal.columns.org-structure', JSON.stringify(['game', 'removed']));
        const again = toolbar({ columns: COLUMNS, columnsKey: 'org-structure' });
        expect(again.emitted('update:hidden').at(-1)).toEqual([['game']]);

        // Another page keeps its own.
        expect(toolbar({ columns: COLUMNS, columnsKey: 'audit-log' }).emitted('update:hidden')).toBeUndefined();
    });
});
