import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, reactive } from 'vue';
import { config, mount } from '@vue/test-utils';
import GameIdentities from '../GameIdentities.vue';

const page = reactive({ url: '/game-identities', props: { viewAs: null } });
const put = vi.fn();
const del = vi.fn();
const formState = reactive({ errors: {}, processing: false });
// The fields as they stood when the form was last sent.
const sent = {};

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive } = await import('vue');

    return {
        ...(await importOriginal()),
        Head: { template: '<head></head>' },
        router: { delete: (...args) => del(...args) },
        usePage: () => page,
        useForm: (data) =>
            reactive({
                ...data,
                get errors() {
                    return formState.errors;
                },
                processing: false,
                put(...args) {
                    Object.assign(sent, { platform_id: this.platform_id, id_kind: this.id_kind });
                    return put(...args);
                },
                transform() {
                    return this;
                },
                clearErrors() {
                    formState.errors = {};
                },
                reset() {
                    Object.assign(this, data);
                },
            }),
    };
});

const PLATFORMS = [
    { value: 'hll', label: 'Hell Let Loose', idKinds: ['Steam ID'] },
    { value: 'arma', label: 'Arma Reforger', idKinds: ['Player ID'] },
];
const trooper = (id, name, identities = {}, editable = true) => ({ id, displayName: name, billet: 'Rifleman', section: '1/A', editable, identities });
const TROOPERS = [
    trooper(1, 'SGT Ortega.M', { hll: { platformId: '7656' } }),
    trooper(2, 'PFC Dube.R'),
    trooper(3, 'SPC Halvorsen.K', { hll: { platformId: '8765' }, arma: { platformId: 'a41f' } }),
];

// The flyout renders its content in place while open, so the tests read the form beside the table.
const RecordFlyout = { name: 'RecordFlyout', props: ['open', 'title', 'kind'], emits: ['update:open'], template: '<section v-if="open" data-testid="flyout" :aria-label="title"><slot /></section>' };
config.global.stubs = { ...config.global.stubs, RecordFlyout };
const factory = (troopers = TROOPERS, props = {}) => mount(GameIdentities, { props: { platforms: PLATFORMS, troopers, ...props } });

describe('GameIdentities page', () => {
    beforeEach(() => {
        put.mockReset();
        del.mockReset();
        formState.errors = {};
        page.props.viewAs = null;
        // Saved views keep the view in the URL; each test starts from a bare one.
        window.history.replaceState(null, '', '/game-identities');
    });

    it('gives each game a coverage tile of the troopers whose unit plays it, and a Read on the server tile (Story 10.14)', () => {
        const wrapper = factory([
            { ...TROOPERS[0], mainGame: 'hll' },
            { ...TROOPERS[1], mainGame: 'hll' },
            { ...TROOPERS[2], mainGame: 'arma' },
            { ...trooper(4, 'CPL Abara.T', { arma: { platformId: 'b2' } }), mainGame: null },
        ]);

        // Ortega is linked on Hell Let Loose, Dube is not; Halvorsen is the one Arma player and is linked; Abara's unit plays none.
        expect(wrapper.get('[data-testid="coverage-hll"]').text()).toContain('50%');
        expect(wrapper.get('[data-testid="coverage-hll-count"]').text()).toBe('1 of 2 linked');
        expect(wrapper.get('[data-testid="coverage-arma-count"]').text()).toBe('1 of 1 linked');
        expect(wrapper.find('[data-testid="coverage-read"]').exists()).toBe(false);
    });

    it('lets Admins filter by game: the players of that game, its tile and column only, kept in the URL', async () => {
        const mixed = [
            { ...TROOPERS[0], mainGame: 'hll' },
            { ...TROOPERS[1], mainGame: 'hll' },
            { ...TROOPERS[2], mainGame: 'arma' },
            { ...trooper(4, 'CPL Abara.T', { arma: { platformId: 'b2' } }), mainGame: null },
        ];
        expect(factory(mixed).find('[data-testid="filter-game"]').exists()).toBe(false);

        const kept = [
            { id: 1, cavName: 'Atkins.DS', game: 'Arma Reforger', idKind: 'Player ID', platformId: 'c3' },
            { id: 2, cavName: 'Baker.J', game: 'Hell Let Loose', idKind: 'Steam ID', platformId: '7657' },
        ];
        const wrapper = factory(mixed, { gameFilter: true, kept });
        const options = wrapper.findAll('[data-testid="filter-game"] option').map((option) => option.text());
        expect(options).toEqual(['All games', 'Hell Let Loose', 'Arma Reforger', 'No unit game']);

        await wrapper.get('[data-testid="filter-game"]').setValue('arma');

        expect(window.location.search).toBe('?game=arma');
        expect(wrapper.get('[data-testid="filter-game-count"]').text()).toBe('1 of 4 troopers');
        expect(wrapper.findAll('[data-testid^="coverage-"][data-testid$="-count"]').map((tile) => tile.attributes('data-testid'))).toEqual(['coverage-arma-count']);
        expect(wrapper.get('[data-testid="view-main"]').text()).toContain('Missing Arma Reforger');
        expect(wrapper.find('[data-testid="view-needs"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="view-everyone"]').text()).toContain('1');
        expect(wrapper.get('[data-testid="view-kept"]').text()).toContain('1');

        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');
        expect(wrapper.find('[data-testid="row-3"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="row-1"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="column-hll"]').exists()).toBe(false);

        await wrapper.get('[data-testid="filter-game"]').setValue('none');
        expect(wrapper.find('[data-testid="row-4"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="row-3"]').exists()).toBe(false);

        await wrapper.get('[data-testid="filter-game"]').setValue('');
        expect(window.location.search).not.toContain('game=');
        expect(wrapper.find('[data-testid="filter-game-count"]').exists()).toBe(false);
    });

    it('opens on the game named in the URL', () => {
        window.history.replaceState(null, '', '/game-identities?game=arma');
        const wrapper = factory([{ ...TROOPERS[0], mainGame: 'hll' }, { ...TROOPERS[2], mainGame: 'arma' }], { gameFilter: true });

        expect(wrapper.get('[data-testid="filter-game"]').element.value).toBe('arma');
        expect(wrapper.find('[data-testid="coverage-hll"]').exists()).toBe(false);
    });

    it('opens on the troopers missing their unit game, the Add for that game in red, the others plain', async () => {
        const wrapper = factory([
            { ...TROOPERS[0], mainGame: 'hll' },
            { ...TROOPERS[1], mainGame: 'hll' },
            { ...TROOPERS[2], mainGame: 'arma' },
        ]);

        expect(wrapper.get('[data-testid="view-main"]').attributes('data-state')).toBe('active');
        expect(wrapper.get('[data-testid="view-main"]').text()).toContain('Missing unit game');
        expect(wrapper.find('[data-testid="row-1"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="open-2"]').classes()).toContain('text-destructive');
        expect(wrapper.get('[data-testid="add-2-arma"]').classes()).not.toContain('text-destructive');

        await wrapper.get('[data-testid="view-needs"]').trigger('mousedown');

        expect(wrapper.get('[data-testid="view-needs"]').text()).toContain('Missing any game');
        expect(wrapper.get('[data-testid="cell-1-hll"]').text()).toContain('7656');
        expect(wrapper.get('[data-testid="cell-1-arma"]').text()).toContain('Add');
    });

    it('shows only the games the units play, then the ones someone here linked, in one row of tiles and columns (Story 10.14)', async () => {
        const platforms = [...PLATFORMS, { value: 'wardogs', label: 'WARDOGS', idKinds: ['Player ID'] }];
        const troopers = [
            { ...TROOPERS[0], mainGame: 'hll', mainGameUnit: 'Alpha Company', sectionName: '1st Section' },
            { ...TROOPERS[1], mainGame: 'hll', mainGameUnit: 'Alpha Company', sectionName: '2nd Section' },
            { ...TROOPERS[2], mainGame: 'hll', mainGameUnit: 'Alpha Company', sectionName: '2nd Section' },
        ];
        const wrapper = factory(troopers, { platforms });

        expect(wrapper.findAll('[data-testid^="coverage-"][data-testid$="-count"]').map((tile) => tile.attributes('data-testid'))).toEqual(['coverage-hll-count', 'coverage-arma-count']);
        expect(wrapper.get('[data-testid="coverage-hll"]').text()).toContain("Hell Let Loose");
        expect(wrapper.get('[data-testid="view-main"]').text()).toContain('Missing Hell Let Loose');
        expect(wrapper.find('[data-testid="coverage-wardogs"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="column-wardogs"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="row-2"]').text()).toContain('2nd Section');

        // WARDOGS stays one pick away in the flyout.
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        expect(wrapper.get('[data-testid="identity-game"]').findAll('option').map((option) => option.attributes('value'))).toContain('wardogs');
    });

    it('counts everyone where no unit plays a game, and opens on Missing any game', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="coverage-hll-count"]').text()).toBe('2 of 3 linked');
        expect(wrapper.find('[data-testid="view-main"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="view-needs"]').attributes('data-state')).toBe('active');
    });

    // Live review 11DEC26: "Missing any game" counted everyone, since nobody plays every game.
    it('leaves out Missing any game while it holds everyone, and lists troopers with no ID at all', async () => {
        const wrapper = factory([
            { ...TROOPERS[0], mainGame: 'hll' },
            { ...TROOPERS[1], mainGame: 'hll' },
        ]);

        expect(wrapper.find('[data-testid="view-needs"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="view-none"]').text()).toContain('No ID on any game');

        await wrapper.get('[data-testid="view-none"]').trigger('mousedown');
        const rows = wrapper.findAll('[data-testid^="row-"]').map((row) => row.attributes('data-testid'));
        expect(rows).toEqual(['row-2']);
    });

    it('names the game alone on its tile, never the unit that plays it', () => {
        const one = factory([{ ...TROOPERS[0], mainGame: 'hll', mainGameUnit: 'Alpha Company A/ACD' }]);
        expect(one.get('[data-testid="coverage-hll"]').text()).not.toContain("'s game");
        expect(one.find('[data-testid="coverage-hll-unit"]').exists()).toBe(false);
    });

    it('shows the section with its callsign', () => {
        const wrapper = factory([{ ...TROOPERS[1], section: '2/1/A/1-7', sectionName: '2nd Section' }]);

        expect(wrapper.get('[data-testid="row-2"] [data-testid="section-cell"]').text()).toBe('2nd Section 2/1/A/1-7');
    });

    it('counts a unit game that names a kind as linked only by that kind (EOS on HLL Vietnam)', async () => {
        const platforms = [{ value: 'hllv', label: 'Hell Let Loose: Vietnam', abbreviation: 'HLLV', idKinds: ['EOS ID', 'Steam ID'], requiredKind: 'EOS ID' }];
        const wrapper = mount(GameIdentities, {
            props: {
                platforms,
                troopers: [
                    { ...trooper(1, 'SGT Ortega.M', { hllv: { platformId: '7656', idKind: 'Steam ID' } }), mainGame: 'hllv' },
                    { ...trooper(2, 'PFC Dube.R', { hllv: { platformId: '0002', idKind: 'EOS ID' } }), mainGame: 'hllv' },
                ],
            },
        });

        expect(wrapper.get('[data-testid="coverage-hllv-count"]').text()).toBe('1 of 2 linked');
        expect(wrapper.get('[data-testid="cell-1-hllv"]').text()).toContain('needs EOS ID');
        expect(wrapper.get('[data-testid="view-main"]').text()).toContain('Missing HLLV');
        expect(wrapper.find('[data-testid="row-2"]').exists()).toBe(false);

        await wrapper.get('[data-testid="name-1"]').trigger('click');
        await wrapper.get('[data-testid="panel-add"]').trigger('click');

        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('hllv');
    });

    it('queues a trooper linked on Hell Let Loose (WW2) as missing Hell Let Loose: Vietnam (#431)', async () => {
        const kinds = ['Steam ID', 'Epic ID', 'Xbox ID'];
        const platforms = [
            { value: 'hll', label: 'Hell Let Loose (WW2)', idKinds: kinds },
            { value: 'hll-vietnam', label: 'Hell Let Loose: Vietnam', idKinds: kinds },
        ];
        const troopers = [
            trooper(1, 'SGT Ortega.M', { hll: { platformId: '7656', idKind: 'Steam ID' } }),
            trooper(2, 'PFC Austin.C', { hll: { platformId: '7657', idKind: 'Steam ID' }, 'hll-vietnam': { platformId: '0002105c', idKind: 'Epic ID' } }),
        ];
        const wrapper = mount(GameIdentities, { props: { platforms, troopers } });

        expect(wrapper.get('[data-testid="cell-1-hll-vietnam"]').text()).toContain('Add');
        expect(wrapper.find('[data-testid="row-2"]').exists()).toBe(false);

        await wrapper.get('[data-testid="open-1"]').trigger('click');

        expect(wrapper.findAll('[data-testid="identity-game"] option').map((option) => option.element.value)).toEqual(['hll', 'hll-vietnam']);
        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('hll-vietnam');
    });

    it('offers a retired game for no new link and leaves it out of coverage, but lists and removes its links (#388)', async () => {
        const platforms = [...PLATFORMS, { value: 'squad', label: 'Squad', idKinds: ['EOS ID'], retired: true }];
        const troopers = [trooper(1, 'SGT Ortega.M', { hll: { platformId: '7656' }, squad: { platformId: 'eos' } })];
        const wrapper = mount(GameIdentities, { props: { platforms, troopers } });

        expect(wrapper.find('[data-testid="coverage-squad"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="column-squad"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="cell-1-arma"]').text()).toContain('Add');

        await wrapper.get('[data-testid="open-1"]').trigger('click');

        expect(wrapper.findAll('[data-testid="identity-game"] option').map((option) => option.element.value)).toEqual(['hll', 'arma']);
        expect(wrapper.get('[data-testid="identity-squad"]').text()).toContain('Squad (retired)');
        expect(wrapper.find('[data-testid="edit-squad"]').exists()).toBe(false);

        await wrapper.get('[data-testid="remove-squad"]').trigger('click');
        await wrapper.get('[data-testid="confirm-remove-squad"]').trigger('click');

        expect(del).toHaveBeenCalledWith('/game-identities/1/squad', expect.anything());
    });

    it('offers no link form when every game is retired, but still lists the links to remove', async () => {
        const platforms = PLATFORMS.map((p) => ({ ...p, retired: true }));
        const wrapper = mount(GameIdentities, { props: { platforms, troopers: [TROOPERS[0]] } });
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');
        await wrapper.get('[data-testid="name-1"]').trigger('click');

        expect(wrapper.find('[data-testid="identity-form"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="no-active-games"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="remove-hll"]').exists()).toBe(true);
    });

    it('lists only troopers missing a game, with an Add in each missing cell, where no unit plays a game', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="view-needs"]').attributes('data-state')).toBe('active');
        expect(wrapper.find('[data-testid="row-3"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="row-1"]').findAll('button').map((b) => b.text())).toEqual(['SGT Ortega.M', '7656', 'Add']);
        expect(wrapper.get('[data-testid="row-2"]').findAll('[data-testid^="open-"], [data-testid^="add-"]')).toHaveLength(2);
    });

    it('shows a name-like ID whole and leaves out the kind on a game that takes one kind', async () => {
        const platforms = [{ value: 'sc', label: 'Star Citizen', idKinds: ['RSI ID'] }];
        const troopers = [trooper(1, 'SPC Centurion.K', { sc: { platformId: 'KerbinCenturion', idKind: 'RSI ID' } })];
        const wrapper = mount(GameIdentities, { props: { platforms, troopers } });
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');

        expect(wrapper.get('[data-testid="cell-1-sc"] button').text()).toBe('KerbinCenturion');
    });

    it('still shortens a Reforger UUID to its end', async () => {
        const troopers = [trooper(1, 'SGT Ortega.M', { arma: { platformId: '3f2b9c1e-0a4d-4e8b-9f61-2c7d5e8a1b40', idKind: 'Player ID' } })];
        const wrapper = factory(troopers);
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');

        expect(wrapper.get('[data-testid="cell-1-arma"] button').text()).toBe('…8a1b40');
    });

    it('lists everyone, linked or not, in the Everyone view', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');

        expect(wrapper.findAll('[data-testid^="row-"]')).toHaveLength(3);
        expect(wrapper.find('[data-testid="open-3"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="name-3"]').text()).toBe('SPC Halvorsen.K');
    });

    it('shows each linked cell as the ID tail in mono and its kind, the full ID in its title (Story 10.14)', async () => {
        const platforms = [{ value: 'hll', label: 'Hell Let Loose', idKinds: ['Steam ID', 'Epic ID'] }];
        const troopers = [trooper(1, 'SGT Ortega.M', { hll: { platformId: '76561198000000042', idKind: 'Steam ID' } })];
        const wrapper = mount(GameIdentities, { props: { platforms, troopers } });
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');

        const cell = wrapper.get('[data-testid="cell-1-hll"] button');
        expect(cell.text()).toMatch(/^…000042\s*Steam ID$/);
        expect(cell.attributes('title')).toBe('76561198000000042');
        expect(cell.get('.font-mono').text()).toBe('…000042');

        await cell.trigger('click');
        expect(wrapper.get('[data-testid="id-hll"]').text()).toBe('76561198000000042');
        expect(wrapper.find('[data-testid="identity-form"]').exists()).toBe(false);
    });

    it('shows the identities of a trooper from their name without the form, and Add identity opens it', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="name-1"]').trigger('click');

        expect(wrapper.get('[data-testid="id-hll"]').text()).toBe('7656');
        expect(wrapper.find('[data-testid="identity-form"]').exists()).toBe(false);

        await wrapper.get('[data-testid="panel-add"]').trigger('click');
        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('arma');

        await wrapper.get('[data-testid="identity-cancel"]').trigger('click');
        await wrapper.get('[data-testid="open-1"]').trigger('click');
        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('arma');
        expect(wrapper.get('[data-testid="identity-id"]').element.value).toBe('');
    });

    it('celebrates an empty queue', () => {
        const wrapper = factory([TROOPERS[2]]);

        expect(wrapper.find('[data-testid="queue-empty"]').exists()).toBe(true);
    });

    it('opens the panel on the first missing game and saves to that platform', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="open-1"]').trigger('click');

        expect(wrapper.get('[data-testid="panel-name"]').text()).toBe('SGT Ortega.M');
        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('arma');
        expect(wrapper.get('label[for="identity-id"]').text()).toBe('Player ID');

        await wrapper.get('[data-testid="identity-id"]').setValue('b2c3');
        await wrapper.get('[data-testid="identity-form"]').trigger('submit');

        expect(put).toHaveBeenCalledWith('/game-identities/1/arma', expect.objectContaining({ preserveScroll: true }));
    });

    it("opens on the trooper's usual game while it is missing, and on another missing game once it is filled in", async () => {
        const wardogs = [...PLATFORMS, { value: 'wardogs', label: 'WARDOGS', idKinds: ['Steam ID'] }];
        const troopers = [
            { ...trooper(2, 'PFC Dube.R'), game: 'arma' },
            { ...trooper(1, 'SGT Ortega.M', { arma: { platformId: 'a1' } }), game: 'arma' },
            { ...trooper(3, 'SPC Halvorsen.K'), game: null },
        ];
        const wrapper = mount(GameIdentities, { props: { platforms: wardogs, troopers } });

        await wrapper.get('[data-testid="open-2"]').trigger('click');
        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('arma');

        await wrapper.get('[data-testid="open-1"]').trigger('click');
        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('hll');

        await wrapper.get('[data-testid="open-3"]').trigger('click');
        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('hll');
    });

    it('says why a save was refused in the notice instead of showing the raw error page', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="open-1"]').trigger('click');
        await wrapper.get('[data-testid="identity-id"]').setValue('b2c3');
        await wrapper.get('[data-testid="identity-form"]').trigger('submit');

        expect(put.mock.lastCall[1].onHttpException({ status: 403 })).toBe(false);
        await nextTick();

        expect(wrapper.get('[data-testid="notice"]').text()).toBe('Could not save the game identity. You are not allowed to do that; reload the page, or exit view as first.');
    });

    it('shows the collision error next to the platform id', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        formState.errors = { platform_id: 'Already linked to SGT Ortega.M on Hell Let Loose.' };
        await nextTick();

        expect(wrapper.get('[data-testid="error-platform_id"]').text()).toBe('Already linked to SGT Ortega.M on Hell Let Loose.');
        expect(wrapper.get('[data-testid="identity-id"]').attributes('aria-invalid')).toBe('true');
    });

    it('keeps Link off while the ID the server refused as already linked is unchanged (Story 10.14)', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        await wrapper.get('[data-testid="identity-id"]').setValue('7656');
        await wrapper.get('[data-testid="identity-form"]').trigger('submit');
        formState.errors = { platform_id: 'This Steam ID is already linked to SGT Ortega.M. One ID belongs to one trooper.' };
        put.mock.lastCall[1].onError(formState.errors);
        await nextTick();

        expect(wrapper.get('[data-testid="identity-save"]').text()).toBe('Link identity');
        expect(wrapper.get('[data-testid="identity-save"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="audit-note"]').text()).toContain('audit log');

        await wrapper.get('[data-testid="identity-id"]').setValue('7657');
        expect(wrapper.get('[data-testid="identity-save"]').attributes('disabled')).toBeUndefined();
    });

    it('lists kept identities as a fourth view for Admins', async () => {
        const wrapper = factory(TROOPERS, { kept: [] });

        expect(wrapper.get('[data-testid="view-kept"]').text()).toContain('Kept identities');
        await wrapper.get('[data-testid="view-kept"]').trigger('mousedown');
        expect(wrapper.findComponent({ name: 'KeptIdentitiesList' }).exists()).toBe(true);
        expect(wrapper.find('[data-testid="queue"]').exists()).toBe(false);
        expect(factory().find('[data-testid="view-kept"]').exists()).toBe(false);
    });

    it('prefills an existing identity for editing', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');
        await wrapper.get('[data-testid="name-3"]').trigger('click');
        await wrapper.get('[data-testid="edit-hll"]').trigger('click');

        expect(wrapper.get('[data-testid="identity-id"]').element.value).toBe('8765');
        expect(wrapper.get('[data-testid="identity-save"]').text()).toBe('Save changes');
    });

    it('asks before removing, then deletes the platform link', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');
        await wrapper.get('[data-testid="name-3"]').trigger('click');
        await wrapper.get('[data-testid="remove-arma"]').trigger('click');

        expect(del).not.toHaveBeenCalled();
        await wrapper.get('[data-testid="confirm-remove-arma"]').trigger('click');

        expect(del).toHaveBeenCalledWith('/game-identities/3/arma', expect.objectContaining({ preserveScroll: true }));
    });

    it('wraps a linked identity instead of cutting it off, keeping Edit and Remove reachable (#429)', async () => {
        const id = 'a'.repeat(32);
        const troopers = [trooper(1, 'SGT Ortega.M', { hll: { platformId: id } })];
        const wrapper = mount(GameIdentities, { props: { platforms: PLATFORMS, troopers } });
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');
        await wrapper.get('[data-testid="open-1"]').trigger('click');

        const box = wrapper.get('[data-testid="identity-hll"]');
        const platformId = box.get('[data-testid="id-hll"]');

        expect(platformId.text()).toBe(id);
        expect(platformId.classes()).not.toContain('truncate');
        expect(platformId.classes()).toContain('break-all');
        // The row wraps, so the actions drop below the text rather than being squeezed out.
        expect(box.get('div').classes()).toContain('flex-wrap');
        expect(box.get('[data-testid="edit-hll"]').element.parentElement.classList.contains('shrink-0')).toBe(true);
        expect(box.find('[data-testid="remove-hll"]').exists()).toBe(true);
    });

    it('shows each identity by its ID, with no player name field (#174)', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');

        expect(wrapper.get('[data-testid="cell-3-hll"]').text()).toContain('8765');
        await wrapper.get('[data-testid="name-3"]').trigger('click');
        expect(wrapper.get('[data-testid="id-hll"]').text()).toBe('8765');
        expect(wrapper.find('[data-testid="identity-name"]').exists()).toBe(false);
    });

    it('closes the panel on Cancel', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        await wrapper.get('[data-testid="identity-cancel"]').trigger('click');

        expect(wrapper.find('[data-testid="identity-form"]').exists()).toBe(false);
    });

    it('is read-only while viewing as someone else: no Add in the table, no Add identity in the flyout', async () => {
        page.props.viewAs = { label: 'Vasquez.R' };
        const wrapper = factory();

        expect(wrapper.find('[data-testid="open-2"]').exists()).toBe(false);
        await wrapper.get('[data-testid="name-2"]').trigger('click');

        expect(wrapper.get('[data-testid="read-only"]').text()).toContain('Vasquez.R');
        expect(wrapper.find('[data-testid="panel-add"]').exists()).toBe(false);
    });

    it('is read-only for a trooper the viewer only sees through a staff grant', async () => {
        const wrapper = factory([trooper(1, 'SGT Ortega.M', { hll: { platformId: '7656' } }, false), trooper(2, 'PFC Dube.R')]);

        expect(wrapper.find('[data-testid="open-1"]').exists()).toBe(false);
        await wrapper.get('[data-testid="name-1"]').trigger('click');

        expect(wrapper.get('[data-testid="read-only"]').text()).toContain('a staff grant lets you view this trooper');
        expect(wrapper.find('[data-testid="panel-add"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="remove-hll"]').attributes('disabled')).toBeDefined();

        await wrapper.get('[data-testid="open-2"]').trigger('click');
        expect(wrapper.find('[data-testid="read-only"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="identity-save"]').attributes('disabled')).toBeUndefined();
    });

    it('shows an empty state when nobody is in scope', () => {
        const wrapper = factory([]);

        expect(wrapper.text()).toContain('No troopers in your scope');
        expect(wrapper.find('[data-testid="coverage"]').exists()).toBe(false);
    });
});

// #427: the panel follows the leader instead of being hunted for.
describe('GameIdentities panel in view', () => {
    const scrolled = vi.fn();
    const FULL = { hll: { platformId: '1' }, arma: { platformId: '2' } };
    let wide = false;
    let host;

    const mountAttached = (troopers = TROOPERS, platforms = PLATFORMS) => mount(GameIdentities, { props: { platforms, troopers }, attachTo: host });
    const scrolledEls = () => scrolled.mock.contexts.map((el) => el.dataset.testid);
    const settle = async () => {
        await nextTick();
        await nextTick();
    };
    // Open a trooper, then forget the scrolling the open itself did.
    const openAndReset = async (wrapper, id) => {
        await wrapper.get(`[data-testid="open-${id}"]`).trigger('click');
        await settle();
        scrolled.mockClear();
    };
    // Submit, then hand the page the fresh props the server would, and fire the save's success.
    const saveWith = async (wrapper, troopers) => {
        await wrapper.get('[data-testid="identity-form"]').trigger('submit');
        await wrapper.setProps({ troopers });
        put.mock.calls[0][1].onSuccess();
        await settle();
    };

    beforeEach(() => {
        put.mockReset();
        formState.errors = {};
        page.props.viewAs = null;
        scrolled.mockReset();
        window.history.replaceState(null, '', '/game-identities');
        wide = false;
        Element.prototype.scrollIntoView = scrolled;
        window.matchMedia = vi.fn(() => ({ matches: wide }));
        host = document.createElement('div');
        document.body.appendChild(host);
    });

    afterEach(() => host.remove());

    it('opens the trooper in the record flyout, titled with their name and billet', async () => {
        const wrapper = mountAttached();
        await wrapper.get('[data-testid="open-2"]').trigger('click');

        const flyout = wrapper.findComponent({ name: 'RecordFlyout' });
        expect(flyout.props('title')).toBe('PFC Dube.R');
        expect(flyout.props('kind')).toBe('Rifleman · 1/A');
    });




    it('moves focus to the first form field when the panel opens', async () => {
        const wrapper = mountAttached();
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        await settle();

        expect(document.activeElement).toBe(wrapper.get('[data-testid="identity-game"]').element);
    });

    it('focuses the panel itself when there is no form to fill (every game retired)', async () => {
        const wrapper = mountAttached(TROOPERS, PLATFORMS.map((p) => ({ ...p, retired: true })));
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');
        await wrapper.get('[data-testid="name-1"]').trigger('click');
        await settle();

        expect(document.activeElement).toBe(wrapper.get('[data-testid="panel"]').element);
    });

    it('returns to the trooper row on Cancel, focusing their button', async () => {
        const wrapper = mountAttached();
        await openAndReset(wrapper, 2);
        await wrapper.get('[data-testid="identity-cancel"]').trigger('click');
        await settle();

        expect(scrolledEls()).toEqual(['row-2']);
        expect(scrolled).toHaveBeenCalledWith({ block: 'nearest' });
        expect(document.activeElement).toBe(wrapper.get('[data-testid="open-2"]').element);
    });

    it('returns to where the row was after a save drops the trooper from the queue', async () => {
        const troopers = [trooper(1, 'A'), trooper(2, 'B'), trooper(3, 'C')];
        const wrapper = mountAttached(troopers);
        await openAndReset(wrapper, 2);
        await saveWith(wrapper, [troopers[0], { ...troopers[1], identities: FULL }, troopers[2]]);

        expect(wrapper.find('[data-testid="row-2"]').exists()).toBe(false);
        expect(scrolledEls()).toEqual(['row-3']);
        expect(document.activeElement).toBe(wrapper.get('[data-testid="open-3"]').element);
    });

    it('returns to the last row when the saved trooper was the last in the queue', async () => {
        const troopers = [trooper(1, 'A'), trooper(2, 'B')];
        const wrapper = mountAttached(troopers);
        await openAndReset(wrapper, 2);
        await saveWith(wrapper, [troopers[0], { ...troopers[1], identities: FULL }]);

        expect(scrolledEls()).toEqual(['row-1']);
    });


    it('returns to the row when removing a link finds the trooper gone from scope', async () => {
        del.mockReset();
        const wrapper = mountAttached();
        await wrapper.get('[data-testid="view-everyone"]').trigger('mousedown');
        await openAndReset(wrapper, 1);
        await wrapper.get('[data-testid="remove-hll"]').trigger('click');
        await wrapper.get('[data-testid="confirm-remove-hll"]').trigger('click');
        await wrapper.setProps({ troopers: TROOPERS.slice(1) });
        del.mock.calls[0][1].onSuccess();
        await settle();

        expect(wrapper.get('[data-testid="notice"]').text()).toContain('no longer in your scope');
        expect(scrolledEls()).toEqual(['row-2']);
        expect(document.activeElement).toBe(wrapper.get('[data-testid="open-2"]').element);
    });

    it('does not jump away while a save carries on to the trooper next game', async () => {
        const wrapper = mountAttached();
        await openAndReset(wrapper, 2);
        await saveWith(wrapper, [TROOPERS[0], trooper(2, 'PFC Dube.R', { hll: { platformId: '1' } }), TROOPERS[2]]);

        expect(wrapper.find('[data-testid="identity-form"]').exists()).toBe(true);
        expect(scrolled).not.toHaveBeenCalled();
    });

    it('finishes with a trooper in the unit-game queue once that game is linked, leaving the optional games', async () => {
        const main = (t) => ({ ...t, mainGame: 'hll' });
        const wrapper = mountAttached([main(TROOPERS[0]), main(TROOPERS[1]), main(TROOPERS[2])]);
        await openAndReset(wrapper, 2);

        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('hll');

        await saveWith(wrapper, [main(TROOPERS[0]), main(trooper(2, 'PFC Dube.R', { hll: { platformId: '1' } })), main(TROOPERS[2])]);

        expect(wrapper.find('[data-testid="identity-form"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="row-2"]').exists()).toBe(false);
    });
});

describe('Import identities', () => {
    afterEach(() => {
        page.props.viewAs = null;
    });

    it('is offered when the viewer may change someone, and not during a view-as preview', async () => {
        const mounted = (canImport) => mount(GameIdentities, { props: { platforms: PLATFORMS, troopers: TROOPERS, canImport } });

        expect(mounted(false).find('[data-testid="identity-import-open"]').exists()).toBe(false);
        expect(mounted(true).find('[data-testid="identity-import-open"]').exists()).toBe(true);

        page.props.viewAs = { name: 'Someone' };
        expect(mounted(true).find('[data-testid="identity-import-open"]').exists()).toBe(false);
    });
});

describe('GameIdentities: a long queue', () => {
    const many = Array.from({ length: 250 }, (_, i) => trooper(100 + i, `PVT Number.${String(i).padStart(3, '0')}`));

    it('draws a hundred rows at a time, with the counts still over everyone', async () => {
        const page = factory(many);
        await page.get('[data-testid="view-everyone"]').trigger('mousedown');

        expect(page.findAll('[data-testid^="row-"]')).toHaveLength(100);
        expect(page.get('[data-testid="queue-more"]').text()).toContain('Showing 100 of 250.');

        await page.get('[data-testid="queue-show-more"]').trigger('click');
        expect(page.findAll('[data-testid^="row-"]')).toHaveLength(200);

        await page.get('[data-testid="queue-show-more"]').trigger('click');
        expect(page.findAll('[data-testid^="row-"]')).toHaveLength(250);
        expect(page.find('[data-testid="queue-more"]').exists()).toBe(false);
    });

    it('shows all at once, and starts over at a hundred when the view changes', async () => {
        const page = factory(many);
        await page.get('[data-testid="view-everyone"]').trigger('mousedown');
        await page.get('[data-testid="queue-show-all"]').trigger('click');
        expect(page.findAll('[data-testid^="row-"]')).toHaveLength(250);

        await page.get('[data-testid="view-needs"]').trigger('mousedown');
        expect(page.findAll('[data-testid^="row-"]')).toHaveLength(100);
    });
});
