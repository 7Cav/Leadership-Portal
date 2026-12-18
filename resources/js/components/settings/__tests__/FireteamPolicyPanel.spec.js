import { describe, expect, it, vi, beforeEach } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@/lib/postJson', () => ({ postJson: vi.fn() }));
vi.mock('vue-sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

import { postJson } from '@/lib/postJson';
import { toast } from 'vue-sonner';
import FireteamPolicyPanel from '../FireteamPolicyPanel.vue';

const policy = { id: 1, designation: 'A/1-7', show: null, order: null, slAslLead: false, flights: null, sectionId: 3 };

describe('FireteamPolicyPanel', () => {
    beforeEach(() => {
        postJson.mockReset();
        toast.error.mockReset();
    });

    it('sends the whole policy through one of the company\'s sections and takes the company back from the answer', async () => {
        postJson.mockResolvedValue({ ok: true, status: 200, data: { fireteams: { company: { ...policy, flights: true } } } });
        const wrapper = mount(FireteamPolicyPanel, { props: { policy } });

        await wrapper.get('[data-testid="fireteam-policy-grouping"]').setValue('yes');
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith('/rollcall/3/fireteams/policy', { show: null, order: null, sl_asl_lead: false, flights: true });
        expect(wrapper.get('[data-testid="fireteam-policy-grouping"]').element.value).toBe('yes');
    });

    it('says why a change was refused and keeps what the server holds', async () => {
        postJson.mockResolvedValue({ ok: false, status: 403, data: { message: 'Only the company\'s command can set this.' } });
        const wrapper = mount(FireteamPolicyPanel, { props: { policy } });

        await wrapper.get('[data-testid="fireteam-policy-show"]').setValue('shown');
        await flushPromises();

        expect(toast.error).toHaveBeenCalled();
        expect(wrapper.get('[data-testid="fireteam-policy-show"]').element.value).toBe('');
    });
});
