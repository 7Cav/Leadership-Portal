import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import RepliesReadNow from '../RepliesReadNow.vue';

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }));
vi.mock('vue-sonner', () => ({ toast }));
const postJson = vi.hoisted(() => vi.fn());
vi.mock('@/lib/postJson', () => ({ postJson }));

enableAutoUnmount(afterEach);
beforeEach(() => {
    postJson.mockReset();
    toast.success.mockReset();
    toast.error.mockReset();
});

const TROOPERS = [
    { id: 1, name: 'PFC Alpha.A' },
    { id: 2, name: 'SPC Bravo.B' },
];
const factory = (replies = {}) =>
    mount(RepliesReadNow, {
        props: {
            sectionId: 7,
            week: '2026-10-03',
            replies: {
                canRead: true,
                canTestSign: false,
                testSigner: null,
                ...replies,
            },
            troopers: TROOPERS,
        },
    });

describe('RepliesReadNow', () => {
    it('reads the thread now and says what it set', async () => {
        postJson.mockResolvedValue({
            ok: true,
            status: 200,
            data: { signed: 2, cleared: 0, unrecognised: 1 },
        });
        const wrapper = factory();

        await wrapper.get('[data-testid="read-replies-now"]').trigger('click');
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith('/rollcall/7/replies/read', {
            week: '2026-10-03',
        });
        expect(toast.success).toHaveBeenCalledWith('Read the thread: 2 signatures set', { description: '1 reply with no answer recognised.' });
        expect(wrapper.emitted('read')).toHaveLength(1);
    });

    it('says when the read was refused', async () => {
        postJson.mockResolvedValue({
            ok: false,
            status: 409,
            data: {
                message: 'The replies are being read right now. Try again in a minute.',
                busy: true,
            },
        });
        const wrapper = factory();

        await wrapper.get('[data-testid="read-replies-now"]').trigger('click');
        await flushPromises();

        expect(toast.error).toHaveBeenCalledWith('Could not read the replies', {
            description: 'The replies are being read right now. Try again in a minute.',
        });
        expect(wrapper.emitted('read')).toBeUndefined();
    });

    it('shows the test signer to an Admin only', () => {
        expect(factory().find('[data-testid="test-signer"]').exists()).toBe(false);
        expect(factory({ canTestSign: true }).find('[data-testid="test-signer"]').exists()).toBe(true);
    });

    it('sets the test signer to a trooper on the roll call', async () => {
        postJson.mockResolvedValue({
            ok: true,
            status: 200,
            data: {
                testSigner: {
                    trooperId: 2,
                    until: '2026-10-09T16:20:00+00:00',
                    mine: true,
                },
            },
        });
        const wrapper = factory({ canTestSign: true });

        await wrapper.get('select').setValue('2');
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith('/rollcall/7/replies/test-signer', { week: '2026-10-03', trooper_id: 2 });
        expect(toast.success).toHaveBeenCalledWith("Your replies now count as SPC Bravo.B's");
        expect(wrapper.get('[data-testid="test-signer-until"]').text()).toMatch(/until 09OCT26 16.?20Z/);
    });
});
