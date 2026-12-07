import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, reactive } from 'vue';
import { mount } from '@vue/test-utils';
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

const factory = (troopers = TROOPERS) => mount(GameIdentities, { props: { platforms: PLATFORMS, troopers } });

describe('GameIdentities page', () => {
    beforeEach(() => {
        put.mockReset();
        del.mockReset();
        formState.errors = {};
        page.props.viewAs = null;
    });

    it('counts troopers linked on their unit game, not every game slot (C/ACD feedback)', () => {
        const wrapper = factory([
            { ...TROOPERS[0], mainGame: 'hll' },
            { ...TROOPERS[1], mainGame: 'hll' },
            { ...TROOPERS[2], mainGame: 'arma' },
            { ...trooper(4, 'CPL Abara.T', { arma: { platformId: 'b2' } }), mainGame: null },
        ]);

        // Ortega and Halvorsen are linked on their unit's game; Dube is not; Abara's unit plays none, so is not counted.
        expect(wrapper.get('[data-testid="coverage-linked"]').text()).toBe('2');
        expect(wrapper.get('[data-testid="coverage-slots"]').text()).toBe('3');
        expect(wrapper.get('[data-testid="coverage"]').text()).toContain("of 3 troopers linked on their unit's game");
        expect(wrapper.get('[role="progressbar"]').attributes('aria-valuenow')).toBe('67');
    });

    it('opens on the unit-game queue, and marks the other games optional', async () => {
        const wrapper = factory([
            { ...TROOPERS[0], mainGame: 'hll' },
            { ...TROOPERS[1], mainGame: 'hll' },
            { ...TROOPERS[2], mainGame: 'arma' },
        ]);

        expect(wrapper.get('[data-testid="view-main"]').attributes('aria-pressed')).toBe('true');
        expect(wrapper.get('[data-testid="view-main"]').text()).toContain('Unit game missing');
        expect(wrapper.find('[data-testid="row-1"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="row-2"]').text()).toContain('Missing Hell Let Loose · Optional: Arma Reforger');

        await wrapper.get('[data-testid="view-needs"]').trigger('click');

        expect(wrapper.get('[data-testid="view-needs"]').text()).toContain('Any game missing');
        expect(wrapper.get('[data-testid="row-1"]').text()).toContain('Optional: Arma Reforger');
        expect(wrapper.get('[data-testid="row-1"]').text()).not.toContain('Missing');
    });

    it('says every link is optional where no unit plays a game, and opens on Any game missing', () => {
        const wrapper = factory();

        expect(wrapper.find('[data-testid="coverage-linked"]').exists()).toBe(false);
        expect(wrapper.find('[role="progressbar"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="coverage-none"]').text()).toContain('every link is optional');
        expect(wrapper.get('[data-testid="view-needs"]').attributes('aria-pressed')).toBe('true');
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

        expect(wrapper.get('[data-testid="coverage-linked"]').text()).toBe('1');
        expect(wrapper.get('[data-testid="row-1"]').text()).toContain('Missing Hell Let Loose: Vietnam (needs EOS ID)');
        expect(wrapper.find('[data-testid="row-2"]').exists()).toBe(false);

        await wrapper.get('[data-testid="open-1"]').trigger('click');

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

        expect(wrapper.get('[data-testid="row-1"]').text()).toContain('Missing Hell Let Loose: Vietnam');
        expect(wrapper.find('[data-testid="row-2"]').exists()).toBe(false);

        await wrapper.get('[data-testid="open-1"]').trigger('click');

        expect(wrapper.findAll('[data-testid="identity-game"] option').map((option) => option.element.value)).toEqual(['hll', 'hll-vietnam']);
        expect(wrapper.get('[data-testid="identity-game"]').element.value).toBe('hll-vietnam');
    });

    it('offers a retired game for no new link and leaves it out of coverage, but lists and removes its links (#388)', async () => {
        const platforms = [...PLATFORMS, { value: 'squad', label: 'Squad', idKinds: ['EOS ID'], retired: true }];
        const troopers = [trooper(1, 'SGT Ortega.M', { hll: { platformId: '7656' }, squad: { platformId: 'eos' } })];
        const wrapper = mount(GameIdentities, { props: { platforms, troopers } });

        expect(wrapper.get('[data-testid="coverage-none"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="row-1"]').text()).toContain('Missing Arma Reforger');
        expect(wrapper.get('[data-testid="row-1"]').text()).not.toContain('Squad');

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
        await wrapper.get('[data-testid="view-everyone"]').trigger('click');
        await wrapper.get('[data-testid="name-1"]').trigger('click');

        expect(wrapper.find('[data-testid="identity-form"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="no-active-games"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="remove-hll"]').exists()).toBe(true);
    });

    it('queues only troopers missing a game, saying which, and defaults to that view where no unit plays a game', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="view-needs"]').attributes('aria-pressed')).toBe('true');
        expect(wrapper.find('[data-testid="row-3"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="row-1"]').text()).toContain('Missing Arma Reforger');
        expect(wrapper.get('[data-testid="row-2"]').text()).toContain('Missing Hell Let Loose and Arma Reforger');
    });

    it('lists everyone, linked or not, in the Everyone view', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="view-everyone"]').trigger('click');

        expect(wrapper.findAll('[data-testid^="row-"]')).toHaveLength(3);
        expect(wrapper.find('[data-testid="open-3"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="name-3"]').text()).toBe('SPC Halvorsen.K');
    });

    it('tabs each row with their main game, linked or not, then chips the other games they are linked on', async () => {
        const platforms = [
            { value: 'hll', label: 'Hell Let Loose', abbreviation: 'HLL', idKinds: ['Steam ID'] },
            { value: 'hllv', label: 'Hell Let Loose: Vietnam', abbreviation: 'HLLV', idKinds: ['Steam ID'] },
        ];
        const troopers = [
            { ...trooper(1, 'SGT Ortega.M', { hll: { platformId: '7656' }, hllv: { platformId: '9' } }), mainGame: 'hllv' },
            { ...trooper(2, 'PFC Dube.R', { hll: { platformId: '8' } }), mainGame: 'hllv' },
            { ...trooper(3, 'SPC Halvorsen.K', { hll: { platformId: '7' } }), mainGame: null },
        ];
        const wrapper = mount(GameIdentities, { props: { platforms, troopers } });
        await wrapper.get('[data-testid="view-everyone"]').trigger('click');

        expect(wrapper.get('[data-testid="main-1"]').text()).toBe('HLLV linked');
        expect(wrapper.get('[data-testid="main-1"]').classes()).toContain('text-success');
        expect(wrapper.get('[data-testid="chip-1-hll"]').text()).toBe('HLL');
        expect(wrapper.find('[data-testid="chip-1-hllv"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="main-2"]').text()).toBe('HLLV not linked');
        expect(wrapper.get('[data-testid="main-2"]').classes()).toContain('text-warning');
        expect(wrapper.find('[data-testid="main-3"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="chip-3-hll"]').text()).toBe('HLL');

        await wrapper.get('[data-testid="view-main"]').trigger('click');
        expect(wrapper.findAll('[data-testid^="row-"]').map((row) => row.attributes('data-testid'))).toEqual(['row-2']);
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

    it('prefills an existing identity for editing', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="view-everyone"]').trigger('click');
        await wrapper.get('[data-testid="name-3"]').trigger('click');
        await wrapper.get('[data-testid="edit-hll"]').trigger('click');

        expect(wrapper.get('[data-testid="identity-id"]').element.value).toBe('8765');
        expect(wrapper.get('[data-testid="identity-save"]').text()).toBe('Save changes');
    });

    it('asks before removing, then deletes the platform link', async () => {
        const wrapper = factory();
        await wrapper.get('[data-testid="view-everyone"]').trigger('click');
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
        await wrapper.get('[data-testid="view-everyone"]').trigger('click');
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
        await wrapper.get('[data-testid="view-everyone"]').trigger('click');

        expect(wrapper.get('[data-testid="row-3"]').text()).toContain('Hell Let Loose: 8765');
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

    it('is read-only while viewing as someone else', async () => {
        page.props.viewAs = { label: 'Vasquez.R' };
        const wrapper = factory();
        await wrapper.get('[data-testid="open-2"]').trigger('click');

        expect(wrapper.get('[data-testid="read-only"]').text()).toContain('Vasquez.R');
        expect(wrapper.get('[data-testid="identity-save"]').attributes('disabled')).toBeDefined();
    });

    it('is read-only for a trooper the viewer only sees through a staff grant', async () => {
        const wrapper = factory([trooper(1, 'SGT Ortega.M', { hll: { platformId: '7656' } }, false), trooper(2, 'PFC Dube.R')]);
        await wrapper.get('[data-testid="open-1"]').trigger('click');

        expect(wrapper.get('[data-testid="read-only"]').text()).toContain('a staff grant lets you view this trooper');
        expect(wrapper.get('[data-testid="identity-save"]').attributes('disabled')).toBeDefined();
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
        wide = false;
        Element.prototype.scrollIntoView = scrolled;
        window.matchMedia = vi.fn(() => ({ matches: wide }));
        host = document.createElement('div');
        document.body.appendChild(host);
    });

    afterEach(() => host.remove());

    it('sticks the panel below the shell bar on wide screens and lets it scroll inside itself', () => {
        const classes = mountAttached().get('[data-testid="panel"]').classes();

        expect(classes).toContain('lg:sticky');
        expect(classes).toContain('lg:top-[calc(var(--shell-top,3rem)+0.5rem)]');
        expect(classes).toContain('lg:max-h-[calc(100dvh-var(--shell-top,3rem)-1rem)]');
        expect(classes).toContain('lg:overflow-y-auto');
    });

    it('does not clip the card with overflow-hidden, which would stop the panel sticking', () => {
        const card = mountAttached().get('[data-testid="coverage"]').element.parentElement;

        expect(card.classList.contains('overflow-hidden')).toBe(false);
    });

    it('scrolls the panel to the top on narrow screens when a trooper is picked, clear of the shell bar', async () => {
        const wrapper = mountAttached();
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        await settle();

        expect(scrolledEls()).toEqual(['panel']);
        expect(scrolled).toHaveBeenCalledWith({ block: 'start' });
        expect(wrapper.get('[data-testid="panel"]').classes()).toContain('scroll-mt-[calc(var(--shell-top,3rem)+0.5rem)]');
    });

    it('leaves the page alone on wide screens, where the panel is already beside the list', async () => {
        wide = true;
        const wrapper = mountAttached();
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        await settle();

        expect(scrolled).not.toHaveBeenCalled();
    });

    it('moves focus to the first form field when the panel opens', async () => {
        const wrapper = mountAttached();
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        await settle();

        expect(document.activeElement).toBe(wrapper.get('[data-testid="identity-game"]').element);
    });

    it('focuses the panel itself when there is no form to fill (every game retired)', async () => {
        const wrapper = mountAttached(TROOPERS, PLATFORMS.map((p) => ({ ...p, retired: true })));
        await wrapper.get('[data-testid="view-everyone"]').trigger('click');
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

    it('starts the panel from its top when a trooper is picked, so the first field is in sight', async () => {
        const wrapper = mountAttached();
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        await settle();
        wrapper.get('[data-testid="panel"]').element.scrollTop = 120;
        await wrapper.get('[data-testid="identity-cancel"]').trigger('click');
        await wrapper.get('[data-testid="open-2"]').trigger('click');
        await settle();

        expect(wrapper.get('[data-testid="panel"]').element.scrollTop).toBe(0);
    });

    it('returns to the row when removing a link finds the trooper gone from scope', async () => {
        del.mockReset();
        const wrapper = mountAttached();
        await wrapper.get('[data-testid="view-everyone"]').trigger('click');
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
