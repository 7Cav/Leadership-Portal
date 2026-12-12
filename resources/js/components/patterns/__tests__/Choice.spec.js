import { afterEach, describe, expect, it } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import Choice from '../Choice.vue';

enableAutoUnmount(afterEach);

const OPTIONS = [
    { value: 'present', label: 'Attended', tone: 'ok' },
    { value: 'missed', label: 'Not attended', tone: 'bad' },
];
const factory = (props = {}) => mount(Choice, { props: { options: OPTIONS, label: 'Attendance at SP for Vasquez.R', ...props } });

describe('Choice (Story 10.12)', () => {
    it('outlines a required control with nothing chosen, and says so to assistive tech', () => {
        const group = factory().get('[role="radiogroup"]');

        expect(group.attributes('aria-invalid')).toBe('true');
        expect(group.classes()).toContain('outline-warning/70');
        expect(group.attributes('aria-label')).toBe('Attendance at SP for Vasquez.R');
    });

    it('marks the chosen option and emits a new one, never the same one again', async () => {
        const wrapper = factory({ value: 'present' });

        expect(wrapper.get('[data-value="present"]').attributes('aria-checked')).toBe('true');
        expect(wrapper.get('[role="radiogroup"]').attributes('aria-invalid')).toBe('false');
        await wrapper.get('[data-value="present"]').trigger('click');
        await wrapper.get('[data-value="missed"]').trigger('click');
        expect(wrapper.emitted('set')).toEqual([['missed']]);
    });

    it('does nothing while disabled, and says why on hover', async () => {
        const wrapper = factory({ disabled: true, disabledReason: 'Read-only' });

        expect(wrapper.get('[data-value="missed"]').attributes('title')).toBe('Read-only');
        await wrapper.get('[data-value="missed"]').trigger('click');
        expect(wrapper.emitted('set')).toBeUndefined();
    });

    it('becomes a keyboard stop for the page when it is a face', () => {
        const group = factory({ face: true, kind: 'practice' }).get('[role="radiogroup"]');

        expect(group.attributes('tabindex')).toBe('0');
        expect(group.attributes('data-card-face')).toBe('');
        expect(group.attributes('data-kind')).toBe('practice');
    });

    it('draws a locked choice as a dashed label with a lock', () => {
        const wrapper = factory({ locked: 'LOA ends 20OCT26 · signing and SP set from the leave' });

        expect(wrapper.find('[role="radiogroup"]').exists()).toBe(false);
        expect(wrapper.get('[data-slot="choice-locked"]').text()).toBe('LOA ends 20OCT26 · signing and SP set from the leave');
        expect(wrapper.get('[data-slot="choice-locked"]').attributes('title')).toBe('Set from the LOA thread, not by hand');
    });

    it('pops the chosen button when a confirm value is picked on this visit, never for the value it opened with', async () => {
        const confirm = { present: 'animate-motion-pop' };
        const wrapper = factory({ value: 'present', confirm });
        await wrapper.vm.$nextTick();
        expect(wrapper.get('[data-value="present"]').element.style.animation).toBe('');

        await wrapper.setProps({ value: 'missed' });
        await wrapper.vm.$nextTick();
        expect(wrapper.get('[data-value="missed"]').element.style.animation).toBe('');

        await wrapper.setProps({ value: 'present' });
        await wrapper.vm.$nextTick();
        expect(wrapper.get('[data-value="present"]').element.style.animation).toBe('var(--animate-motion-pop)');
    });
});
