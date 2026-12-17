import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import AirframeListPanel from '../AirframeListPanel.vue';

vi.mock('vue-sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/postJson', () => ({ postJson: vi.fn() }));

import { postJson } from '@/lib/postJson';

enableAutoUnmount(afterEach);

const factory = (airframes) => mount(AirframeListPanel, { props: { airframes: { own: null, inherited: null, canEdit: true, ...airframes }, unitId: 9 }, attachTo: document.body });

describe('AirframeListPanel', () => {
    beforeEach(() => postJson.mockReset());

    it('says there is no list here or above', () => {
        expect(factory().get('[data-testid="airframe-list-note"]').text()).toContain('No list here or above');
    });

    it('names the list it uses from above', () => {
        const wrapper = factory({ inherited: { kind: 'airframe', items: ['F-15E', 'F-16C'], from: 'A/1-7' } });

        expect(wrapper.get('[data-testid="airframe-list-note"]').text()).toContain('Uses the A/1-7 list: F-15E, F-16C');
    });

    it('adds names, drops a repeat in any letter case, and saves the list with its kind', async () => {
        postJson.mockResolvedValue({ ok: true, data: { airframes: { own: { kind: 'vehicle', items: ['M1A2 Abrams', 'M2A3 Bradley'] }, inherited: null, canEdit: true } } });
        const wrapper = factory();

        await wrapper.findAll('[data-testid="airframe-kind"] button')[1].trigger('click');
        for (const name of ['M1A2 Abrams', 'm1a2 abrams', 'M2A3   Bradley']) {
            await wrapper.get('[data-testid="airframe-new"]').setValue(name);
            await wrapper.get('[data-testid="airframe-add"]').trigger('click');
        }
        expect(wrapper.findAll('[data-testid="airframe-items"] li').map((item) => item.text())).toEqual(['M1A2 Abrams', 'M2A3 Bradley']);

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith('/roster/9/airframes', { kind: 'vehicle', items: ['M1A2 Abrams', 'M2A3 Bradley'] });
        expect(wrapper.find('[data-testid="airframe-list-remove"]').exists()).toBe(true);
    });

    it('goes back to the list above by saving no names', async () => {
        postJson.mockResolvedValue({ ok: true, data: { airframes: { own: null, inherited: { kind: 'airframe', items: ['F-15E'], from: 'A/1-7' }, canEdit: true } } });
        const wrapper = factory({ own: { kind: 'airframe', items: ['AH-64D'] }, inherited: { kind: 'airframe', items: ['F-15E'], from: 'A/1-7' } });

        expect(wrapper.get('[data-testid="airframe-list-remove"]').text()).toBe('Use the A/1-7 list');
        await wrapper.get('[data-testid="airframe-list-remove"]').trigger('click');
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith('/roster/9/airframes', { kind: 'airframe', items: [] });
    });
});
