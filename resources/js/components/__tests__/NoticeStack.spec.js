import { describe, expect, it } from 'vitest';
import { Fragment, h, nextTick, ref } from 'vue';
import { mount } from '@vue/test-utils';
import Notice from '../Notice.vue';
import NoticeStack from '../NoticeStack.vue';

const stack = (notices) =>
    mount(NoticeStack, {
        slots: { default: () => notices.map(([tone, title]) => (tone ? h(Notice, { tone, title, 'data-testid': title }) : null)) },
    });

const titles = (wrapper) => wrapper.findAll('[data-tone] p.font-semibold').map((p) => p.text());

// In a NoticeStack only one notice shows; the rest fold into "N more" (Story 10.3).
describe('NoticeStack', () => {
    it('shows only the most urgent notice and folds the rest into a count', () => {
        const wrapper = stack([
            ['info', 'Info'],
            ['warning', 'Warning'],
            ['success', 'Success'],
            ['critical', 'Critical'],
        ]);

        expect(titles(wrapper)).toEqual(['Critical']);
        expect(wrapper.get('[data-testid="notice-stack-more"]').text()).toBe('3 more');
    });

    it('opens the others in a list in the same place, most urgent first, then in the order given', async () => {
        const wrapper = stack([
            ['info', 'Info A'],
            ['warning', 'Warning A'],
            ['info', 'Info B'],
            ['warning', 'Warning B'],
        ]);
        const toggle = wrapper.get('[data-testid="notice-stack-more"]');

        expect(toggle.attributes('aria-expanded')).toBe('false');
        await toggle.trigger('click');

        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(titles(wrapper)).toEqual(['Warning A', 'Warning B', 'Info A', 'Info B']);
        expect(wrapper.findAll('li [data-tone]')).toHaveLength(3);
        expect(toggle.text()).toBe('Show fewer');
    });

    it('does not render the folded notices, so a screen reader announces only the one that shows', () => {
        const wrapper = stack([
            ['critical', 'Critical'],
            ['warning', 'Warning'],
        ]);

        expect(wrapper.findAll('[role="alert"]')).toHaveLength(1);
        expect(wrapper.find('[data-testid="Warning"]').exists()).toBe(false);
    });

    it('skips notices that are not shown (a v-if that is false)', () => {
        const wrapper = stack([
            [null, 'Hidden'],
            ['warning', 'Warning'],
        ]);

        expect(titles(wrapper)).toEqual(['Warning']);
        expect(wrapper.find('[data-testid="notice-stack-more"]').exists()).toBe(false);
    });

    it('renders nothing when no notice is shown', () => {
        expect(stack([[null, 'Hidden']]).find('[data-slot="notice-stack"]').exists()).toBe(false);
    });

    it('unwraps notices given by a v-for', () => {
        const wrapper = mount(NoticeStack, {
            slots: {
                default: () => [h(Fragment, [h(Notice, { tone: 'warning', title: 'W' }), h(Notice, { tone: 'info', title: 'I' })]), h(Notice, { tone: 'critical', title: 'C' })],
            },
        });

        expect(titles(wrapper)).toEqual(['C']);
        expect(wrapper.get('[data-testid="notice-stack-more"]').text()).toBe('2 more');
    });

    it('closes again once nothing is folded, so a later notice folds rather than showing unasked', async () => {
        const second = ref(true);
        const wrapper = mount(NoticeStack, {
            slots: { default: () => [h(Notice, { tone: 'warning', title: 'W' }), second.value ? h(Notice, { tone: 'critical', title: 'C' }) : null] },
        });
        await wrapper.get('[data-testid="notice-stack-more"]').trigger('click');
        expect(titles(wrapper)).toEqual(['C', 'W']);

        second.value = false;
        await nextTick();
        second.value = true;
        await nextTick();

        expect(titles(wrapper)).toEqual(['C']);
        expect(wrapper.get('[data-testid="notice-stack-more"]').attributes('aria-expanded')).toBe('false');
    });
});
