import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import UnmatchedDrawer from '../UnmatchedDrawer.vue';
import { chooseSearch, hasSearchSelect, searchSelect, searchValue } from '@/testing/searchSelect';

enableAutoUnmount(afterEach);
const post = vi.fn();
vi.mock('@/lib/postJson', () => ({ postJson: (...args) => post(...args), sessionEnded: () => false, reloadPage: vi.fn() }));

const PLAYERS = [
    { platform: 'hll', platformLabel: 'Hell Let Loose', playerName: 'Dubes', platformId: '7656119000000001' },
    { platform: 'hll', platformLabel: 'Hell Let Loose', playerName: 'RandoGuy88', platformId: '7656119000000002' },
];
const TROOPERS = [
    { id: 1, name: 'Dube.R', displayName: 'PFC Dube.R' },
    { id: 2, name: 'Nakamura.T', displayName: 'PVT Nakamura.T' },
];

const factory = (props = {}) =>
    mount(UnmatchedDrawer, { props: { sectionId: 12, week: '2026-10-03', players: PLAYERS, troopers: TROOPERS, ...props } });
const card = (wrapper, id) => wrapper.find(`[data-testid="unmatched-${id}"]`);

describe('UnmatchedDrawer', () => {
    beforeEach(() => post.mockReset());

    it('lists each player with name, platform id and a picker that starts on nobody', () => {
        const wrapper = factory();

        expect(wrapper.text()).toContain('Unmatched players');
        expect(wrapper.text()).toContain('2 seen on the game server');
        const first = card(wrapper, '7656119000000001');
        expect(first.find('[data-testid="unmatched-name"]').text()).toBe('Dubes');
        expect(first.find('[data-testid="unmatched-id"]').text()).toBe('7656119000000001');
        expect(searchValue(first, 'unmatched-trooper')).toBe('');
        expect(first.find('[data-testid="unmatched-link"]').attributes('disabled')).toBeDefined();
    });

    it("shows a player's time on the server when the capture knows it, and nothing when it does not", () => {
        const wrapper = factory({ players: [{ ...PLAYERS[0], minutes: 42 }, { ...PLAYERS[1], minutes: null }] });

        expect(card(wrapper, '7656119000000001').find('[data-testid="unmatched-minutes"]').text()).toBe('42 min on the server');
        expect(card(wrapper, '7656119000000002').find('[data-testid="unmatched-minutes"]').exists()).toBe(false);
    });

    it('lists a departed trooper the capture saw, marked departed, with nothing to link or dismiss', () => {
        const wrapper = factory({
            players: [],
            departed: [{ platform: 'hll', platformLabel: 'Hell Let Loose', playerName: 'GoneA', platformId: '7656119000000009', trooperName: 'PFC Gone.A' }],
        });
        const row = wrapper.find('[data-testid="departed-7656119000000009"]');

        expect(wrapper.find('[data-testid="departed-list"]').text()).toContain('Departed (1)');
        expect(row.text()).toContain('GoneA');
        expect(row.text()).toContain('Departed');
        expect(row.find('[data-testid="departed-note"]').text()).toBe('Linked to PFC Gone.A, who has left. Not marked on any roll call.');
        expect(row.find('button').exists()).toBe(false);
        expect(hasSearchSelect(row, 'unmatched-trooper')).toBe(false);
    });

    it('offers no Link for a player of a retired game, says why, and still lets them be dismissed', () => {
        const wrapper = factory({ players: [{ ...PLAYERS[0], retired: true }] });
        const row = card(wrapper, '7656119000000001');

        expect(row.find('[data-testid="unmatched-blocked"]').text()).toBe('Hell Let Loose is retired, so no new links can be made. Mark the trooper by hand.');
        expect(row.find('[data-testid="unmatched-link"]').exists()).toBe(false);
        expect(hasSearchSelect(row, 'unmatched-trooper')).toBe(false);
        expect(row.find('[data-testid="unmatched-dismiss"]').exists()).toBe(true);
    });

    it('says a BattleMetrics number read through the fallback is not a game ID, and offers no Link for it', () => {
        const wrapper = factory({ players: [{ ...PLAYERS[0], platformId: '987654321', idSource: 'battlemetrics' }] });
        const row = card(wrapper, '987654321');

        expect(row.find('[data-testid="unmatched-blocked"]').text()).toBe(
            'Seen through BattleMetrics while the game server could not be read. This is their BattleMetrics number, not their game ID, so it cannot be linked. Mark the trooper by hand.',
        );
        expect(row.find('[data-testid="unmatched-link"]').exists()).toBe(false);
        expect(row.find('[data-testid="unmatched-dismiss"]').exists()).toBe(true);
    });

    it('suggests by name closeness but never picks a trooper', () => {
        const wrapper = factory();
        const first = card(wrapper, '7656119000000001');

        expect(searchSelect(first, 'unmatched-trooper').props('options').filter((o) => o.group === 'Likely troopers').map((o) => o.label)).toContain('PFC Dube.R');
        expect(searchSelect(first, 'unmatched-trooper').props('options').find((o) => o.label === 'PFC Dube.R').description).toBe('Close to their name');
        expect(searchValue(first, 'unmatched-trooper')).toBe('');
        expect(searchSelect(card(wrapper, '7656119000000002'), 'unmatched-trooper').props('options').some((o) => o.group === 'Likely troopers')).toBe(false);
    });

    it('enables Link only once a trooper is chosen, then posts the choice and emits the answer', async () => {
        post.mockResolvedValue({ ok: true, status: 200, data: { marked: true, trooper: { id: 1, status: 'present', source: 'auto' }, atRisk: [] } });
        const wrapper = factory();
        const first = card(wrapper, '7656119000000001');

        await chooseSearch(first, 'unmatched-trooper', '1');
        expect(first.find('[data-testid="unmatched-link"]').attributes('disabled')).toBeUndefined();
        await first.find('[data-testid="unmatched-link"]').trigger('click');
        await flushPromises();

        expect(post).toHaveBeenCalledWith('/rollcall/12/unmatched/link', { week: '2026-10-03', platform: 'hll', platform_id: '7656119000000001', trooper_id: 1 });
        expect(wrapper.emitted('linked')[0][0]).toMatchObject({ player: PLAYERS[0], marked: true, trooper: { id: 1 } });
    });

    describe('a trooper from outside the section (0.9.0)', () => {
        const DAMICO = { id: 227, name: 'Damico.J', rank: '1LT', section: 'C/ACD', serving: true };
        const searchAnswers = (troopers) =>
            vi.spyOn(globalThis, 'fetch').mockResolvedValue({ ok: true, status: 200, json: () => Promise.resolve({ troopers, more: false }) });
        afterEach(() => vi.restoreAllMocks());

        async function findOutside(first, query = 'dam') {
            await first.find('[data-testid="unmatched-outside"]').trigger('click');
            await first.find('[data-testid="outside-search-input"]').setValue(query);
            await vi.advanceTimersByTimeAsync(300);
            await flushPromises();
        }

        beforeEach(() => vi.useFakeTimers());
        afterEach(() => vi.useRealTimers());

        it('searches the regiment through the guest search, links the pick and emits it with their name', async () => {
            searchAnswers([DAMICO]);
            post.mockResolvedValue({ ok: true, status: 200, data: { outside: true, marked: false, trooper: { id: 227 }, trooperName: '1LT Damico.J', guestAdded: true, makeup: 'staff', guest: { trooperId: 227 } } });
            const wrapper = factory();
            const first = card(wrapper, '7656119000000001');

            await findOutside(first);
            expect(globalThis.fetch).toHaveBeenCalledWith('/rollcall/12/guests/search?q=dam', expect.objectContaining({ credentials: 'same-origin' }));
            await first.find('[data-testid="outside-result-227"]').trigger('click');

            expect(first.find('[data-testid="unmatched-outside-chosen"]').text()).toContain('Damico.J');
            expect(first.find('[data-testid="unmatched-link"]').text()).toBe('Link and add as guest');
            await first.find('[data-testid="unmatched-link"]').trigger('click');
            await flushPromises();

            expect(post).toHaveBeenCalledWith('/rollcall/12/unmatched/link', { week: '2026-10-03', platform: 'hll', platform_id: '7656119000000001', trooper_id: 227 });
            expect(wrapper.emitted('linked')[0][0]).toMatchObject({ player: PLAYERS[0], outside: true, trooperName: '1LT Damico.J', guestAdded: true });
        });

        it('cannot pick a trooper who is no longer serving', async () => {
            searchAnswers([{ ...DAMICO, serving: false }]);
            const first = card(factory(), '7656119000000001');

            await findOutside(first);

            expect(first.find('[data-testid="outside-result-227"]').attributes('disabled')).toBeDefined();
            expect(first.find('[data-testid="outside-result-227"]').text()).toContain('not serving');
        });

        it('goes back to the section picker with Change, and Link waits for a choice again', async () => {
            searchAnswers([DAMICO]);
            const first = card(factory(), '7656119000000001');

            await findOutside(first);
            await first.find('[data-testid="outside-result-227"]').trigger('click');
            await first.find('[data-testid="unmatched-outside-change"]').trigger('click');

            expect(hasSearchSelect(first, 'unmatched-trooper')).toBe(true);
            expect(first.find('[data-testid="unmatched-link"]').attributes('disabled')).toBeDefined();
            expect(first.find('[data-testid="unmatched-link"]').text()).toBe('Link and mark attended');
        });

        it('shows the refusal for a trooper who already has an ID, with no replace question', async () => {
            searchAnswers([DAMICO]);
            post.mockResolvedValue({ ok: false, status: 422, data: { message: '1LT Damico.J already has a Hell Let Loose ID.' } });
            const wrapper = factory();
            const first = card(wrapper, '7656119000000001');

            await findOutside(first);
            await first.find('[data-testid="outside-result-227"]').trigger('click');
            await first.find('[data-testid="unmatched-link"]').trigger('click');
            await flushPromises();

            expect(first.find('[data-testid="unmatched-error"]').text()).toContain('already has a Hell Let Loose ID');
            expect(wrapper.emitted('linked')).toBeUndefined();
        });
    });

    it('runs beforeLink with the chosen trooper first, and holds the link back when it fails', async () => {
        const beforeLink = vi.fn().mockResolvedValue(false);
        const wrapper = factory({ beforeLink });
        const first = card(wrapper, '7656119000000001');

        await chooseSearch(first, 'unmatched-trooper', '1');
        await first.find('[data-testid="unmatched-link"]').trigger('click');
        await flushPromises();

        expect(beforeLink).toHaveBeenCalledWith(1);
        expect(post).not.toHaveBeenCalled();
        expect(first.find('[data-testid="unmatched-error"]').text()).toContain('the player was not linked');
        expect(first.find('[data-testid="unmatched-link"]').attributes('disabled')).toBeUndefined();
    });

    it('shows a collision inline and keeps the player listed', async () => {
        post.mockResolvedValue({ ok: false, status: 422, data: { message: 'Already linked to PFC Dube.R on Hell Let Loose.' } });
        const wrapper = factory();
        const first = card(wrapper, '7656119000000001');

        await chooseSearch(first, 'unmatched-trooper', '2');
        await first.find('[data-testid="unmatched-link"]').trigger('click');
        await flushPromises();

        expect(first.find('[data-testid="unmatched-error"]').text()).toBe('Already linked to PFC Dube.R on Hell Let Loose.');
        expect(wrapper.emitted('linked')).toBeUndefined();
    });

    describe('replace or cancel (#176)', () => {
        const HAS_OTHER = {
            ok: false,
            status: 422,
            data: {
                message: 'That trooper is already linked to 7656119000000099 on Hell Let Loose. Replace it, or cancel to keep it.',
                reason: 'has_other_identity',
                current: { platformId: '7656119000000099' },
            },
        };
        const LINKED = { ok: true, status: 200, data: { marked: true, trooper: { id: 1, status: 'present', source: 'auto' }, atRisk: [] } };
        const dialog = () => document.body.querySelector('[data-testid="replace-dialog"]');
        let wrapper;

        async function askToReplace() {
            wrapper = mount(UnmatchedDrawer, { props: { sectionId: 12, week: '2026-10-03', players: PLAYERS, troopers: TROOPERS }, attachTo: document.body });
            const first = card(wrapper, '7656119000000001');
            await chooseSearch(first, 'unmatched-trooper', '1');
            await first.find('[data-testid="unmatched-link"]').trigger('click');
            await flushPromises();

            return first;
        }

        beforeEach(() => (document.body.innerHTML = ''));

        it('asks with both identities named instead of showing the refusal, and overwrites nothing yet', async () => {
            post.mockResolvedValueOnce(HAS_OTHER);
            const first = await askToReplace();

            expect(dialog()).not.toBeNull();
            expect(dialog().querySelector('[data-testid="replace-question"]').textContent.replace(/\s+/g, ' ').trim()).toBe(
                'PFC Dube.R is linked to 7656119000000099 on Hell Let Loose. Replace it with Dubes (7656119000000001)?',
            );
            expect(first.find('[data-testid="unmatched-error"]').exists()).toBe(false);
            expect(post).toHaveBeenCalledTimes(1);
            expect(wrapper.emitted('linked')).toBeUndefined();
        });

        it('isolates every name and ID in the question, so a direction override in a name cannot reorder the ID beside it', async () => {
            post.mockResolvedValueOnce({ ...HAS_OTHER, data: { ...HAS_OTHER.data, current: { platformId: '7656119000000099' } } });
            await askToReplace();

            const question = dialog().querySelector('[data-testid="replace-question"]');
            const isolated = (id) => question.querySelector(`[data-testid="${id}"]`);
            for (const id of ['replace-trooper', 'replace-current-id', 'replace-new-name', 'replace-new-id']) {
                expect(isolated(id).tagName).toBe('BDI');
            }
            expect(isolated('replace-current-id').textContent).toBe('7656119000000099');
            expect(isolated('replace-new-name').textContent).toBe('Dubes');
            expect(isolated('replace-new-id').textContent).toBe('7656119000000001');
            // The title names the trooper the same way.
            expect(dialog().querySelector('bdi').textContent).toBe('PFC Dube.R');
        });

        it('sends the link again with replace and the ID it showed when the leader chooses Replace, and emits the answer', async () => {
            post.mockResolvedValueOnce(HAS_OTHER).mockResolvedValueOnce(LINKED);
            await askToReplace();

            dialog().querySelector('[data-testid="replace-confirm"]').click();
            await flushPromises();

            expect(post).toHaveBeenLastCalledWith('/rollcall/12/unmatched/link', {
                week: '2026-10-03', platform: 'hll', platform_id: '7656119000000001', trooper_id: 1, replace: true, replacing: '7656119000000099',
            });
            expect(wrapper.emitted('linked')[0][0]).toMatchObject({ player: PLAYERS[0], marked: true, trooper: { id: 1 } });
            expect(dialog()).toBeNull();
        });

        it('asks again with the new ID when the trooper\'s ID changed before Replace landed, and replaces only that one', async () => {
            const CHANGED = {
                ok: false,
                status: 422,
                data: { ...HAS_OTHER.data, message: 'That trooper is already linked to 7656119000000077 on Hell Let Loose. Replace it, or cancel to keep it.', current: { platformId: '7656119000000077' } },
            };
            post.mockResolvedValueOnce(HAS_OTHER).mockResolvedValueOnce(CHANGED).mockResolvedValueOnce(LINKED);
            const first = await askToReplace();

            dialog().querySelector('[data-testid="replace-confirm"]').click();
            await flushPromises();

            expect(dialog()).not.toBeNull();
            expect(dialog().querySelector('[data-testid="replace-question"]').textContent.replace(/\s+/g, ' ').trim()).toBe(
                'PFC Dube.R is linked to 7656119000000077 on Hell Let Loose. Replace it with Dubes (7656119000000001)?',
            );
            expect(first.find('[data-testid="unmatched-error"]').exists()).toBe(false);
            expect(wrapper.emitted('linked')).toBeUndefined();

            dialog().querySelector('[data-testid="replace-confirm"]').click();
            await flushPromises();

            expect(post).toHaveBeenCalledTimes(3);
            expect(post).toHaveBeenLastCalledWith('/rollcall/12/unmatched/link', {
                week: '2026-10-03', platform: 'hll', platform_id: '7656119000000001', trooper_id: 1, replace: true, replacing: '7656119000000077',
            });
            expect(wrapper.emitted('linked')).toHaveLength(1);
        });

        it('shows the same ID refused again inline rather than asking in a loop', async () => {
            post.mockResolvedValueOnce(HAS_OTHER).mockResolvedValueOnce(HAS_OTHER);
            const first = await askToReplace();

            dialog().querySelector('[data-testid="replace-confirm"]').click();
            await flushPromises();

            expect(dialog()).toBeNull();
            expect(first.find('[data-testid="unmatched-error"]').text()).toBe(HAS_OTHER.data.message);
        });

        it('leaves everything as it was on Cancel', async () => {
            post.mockResolvedValueOnce(HAS_OTHER);
            const first = await askToReplace();

            dialog().querySelector('[data-testid="replace-cancel"]').click();
            await flushPromises();

            expect(dialog()).toBeNull();
            expect(post).toHaveBeenCalledTimes(1);
            expect(wrapper.emitted('linked')).toBeUndefined();
            expect(first.find('[data-testid="unmatched-error"]').exists()).toBe(false);
            expect(searchValue(first, 'unmatched-trooper')).toBe('1');
            expect(first.find('[data-testid="unmatched-link"]').attributes('disabled')).toBeUndefined();
        });

        it('shows a refusal of the replace itself inline, without asking again', async () => {
            post.mockResolvedValueOnce(HAS_OTHER).mockResolvedValueOnce({ ok: false, status: 422, data: { message: 'Already linked to PVT Nakamura.T on Hell Let Loose.' } });
            const first = await askToReplace();

            dialog().querySelector('[data-testid="replace-confirm"]').click();
            await flushPromises();

            expect(dialog()).toBeNull();
            expect(first.find('[data-testid="unmatched-error"]').text()).toBe('Already linked to PVT Nakamura.T on Hell Let Loose.');
        });
    });

    it('asks before dismissing, then posts and emits', async () => {
        post.mockResolvedValue({ ok: true, status: 200, data: { dismissed: true } });
        const wrapper = factory();
        const second = card(wrapper, '7656119000000002');

        await second.find('[data-testid="unmatched-dismiss"]').trigger('click');
        expect(post).not.toHaveBeenCalled();
        await second.find('[data-testid="confirm-dismiss"]').trigger('click');
        await flushPromises();

        expect(post).toHaveBeenCalledWith('/rollcall/12/unmatched/dismiss', { week: '2026-10-03', platform: 'hll', platform_id: '7656119000000002' });
        expect(wrapper.emitted('dismissed')[0]).toEqual([PLAYERS[1]]);
    });

    describe('the dismissed list (#176)', () => {
        const DISMISSED = [{ platform: 'hll', platformLabel: 'Hell Let Loose', playerName: 'Gone', platformId: '7656119000000009' }];

        it('lists this practice\'s dismissed players under a closed disclosure, with the count', () => {
            const wrapper = factory({ dismissed: DISMISSED });
            const list = wrapper.find('[data-testid="dismissed-list"]');

            expect(list.find('summary').text()).toBe('Dismissed (1)');
            expect(list.attributes('open')).toBeUndefined();
            expect(list.find('[data-testid="dismissed-7656119000000009"]').text()).toContain('Gone');
            expect(list.find('[data-testid="dismissed-7656119000000009"]').text()).toContain('7656119000000009');
        });

        it('is not there with nobody dismissed', () => {
            expect(factory().find('[data-testid="dismissed-list"]').exists()).toBe(false);
        });

        it('undoes a dismissal through the rollcall, showing it is busy until it answers', async () => {
            let answer;
            const restore = vi.fn(() => new Promise((resolve) => (answer = resolve)));
            const wrapper = factory({ dismissed: DISMISSED, restore });
            const undo = wrapper.find('[data-testid="dismissed-7656119000000009"] [data-testid="undo-dismiss"]');

            await undo.trigger('click');
            expect(restore).toHaveBeenCalledWith(DISMISSED[0]);
            expect(undo.attributes('disabled')).toBeDefined();
            await undo.trigger('click');
            expect(restore).toHaveBeenCalledTimes(1);

            answer(true);
            await flushPromises();
            expect(undo.attributes('disabled')).toBeUndefined();
        });

        it('stays open with only dismissed players left, and says nobody is waiting', () => {
            const wrapper = factory({ players: [], dismissed: DISMISSED });

            expect(wrapper.text()).toContain('Everyone seen on the game server is linked or dismissed');
            expect(wrapper.find('[data-testid="unmatched-link"]').exists()).toBe(false);
        });

        it('offers no undo when not editable', () => {
            const wrapper = factory({ dismissed: DISMISSED, restore: vi.fn(), editable: false });

            expect(wrapper.find('[data-testid="undo-dismiss"]').attributes('disabled')).toBeDefined();
        });
    });

    describe('a player linked from here', () => {
        const LINKED = [{ player: { platform: 'hll', platformLabel: 'Hell Let Loose', playerName: 'Lurker', platformId: '7656119000000077' }, trooperId: 4, trooperName: 'CPL Milkovic.D' }];

        it('stays in its place, greyed out with who it was linked to, and undoes through the rollcall', async () => {
            let answer;
            const undoLink = vi.fn(() => new Promise((resolve) => (answer = resolve)));
            const wrapper = factory({ linked: LINKED, undoLink });
            const row = wrapper.get('[data-testid="linked-7656119000000077"]');

            expect(row.text()).toContain('Lurker');
            expect(row.get('[data-testid="linked-note"]').text()).toBe('Linked to CPL Milkovic.D');
            expect(row.find('.opacity-60').exists()).toBe(true);

            const undo = row.get('[data-testid="undo-link"]');
            await undo.trigger('click');
            expect(undoLink).toHaveBeenCalledWith(LINKED[0]);
            expect(undo.attributes('disabled')).toBeDefined();
            await undo.trigger('click');
            expect(undoLink).toHaveBeenCalledTimes(1);

            answer(true);
            await flushPromises();
            expect(undo.attributes('disabled')).toBeUndefined();
        });

        it('offers no undo when not editable', () => {
            const wrapper = factory({ linked: LINKED, undoLink: vi.fn(), editable: false });

            expect(wrapper.get('[data-testid="undo-link"]').attributes('disabled')).toBeDefined();
        });

        it('passes the ID a replace overwrote along with the link', async () => {
            post.mockResolvedValueOnce({ ok: true, status: 200, data: { marked: true, trooper: { id: 1, status: 'present', source: 'auto' }, before: { status: null, source: null } } });
            const wrapper = factory();
            const first = card(wrapper, '7656119000000001');
            await chooseSearch(first, 'unmatched-trooper', '1');
            await first.find('[data-testid="unmatched-link"]').trigger('click');
            await flushPromises();

            expect(wrapper.emitted('linked')[0][0]).toMatchObject({ replaced: null, before: { status: null, source: null } });
        });
    });

    it('can back out of a dismissal', async () => {
        const wrapper = factory();
        const second = card(wrapper, '7656119000000002');

        await second.find('[data-testid="unmatched-dismiss"]').trigger('click');
        await second.findAll('button').find((b) => b.text() === 'Keep').trigger('click');

        expect(second.find('[data-testid="unmatched-dismiss"]').exists()).toBe(true);
        expect(post).not.toHaveBeenCalled();
    });

    it('is read-only when not editable', async () => {
        const wrapper = factory({ editable: false, disabledReason: 'Read-only while viewing as Ortega.M' });
        const first = card(wrapper, '7656119000000001');

        expect(searchSelect(first, 'unmatched-trooper').get('button').attributes('disabled')).toBeDefined();
        expect(first.find('[data-testid="unmatched-dismiss"]').attributes('disabled')).toBeDefined();
        expect(wrapper.text()).toContain('Read-only while viewing as Ortega.M');
    });
});
