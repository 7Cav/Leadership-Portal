import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import IdentityLinkPopover from '../IdentityLinkPopover.vue';

enableAutoUnmount(afterEach);
const post = vi.fn();
vi.mock('@/lib/postJson', () => ({ postJson: (...args) => post(...args) }));
const put = vi.fn();
vi.mock('@inertiajs/vue3', () => ({ router: { put: (...args) => put(...args) } }));

const TROOPER = { id: 3, name: 'Dube.R', displayName: 'PFC Dube.R', missingGame: 'Hell Let Loose', missingPlatform: 'hll' };
const PLAYERS = [
    { platform: 'hll', platformLabel: 'Hell Let Loose', playerName: 'RandoGuy88', platformId: '7656119000000002' },
    { platform: 'hll', platformLabel: 'Hell Let Loose', playerName: 'Dube', platformId: '7656119000000001' },
    { platform: 'hll', platformLabel: 'Hell Let Loose', playerName: 'Retired', platformId: '1', retired: true },
];
const inBody = (selector) => document.body.querySelector(selector);

async function opened(props = {}) {
    const wrapper = mount(IdentityLinkPopover, {
        props: { trooper: TROOPER, sectionId: 12, week: '2026-10-03', players: PLAYERS, editable: true, ...props },
        attachTo: document.body,
    });
    await wrapper.get('[data-testid="missing-identity"]').trigger('click');
    await flushPromises();

    return wrapper;
}

describe('IdentityLinkPopover', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        post.mockReset();
        put.mockReset();
    });

    it('lists the unmatched players closest to the name first, leaving out what cannot be linked', async () => {
        await opened();

        const listed = [...document.body.querySelectorAll('[data-testid="identity-popover"] [data-player]')].map((el) => el.dataset.player);
        expect(listed).toEqual(['7656119000000001', '7656119000000002']);
        expect(inBody('[data-testid="identity-suggested"]')).not.toBeNull();
        expect(inBody('[data-testid="identity-link"]').textContent.trim()).toBe('Link Dube');
    });

    it('links the chosen player and reports it', async () => {
        post.mockResolvedValueOnce({ ok: true, status: 200, data: { trooperId: 3 } });
        const wrapper = await opened();

        inBody('[data-testid="identity-link"]').click();
        await flushPromises();

        expect(post).toHaveBeenCalledWith('/rollcall/12/unmatched/link', { week: '2026-10-03', platform: 'hll', platform_id: '7656119000000001', trooper_id: 3 });
        expect(wrapper.emitted('linked')[0][0].player.playerName).toBe('Dube');
    });

    it('asks before replacing an ID the trooper already holds', async () => {
        post.mockResolvedValueOnce({ ok: false, status: 409, data: { reason: 'has_other_identity', current: { platformId: '999' } } });
        post.mockResolvedValueOnce({ ok: true, status: 200, data: {} });
        const wrapper = await opened();

        inBody('[data-testid="identity-link"]').click();
        await flushPromises();
        expect(inBody('[data-testid="identity-replace"]').textContent).toContain('already holds 999');

        inBody('[data-testid="identity-replace-confirm"]').click();
        await flushPromises();
        expect(post.mock.calls[1][1]).toMatchObject({ replace: true, replacing: '999' });
        expect(wrapper.emitted('linked')).toHaveLength(1);
    });

    it('saves a typed ID through Game identities', async () => {
        await opened({ players: [] });

        expect(inBody('[data-testid="identity-type"]').checked).toBe(true);
        const input = inBody('[data-testid="identity-typed"]');
        input.value = '7656119000000009';
        input.dispatchEvent(new Event('input'));
        await flushPromises();
        inBody('[data-testid="identity-link"]').click();
        await flushPromises();

        expect(put.mock.calls[0][0]).toBe('/game-identities/3/hll');
        expect(put.mock.calls[0][1]).toEqual({ platform_id: '7656119000000009' });
        // A partial reload of the roster, so the roll call's autosave does not ask "Leave anyway?" (review findings).
        expect(put.mock.calls[0][2].only).toEqual(['troopers']);
    });

    it('saves the pending marks before a typed ID, and holds the ID back when they do not save', async () => {
        const beforeLink = vi.fn().mockResolvedValueOnce(false);
        await opened({ players: [], beforeLink });
        const input = inBody('[data-testid="identity-typed"]');
        input.value = '7656119000000009';
        input.dispatchEvent(new Event('input'));
        await flushPromises();
        inBody('[data-testid="identity-link"]').click();
        await flushPromises();

        expect(beforeLink).toHaveBeenCalledWith(3);
        expect(put).not.toHaveBeenCalled();
        expect(inBody('[data-testid="identity-error"]').textContent).toContain('the ID was not saved');
        expect(inBody('[data-testid="identity-link"]').disabled).toBe(false);
    });

    it('says why a replace failed instead of only stopping the spinner', async () => {
        post.mockResolvedValueOnce({ ok: false, status: 409, data: { reason: 'has_other_identity', current: { platformId: '999' } } });
        post.mockResolvedValueOnce({ ok: false, status: 500, data: {} });
        await opened();

        inBody('[data-testid="identity-link"]').click();
        await flushPromises();
        inBody('[data-testid="identity-replace-confirm"]').click();
        await flushPromises();

        expect(inBody('[data-testid="identity-replace"] [data-testid="identity-error"]')).not.toBeNull();
    });

    it('shows nothing for a trooper with every identity', () => {
        const wrapper = mount(IdentityLinkPopover, { props: { trooper: { ...TROOPER, missingGame: null }, sectionId: 12, week: '2026-10-03' } });

        expect(wrapper.find('[data-testid="missing-identity"]').exists()).toBe(false);
    });
});
