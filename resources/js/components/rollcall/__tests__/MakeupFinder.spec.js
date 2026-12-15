import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import MakeupFinder from '../MakeupFinder.vue';

enableAutoUnmount(afterEach);
const mockPage = { props: { forum: { baseUrl: 'https://7cav.us' } } };
vi.mock('@inertiajs/vue3', () => ({ usePage: () => mockPage }));

const TROOPER = { id: 3, name: 'Dube.R', displayName: 'PFC Dube.R', rankShort: 'PFC' };
const LISTED = {
    state: 'listed',
    game: 'Hell Let Loose',
    week: '2026-12-12',
    servers: ['7Cav HLL #2'],
    items: [
        { sectionId: 21, designation: '2/1/A/1-7', start: '2026-12-17T02:00:00Z', ended: false, moved: false },
        { sectionId: 22, designation: '1/2/B/1-7', start: '2026-12-18T20:00:00Z', ended: false, moved: true },
        { sectionId: 23, designation: '3/1/A/1-7', start: '2026-12-13T01:00:00Z', ended: true, moved: false },
    ],
};
const inBody = (selector) => document.body.querySelector(selector);
const allInBody = (selector) => [...document.body.querySelectorAll(selector)];

async function opened(practices = {}, props = {}) {
    const wrapper = mount(MakeupFinder, {
        props: { trooper: TROOPER, weeks: ['2026-12-12'], practices: { ...LISTED, ...practices }, currentWeek: '2026-12-12', ...props },
        attachTo: document.body,
    });
    await wrapper.get('[data-testid="makeup-finder"]').trigger('click');
    await flushPromises();

    return wrapper;
}

describe('MakeupFinder, the other sections practices for a trooper who owes a make-up', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        mockPage.props.forum = { baseUrl: 'https://7cav.us' };
    });

    it('lists the practices in the order the server gives, with the day and Zulu time, the ended one dimmed', async () => {
        await opened();

        expect(inBody('[data-testid="makeup-finder-popover"]').textContent).toContain('Other Hell Let Loose practices, this week');
        expect(allInBody('[data-section]').map((row) => row.dataset.section)).toEqual(['21', '22', '23']);
        expect(allInBody('[data-testid="makeup-finder-when"]').map((cell) => cell.textContent.trim())).toEqual([
            expect.stringMatching(/^Thu 17DEC26 02\s00Z$/),
            expect.stringMatching(/^Fri 18DEC26 20\s00Z$/),
            expect.stringMatching(/^Sun 13DEC26 01\s00Z$/),
        ]);
        expect(inBody('[data-section="23"]').dataset.ended).toBe('true');
        expect(inBody('[data-section="23"]').className).toContain('text-muted-foreground');
        expect(inBody('[data-section="23"]').textContent).toContain('Ended');
        expect(inBody('[data-section="22"]').textContent).toContain('Moved');
        expect(inBody('[data-testid="makeup-finder-servers"]').textContent.trim()).toBe('Server: 7Cav HLL #2');
    });

    it('names the picked practice in the makeup PM title', async () => {
        await opened();
        const title = () => new URL(inBody('[data-testid="makeup-finder-pm"]').getAttribute('href')).searchParams.get('title');

        expect(title()).toBe('Section practice makeup: week 12DEC26 to 18DEC26');

        inBody('[data-section="21"] input').click();
        await flushPromises();

        expect(title()).toBe('Section practice makeup: week 12DEC26 to 18DEC26, at 2/1/A/1-7 Thu 17DEC26 0200Z');
        expect(new URL(inBody('[data-testid="makeup-finder-pm"]').getAttribute('href')).searchParams.get('to')).toBe('Dube.R');
    });

    it('says when it lists next week', async () => {
        await opened({ week: '2026-12-19' });

        expect(inBody('[data-testid="makeup-finder-popover"]').textContent).toContain('Other Hell Let Loose practices, next week');
        expect(inBody('[data-testid="makeup-finder-week"]').textContent).toContain('19DEC26 to 25DEC26');
    });

    it('says why there is nothing to point to', async () => {
        const first = await opened({ items: [] });
        expect(inBody('[data-testid="makeup-finder-empty"]').textContent.trim()).toBe('No other Hell Let Loose section has a practice set this week or next.');

        first.unmount();
        await opened({ state: 'no_game', game: null, items: [], servers: [] });
        expect(inBody('[data-testid="makeup-finder-empty"]').textContent.trim()).toBe('This section plays no game, so no other section shares its practice.');
        expect(inBody('[data-testid="makeup-finder-list"]')).toBeNull();
    });

    it('offers no PM without a forum username or forum address', async () => {
        const first = await opened({}, { trooper: { ...TROOPER, name: null } });
        expect(inBody('[data-testid="makeup-finder-pm"]')).toBeNull();

        first.unmount();
        mockPage.props.forum = null;
        await opened();
        expect(inBody('[data-testid="makeup-finder-pm"]')).toBeNull();
    });
});
