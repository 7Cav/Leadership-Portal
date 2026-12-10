import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import Sparkline from '../Sparkline.vue';

describe('Sparkline', () => {
    it('summarises a KPI series for a screen reader, gaps included, and marks the live value hollow', () => {
        const wrapper = mount(Sparkline, {
            props: {
                label: 'RC %',
                format: (v) => `${v}%`,
                series: [
                    { week: 'a', value: 70, reported: true, live: false },
                    { week: 'b', value: null, reported: false, live: false },
                    { week: null, value: 80, reported: true, live: true },
                ],
            },
        });

        expect(wrapper.attributes('aria-label')).toBe('RC % over the last 2 weeks: 70%, no sent report, 80%');
        expect(wrapper.find('[data-testid="sparkline-live"]').exists()).toBe(true);
    });

    it('takes plain values with the words from the caller, and breaks the line at a gap', () => {
        const wrapper = mount(Sparkline, { props: { label: 'Sent 3 of 4 weeks', values: [100, null, 50, 75], domain: [0, 100] } });

        expect(wrapper.attributes('aria-label')).toBe('Sent 3 of 4 weeks');
        expect(wrapper.get('path').attributes('d').match(/M/g)).toHaveLength(2);
        expect(wrapper.find('[data-testid="sparkline-live"]').exists()).toBe(false);
    });

    it('draws a flat series mid-height instead of dividing by zero', () => {
        const d = mount(Sparkline, { props: { label: 'x', values: [5, 5, 5] } }).get('path').attributes('d');

        expect(d).not.toContain('NaN');
        expect(d).toContain(',14.0');
    });
});
