import { describe, expect, it, vi, beforeEach } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@/lib/postJson', () => ({ postJson: vi.fn() }));

import { postJson } from '@/lib/postJson';
import CallsignPanel from '../CallsignPanel.vue';

const base = {
    ao: { game: 'DCS World', unit: 'A/ACD', staff: 'Company HQ' },
    callsign: 'Viper',
    hasStory: true,
    story: null,
    storyUnknown: null,
    hasWings: null,
    wingsOverride: null,
    others: [],
    isStaff: false,
    canEdit: false,
    maxCallsign: 40,
    maxStory: 2000,
};
const staff = { ...base, story: 'Flew into a snake pit at Batumi.', storyUnknown: false, hasWings: false, wingsOverride: true, isStaff: true, canEdit: true };

describe('CallsignPanel', () => {
    beforeEach(() => postJson.mockReset());

    it('shows a leader outside the AO HQ the callsign and says the story is kept with the HQ, without the story', () => {
        const wrapper = mount(CallsignPanel, { props: { trooperId: 5, callsign: base } });

        expect(wrapper.get('[data-testid="callsign-value"]').text()).toBe('Viper');
        expect(wrapper.get('[data-testid="callsign-story-private"]').text()).toContain('kept with Company HQ');
        expect(wrapper.find('[data-testid="callsign-story"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="callsign-edit"]').exists()).toBe(false);
    });

    it('shows the AO HQ the story and the override, and the form reassures them who reads it', async () => {
        const wrapper = mount(CallsignPanel, { props: { trooperId: 5, callsign: staff } });

        expect(wrapper.get('[data-testid="callsign-story"]').text()).toContain('snake pit');
        expect(wrapper.get('[data-testid="callsign-override"]').text()).toBe('Given without wings');

        await wrapper.get('[data-testid="callsign-edit"]').trigger('click');
        expect(wrapper.get('[data-testid="callsign-privacy"]').text()).toBe('Only Company HQ can read the story. The roll call and forum posts show the callsign only.');
        expect(wrapper.get('[data-testid="callsign-no-wings"]').text()).toContain('no wings earned in DCS World');
        expect(wrapper.get('[data-testid="callsign-input"]').element.value).toBe('Viper');
    });

    it('saves and shows the panel the server answers, or its reason when refused', async () => {
        postJson.mockResolvedValueOnce({ ok: false, status: 422, data: { message: 'Say where the callsign comes from, or tick Unknown.' } });
        postJson.mockResolvedValueOnce({ ok: true, status: 200, data: { callsign: { ...staff, callsign: 'Gator' } } });
        const wrapper = mount(CallsignPanel, { props: { trooperId: 5, callsign: staff } });

        await wrapper.get('[data-testid="callsign-edit"]').trigger('click');
        await wrapper.get('[data-testid="callsign-form"]').trigger('submit');
        await flushPromises();
        expect(wrapper.get('[data-testid="callsign-error"]').text()).toBe('Say where the callsign comes from, or tick Unknown.');

        await wrapper.get('[data-testid="callsign-input"]').setValue('Gator');
        await wrapper.get('[data-testid="callsign-form"]').trigger('submit');
        await flushPromises();
        expect(postJson).toHaveBeenLastCalledWith('/troopers/5/callsign', { callsign: 'Gator', story: 'Flew into a snake pit at Batumi.', story_unknown: false, wings_override: true });
        expect(wrapper.get('[data-testid="callsign-value"]').text()).toBe('Gator');
    });

    it('lists the callsigns held in other AOs', () => {
        const wrapper = mount(CallsignPanel, { props: { trooperId: 5, callsign: { ...base, others: [{ game: 'Arma 3', callsign: 'Hawk' }] } } });

        expect(wrapper.get('[data-testid="callsign-others"]').text()).toContain('Hawk · Arma 3');
    });
});
