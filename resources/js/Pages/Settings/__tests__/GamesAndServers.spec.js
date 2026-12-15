import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { config, mount } from '@vue/test-utils';
import GamesAndServers from '../GamesAndServers.vue';
import { locate } from '@/Layouts/navigation';

const post = vi.fn();
const patch = vi.fn();
const routerPost = vi.fn();
const routerPatch = vi.fn();
const routerDelete = vi.fn();
vi.mock('vue-sonner', () => ({ toast: { error: vi.fn() } }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive } = await import('vue');

    return {
        ...(await importOriginal()),
        Head: { template: '<head></head>' },
        router: { post: (...args) => routerPost(...args), patch: (...args) => routerPatch(...args), delete: (...args) => routerDelete(...args) },
        useForm: (data) =>
            reactive({
                ...data,
                errors: {},
                processing: false,
                // The fields as they stand when the form is sent, through the form's transform, passed last so a test can
                // check what was posted.
                transformer: (fields) => fields,
                transform(callback) {
                    this.transformer = callback;

                    return this;
                },
                sent() {
                    return this.transformer({ name: this.name, abbreviation: this.abbreviation, id_kinds: this.id_kinds, interface: this.interface, event_tags: this.event_tags, event_calendars: this.event_calendars });
                },
                post(...args) {
                    post(...args, this.sent());
                },
                patch(...args) {
                    patch(...args, this.sent());
                },
                clearErrors() {},
                reset() {
                    Object.assign(this, data);
                },
            }),
    };
});

// The flyouts render in place while open, and the row menu's items show inline, so the tests read them beside the table.
config.global.stubs = {
    ...config.global.stubs,
    RecordFlyout: { name: 'RecordFlyout', props: ['open', 'title', 'kind'], emits: ['update:open'], template: '<section v-if="open" data-testid="flyout" :aria-label="title"><slot /><slot name="footer" /></section>' },
    RowMenu: { name: 'RowMenu', props: ['label'], template: '<div><slot /></div>' },
    DropdownMenuItem: { name: 'DropdownMenuItem', emits: ['select'], template: '<button type="button" @click="$emit(\'select\')"><slot /></button>' },
};

const INTERFACES = [
    { value: 'crcon', label: 'CRCON' },
    { value: 'battlemetrics', label: 'BattleMetrics' },
    { value: 'nightwatch', label: 'Nightwatch' },
    { value: 'none', label: 'None' },
    { value: 'impossible', label: 'None (impossible)' },
];
const game = (id, slug, name, extra = {}) => ({ id, slug, name, abbreviation: null, identities: 0, sections: 0, idKinds: ['Player ID'], checkedKinds: [], interface: 'none', eventTags: [], eventCalendars: {}, retired: false, inUse: false, accounts: [], pendingAccountLinks: 0, ...extra });
const GAMES = [
    game(1, 'hll', 'Hell Let Loose', { abbreviation: 'HLL', identities: 42, sections: 3, idKinds: ['Steam ID'], interface: 'crcon', eventTags: ['[HLL]'], eventCalendars: { operation: [15], class: [20], ftx: [] }, inUse: true }),
    game(2, 'arma', 'Arma Reforger', { identities: 1, sections: 1, interface: 'battlemetrics', inUse: true }),
    game(3, 'wardogs', 'WARDOGS', { interface: 'nightwatch', retired: true, inUse: true }),
    game(4, 'squad', 'Squad', { idKinds: ['EOS ID'], interface: 'none' }),
];

const READ_INTERFACES = [
    { value: 'crcon', label: 'CRCON', credentialsSet: true },
    { value: 'battlemetrics', label: 'BattleMetrics', credentialsSet: true },
    { value: 'nightwatch', label: 'Nightwatch', credentialsSet: false },
];
const TYPES = [
    { value: 'training', label: 'Training' },
    { value: 'public', label: 'Public' },
];
const source = (extra = {}) => ({ interface: 'crcon', configured: true, lastSucceededAt: null, lastFailedAt: null, lastFailureReason: null, ...extra });
const READING_ROWS = [
    // Read a minute ago, after an earlier failure.
    { id: 1, interface: 'crcon', readsEnvServer: false, captureConfigured: true, connections: [{ label: 'HLL Training', sources: [source({ lastSucceededAt: '2026-10-27T20:05:00+00:00', lastFailedAt: '2026-10-27T19:00:00+00:00', lastFailureReason: 'crcon: unreachable' })] }] },
    // Down: its last read failed, and it reads the server set in env.
    { id: 2, interface: 'battlemetrics', readsEnvServer: true, captureConfigured: true, connections: [{ label: 'Arma Reforger server', sources: [source({ interface: 'battlemetrics', lastSucceededAt: '2026-10-26T20:00:00+00:00', lastFailedAt: '2026-10-27T23:59:00+00:00', lastFailureReason: 'battlemetrics: http_error' })] }] },
    // The credentials are not set.
    { id: 3, interface: 'nightwatch', readsEnvServer: false, captureConfigured: false, connections: [{ label: 'WARDOGS server', sources: [source({ interface: 'nightwatch', configured: false })] }] },
    // Read by none.
    { id: 4, interface: 'none', readsEnvServer: false, captureConfigured: false, connections: [] },
];
const server = (id, extra = {}) => ({ id, interface: 'battlemetrics', externalId: String(100 + id), name: `Server ${id}`, gameId: null, type: 'public', selected: false, fallbackId: null, missing: false, credentialsSet: true, ...extra });
const SERVERS = [
    server(1, { interface: 'crcon', externalId: 'crcon', name: 'HLL Training', gameId: 1, type: 'training', selected: true }),
    server(2, { name: 'HLL BM twin', gameId: 1, selected: true }),
    server(3, { name: 'Gone', missing: true }),
];
const telemetry = (extra = {}) => ({ servers: SERVERS, games: READING_ROWS, interfaces: READ_INTERFACES, types: TYPES, fetchResult: null, testResult: null, ...extra });

const factory = (props = {}) => mount(GamesAndServers, { props: { games: GAMES, interfaces: INTERFACES, isAdmin: true, telemetry: telemetry(), ...props } });
const servers = (extra = {}, props = {}) => factory({ tab: 'servers', telemetry: telemetry(extra), ...props });

beforeEach(() => {
    post.mockReset();
    patch.mockReset();
    routerPost.mockReset();
    routerPatch.mockReset();
    routerDelete.mockReset();
    window.history.replaceState(null, '', '/settings/games');
});

describe('Games and servers, the page', () => {
    it('is one Administration item, Games and servers', () => {
        expect(locate('/settings/games').item.label).toBe('Games and servers');
        expect(locate('/settings/games').group.id).toBe('administration');
    });

    it('shows an Admin both tabs with their counts and the keys that are set, as the story does', () => {
        const wrapper = factory();

        expect(wrapper.get('h1').text()).toContain('Games and servers');
        expect(wrapper.find('[data-testid="admin-badge"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="view-games"]').text()).toContain('4');
        expect(wrapper.get('[data-testid="view-servers"]').text()).toContain('3');
        expect(wrapper.get('[data-testid="credentials-crcon"]').text()).toContain('CRCON key set');
        // A key not set is said under the Reading of the game that reads it instead.
        expect(wrapper.find('[data-testid="credentials-nightwatch"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="reading-line-wardogs"]').text()).toBe('Credentials not set');
    });

    it('opens on the Servers tab when the server says so, and moves the tab into the address', async () => {
        const wrapper = servers();

        expect(wrapper.find('[data-testid="list-decide"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="game-row-hll"]').exists()).toBe(false);

        await wrapper.get('[data-testid="view-games"]').trigger('mousedown', { button: 0 });
        expect(wrapper.find('[data-testid="game-row-hll"]').exists()).toBe(true);
        await wrapper.get('[data-testid="view-servers"]').trigger('mousedown', { button: 0 });
        await nextTick();
        expect(window.location.search).toBe('?tab=servers');
    });

    it('says what the page is for under its title', () => {
        expect(factory().get('[data-slot="page-header"] p').text()).toBe('The games troopers link an identity for, and the servers attendance is read from.');
    });

    it('shows someone who is not an Admin the games read-only: no tabs, no Reading, no authoring', () => {
        const wrapper = factory({ isAdmin: false, telemetry: null });

        expect(wrapper.find('[data-testid="admin-badge"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="view-servers"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="reading-hll"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="add-game"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="edit-hll"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="retire-hll"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="game-form"]').exists()).toBe(false);
        expect(wrapper.get('[data-slot="page-header"] p').text()).toBe('The games troopers link an identity for, and the servers attendance is read from.');
    });

    it('shows a portal with no games the three steps, which add a game and fetch the servers', async () => {
        const wrapper = factory({ games: [], telemetry: telemetry({ servers: [], games: [] }) });

        expect(wrapper.get('[data-testid="first-run"]').findAll('li > div > p.font-semibold').map((p) => p.text())).toEqual([
            'Add the games the regiment plays',
            'Set the server keys',
            'Fetch the servers and pick the training ones',
        ]);
        expect(wrapper.find('[data-testid="view-games"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="credentials-nightwatch"]').text()).toContain('Nightwatch: not set');

        await wrapper.get('[data-testid="fetch-servers"]').trigger('click');
        expect(routerPost).toHaveBeenCalledWith('/settings/servers/fetch', {}, expect.any(Object));
        await wrapper.get('[data-testid="first-run-add"]').trigger('click');
        expect(wrapper.get('[data-testid="flyout"]').attributes('aria-label')).toBe('Add a game');
    });

    it('leaves the steps once servers are fetched, so the fetch result and the Servers tab show', () => {
        const wrapper = factory({ games: [], telemetry: telemetry({ games: [], fetchResult: [{ interface: 'crcon', status: 'listed', listed: 1, added: 1, missing: 0 }] }) });

        expect(wrapper.find('[data-testid="first-run"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="view-servers"]').exists()).toBe(true);
    });

    it('tells someone who is not an Admin that an Admin adds the games, with no steps', () => {
        const wrapper = factory({ games: [], isAdmin: false, telemetry: null });

        expect(wrapper.find('[data-testid="first-run"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('An Admin can add the games here.');
    });
});

describe('Games and servers, the Games tab', () => {
    it('lists every game with its short name, identities and sections, player id kinds and the interface that reads it', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="game-row-hll"]').text()).toContain('Steam ID');
        expect(wrapper.get('[data-testid="abbreviation-hll"]').text()).toBe('HLL');
        expect(wrapper.get('[data-testid="usage-hll"]').text()).toBe('42 identities · 3 sections');
        expect(wrapper.get('[data-testid="usage-arma"]').text()).toBe('1 identity · 1 section');
        expect(wrapper.get('[data-testid="interface-hll"]').text()).toBe('CRCON');
        expect(wrapper.get('[data-testid="interface-squad"]').text()).toBe('None');
        expect(wrapper.find('[data-testid="retired-wardogs"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="retired-hll"]').exists()).toBe(false);
    });

    it('shows the identities and sections line only when the counts are sent, to an Admin', () => {
        const games = [game(1, 'hll', 'Hell Let Loose', { identities: null, sections: null })];
        const wrapper = factory({ games, isAdmin: false, telemetry: null });

        expect(wrapper.find('[data-testid="game-row-hll"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="usage-hll"]').exists()).toBe(false);
    });

    it('lists a game\'s several ID kinds, and the ones whose shape is checked', () => {
        const games = [{ ...GAMES[0], idKinds: ['Steam ID', 'Epic ID', 'Xbox ID'], checkedKinds: ['Steam ID'] }];
        const wrapper = factory({ games });

        expect(wrapper.get('[data-testid="kinds-hll"]').text()).toBe('Steam ID +2: Epic ID, Xbox ID');
        expect(wrapper.get('[data-testid="checked-kinds-hll"]').text()).toBe('Shape checked: Steam ID');
    });

    it('shows the calendar tags and forum calendars of each game, and none for a game without', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="event-tags-hll"]').text()).toBe('Calendar tags: [HLL]');
        expect(wrapper.get('[data-testid="event-tags-squad"]').text()).toBe('No calendar tags');
        expect(wrapper.get('[data-testid="event-calendars-hll"]').text()).toBe('Forum calendars: Operations 15 · Classes 20');
        expect(wrapper.get('[data-testid="event-calendars-squad"]').text()).toBe('No forum calendars');
    });

    it('marks a game whose forum calendar the last calendar sync could not read, with why', () => {
        const games = [{ ...GAMES[0], unreadCalendars: [{ id: 20, reason: 'the forum answered HTTP 500' }] }, GAMES[1]];
        const wrapper = factory({ games });

        const line = wrapper.get('[data-testid="unread-calendars-hll"]');
        expect(line.text()).toContain('Forum calendar 20 not read at the last sync');
        expect(line.attributes('title')).toBe('20: the forum answered HTTP 500');
        expect(wrapper.find(`[data-testid="unread-calendars-${GAMES[1].slug}"]`).exists()).toBe(false);
    });

    it('shows how each game\'s reading stands, with its last read or since when it fails', () => {
        vi.useFakeTimers({ now: new Date('2026-10-28T10:00:00Z'), toFake: ['Date'] });
        const wrapper = factory();
        vi.useRealTimers();

        expect(wrapper.get('[data-testid="reading-hll"]').text()).toBe('Reading');
        expect(wrapper.get('[data-testid="reading-line-hll"]').text()).toBe('Last read 27OCT26 20 05Z');
        expect(wrapper.get('[data-testid="reading-arma"]').text()).toBe('Failing');
        expect(wrapper.get('[data-testid="reading-line-arma"]').text()).toBe('Since 27OCT26 23 59Z');
        expect(wrapper.get('[data-testid="reading-wardogs"]').text()).toBe('Not set up');
        expect(wrapper.get('[data-testid="reading-line-wardogs"]').text()).toBe('Credentials not set');
        expect(wrapper.get('[data-testid="reading-squad"]').text()).toBe('Not set up');
        expect(wrapper.get('[data-testid="reading-line-squad"]').text()).toBe('Leaders mark it by hand');
    });

    it('calls a game whose last good read is over a week old stale, with that read', () => {
        vi.useFakeTimers({ now: new Date('2026-12-11T10:00:00Z'), toFake: ['Date'] });
        const wrapper = factory();
        vi.useRealTimers();

        expect(wrapper.get('[data-testid="reading-hll"]').text()).toBe('Stale');
        expect(wrapper.get('[data-testid="reading-line-hll"]').text()).toBe('Last read 27OCT26 20 05Z');
    });

    it('notes a game that reads the server set in env, and marks one with no training server', () => {
        const rows = READING_ROWS.map((row) => (row.id === 1 ? { ...row, captureConfigured: false, connections: [{ label: 'HLL', sources: [source({ configured: false, noServer: true })] }] } : row));
        const wrapper = factory({ telemetry: telemetry({ games: rows }) });

        expect(wrapper.get('[data-testid="env-2"]').text()).toBe('No training server selected: reads the default BattleMetrics server.');
        expect(wrapper.get('[data-testid="reading-hll"]').text()).toBe('No server selected');
        expect(wrapper.find('[data-testid="env-1"]').exists()).toBe(false);
    });

    it('says a game set to none (impossible) is not applicable, marked by hand, with no connections to open', () => {
        const games = [...GAMES, game(5, 'bf6', 'Battlefield 6', { interface: 'impossible' })];
        const wrapper = factory({ games, telemetry: telemetry({ games: [...READING_ROWS, { id: 5, interface: 'impossible', readsEnvServer: false, captureConfigured: false, connections: [] }] }) });

        expect(wrapper.get('[data-testid="interface-bf6"]').text()).toBe('None (impossible)');
        expect(wrapper.get('[data-testid="reading-bf6"]').text()).toBe('Not applicable');
        expect(wrapper.get('[data-testid="reading-bf6"]').element.closest('button')).toBeNull();
        expect(wrapper.get('[data-testid="reading-line-bf6"]').text()).toBe('Leaders mark it by hand');
    });

    it('puts a critical notice over the page for a feed that is down, and marks its row', async () => {
        const wrapper = factory();
        const notice = wrapper.get('[data-testid="feed-down-arma"]');

        expect(notice.text()).toContain('BattleMetrics cannot be read since 27OCT26 23 59Z');
        expect(notice.text()).toContain('The service answered with an error.');
        expect(wrapper.get('[data-testid="feed-down-raw-arma"]').text()).toBe('battlemetrics: http_error');
        // Its key is set, but the chip does not call it fine while its reads fail.
        expect(wrapper.get('[data-testid="credentials-battlemetrics"]').text()).toContain('BattleMetrics key set, reads failing');
        expect(notice.text()).toContain('Nothing is read for Arma Reforger until it answers again.');
        expect(wrapper.get('[data-testid="game-row-arma"]').classes()).toContain('bg-muted/60');

        await wrapper.get('[data-testid="feed-down-open-arma"]').trigger('click');
        expect(wrapper.get('[data-testid="flyout"]').attributes('aria-label')).toBe('Arma Reforger reading');
    });

    it('offers delete only for a game nothing uses, and bring back only for a retired one', () => {
        const wrapper = factory();

        expect(wrapper.find('[data-testid="delete-hll"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="delete-squad"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="retire-hll"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="reinstate-wardogs"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="retire-wardogs"]').exists()).toBe(false);
    });

    it('retires, brings back and deletes through their routes, showing a refusal over the table', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="retire-hll"]').trigger('click');
        await wrapper.get('[data-testid="reinstate-wardogs"]').trigger('click');
        await wrapper.get('[data-testid="delete-squad"]').trigger('click');

        expect(routerPost).toHaveBeenCalledWith('/settings/games/1/retire', {}, expect.objectContaining({ preserveScroll: true }));
        expect(routerDelete).toHaveBeenCalledWith('/settings/games/3/retire', expect.objectContaining({ preserveScroll: true }));
        expect(routerDelete).toHaveBeenCalledWith('/settings/games/4', expect.objectContaining({ preserveScroll: true }));

        // A refused retire comes back to the row too: its options are the post's third argument, not its body.
        routerPost.mock.calls[0][2].onError({ game: 'Hell Let Loose cannot be retired.' });
        await nextTick();
        expect(wrapper.get('[data-testid="row-error"]').text()).toBe('Hell Let Loose cannot be retired.');

        routerDelete.mock.lastCall[1].onError({ game: 'Squad is in use, so it cannot be deleted. Retire it instead.' });
        await nextTick();

        expect(wrapper.get('[data-testid="row-error"]').text()).toBe('Squad is in use, so it cannot be deleted. Retire it instead.');
    });

    it('offers an Admin the backfill on a game with links to apply, and posts it on a click', async () => {
        const games = [{ ...GAMES[0], accounts: ['Steam'], pendingAccountLinks: 3 }, { ...GAMES[3], accounts: ['Epic'], pendingAccountLinks: 0 }];
        const wrapper = factory({ games });

        expect(wrapper.get('[data-testid="apply-account-links-hll"]').text()).toBe('Apply 3 Steam links');
        expect(wrapper.find('[data-testid="apply-account-links-squad"]').exists()).toBe(false);

        await wrapper.get('[data-testid="apply-account-links-hll"]').trigger('click');
        expect(routerPost).toHaveBeenCalledWith('/settings/games/1/account-links', {}, expect.objectContaining({ preserveScroll: true }));
        expect(factory({ games, isAdmin: false, telemetry: null }).find('[data-testid="apply-account-links-hll"]').exists()).toBe(false);
    });

    it('lists the identities to check for an Admin, and nothing when there are none', () => {
        const rows = [{ id: 9, trooper: 'PFC Doe.J', game: 'Hell Let Loose', idKind: 'Steam ID', platformId: '7656x', problems: ['Not a Steam ID'] }];

        expect(factory({ identitiesToCheck: rows }).get('[data-testid="check-9"]').text()).toContain('Not a Steam ID');
        expect(factory().find('[data-testid="identities-to-check"]').exists()).toBe(false);
    });
});

describe('Games and servers, the game flyout', () => {
    it('adds a game with the interface picked', async () => {
        const wrapper = factory();
        expect(wrapper.find('[data-testid="game-form"]').exists()).toBe(false);

        await wrapper.get('[data-testid="add-game"]').trigger('click');
        expect(wrapper.findAll('[data-testid^="game-id_kind-"]')).toHaveLength(1);
        expect(wrapper.get('[data-testid="game-id_kind-0"]').element.value).toBe('');

        await wrapper.get('[data-testid="game-name"]').setValue('Squad 44');
        await wrapper.get('[data-testid="game-id_kind-0"]').setValue('EOS ID');
        await wrapper.get('[data-testid="game-interface"]').setValue('battlemetrics');
        await wrapper.get('[data-testid="game-form"]').trigger('submit');

        expect(post).toHaveBeenCalledWith('/settings/games', expect.objectContaining({ preserveScroll: true }), {
            name: 'Squad 44',
            abbreviation: '',
            id_kinds: ['EOS ID'],
            interface: 'battlemetrics',
            event_tags: [],
            event_calendars: { operation: [], class: [], ftx: [] },
        });
        expect(patch).not.toHaveBeenCalled();
    });

    it('edits a game in the flyout, saving to that game, and says a game in use can only be retired', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="edit-hll"]').trigger('click');

        expect(wrapper.get('[data-testid="flyout"]').attributes('aria-label')).toBe('Edit Hell Let Loose');
        expect(wrapper.get('[data-testid="game-name"]').element.value).toBe('Hell Let Loose');
        expect(wrapper.get('[data-testid="game-interface"]').element.value).toBe('crcon');
        expect(wrapper.get('[data-testid="submit-game"]').text()).toBe('Save changes');
        expect(wrapper.get('[data-testid="in-use-note"]').text()).toBe('In use by 42 identities, so it can be retired but not deleted.');

        await wrapper.get('[data-testid="game-id_kind-0"]').setValue('Steam64');
        await wrapper.get('[data-testid="game-interface"]').setValue('none');
        await wrapper.get('[data-testid="game-form"]').trigger('submit');
        expect(patch).toHaveBeenCalledWith('/settings/games/1', expect.anything(), {
            name: 'Hell Let Loose',
            abbreviation: 'HLL',
            id_kinds: ['Steam64'],
            interface: 'none',
            event_tags: ['[HLL]'],
            event_calendars: { operation: ['15'], class: ['20'], ftx: [] },
        });

        await wrapper.get('[data-testid="cancel-edit"]').trigger('click');
        expect(wrapper.find('[data-testid="game-form"]').exists()).toBe(false);
        await wrapper.get('[data-testid="add-game"]').trigger('click');
        expect(wrapper.get('[data-testid="submit-game"]').text()).toBe('Add game');
        expect(wrapper.get('[data-testid="game-name"]').element.value).toBe('');
    });

    it('edits the calendar tags as one line and sends them as a list, blanks and spaces dropped', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="edit-hll"]').trigger('click');

        expect(wrapper.get('[data-testid="game-event-tags"]').element.value).toBe('[HLL]');
        await wrapper.get('[data-testid="game-event-tags"]').setValue(' [HLL] , Hell Let Loose,, ');
        await wrapper.get('[data-testid="game-form"]').trigger('submit');

        expect(patch).toHaveBeenCalledWith('/settings/games/1', expect.anything(), expect.objectContaining({ event_tags: ['[HLL]', 'Hell Let Loose'] }));
    });

    it('edits the forum calendars of each kind as one line of links or ids and sends them as lists', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="edit-hll"]').trigger('click');

        expect(wrapper.get('[data-testid="game-calendars-operation"]').element.value).toBe('15');
        expect(wrapper.get('[data-testid="game-calendars-ftx"]').element.value).toBe('');
        await wrapper.get('[data-testid="game-calendars-ftx"]').setValue(' https://7cav.us/calendar/27/ ,, ');
        await wrapper.get('[data-testid="game-form"]').trigger('submit');

        expect(patch).toHaveBeenCalledWith('/settings/games/1', expect.anything(), expect.objectContaining({ event_calendars: { operation: ['15'], class: ['20'], ftx: ['https://7cav.us/calendar/27/'] } }));
    });

    it('offers None (impossible) apart from None, and saves it', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="edit-squad"]').trigger('click');

        expect(wrapper.findAll('[data-testid="game-interface"] option').map((o) => o.text())).toEqual(['CRCON', 'BattleMetrics', 'Nightwatch', 'None', 'None (impossible)']);
        await wrapper.get('[data-testid="game-interface"]').setValue('impossible');
        await wrapper.get('[data-testid="game-form"]').trigger('submit');
        expect(patch).toHaveBeenCalledWith('/settings/games/4', expect.anything(), expect.objectContaining({ interface: 'impossible' }));
    });

    it('gives a game several ID kinds, adding and removing rows, and sends them in order', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="edit-hll"]').trigger('click');

        expect(wrapper.find('[data-testid="remove-kind-0"]').exists()).toBe(false);

        await wrapper.get('[data-testid="add-kind"]').trigger('click');
        await wrapper.get('[data-testid="add-kind"]').trigger('click');
        await wrapper.get('[data-testid="game-id_kind-1"]').setValue('Epic ID');
        await wrapper.get('[data-testid="game-id_kind-2"]').setValue('Xbox ID');
        await wrapper.get('[data-testid="game-form"]').trigger('submit');

        expect(patch.mock.lastCall[2].id_kinds).toEqual(['Steam ID', 'Epic ID', 'Xbox ID']);

        await wrapper.get('[data-testid="remove-kind-1"]').trigger('click');
        await wrapper.get('[data-testid="game-form"]').trigger('submit');

        expect(patch.mock.lastCall[2].id_kinds).toEqual(['Steam ID', 'Xbox ID']);
    });

    it('does not carry one game\'s kinds into the next edit', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="edit-hll"]').trigger('click');
        await wrapper.get('[data-testid="add-kind"]').trigger('click');
        await wrapper.get('[data-testid="edit-squad"]').trigger('click');

        expect(wrapper.findAll('[data-testid^="game-id_kind-"]').map((input) => input.element.value)).toEqual(['EOS ID']);
        expect(GAMES[0].idKinds).toEqual(['Steam ID']);
    });

    it('sends an abbreviation typed in lowercase as uppercase, and says where it shows', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="add-game"]').trigger('click');

        expect(wrapper.get('#game-abbreviation-help').text()).toContain('The short name shows on Org structure, 2 to 6 letters or digits. Left blank, it is made from the name.');
        await wrapper.get('[data-testid="game-name"]').setValue('Squad 44');
        await wrapper.get('[data-testid="game-abbreviation"]').setValue('sq44');
        await wrapper.get('[data-testid="game-id_kind-0"]').setValue('EOS ID');
        await wrapper.get('[data-testid="game-form"]').trigger('submit');

        expect(post.mock.lastCall[2].abbreviation).toBe('SQ44');
    });
});

describe('Games and servers, a game\'s connections', () => {
    it('opens from the Reading status with each source, its last read and an older failure not in red', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="reading-hll"]').trigger('click');

        const row = wrapper.get('[data-testid="source-1-crcon"]');
        expect(row.text()).toContain('HLL Training');
        expect(row.text()).toContain('Last read 27OCT26 20 05Z');
        expect(row.text()).toContain('Last failed 27OCT26 19 00Z: crcon: unreachable');
        expect(row.find('.text-destructive').exists()).toBe(false);
        expect(wrapper.get('[data-testid="env-keys"]').text()).toContain('CRCON_API_KEY');
    });

    it('shows a source that is down with its typed reason in red, and one whose credentials are not set', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="reading-arma"]').trigger('click');
        const failing = wrapper.get('[data-testid="source-2-battlemetrics"]').get('.text-destructive');
        expect(failing.text()).toContain('Failing since 27OCT26 23 59Z. Last good read 26OCT26 20 00Z');
        expect(failing.text()).toContain('battlemetrics: http_error');
        expect(wrapper.get('[data-testid="env-note-2"]').text()).toBe('No server selected: reads the BattleMetrics server set in env.');

        await wrapper.get('[data-testid="reading-wardogs"]').trigger('click');
        expect(wrapper.get('[data-testid="source-3-nightwatch"]').text()).toContain('Credentials not set.');
        expect(wrapper.get('[data-testid="source-3-nightwatch"]').text()).toContain('Never read');
    });

    it('shows a game read by none as plain text that opens nothing', async () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="reading-squad"]').element.closest('button')).toBeNull();
        await wrapper.get('[data-testid="reading-squad"]').trigger('click');
        expect(wrapper.find('[data-testid="connections-none"]').exists()).toBe(false);
    });

    it('tests a game\'s connection, and opens the game the result is for with each outcome', async () => {
        const wrapper = factory({
            telemetry: telemetry({
                testResult: {
                    gameId: 2,
                    outcomes: [
                        { server: 'Arma Reforger server', interface: 'battlemetrics', status: 'failed', reason: 'battlemetrics: http_error (HTTP 401). The key was rejected.' },
                        { server: 'Spare', interface: 'battlemetrics', status: 'ok' },
                        { server: 'Other', interface: 'battlemetrics', status: 'no_server' },
                    ],
                },
            }),
        });

        const result = wrapper.get('[data-testid="test-result-2"]');
        expect(result.attributes('role')).toBe('status');
        const lines = result.findAll('li').map((li) => li.text());
        expect(lines[0]).toBe('Arma Reforger server, BattleMetricsbattlemetrics: http_error (HTTP 401). The key was rejected.');
        expect(lines[1]).toBe('Spare, BattleMetricsanswered');
        expect(lines[2]).toBe('Other, BattleMetricsno server selected, not read. Select a training server for this game');

        await wrapper.get('[data-testid="test-2"]').trigger('click');
        expect(routerPost).toHaveBeenCalledWith('/settings/servers/games/2/test', {}, expect.objectContaining({ preserveScroll: true }));
        expect(wrapper.get('[data-testid="test-2"]').text()).toBe('Testing');
    });
});

describe('Games and servers, the Servers tab', () => {
    it('sorts every fetched server into exactly one list', () => {
        const all = [
            ...SERVERS,
            server(4, { name: 'Unselected' }),
            server(5, { name: 'Training, no game', type: 'training', selected: true }),
            server(6, { name: 'Gone but selected', type: 'training', gameId: 1, selected: true, missing: true }),
        ];
        const wrapper = servers({ servers: all });
        const ids = (key) => wrapper.get(`[data-testid="list-${key}"]`).findAll('[data-testid^="server-row-"]').map((row) => row.attributes('data-testid'));

        expect(ids('decide')).toEqual(['server-row-3', 'server-row-4', 'server-row-5', 'server-row-6']);
        expect(ids('read')).toEqual(['server-row-1']);
        expect(ids('known')).toEqual(['server-row-2']);
        expect(wrapper.get('[data-testid="count-decide"]').text()).toBe('4');
    });

    it('keeps the controls open in Needs a decision and behind Change in the other lists and for one no longer listed', async () => {
        const wrapper = servers({ servers: [...SERVERS, server(4, { name: 'Unselected' })] });

        expect(wrapper.get('#server-editor-4').attributes('style') ?? '').not.toContain('display: none');
        expect(wrapper.get('#server-editor-3').attributes('style')).toContain('display: none');
        expect(wrapper.get('[data-testid="server-row-3"]').text()).toContain('BattleMetrics stopped listing it. It was not selected, so nothing was read from it.');
        expect(wrapper.get('#server-editor-1').attributes('style')).toContain('display: none');

        await wrapper.get('[data-testid="change-1"]').trigger('click');
        expect(wrapper.get('#server-editor-1').attributes('style') ?? '').not.toContain('display: none');
        expect(wrapper.get('[data-testid="change-1"]').attributes('aria-expanded')).toBe('true');
    });

    it('flags a server the API no longer lists, and offers a fallback only on a CRCON server, from selected BattleMetrics servers', () => {
        const wrapper = servers();

        expect(wrapper.find('[data-testid="missing-3"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="fallback-2"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="fallback-1"]').findAll('option').map((o) => o.text())).toEqual(['No fallback', 'HLL BM twin']);
    });

    it('does not offer a retired game for a server not already on it', () => {
        const options = servers().get('[data-testid="game-3-select"]').findAll('option');

        expect(options.find((o) => o.text().startsWith('WARDOGS')).attributes('disabled')).toBeDefined();
    });

    it('saves a row\'s changed choices, and only once something changed', async () => {
        const wrapper = servers();
        const save = wrapper.get('[data-testid="save-3"]');

        expect(save.attributes('disabled')).toBeDefined();

        await wrapper.get('[data-testid="selected-3"]').trigger('click');
        await wrapper.get('[data-testid="game-3-select"]').setValue('2');
        await wrapper.get('[data-testid="type-3"]').setValue('training');
        await save.trigger('click');

        expect(routerPatch).toHaveBeenCalledWith('/settings/servers/3', { selected: true, game_id: 2, type: 'training', fallback_server_id: null }, expect.any(Object));
    });

    it('shows the server\'s refusal on the row', async () => {
        routerPatch.mockImplementation((url, data, options) => options.onError({ server: 'Choose the game this server is for before selecting it.' }));
        const wrapper = servers();

        await wrapper.get('[data-testid="selected-3"]').trigger('click');
        await wrapper.get('[data-testid="save-3"]').trigger('click');
        await nextTick();

        expect(wrapper.get('[data-testid="row-error-3"]').text()).toBe('Choose the game this server is for before selecting it.');
        routerPatch.mockReset();
    });

    it('fetches the servers and reports what each interface did', async () => {
        const wrapper = servers({
            fetchResult: [
                { interface: 'crcon', status: 'listed', listed: 1, added: 0, missing: 0 },
                { interface: 'battlemetrics', status: 'failed', message: 'BattleMetrics answered with an error (HTTP 503).' },
                { interface: 'nightwatch', status: 'not_configured' },
            ],
        });
        const empty = servers({ fetchResult: [{ interface: 'nightwatch', status: 'empty' }] });

        expect(empty.get('[data-testid="fetch-nightwatch"]').text()).toBe('Nightwatch: listed no servers, so its stored servers were left as they are.');
        expect(wrapper.get('[data-testid="fetch-crcon"]').text()).toBe('CRCON: 1 listed.');
        expect(wrapper.get('[data-testid="fetch-battlemetrics"]').text()).toContain('could not be read. BattleMetrics answered with an error (HTTP 503). Stored servers were left as they are.');
        expect(wrapper.get('[data-testid="fetch-nightwatch"]').text()).toBe('Nightwatch: credentials not set, not asked.');

        await wrapper.get('[data-testid="fetch-servers"]').trigger('click');
        expect(routerPost).toHaveBeenCalledWith('/settings/servers/fetch', {}, expect.any(Object));
    });

    it('keeps unsaved edits in other rows when one row is saved and the list comes back', async () => {
        const wrapper = servers();
        await wrapper.get('[data-testid="type-3"]').setValue('training');

        // Row 2 was saved as training; row 3's edit has not been saved yet.
        await wrapper.setProps({ telemetry: telemetry({ servers: SERVERS.map((s) => (s.id === 2 ? { ...s, type: 'training' } : s)) }) });

        expect(wrapper.get('[data-testid="type-3"]').element.value).toBe('training');
        expect(wrapper.get('[data-testid="type-2"]').element.value).toBe('training');
        expect(wrapper.get('[data-testid="save-2"]').attributes('disabled')).toBeDefined();
    });

    it('gives a newly fetched server a row once the list comes back', async () => {
        const wrapper = servers();
        await wrapper.setProps({ telemetry: telemetry({ servers: [...SERVERS, server(4, { name: 'New one' })] }) });

        expect(wrapper.get('[data-testid="server-row-4"]').text()).toContain('New one');
        expect(wrapper.get('[data-testid="adopt-4"]').text()).toBe('Save as public server');
    });

    it('reads a server that needs a decision for its game with one button, selecting it as it saves', async () => {
        const wrapper = servers({ servers: [...SERVERS, server(4, { name: 'New one' })] });
        await wrapper.get('[data-testid="game-4-select"]').setValue('1');
        await wrapper.get('[data-testid="type-4"]').setValue('training');

        expect(wrapper.get('[data-testid="adopt-4"]').text()).toBe('Save as Hell Let Loose training server');
        await wrapper.get('[data-testid="adopt-4"]').trigger('click');
        expect(routerPatch).toHaveBeenCalledWith('/settings/servers/4', { selected: true, game_id: 1, type: 'training', fallback_server_id: null }, expect.any(Object));
    });

    it('says when no servers have been fetched yet', () => {
        expect(servers({ servers: [] }).text()).toContain('No servers fetched yet');
    });

    // #891: operations, FTXs and classes whose servers could not be read, each with Retry (Admins only).
    it('lists the events it could not read, and queues a retry', async () => {
        const eventReads = [{ id: 7, game: 'Squad', event: 'Operation Paper Trail', kind: 'operation', start: '2026-11-15T20:00:00Z', error: 'Training: crcon: unreachable' }];
        const wrapper = factory({ telemetry: telemetry({ eventReads }) });

        expect(wrapper.get('[data-testid="event-read-7"]').text()).toContain('Operation: Operation Paper Trail (Squad,');
        expect(wrapper.get('[data-testid="event-read-7"]').text()).toContain('Training: crcon: unreachable');
        await wrapper.get('[data-testid="event-read-retry-7"]').trigger('click');
        expect(routerPost).toHaveBeenCalledWith('/settings/servers/event-captures/7/retry', {}, expect.objectContaining({ preserveScroll: true }));
        expect(factory().find('[data-testid="event-reads"]').exists()).toBe(false);
    });
});
