import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';
import { config, mount } from '@vue/test-utils';
import GameIdentities from '../GameIdentities.vue';

// The identity panel sits in the record flyout (Story 10.14); rendered in place while open.
config.global.stubs = { ...config.global.stubs, RecordFlyout: { name: 'RecordFlyout', props: ['open', 'title', 'kind'], template: '<section v-if="open"><slot /></section>' } };

// #1002: Find missing IDs, its result, and Undo on an automatic link.

const page = reactive({ url: '/game-identities', props: { viewAs: null } });
const routerPost = vi.fn();
const routerDelete = vi.fn();

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive } = await import('vue');

    return {
        ...(await importOriginal()),
        Head: { template: '<head></head>' },
        router: { post: (...args) => routerPost(...args), delete: (...args) => routerDelete(...args) },
        usePage: () => page,
        useForm: (data) => reactive({ ...data, errors: {}, processing: false, put() {}, post() {}, transform() {}, clearErrors() {}, reset() {} }),
    };
});

const PLATFORMS = [{ value: 'hll', label: 'Hell Let Loose', idKinds: ['Steam ID'], accounts: {}, retired: false }];
const AUTO = { platformId: '76561198000000174', idKind: 'Steam ID', source: 'auto' };
const trooper = (id, identities = {}) => ({ id, displayName: `Trooper ${id}`, billet: 'Rifleman', section: '1/A', editable: true, identities });
const mountPage = (props = {}) => mount(GameIdentities, { props: { platforms: PLATFORMS, troopers: [trooper(1, { hll: AUTO }), trooper(2)], canImport: true, ...props } });

describe('GameIdentities page, automatic links', () => {
    beforeEach(() => {
        page.props.viewAs = null;
        routerPost.mockReset();
        routerDelete.mockReset();
    });

    it('queues Find missing IDs', async () => {
        const wrapper = mountPage();

        await wrapper.get('[data-testid="find-missing"]').trigger('click');

        expect(routerPost).toHaveBeenCalledWith('/game-identities/auto-link', {}, expect.any(Object));
    });

    it('is not offered to a viewer who may change nobody, nor in a view-as preview', () => {
        expect(mountPage({ canImport: false }).find('[data-testid="find-missing"]').exists()).toBe(false);

        page.props.viewAs = { kind: 'user' };
        expect(mountPage().find('[data-testid="find-missing"]').exists()).toBe(false);
    });

    it('says a queued run is under way and does not start another', () => {
        const wrapper = mountPage({ autoLink: { status: 'queued', at: '2026-12-13T10:00:00Z' } });

        expect(wrapper.get('[data-testid="auto-link-result"]').text()).toContain('Looking for missing IDs');
        expect(wrapper.get('[data-testid="find-missing"]').attributes('disabled')).toBeDefined();
    });

    it('shows what a finished run linked and what it left, with why', () => {
        const wrapper = mountPage({
            autoLink: {
                status: 'done',
                summary: 'Linked 1 trooper, left 1 for a leader.',
                linked: [{ trooperId: 1, trooper: 'PFC Ortega.M', game: 'Hell Let Loose', platformId: '765', sessions: 3 }],
                doubtful: [{ trooperId: 2, trooper: 'PFC Lopez.T', game: 'Hell Let Loose', reason: 'Their in-game name also fits another trooper.' }],
                failures: [],
            },
        });

        expect(wrapper.get('[data-testid="auto-link-summary"]').text()).toBe('Linked 1 trooper, left 1 for a leader.');
        expect(wrapper.get('[data-testid="auto-link-linked"]').text()).toContain('PFC Ortega.M on Hell Let Loose: 765');
        expect(wrapper.get('[data-testid="auto-link-doubtful"]').text()).toContain('PFC Lopez.T on Hell Let Loose: Their in-game name also fits another trooper.');
    });

    it('labels an automatic link Auto and undoes it after a confirmation', async () => {
        const wrapper = mountPage();
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');
        await wrapper.get('[data-testid="name-1"]').trigger('click');

        expect(wrapper.get('[data-testid="source-hll"]').text()).toBe('Auto');

        await wrapper.get('[data-testid="undo-auto-hll"]').trigger('click');
        expect(wrapper.get('[data-testid="undo-auto-confirm"]').text()).toContain('will not be made automatically again');

        await wrapper.get('[data-testid="confirm-undo-auto-hll"]').trigger('click');
        expect(routerDelete).toHaveBeenCalledWith('/game-identities/1/hll/auto', expect.any(Object));
    });

    it('offers no Undo on a link a leader made', async () => {
        const wrapper = mount(GameIdentities, { props: { platforms: PLATFORMS, troopers: [trooper(1, { hll: { ...AUTO, source: 'typed' } })], canImport: true } });
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');
        await wrapper.get('[data-testid="name-1"]').trigger('click');

        expect(wrapper.find('[data-testid="undo-auto-hll"]').exists()).toBe(false);
    });
});
