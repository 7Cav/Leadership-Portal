import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import Delta from '../Delta.vue';
import { KPIS, kpiChange } from '@/lib/report';

const kpi = (key) => KPIS.find((k) => k.key === key);
const delta = (change) => mount(Delta, { props: { change } });

describe('Delta', () => {
    it('is green for a good move and red for one that needs attention, with the triangle and the size', () => {
        const up = delta(kpiChange({ rcBp: 500 }, kpi('rc')));
        expect(up.get('[aria-hidden="true"]').text()).toBe('▲5pt');
        expect(up.classes()).toContain('text-success');
        expect(delta(kpiChange({ strength: -2 }, kpi('strength'))).get('[aria-hidden="true"]').text()).toBe('▼2');
        expect(delta(kpiChange({ strength: 0 }, kpi('strength'))).get('[aria-hidden="true"]').text()).toBe('=');

        expect(delta(kpiChange({ atRisk: 2 }, kpi('atRisk'))).classes()).toContain('text-destructive');
    });

    it('stays neutral for LOA and make-ups, whichever way they move (Epic 5)', () => {
        for (const [key, value] of [['onLoa', 3], ['onLoa', -2], ['makeups', 4]]) {
            const wrapper = delta(kpiChange({ [key]: value }, kpi(key)));
            expect(wrapper.classes()).toContain('text-muted-foreground');
            expect(wrapper.attributes('data-tone')).toBe('neutral');
        }
    });

    it('says what it compares with for a screen reader, and shows nothing without a change', () => {
        expect(delta(kpiChange({ spBp: -300 }, kpi('sp'))).get('.sr-only').text()).toBe('down 3 points compared with the last sent report');
        expect(delta(null).find('[data-testid="delta"]').exists()).toBe(false);
    });
});
