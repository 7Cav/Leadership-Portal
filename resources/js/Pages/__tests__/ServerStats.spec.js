import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import ServerStats from '../ServerStats.vue';

const getSpy = vi.fn();

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    router: { get: (...args) => getSpy(...args) },
}));

const heatmap = () => Array.from({ length: 7 }, () => Array.from({ length: 24 }, () => null));

function makeWrapper(overrides = {}) {
    const grid = heatmap();
    grid[5][20] = 12.5;

    return mount(ServerStats, {
        props: {
            filters: { span: '30', game: null, server: null, who: 'all' },
            spans: ['7', '30', '90', 'all'],
            games: [{ id: 1, name: 'Hell Let Loose', abbreviation: 'HLL' }],
            servers: [
                { id: 3, name: 'Public 1', gameId: 1, type: 'public', lastRead: { hourStart: '2026-12-13T11:00:00+00:00', succeeded: true, reason: null, readAt: '2026-12-13T12:05:00+00:00' } },
                { id: 4, name: 'Training', gameId: 1, type: 'training', lastRead: { hourStart: '2026-12-13T11:00:00+00:00', succeeded: false, reason: 'crcon: unreachable', readAt: '2026-12-13T12:05:00+00:00' } },
            ],
            summary: { players: 1234, members: 34, guests: 1200, playerHours: 5000, hoursRead: 700, hoursFailed: 2, firstHour: '2026-11-14T10:00:00+00:00', peak: { at: '2026-12-12T20:00:00+00:00', players: 98 } },
            top: [
                { name: '[7Cav] Brandt', game: 'HLL', member: 'SGT Brandt.K', hours: 40, days: 12, minutes: 2300, lastSeen: '2026-12-13T10:00:00+00:00' },
                { name: 'Randy', game: 'HLL', member: null, hours: 30, days: 9, minutes: null, lastSeen: '2026-12-12T20:00:00+00:00' },
            ],
            daily: [
                { day: '2026-12-12', members: 10, guests: 80 },
                { day: '2026-12-13', members: 5, guests: 40 },
            ],
            heatmap: grid,
            enabled: true,
            retentionDays: 365,
            ...overrides,
        },
    });
}

describe('ServerStats', () => {
    beforeEach(() => getSpy.mockClear());

    it('shows the headline figures, the top players with members by Cav name, and each server read', () => {
        const wrapper = makeWrapper();

        expect(wrapper.get('[data-testid="figure-players"]').text()).toContain('1,234');
        expect(wrapper.get('[data-testid="figure-peak"]').text()).toContain('98');
        const rows = wrapper.findAll('[data-testid="top-row"]');
        expect(rows).toHaveLength(2);
        expect(rows[0].get('[data-testid="top-member"]').text()).toBe('SGT Brandt.K');
        expect(rows[0].text()).toContain('38h 20m');
        expect(rows[1].get('[data-testid="top-member"]').text()).toBe('Guest');
        expect(wrapper.get('[data-testid="server-row-4"]').text()).toContain('Last read failed');
        expect(wrapper.get('[data-testid="heat-5-20"]').attributes('title')).toBe('Sat 2000Z: 12.5 players on average');
        expect(wrapper.get('[data-testid="heat-0-0"]').attributes('title')).toBe('Mon 0000Z: not read');
        expect(wrapper.get('[data-testid="day-2026-12-12"]').find('title').text()).toContain('90 players (10 members, 80 guests)');
    });

    it('asks for members or guests through the page, keeping the other filters', async () => {
        const wrapper = makeWrapper({ filters: { span: '7', game: null, server: 3, who: 'all' } });

        await wrapper.get('[data-testid="who-guests"]').trigger('click');

        expect(getSpy).toHaveBeenCalledWith('/server-stats', { span: '7', server: 3, who: 'guests' }, { preserveState: true, preserveScroll: true });
    });

    it('says when no server is selected, and when nothing was read yet', () => {
        expect(makeWrapper({ servers: [], games: [] }).find('[data-testid="no-servers"]').exists()).toBe(true);
        const empty = makeWrapper({ summary: { players: 0, members: 0, guests: 0, playerHours: 0, hoursRead: 0, hoursFailed: 0, firstHour: null, peak: null }, top: [], daily: [] });
        expect(empty.get('[data-testid="no-data"]').text()).toContain('No hour read yet');
        expect(empty.find('[data-testid="top"]').exists()).toBe(false);
    });
});
