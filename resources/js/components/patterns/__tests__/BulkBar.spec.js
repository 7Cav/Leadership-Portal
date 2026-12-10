import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import BulkBar from '../BulkBar.vue';

describe('BulkBar', () => {
    it('shows while rows are selected and hides when none are', async () => {
        const wrapper = mount(BulkBar, { props: { count: 0 }, slots: { default: '<button>Revoke</button>' } });
        expect(wrapper.find('[data-slot="bulk-bar"]').exists()).toBe(false);
        // The live region is there before the first selection, so that one is announced too.
        expect(wrapper.get('[data-testid="bulk-announce"]').attributes('role')).toBe('status');

        await wrapper.setProps({ count: 1284 });
        expect(wrapper.get('[data-testid="bulk-count"]').text()).toBe('1,284 selected');
        expect(wrapper.get('[data-testid="bulk-announce"]').text()).toBe('1,284 selected');
        expect(wrapper.text()).toContain('Revoke');

        await wrapper.setProps({ count: 0 });
        expect(wrapper.find('[data-slot="bulk-bar"]').exists()).toBe(false);
    });

    it('asks to clear the selection', async () => {
        const wrapper = mount(BulkBar, { props: { count: 2 } });
        await wrapper.get('[data-testid="bulk-clear"]').trigger('click');

        expect(wrapper.emitted('clear')).toHaveLength(1);
    });
});
