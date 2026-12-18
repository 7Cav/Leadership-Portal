import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: vi.fn() },
}));

import { router } from '@inertiajs/vue3';
import MakeupChecks from '../MakeupChecks.vue';

// #661: hand-marked make-ups against what the game servers saw, per trooper and per leader. Admins only.
const CHECKS = [
    { id: 2, week: '2026-11-14', trooperId: 7, trooper: 'PFC Okafor.T', section: '1/1/A/1-7', what: 'Practice at 2/1/A/1-7', markedById: 3, markedBy: 'SGT Vasquez.R', at: null, evidence: 'not_seen' },
    { id: 1, week: '2026-11-07', trooperId: 8, trooper: 'PVT Lee.K', section: '1/1/A/1-7', what: 'Server hour: Training server', markedById: 4, markedBy: 'CPL Hale.S', at: null, evidence: 'unknown' },
];
const tally = (id, name, notSeen) => ({ id, name, total: 1, notSeen, seen: 0, unknown: 1 - notSeen, share: notSeen ? 100 : 0 });

const factory = (props = {}) =>
    mount(MakeupChecks, {
        props: { byTrooper: [tally(7, 'PFC Okafor.T', 1), tally(8, 'PVT Lee.K', 0)], byLeader: [tally(3, 'SGT Vasquez.R', 1), tally(4, 'CPL Hale.S', 0)], checks: CHECKS, from: '2026-08-29', weeks: 12, spans: [12, 4, 26], ...props },
    });

describe('Settings/MakeupChecks', () => {
    it('sits on Audit log as its second tab, with the span beside the tabs', () => {
        const wrapper = factory();

        expect(wrapper.get('h1').text()).toBe('Audit log');
        const links = wrapper.get('[data-testid="audit-log-tabs"]').findAll('a').map((a) => [a.text(), a.attributes('href'), a.attributes('aria-current') ?? null]);
        expect(links).toEqual([
            ['Changes', '/settings/audit-log', null],
            ['Make-up checks', '/settings/makeup-checks', 'page'],
        ]);
        expect(wrapper.get('[data-testid="audit-log-tabs"]').element.parentElement.textContent).toContain('12 weeks');
    });

    it('tallies the make-ups per trooper and per leader, and lists each with what the servers saw', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="by-trooper"] [data-row="7"]').text()).toContain('100%');
        expect(wrapper.get('[data-testid="by-leader"] [data-row="3"]').text()).toContain('SGT Vasquez.R');
        // A make-up the servers could not check has no share.
        expect(wrapper.get('[data-testid="by-trooper"] [data-row="8"]').text()).toContain('–');
        const rows = wrapper.findAll('[data-testid="makeup-check"]');
        expect(rows).toHaveLength(2);
        expect(rows[0].get('[data-evidence]').text()).toBe('Not seen');
        expect(rows[1].get('[data-evidence]').text()).toBe('Not read');
    });

    it('narrows the list to one leader when their row is picked', async () => {
        const wrapper = factory();

        await wrapper.get('[data-testid="by-leader"] [data-row="4"]').trigger('click');

        expect(wrapper.findAll('[data-testid="makeup-check"]').map((row) => row.text())).toEqual([expect.stringContaining('PVT Lee.K')]);
        await wrapper.get('[data-testid="makeup-checks-clear"]').trigger('click');
        expect(wrapper.findAll('[data-testid="makeup-check"]')).toHaveLength(2);
    });

    it('reaches further back on request, and says when nothing was marked by hand', async () => {
        await factory().get('[data-testid="span-26"]').trigger('click');
        expect(router.get).toHaveBeenCalledWith('/settings/makeup-checks', { weeks: 26 }, { preserveScroll: true });

        expect(factory({ checks: [], byTrooper: [], byLeader: [] }).text()).toContain('No make-ups marked by hand in the last 12 weeks');
    });
});
