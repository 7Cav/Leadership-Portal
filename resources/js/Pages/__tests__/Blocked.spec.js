import { describe, expect, it, vi } from 'vitest';
import { router } from '@inertiajs/vue3';
import { mount } from '@vue/test-utils';
import Blocked from '../Blocked.vue';

// `<Head>` needs a real Inertia app instance; this unit test does not stand one up.
vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const actual = await importOriginal();

    return { ...actual, Head: { template: '<head></head>' }, usePage: () => ({ props: {} }), router: { delete: vi.fn() } };
});

describe('Blocked', () => {
    it.each([
        ['viewAs', 'trooper', 'The trooper you are viewing as does not have permission to see this page.', 'Exit view'],
        ['viewAs', 'unit', 'The unit you are viewing as does not have permission to see this page.', 'Exit view'],
        ['actAs', 'trooper', 'The trooper you are acting as does not have permission to see this page.', 'Stop acting'],
        ['actAs', 'billet', 'The billet you are acting as does not have permission to see this page.', 'Stop acting'],
    ])('%s of a %s says the page is blocked for them', (mode, kind, message, way) => {
        const page = mount(Blocked, { props: { mode, kind } });

        expect(page.get('[data-slot="empty-state"]').text()).toContain(message);
        expect(page.text()).toContain(`Use ${way} in the bar above to see it as yourself.`);
        expect(page.get('[data-testid="blocked-exit"]').text()).toBe(way);
    });

    it.each([
        ['viewAs', '/view-as'],
        ['actAs', '/act-as'],
    ])('leaves %s from its own button', async (mode, path) => {
        const page = mount(Blocked, { props: { mode, kind: 'trooper' } });
        await page.get('[data-testid="blocked-exit"]').trigger('click');

        expect(router.delete).toHaveBeenCalledWith(path, expect.any(Object));
    });
});
