import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: vi.fn() },
}));

import { router } from '@inertiajs/vue3';
import PlacementChanges from '../PlacementChanges.vue';

const BACK = { at: '2026-11-14T19:00:00Z', trooperId: 756, trooper: 'PFC Gentry.C', from: '4/2/E/ACD', to: '1/2/C/ACD', source: 'sync', reversedAt: null, reverses: true };
const OUT = { ...BACK, at: '2026-11-14T18:00:00Z', from: '1/2/C/ACD', to: '4/2/E/ACD', reversedAt: '2026-11-14T19:00:00Z', reverses: false };
const ADMIN = { at: '2026-11-10T12:00:00Z', trooperId: 9, trooper: 'SPC Adams.P', from: null, to: '1/1/A/1-7', source: 'manual', reversedAt: null, reverses: false };

const factory = (changes = [BACK, OUT, ADMIN]) => mount(PlacementChanges, { props: { changes, days: 14, spans: [14, 7, 30] } });

describe('Settings/PlacementChanges', () => {
    it('lists each move with who made it, marking a trooper moved and put straight back', () => {
        const rows = factory().findAll('[data-testid="placement-change"]');

        expect(rows).toHaveLength(3);
        expect(rows[1].text()).toContain('PFC Gentry.C');
        expect(rows[1].text()).toContain('1/2/C/ACD to 4/2/E/ACD');
        expect(rows[1].get('[data-testid="change-note"]').text()).toBe('Moved back 14NOV26. Likely a wrong milpac edit');
        expect(rows[0].get('[data-testid="change-note"]').text()).toBe('Undoes the move before. Likely a milpac correction');
        expect(rows[0].text()).toContain('Roster sync');
        expect(rows[2].text()).toContain('Placed in 1/1/A/1-7');
        expect(rows[2].text()).toContain('Admin');
        expect(rows[2].find('[data-testid="change-note"]').exists()).toBe(false);
        expect(rows[0].get('a').attributes('href')).toBe('/troopers/756');
    });

    it('names the Admin who made a manual move, where it was recorded', () => {
        const rows = factory([{ ...ADMIN, by: 'Hale.S' }, ADMIN]).findAll('[data-testid="change-by"]');

        expect(rows[0].text()).toBe('Hale.S');
        expect(rows[1].text()).toBe('Admin');
    });

    it('offers 7, 14 and 30 days, the one shown pressed', async () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="span-14"]').attributes('aria-pressed')).toBe('true');
        await wrapper.get('[data-testid="span-30"]').trigger('click');

        expect(router.get).toHaveBeenCalledWith('/settings/placement-changes', { days: 30 }, expect.anything());
    });

    it('is the Placement changes tab of Org structure', () => {
        const tabs = factory().get('[data-testid="org-structure-tabs"]');

        expect(tabs.findAll('a').map((a) => [a.text(), a.attributes('href')])).toEqual([
            ['Units', '/settings/org-structure'],
            ['Placement changes', '/settings/placement-changes'],
        ]);
        expect(tabs.get('[data-tab="changes"]').attributes('aria-current')).toBe('page');
        expect(tabs.get('[data-tab="units"]').attributes('aria-current')).toBeUndefined();
    });

    it('groups the moves by day and strikes through a move that was undone', () => {
        const wrapper = factory();

        expect(wrapper.findAll('[data-testid="placement-day-heading"]').map((cell) => cell.text())).toEqual(['14NOV26', '10NOV26']);
        const rows = wrapper.findAll('[data-testid="placement-change"]');
        expect(rows[1].get('[data-testid="change-move"]').classes()).toContain('line-through');
        expect(rows[0].get('[data-testid="change-move"]').classes()).not.toContain('line-through');
        expect(rows[0].text()).toMatch(/^19\u200A00Z/);
    });

    it('keeps the Admin only label', () => {
        expect(factory().get('[data-testid="admin-only"]').text()).toBe('Admin only');
    });

    it('says when nothing moved in the span', () => {
        expect(factory([]).text()).toContain('No placement changes in the last 14 days');
    });
});
