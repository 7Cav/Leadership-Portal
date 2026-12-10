import { afterEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import UnplacedView from '../UnplacedView.vue';
import RecordFlyout from '@/components/patterns/RecordFlyout.vue';

const post = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    router: { post: (...a) => post(...a) },
}));
vi.mock('vue-sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

enableAutoUnmount(afterEach);

const rows = [
    { id: 1, cav_id: 9001, username: 'Hollis.D', rank: 'PVT', mos: '11B', billet: 'Trooper 4/1/A/1-7', position_id: 77 },
    { id: 2, cav_id: 9002, username: null, rank: null, mos: null, billet: null, position_id: 81 },
    { id: 3, cav_id: 9003, username: 'Quinn.A', rank: 'PFC', mos: null, billet: null, position_id: null },
];
const units = [{ id: 5, label: '3/1/A/1-7 · 3rd Section (1st Bn, A Co, 1st Platoon)' }];

const factory = (unplaced = {}) => mount(UnplacedView, { props: { unplaced: { rows, total: rows.length, units, ...unplaced } }, attachTo: document.body });

describe('Unplaced view (10.7)', () => {
    it('lists each unplaced trooper with what the Cav roster says and why that placed them nowhere', () => {
        const cells = factory().findAll('[data-testid="unplaced-trooper"]').map((tr) => tr.findAll('td').map((td) => td.text()));

        expect(cells[0].slice(0, 3)).toEqual(['PVT Hollis.DCav ID 9001', '11B · Trooper 4/1/A/1-7', 'No unit is mapped to this billet']);
        expect(cells[1].slice(0, 3)).toEqual(['Unknown (Cav #9002)Cav ID 9002', 'Billet not mapped (position 81)', 'The Cav position is not mapped to a unit']);
        expect(cells[2][2]).toBe('The Cav roster gives no billet');
    });

    it('keeps the "Showing the first N" cap, and says when everyone is placed', () => {
        expect(factory({ total: 140 }).find('[data-testid="unplaced-capped"]').text()).toBe('Showing the first 3 of 140.');
        expect(factory().find('[data-testid="unplaced-capped"]').exists()).toBe(false);
        expect(factory({ rows: [], total: 0 }).find('[data-testid="unplaced-none"]').text()).toContain('All synced troopers are placed');
    });

    it('says a search only covers the rows sent when the list is capped (review findings)', async () => {
        const capped = factory({ total: 140 });
        capped.vm.$.setupState.search = 'nobody';
        await capped.vm.$nextTick();
        expect(capped.find('[data-testid="unplaced-no-match"]').text()).toBe('None of the first 3 of 140 unplaced troopers matches "nobody". Place some to bring the rest in.');

        const whole = factory();
        whole.vm.$.setupState.search = 'nobody';
        await whole.vm.$nextTick();
        expect(whole.find('[data-testid="unplaced-no-match"]').text()).toBe('No unplaced trooper matches "nobody".');
    });

    it('opens the flyout on Place… and writes through the placement endpoint with the unit and the reason', async () => {
        const wrapper = factory();
        await wrapper.find('[data-testid="assign-trooper"]').trigger('click');

        expect(wrapper.findComponent(RecordFlyout).props('title')).toBe('PVT Hollis.D');
        const setup = wrapper.vm.$.setupState;
        setup.unitId = 5;
        setup.reason = '4th Section folded into 3rd.';
        setup.submit();

        expect(post).toHaveBeenCalledWith('/settings/org-structure/troopers/1/placement', { section_id: 5, reason: '4th Section folded into 3rd.' }, expect.any(Object));
        const options = post.mock.calls[0][2];
        options.onError({ placement: 'That unit is inactive.' });
        await wrapper.vm.$nextTick();
        expect(document.body.querySelector('[data-testid="assign-error"]').textContent).toBe('That unit is inactive.');
        expect(options.onHttpException({ status: 403 })).toBe(false);
    });
});
