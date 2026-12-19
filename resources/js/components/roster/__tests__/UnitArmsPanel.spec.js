import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import UnitArmsPanel from '../UnitArmsPanel.vue';

vi.mock('vue-sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/postJson', () => ({ postJson: vi.fn() }));

import { postJson } from '@/lib/postJson';

enableAutoUnmount(afterEach);

const ARMS = { aviation: false, armor: false, combinedArms: false, inherited: null, dcs: false, canEdit: true };
const factory = (arms) => mount(UnitArmsPanel, { props: { arms: { ...ARMS, ...arms }, unitId: 9 }, attachTo: document.body });

describe('UnitArmsPanel', () => {
    beforeEach(() => postJson.mockReset());

    it('asks for a tick when nothing gives the unit a list', () => {
        expect(factory().get('[data-testid="unit-arms-note"]').text()).toContain('Tick what this unit flies or drives');
    });

    it('names the unit above that is ticked, and says DCS counts', () => {
        expect(factory({ inherited: { aviation: true, armor: true, combinedArms: false, from: 'A/1-7' } }).get('[data-testid="unit-arms-note"]').text())
            .toBe('A/1-7 is ticked aviation and armor, so this unit keeps airframes or vehicles too.');
        expect(factory({ dcs: true }).get('[data-testid="unit-arms-note"]').text()).toContain('plays DCS');
    });

    it('saves the ticks and hands the answer up', async () => {
        const answer = { arms: { ...ARMS, armor: true, combinedArms: true }, airframes: { own: null, inherited: null, canEdit: true } };
        postJson.mockResolvedValue({ ok: true, data: answer });
        const wrapper = factory();

        expect(wrapper.get('[data-testid="unit-arms-save"]').attributes('disabled')).toBeDefined();
        await wrapper.get('[data-testid="unit-arms-armor"]').trigger('click');
        await wrapper.get('[data-testid="unit-arms-combinedArms"]').trigger('click');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith('/roster/9/arms', { aviation: false, armor: true, combined_arms: true });
        expect(wrapper.emitted('saved')[0][0]).toEqual(answer);
        expect(wrapper.get('[data-testid="unit-arms-save"]').attributes('disabled')).toBeDefined();
    });

    it('shows the ticks without Save to a reader', () => {
        const wrapper = factory({ aviation: true, canEdit: false });

        expect(wrapper.find('[data-testid="unit-arms-save"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="unit-arms-aviation"]').attributes('data-state')).toBe('checked');
    });
});
