import { afterEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import SavedViews from '../SavedViews.vue';

enableAutoUnmount(afterEach);

const VIEWS = [
    { key: 'all', label: 'All', count: 64 },
    { key: 'unplaced', label: 'Unplaced', count: 3, tone: 'warn' },
    { key: 'departed', label: 'Departed', count: 12 },
];
const at = (search) => window.history.replaceState(null, '', `/roster${search}`);
const views = (props = {}) => mount(SavedViews, { props: { views: VIEWS, ...props }, attachTo: document.body });

describe('SavedViews', () => {
    afterEach(() => at(''));

    it('draws each view as a tab with its count, a toned count where it needs a look', () => {
        at('');
        const wrapper = views();

        expect(wrapper.findAll('[role="tab"]').map((tab) => tab.text())).toEqual(['All64', 'Unplaced3', 'Departed12']);
        expect(wrapper.get('[data-testid="view-unplaced"] [data-slot="tabs-count"]').attributes('data-tone')).toBe('warn');
    });

    it('opens the view the URL names, and falls back to the first for one it does not know', async () => {
        at('?view=departed&page=2');
        const wrapper = views();
        await nextTick();
        expect(wrapper.emitted('update:modelValue').at(-1)).toEqual(['departed']);

        at('?view=nonsense');
        const other = views();
        await nextTick();
        expect(other.emitted('update:modelValue').at(-1)).toEqual(['all']);
    });

    it('keeps the active view in the query, and leaves it clean for the first view', async () => {
        at('?page=2');
        const wrapper = views({ modelValue: 'all' });

        await wrapper.setProps({ modelValue: 'unplaced' });
        expect(window.location.search).toBe('?page=2&view=unplaced');

        await wrapper.setProps({ modelValue: 'all' });
        expect(window.location.search).toBe('?page=2');
    });

    it('switches the view from its tab', async () => {
        at('');
        const wrapper = views();
        await wrapper.get('[data-testid="view-unplaced"]').trigger('mousedown', { button: 0 });

        expect(wrapper.emitted('update:modelValue').at(-1)).toEqual(['unplaced']);
    });

    it("keeps the router's history state when it writes the view, so back and forward still restore the page", async () => {
        window.history.replaceState({ page: 'roster' }, '', '/roster');
        const wrapper = views();
        await nextTick();
        await wrapper.setProps({ modelValue: 'departed' });

        expect(window.location.search).toBe('?view=departed');
        expect(window.history.state).toEqual({ page: 'roster' });
    });
});
