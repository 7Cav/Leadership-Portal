import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import AirframePanel from '../AirframePanel.vue';

vi.mock('@/lib/postJson', () => ({ postJson: vi.fn() }));

import { postJson } from '@/lib/postJson';

enableAutoUnmount(afterEach);

const AIRFRAMES = { kind: 'airframe', label: 'Airframe', options: ['F-15E', 'F-16C'], owner: { id: 3, designation: 'A/1-7' }, canEdit: true };
const TROOPERS = [
    { id: 1, name: 'Lindalen.S', rankShort: 'SPC', airframe: 'F-15E' },
    { id: 2, name: 'Skinner.C', rankShort: 'PFC', airframe: null },
    { id: 3, name: 'Goose.R', rankShort: 'SPC', airframe: 'A-10C' },
];
const factory = (props = {}) => mount(AirframePanel, { props: { sectionId: 5, troopers: TROOPERS, airframes: AIRFRAMES, ...props }, attachTo: document.body });

describe('AirframePanel', () => {
    beforeEach(() => postJson.mockReset());

    it('counts the picks and names the list they come from', () => {
        expect(factory().get('[data-testid="airframes-summary"]').text()).toContain('2 of 3 picked from the A/1-7 list');
    });

    it('keeps a pick that left the list, marked as such', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="airframes-toggle"]').trigger('click');
        const options = wrapper.get('[data-testid="airframe-3"] select').findAll('option').map((option) => option.text());

        expect(options).toEqual(['No airframe', 'A-10C (no longer on the list)', 'F-15E', 'F-16C']);
    });

    it("saves a trooper's pick and hands the server's answer to the page", async () => {
        postJson.mockResolvedValue({ ok: true, data: { trooperId: 2, airframe: 'F-16C' } });
        const wrapper = factory();
        await wrapper.get('[data-testid="airframes-toggle"]').trigger('click');

        await wrapper.get('[data-testid="airframe-2"] select').setValue('F-16C');
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith('/rollcall/5/airframes', { trooper_id: 2, airframe: 'F-16C' });
        expect(wrapper.emitted('updated')).toEqual([[{ trooperId: 2, airframe: 'F-16C' }]]);
    });

    it('shows the refusal and sends nothing for a reader', async () => {
        const wrapper = factory({ airframes: { ...AIRFRAMES, canEdit: false } });

        expect(wrapper.get('[data-testid="airframes-read-only"]').text()).toContain('Only the leaders who command this section');
        expect(wrapper.get('[data-testid="airframe-1"] select').attributes('disabled')).toBeDefined();
    });
});
