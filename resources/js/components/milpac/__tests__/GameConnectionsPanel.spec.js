import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');
    return {
        router: { delete: vi.fn() },
        useForm: (data) => reactive({ ...data, errors: {}, processing: false, clearErrors: vi.fn(), put: vi.fn() }),
    };
});

import GameConnectionsPanel from '../GameConnectionsPanel.vue';

const connections = {
    canEdit: true,
    games: [
        { slug: 'hll', name: 'Hell Let Loose (WW2)', abbreviation: 'HLL', idKinds: ['Steam ID'], retired: false, linked: { platformId: '76561198000000001', idKind: 'Steam ID', gamertag: null, source: 'typed' }, lastSeenWeek: '2026-10-17', editable: true },
        { slug: 'arma', name: 'Arma Reforger', abbreviation: 'AR', idKinds: ['Player ID'], retired: false, linked: null, lastSeenWeek: null, editable: false },
    ],
};

describe('GameConnectionsPanel', () => {
    it('shows each game with its link and when it was last seen', () => {
        const wrapper = mount(GameConnectionsPanel, { props: { trooperId: 5, connections } });

        expect(wrapper.get('[data-testid="game-connections-count"]').text()).toBe('1 of 2');
        expect(wrapper.get('[data-testid="game-connection-hll"]').text()).toContain('76561198000000001');
        expect(wrapper.get('[data-testid="game-connection-arma"]').text()).toContain('Not linked');
        expect(wrapper.get('[data-testid="game-connection-seen-arma"]').text()).toBe('Not seen by a capture');
        expect(wrapper.find('[data-testid="game-connection-edit-arma"]').exists()).toBe(false);
    });

    it('opens the form for an editable game', async () => {
        const wrapper = mount(GameConnectionsPanel, { props: { trooperId: 5, connections } });
        await wrapper.get('[data-testid="game-connection-edit-hll"]').trigger('click');

        expect(wrapper.find('[data-testid="game-connection-input-hll"]').exists()).toBe(true);
    });
});
