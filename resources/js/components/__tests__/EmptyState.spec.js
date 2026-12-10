import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { PhTray } from '@phosphor-icons/vue';
import EmptyState from '../EmptyState.vue';

// The one quiet empty look (Story 10.3): a dashed hairline box, a 14px semibold line, an optional muted line and at most one action.
describe('EmptyState', () => {
    it('draws a dashed hairline box with a 14px semibold line', () => {
        const wrapper = mount(EmptyState, { props: { title: 'No units yet' } });

        expect(wrapper.classes()).toEqual(expect.arrayContaining(['border', 'border-dashed', 'border-border']));
        expect(wrapper.get('p').text()).toBe('No units yet');
        expect(wrapper.get('p').classes()).toEqual(expect.arrayContaining(['text-[14px]', 'font-semibold']));
    });

    it('shows the muted line only when there is one', () => {
        expect(mount(EmptyState, { props: { title: 'T' } }).findAll('p')).toHaveLength(1);

        const line = mount(EmptyState, { props: { title: 'T' }, slots: { default: 'What will show here.' } }).findAll('p')[1];
        expect(line.text()).toBe('What will show here.');
        expect(line.classes()).toContain('text-muted-foreground');
    });

    it('takes one action under the lines', () => {
        const wrapper = mount(EmptyState, { props: { title: 'T' }, slots: { action: '<button>Clear filters</button>' } });

        expect(wrapper.get('button').text()).toBe('Clear filters');
    });

    it('shows a given icon, hidden from a screen reader, and none when not given', () => {
        expect(mount(EmptyState, { props: { title: 'T' } }).find('svg').exists()).toBe(false);
        expect(mount(EmptyState, { props: { title: 'T', icon: PhTray } }).get('svg').attributes('aria-hidden')).toBe('true');
    });

    it('lets the caller set its spacing', () => {
        expect(mount(EmptyState, { props: { title: 'T', class: 'py-14' } }).classes()).toContain('py-14');
    });
});
