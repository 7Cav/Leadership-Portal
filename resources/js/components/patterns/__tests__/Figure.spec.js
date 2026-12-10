import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import Figure from '../Figure.vue';
import FiguresRow from '../FiguresRow.vue';
import RowMenu from '../RowMenu.vue';

describe('Figure', () => {
    it('shows the label, the value with its unit, and the change', () => {
        const wrapper = mount(Figure, { props: { label: 'Strength', value: 10, unit: ' of 17', change: { tone: 'good', direction: 'up', text: '+1', unit: '' } } });

        expect(wrapper.get('dt').text()).toBe('Strength');
        expect(wrapper.get('[data-slot="figure-value"]').text()).toBe('10 of 17');
        expect(wrapper.get('[data-testid="delta"]').text()).toContain('▲1');
    });

    it('shows an en dash for no value, never a zero, and colours a value that needs attention', () => {
        expect(mount(Figure, { props: { label: 'Makeups', value: null } }).get('[data-slot="figure-value"]').text()).toContain('–');
        expect(mount(Figure, { props: { label: 'Staff', value: 3, warn: true } }).get('[data-slot="figure-value"]').classes()).toContain('text-warning');
    });

    it('frames a row unless it sits flush in a card', () => {
        expect(mount(FiguresRow).classes()).toContain('rounded-xl');
        expect(mount(FiguresRow, { props: { flush: true } }).classes()).not.toContain('rounded-xl');
    });
});

describe('RowMenu', () => {
    it('is a labelled "⋯" button', () => {
        const trigger = mount(RowMenu, { props: { label: 'Actions for 1st Platoon' } }).get('button');

        expect(trigger.attributes('aria-label')).toBe('Actions for 1st Platoon');
        expect(trigger.find('svg').exists()).toBe(true);
    });
});
