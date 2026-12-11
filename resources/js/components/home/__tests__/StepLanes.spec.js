import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import StepLanes from '../StepLanes.vue';

const step = (extra = {}) => ({ postedAt: null, signed: 0, due: 4, strength: 4, held: false, marked: 0, report: 'not_started', ...extra });

describe('StepLanes', () => {
    it('marks where the week is now on every lane, so a fill short of the line is running behind', () => {
        const wrapper = mount(StepLanes, { props: { steps: [step(), step({ postedAt: '2026-12-05T10:00:00Z' })], todayIndex: 6 } });
        const marks = wrapper.findAll('[data-testid="lane-now"]');

        expect(marks).toHaveLength(5);
        expect(marks[0].attributes('style')).toContain(`left: ${(7 / 7.9) * 100}%`);
        expect(wrapper.find('[data-lane="Roll call posted"] [data-testid="lane-fill"]').attributes('style')).toContain('width: 50%');
    });

    it('draws no now line for a week that is not the running one', () => {
        expect(mount(StepLanes, { props: { steps: [step()] } }).find('[data-testid="lane-now"]').exists()).toBe(false);
    });
});
