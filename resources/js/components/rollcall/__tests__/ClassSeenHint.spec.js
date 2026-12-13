import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import ClassSeenHint from '../ClassSeenHint.vue';

// #891: a class is never a make-up on the servers' word alone; the leader confirms it first.
describe('ClassSeenHint', () => {
    const classes = [{ eventId: 2, name: 'Basic Rifleman', url: 'https://7cav.us/events/2/', minutes: null }];

    it('names the class and asks the leader to confirm it', async () => {
        const wrapper = mount(ClassSeenHint, { props: { classes, editable: true, name: 'Smith.J' } });

        expect(wrapper.text()).toContain('Seen during S7 class: Basic Rifleman. Confirm with S7 or check the graduation post.');
        expect(wrapper.get('a').attributes('href')).toBe('https://7cav.us/events/2/');
        await wrapper.get('[data-testid="class-seen-accept"]').trigger('click');
        expect(wrapper.emitted('accept')).toEqual([[2]]);
    });

    it('offers no accept button on a read-only roll call', () => {
        expect(mount(ClassSeenHint, { props: { classes } }).find('[data-testid="class-seen-accept"]').exists()).toBe(false);
    });
});
