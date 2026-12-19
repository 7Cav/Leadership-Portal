import { pageTrail } from '@/composables/usePageTrail';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { reactive, nextTick } from 'vue';
import AppLayout from '../AppLayout.vue';
import { THEME_STORAGE_KEY, useTheme } from '@/composables/useTheme';
import { DISCORD_TARGET_STORAGE_KEY, useDiscordTarget } from '@/composables/useDiscordTarget';
import { useTrooperSearch } from '@/composables/useTrooperSearch';

// The shell reads everything from the shared Inertia page (url + auth). A reactive stand-in lets
// a test move the URL the way an Inertia visit would.
const mockPage = reactive({ url: '/home', props: { auth: { user: null, profile: null }, viewAs: null } });
const mockRouter = vi.hoisted(() => ({ post: vi.fn(), delete: vi.fn(), reload: vi.fn(), visit: vi.fn() }));
const mockToast = vi.hoisted(() => vi.fn());

vi.mock('vue-sonner', async (importOriginal) => ({
    ...(await importOriginal()),
    toast: mockToast,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    usePage: () => mockPage,
    router: mockRouter,
}));

const ENRICHED = {
    rank_short: 'WO1',
    rank_full: 'Warrant Officer 1',
    billet: 'S1 Personnel NCO',
    mos: '42A',
    source: 'Cav roster (api.7cav.us)',
    fetched_at: '2026-08-03T09:14:00+00:00',
};

function mountLayout({ url = '/home', user = { id: 1, username: 'Hale.S', is_admin: false }, profile = null, viewAs = null, crumb = undefined, canActAs = false, features = {}, adminBilletsPending = 0, orgBilletsPending = 0, flash = { notice: null }, changelogUnseen = false, changelogOutdated = false, extra = {} } = {}) {
    mockPage.url = url;
    mockPage.props = { auth: { user, profile }, viewAs, crumb, canActAs, features, adminBilletsPending, orgBilletsPending, flash, changelogUnseen, changelogOutdated, ...extra };

    return mount(AppLayout, {
        slots: { default: '<p data-testid="page-body">Page body</p>' },
        attachTo: document.body,
    });
}

// Reka renders menu content in a portal on <body>, only while open.
async function openMenu(wrapper, testid) {
    await wrapper.find(`[data-testid="${testid}"]`).trigger('keydown', { key: 'Enter' });
    await flushPromises();
}

const inBody = (selector) => document.body.querySelector(selector);
const AS_PERSON = { kind: 'user', id: 7, label: 'SGT Vasquez.R', designation: '2/1/A/1-7', unitName: '2nd Section', admin: false };

describe('AppLayout', () => {
    let wrapper;

    beforeEach(() => {
        localStorage.clear();
        document.documentElement.classList.remove('dark');
        useTheme().syncFromDocument();
    });

    afterEach(() => {
        wrapper?.unmount();
        document.body.innerHTML = '';
    });

    it('renders the page inside the shell, in the main landmark the skip link targets', () => {
        wrapper = mountLayout();

        expect(wrapper.find('main#main [data-testid="page-body"]').exists()).toBe(true);
        expect(wrapper.find('a[href="#main"]').text()).toBe('Skip to content');
    });

    // A standing tabindex let any click focus <main>, and a dialog closing focused it again, scrolling the page.
    it('lets only the skip link focus the main landmark, and only until focus leaves it', async () => {
        wrapper = mountLayout();
        const main = wrapper.find('main#main').element;
        expect(main.hasAttribute('tabindex')).toBe(false);

        await wrapper.find('a[href="#main"]').trigger('click');
        expect(document.activeElement).toBe(main);
        expect(main.getAttribute('tabindex')).toBe('-1');

        main.blur();
        expect(main.hasAttribute('tabindex')).toBe(false);
    });

    describe('navigation', () => {
        it('shows Home, Roster, Rollcall, Reports and Game identities to everyone', () => {
            wrapper = mountLayout();

            for (const label of ['Home', 'Roster', 'Roll call', 'Reports', 'Game identities']) {
                expect(wrapper.find(`[data-testid="nav-${label}"]`).exists()).toBe(true);
            }
        });

        it('shows Unit settings to whoever the server says may change a unit\'s settings, and to an Admin', () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: false } });
            expect(wrapper.find('[data-testid="nav-Unit settings"]').exists()).toBe(false);
            wrapper.unmount();

            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: false }, extra: { canChangeUnitSettings: true } });
            expect(wrapper.find('nav[aria-label="Primary"] a[href="/unit-settings"]').text()).toContain('Unit settings');
            wrapper.unmount();

            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: true } });
            expect(wrapper.find('[data-testid="nav-Unit settings"]').exists()).toBe(true);
        });

        it('hides the Administration group from a non-Admin, heading included', () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: false } });

            expect(wrapper.find('[data-testid="nav-group-administration"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="nav-Org structure"]').exists()).toBe(false);
        });

        it('shows the Administration group, with its screens, to an Admin', () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: true } });

            const settings = wrapper.find('[data-testid="nav-group-administration"]');
            expect(settings.exists()).toBe(true);
            expect(settings.text()).toContain('Administration');
            expect(settings.find('a[href="/settings/org-structure"]').exists()).toBe(true);
            expect(settings.find('a[href="/settings/staff-grants"]').exists()).toBe(true);
            expect(settings.find('a[href="/settings/audit-log"]').exists()).toBe(true);
            expect(settings.find('a[href="/settings/activity-log"]').exists()).toBe(true);
        });

        it('puts a dot on Changelog while there is an entry the viewer has not seen', () => {
            wrapper = mountLayout({ changelogUnseen: true });
            expect(wrapper.find('[data-testid="nav-dot-Changelog"]').text()).toBe('New entries');
            wrapper.unmount();

            wrapper = mountLayout({ changelogUnseen: false });
            expect(wrapper.find('nav[aria-label="Primary"] a[href="/changelog"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="nav-dot-Changelog"]').exists()).toBe(false);
        });

        it('shows an Admin how many billets wait for confirmation beside Staff grants, and nothing when none do', () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: true }, adminBilletsPending: 2 });

            const count = wrapper.find('[data-testid="nav-count-Staff grants"]');
            expect(count.text()).toBe('2 waiting for an Admin');
            expect(wrapper.find('[data-testid="nav-count-Org structure"]').exists()).toBe(false);
            wrapper.unmount();

            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: true }, adminBilletsPending: 0 });
            expect(wrapper.find('[data-testid="nav-count-Staff grants"]').exists()).toBe(false);
        });

        it('shows an Admin how many billets wait beside Org structure, and nothing when none do', () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: true }, orgBilletsPending: 3 });
            expect(wrapper.find('[data-testid="nav-count-Org structure"]').text()).toBe('3 waiting for an Admin');
            wrapper.unmount();

            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: true }, orgBilletsPending: 0 });
            expect(wrapper.find('[data-testid="nav-count-Org structure"]').exists()).toBe(false);
        });

        // The full table of is_admin values lives in composables/__tests__/useIdentity.spec.js.
        it('treats a truthy but non-boolean is_admin as not an Admin', () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: 1 } });

            expect(wrapper.find('[data-testid="nav-group-administration"]').exists()).toBe(false);
        });

        it('marks only the current section as active', () => {
            wrapper = mountLayout({ url: '/home' });

            const home = wrapper.find('[data-testid="nav-Home"]');
            expect(home.attributes('aria-current')).toBe('page');
            expect(home.attributes('data-active')).toBe('true');
            // The breadcrumb's current crumb carries aria-current too; count the sidebar only.
            expect(wrapper.findAll('[data-sidebar="sidebar"] [aria-current="page"]')).toHaveLength(1);
        });

        it('keeps a section active on its sub-pages and query strings', () => {
            wrapper = mountLayout({ url: '/settings/audit-log?page=2', user: { id: 1, username: 'Hale.S', is_admin: true } });

            expect(wrapper.find('[data-testid="nav-Audit log"]').attributes('aria-current')).toBe('page');
            expect(wrapper.find('[data-testid="nav-Home"]').attributes('aria-current')).toBeUndefined();
        });

        it('moves the active marker when an Inertia visit changes the URL', async () => {
            wrapper = mountLayout({ url: '/home', user: { id: 1, username: 'Hale.S', is_admin: true } });

            mockPage.url = '/settings/org-structure';
            await flushPromises();

            expect(wrapper.find('[data-testid="nav-Org structure"]').attributes('aria-current')).toBe('page');
            expect(wrapper.find('[data-testid="nav-Home"]').attributes('aria-current')).toBeUndefined();
        });

        it('navigates with Inertia links, not full page loads', () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: true } });

            // Inertia's <Link> renders an anchor and intercepts the click; a plain <a> would not
            // carry the component. Every nav anchor must be one.
            const linkHrefs = wrapper.findAllComponents({ name: 'Link' }).map((link) => link.props('href'));
            const navHrefs = wrapper.findAll('nav[aria-label="Primary"] a').map((a) => a.attributes('href'));

            expect(navHrefs).toEqual(['/home', '/rollcall', '/reports', '/roster', '/unit-settings', '/game-identities', '/ics', '/settings/org-structure', '/settings/roster-sync', '/settings/staff-grants', '/settings/games', '/settings/templates', '/settings/audit-log', '/settings/activity-log', '/changelog']);
            for (const href of navHrefs) expect(linkHrefs).toContain(href);
        });

        it('exposes the menu as a labelled navigation landmark', () => {
            wrapper = mountLayout();

            expect(wrapper.find('nav[aria-label="Primary"] a[href="/home"]').exists()).toBe(true);
        });

        it('shows the current page in the breadcrumb', () => {
            wrapper = mountLayout({ url: '/settings/staff-grants', user: { id: 1, username: 'Hale.S', is_admin: true } });

            expect(wrapper.find('[data-testid="breadcrumb-current"]').text()).toBe('Staff grants');
            expect(wrapper.find('nav[aria-label="Breadcrumb"]').text()).toContain('Administration');
            // In the page body now (Story 10.5), not the header.
            expect(wrapper.find('header nav[aria-label="Breadcrumb"]').exists()).toBe(false);
            // An Administration page is about the portal, not a unit: no scope step before Administration.
            expect(wrapper.find('[data-testid="breadcrumb-scope"]').exists()).toBe(false);
            expect(wrapper.find('nav[aria-label="Breadcrumb"]').text().trim()).toMatch(/^Administration/);
        });

        it('starts a day-to-day trail at its nav item, with no scope and no Home step (Story 10.7 story match)', () => {
            wrapper = mountLayout({ url: '/roster', extra: { scopeTop: [{ id: 4, designation: '1/A/1-7', name: '1st Platoon' }] } });

            const crumbs = wrapper.get('nav[aria-label="Breadcrumb"]');
            expect(crumbs.text().trim()).toBe('Roster');
            expect(crumbs.find('a[href="/home"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="breadcrumb-scope"]').exists()).toBe(false);
            expect(wrapper.get('[data-testid="breadcrumb-current"]').text()).toBe('Roster');
            // The scope stays in the sidebar's unit switcher.
            expect(wrapper.find('[data-testid="scope-switcher"]').exists()).toBe(true);
        });

        it('draws no trail on Home, whose title says where you are', () => {
            wrapper = mountLayout({ url: '/home' });

            expect(wrapper.find('nav[aria-label="Breadcrumb"]').exists()).toBe(false);
        });

        it("adds a page's own steps after its nav item, linking Roster: Roster / Alpha Company / 1st Platoon (Story 10.7)", async () => {
            pageTrail.value = [
                { label: 'Alpha Company', href: '/roster/3' },
                { label: '1st Platoon', href: null },
            ];
            wrapper = mountLayout({ url: '/roster/4' });

            const crumbs = wrapper.get('nav[aria-label="Breadcrumb"]');
            expect(crumbs.text()).toMatch(/Roster.*Alpha Company.*1st Platoon/);
            expect(crumbs.find('a[href="/roster"]').exists()).toBe(true);
            expect(crumbs.find('a[href="/roster/3"]').exists()).toBe(true);
            expect(wrapper.get('[data-testid="breadcrumb-current"]').text()).toBe('1st Platoon');
            pageTrail.value = [];
        });

        it('reads a trooper page as a child of Roster: Roster / name, with Roster active in the sidebar', () => {
            wrapper = mountLayout({ url: '/troopers/12', crumb: 'SPC Milkovic.D' });

            expect(wrapper.find('[data-testid="breadcrumb-current"]').text()).toBe('SPC Milkovic.D');
            expect(wrapper.find('nav[aria-label="Breadcrumb"]').text()).toContain('Roster');
            expect(wrapper.find('[data-testid="nav-Roster"]').attributes('aria-current')).toBe('page');
        });
    });

    describe('help (#411)', () => {
        it('puts Help after the search and before the account menu, opening the guide for this page', () => {
            wrapper = mountLayout({ url: '/rollcall/12?week=2026-10-24', features: { docs: true } });

            const buttons = wrapper.findAll('header [data-testid]').map((el) => el.attributes('data-testid'));
            expect(buttons.indexOf('help-trigger')).toBeGreaterThan(buttons.indexOf('trooper-search-trigger'));
            expect(buttons.indexOf('help-trigger')).toBeLessThan(buttons.indexOf('user-menu'));

            const help = wrapper.find('[data-testid="help-trigger"]');
            expect(help.attributes('href')).toBe('/docs/help?from=%2Frollcall%2F12%3Fweek%3D2026-10-24');
            expect(help.attributes('aria-label')).toBe('Help for this page');
        });

        it('points Help at the tab in the address bar when the page changed it without a visit', async () => {
            wrapper = mountLayout({ url: '/settings/games', features: { docs: true } });
            window.history.replaceState(window.history.state, '', '/settings/games?tab=servers');

            const help = wrapper.find('[data-testid="help-trigger"]');
            await help.trigger('pointerdown');
            expect(help.attributes('href')).toBe('/docs/help?from=%2Fsettings%2Fgames%3Ftab%3Dservers');
            window.history.replaceState(window.history.state, '', '/');
        });

        it('shows no Help and no Docs entry while the docs are off', () => {
            wrapper = mountLayout({ features: { docs: false } });

            expect(wrapper.find('[data-testid="help-trigger"]').exists()).toBe(false);
            expect(wrapper.find('nav[aria-label="Primary"] a[href="/docs"]').exists()).toBe(false);
        });

        it('lists Docs under Help for a viewer with no billet, and reads a guide as Docs / guide', () => {
            wrapper = mountLayout({ url: '/docs/basics/sign-in', crumb: 'Sign in with your 7cav.us account', features: { docs: true } });

            expect(wrapper.find('nav[aria-label="Primary"] a[href="/docs"]').attributes('aria-current')).toBe('page');
            expect(wrapper.find('[data-testid="breadcrumb-current"]').text()).toBe('Sign in with your 7cav.us account');
            expect(wrapper.find('nav[aria-label="Breadcrumb"]').text()).toContain('Docs');
            expect(wrapper.find('nav[aria-label="Breadcrumb"]').text()).not.toContain('Help');
        });

        it('runs every page full width from the sidebar, docs included, with no centred column (Story 10.7 story match)', () => {
            for (const url of ['/docs/basics/sign-in', '/home', '/roster/4']) {
                wrapper = mountLayout({ url, features: { docs: true } });
                const classes = wrapper.find('main#main').classes();
                expect(classes).not.toContain('mx-auto');
                expect(classes.some((name) => name.startsWith('max-w-'))).toBe(false);
                wrapper.unmount();
            }
            wrapper = null;
        });
    });

    describe('where Discord links open (#1228)', () => {
        const pick = async (wrapper, choice) => {
            await openMenu(wrapper, 'user-menu');
            inBody(`[data-testid="discord-target-${choice}"]`).dispatchEvent(new Event('click', { bubbles: true }));
            await flushPromises();
        };

        afterEach(() => useDiscordTarget().setTarget(null));

        it('starts on Ask, and remembers Browser or App on this device', async () => {
            wrapper = mountLayout();
            await pick(wrapper, 'app');
            expect(useDiscordTarget().target.value).toBe('app');
            expect(localStorage.getItem(DISCORD_TARGET_STORAGE_KEY)).toBe('app');
            expect(inBody('[data-testid="discord-target-row"]').getAttribute('aria-label')).toBe('Discord opens in: App. Switch to Ask');
        });

        it('shows Ask until a choice is made', async () => {
            wrapper = mountLayout();
            await openMenu(wrapper, 'user-menu');

            expect(inBody('[data-testid="discord-target-ask"]').dataset.state).toBe('on');
            expect(inBody('[data-testid="discord-target-browser"]').dataset.state).toBe('off');
        });

        it('moves to the next choice when the row itself is chosen: Ask, Browser, App, then Ask again', async () => {
            wrapper = mountLayout();
            const seen = [];
            for (let i = 0; i < 3; i++) {
                await openMenu(wrapper, 'user-menu');
                inBody('[data-testid="discord-target-row"]').click();
                await flushPromises();
                seen.push(useDiscordTarget().target.value);
                await openMenu(wrapper, 'user-menu');
            }

            expect(seen).toEqual(['browser', 'app', null]);
        });

        it('goes back to asking from Ask, forgetting the stored choice', async () => {
            useDiscordTarget().setTarget('browser');
            wrapper = mountLayout();
            await pick(wrapper, 'ask');

            expect(useDiscordTarget().target.value).toBeNull();
            expect(localStorage.getItem(DISCORD_TARGET_STORAGE_KEY)).toBeNull();
        });
    });

    describe('theme', () => {
        // Appearance lives in the account menu since Story 10.5; the header has no toggle of its own.
        const pick = async (wrapper, theme) => {
            await openMenu(wrapper, 'user-menu');
            inBody(`[data-testid="theme-${theme}"]`).dispatchEvent(new Event('click', { bubbles: true }));
            await flushPromises();
        };

        it('switches to dark from Appearance, marks <html>, and remembers the choice', async () => {
            wrapper = mountLayout();
            await pick(wrapper, 'dark');

            expect(wrapper.find('[data-testid="theme-toggle"]').exists()).toBe(false);
            expect(document.documentElement.classList.contains('dark')).toBe(true);
            expect(localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark');
        });

        it('switches back to light and stores that too', async () => {
            document.documentElement.classList.add('dark');
            wrapper = mountLayout();
            await flushPromises();
            await pick(wrapper, 'light');

            expect(document.documentElement.classList.contains('dark')).toBe(false);
            expect(localStorage.getItem(THEME_STORAGE_KEY)).toBe('light');
        });

        it('starts from the theme the page was pre-painted with', async () => {
            document.documentElement.classList.add('dark');
            wrapper = mountLayout();
            await flushPromises();

            expect(useTheme().theme.value).toBe('dark');
        });

        it('still switches theme when storage is unavailable', async () => {
            const setItem = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
                throw new Error('blocked');
            });
            try {
                wrapper = mountLayout();
                await pick(wrapper, 'dark');

                expect(document.documentElement.classList.contains('dark')).toBe(true);
            } finally {
                setItem.mockRestore();
            }
        });
    });

    describe('mobile menu', () => {
        let originalMatchMedia;

        beforeEach(() => {
            originalMatchMedia = window.matchMedia;
            window.matchMedia = (query) => ({
                matches: query === '(max-width: 1023px)',
                media: query,
                addEventListener() {},
                removeEventListener() {},
                addListener() {},
                removeListener() {},
            });
        });

        afterEach(() => {
            window.matchMedia = originalMatchMedia;
        });

        const sheet = () => inBody('[data-mobile="true"]');

        it('keeps the menu closed until the trigger opens it as a sheet', async () => {
            wrapper = mountLayout();
            await flushPromises();
            expect(sheet()).toBeNull();

            await wrapper.find('[data-sidebar="trigger"]').trigger('click');
            await flushPromises();

            expect(sheet()).not.toBeNull();
            expect(sheet().querySelector('nav[aria-label="Primary"] a[href="/home"]')).not.toBeNull();
        });

        it('closes the sheet once a nav link is followed, even to the page already open', async () => {
            wrapper = mountLayout();
            await wrapper.find('[data-sidebar="trigger"]').trigger('click');
            await flushPromises();

            // A modified click: Inertia's Link leaves it alone (no visit in a unit test), while the
            // shell's own click handler still runs.
            sheet().querySelector('a[href="/home"]').dispatchEvent(new MouseEvent('click', { bubbles: true, ctrlKey: true }));
            await flushPromises();

            expect(sheet()).toBeNull();
        });
    });

    describe('identity cluster', () => {
        it('shows a non-Admin their rank and username on the chip, without the source line', () => {
            wrapper = mountLayout({ profile: ENRICHED });

            const trigger = wrapper.find('[data-testid="user-menu"]');
            expect(trigger.text()).toContain('WO1 Hale.S');
            expect(trigger.text()).not.toContain('Cav roster');
        });

        it('shows an Admin rank, username and billet with their source and age (AD-20)', async () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Hale.S', is_admin: true }, profile: ENRICHED });

            // The header chip: rank and name, and the scope line under it.
            const trigger = wrapper.find('[data-testid="user-menu"]');
            expect(trigger.get('[data-testid="user-menu-name"]').text()).toBe('WO1 Hale.S');
            expect(trigger.find('[data-testid="user-menu-scope"]').exists()).toBe(true);

            await openMenu(wrapper, 'user-menu');

            expect(inBody('.identity').textContent).toBe('WO1 Hale.S');
            expect(inBody('[role="menu"]').textContent).toContain('S1 Personnel NCO');
            const provenance = inBody('.provenance');
            // One line in the menu's footer (look and feel 0.11.0): the source's host and the full rank title in its title.
            expect(provenance.textContent).toContain('MOS 42A');
            expect(provenance.textContent).toContain('Cav roster');
            expect(provenance.getAttribute('title')).toContain('Cav roster (api.7cav.us)');
            expect(provenance.getAttribute('title')).toContain('Warrant Officer 1');
        });

        it('leads the menu with who is viewed while viewing as someone, then who is signed in, with their initials on the chip', async () => {
            wrapper = mountLayout({ profile: ENRICHED, viewAs: AS_PERSON });

            expect(wrapper.find('[data-testid="user-menu"] [data-slot="avatar-fallback"]').text()).toBe('VR');
            await openMenu(wrapper, 'user-menu');

            expect(inBody('[data-testid="account-viewing"]').textContent).toContain('Viewing as');
            expect(inBody('[data-testid="account-viewing"]').textContent).toContain('SGT Vasquez.R');
            expect(inBody('[data-testid="account-signed-in"]').textContent).toBe('Signed in as');
            expect(inBody('.identity').textContent).toBe('WO1 Hale.S');
        });

        it('degrades to the bare username, with no provenance, when unenriched', async () => {
            wrapper = mountLayout({ profile: null });
            await openMenu(wrapper, 'user-menu');

            expect(inBody('.identity').textContent).toBe('Hale.S');
            expect(inBody('.provenance')).toBeNull();
        });

        it.each([
            ['Hale.S', 'HS'],
            ['Gryspeert.J', 'GJ'],
            ['some_long_user_name', 'SL'],
        ])('builds the avatar monogram from %s as %s', (username, expected) => {
            wrapper = mountLayout({ user: { id: 1, username, is_admin: false } });

            expect(wrapper.find('[data-testid="user-menu"] [data-slot="avatar-fallback"]').text()).toBe(expected);
        });

        // The 7Cav rank avatar: drawn once the image loads, the initials until then and whenever it fails.
        it('keeps the initials while the rank avatar has not loaded', () => {
            wrapper = mountLayout({ profile: ENRICHED });

            expect(wrapper.find('[data-testid="user-menu"] [data-slot="avatar-fallback"]').text()).toBe('HS');
        });

        it('shows the rank avatar, decorative, once it loads', async () => {
            const RealImage = window.Image;
            window.Image = class {
                set src(value) {
                    this._src = value;
                    setTimeout(() => this.onload?.());
                }
                get src() {
                    return this._src;
                }
                addEventListener(type, fn) {
                    if (type === 'load') this.onload = fn;
                }
                removeEventListener() {}
            };
            try {
                wrapper = mountLayout({ profile: ENRICHED });
                await new Promise((resolve) => setTimeout(resolve, 10));
                await nextTick();

                const img = wrapper.find('[data-testid="user-menu"] img[data-testid="rank-avatar"]');
                expect(img.exists()).toBe(true);
                expect(img.attributes('src')).toBe('/assets/ranks/WO1.png');
                expect(img.attributes('alt')).toBe('');
            } finally {
                window.Image = RealImage;
            }
        });

        it('draws no rank avatar for a recruit', () => {
            wrapper = mountLayout({ profile: { ...ENRICHED, rank_short: 'RCT' } });

            expect(wrapper.find('[data-testid="rank-avatar"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="user-menu"] [data-slot="avatar-fallback"]').text()).toBe('HS');
        });

        it('falls back to a placeholder identity without a username', () => {
            wrapper = mountLayout({ user: { id: 1, username: '', is_admin: false } });

            expect(wrapper.find('[data-testid="user-menu"]').text()).toContain('Trooper');
        });

        it('offers exactly one Sign out, posting to the logout route as a button (Story 1.5)', async () => {
            wrapper = mountLayout();
            await openMenu(wrapper, 'user-menu');

            const signOuts = wrapper.findAllComponents({ name: 'Link' }).filter((link) => link.props('href') === '/logout');
            expect(signOuts).toHaveLength(1);
            expect(signOuts[0].props('method')).toBe('post');
            expect(signOuts[0].props('as')).toBe('button');
            expect(inBody('[data-testid="sign-out"]').tagName).toBe('BUTTON');
            expect(inBody('[data-testid="sign-out"]').textContent).toContain('Sign out');
        });

    });

    // Story 1.13: the view-as banner, top-bar control and user-menu entry. The picker itself has
    // its own spec (partials/__tests__/ViewAsPicker.spec.js).
    describe('view as', () => {
        const AS_UNIT = { kind: 'unit', id: 12, label: '1/A/1-7', designation: '1/A/1-7', unitName: '1st Platoon', admin: false };

        beforeEach(() => {
            mockRouter.post.mockClear();
            mockRouter.delete.mockClear();
        });

        it('offers View as another leader in the account menu on every page (AC #1)', async () => {
            for (const url of ['/home', '/settings/org-structure']) {
                wrapper = mountLayout({ url });
                expect(wrapper.find('header [data-testid="view-as-trigger"]').exists()).toBe(false);
                await openMenu(wrapper, 'user-menu');
                expect(inBody('[data-testid="view-as"]').textContent).toContain('View as another leader');
                wrapper.unmount();
                document.body.innerHTML = '';
            }
        });

        it('shows no banner while view-as is off', () => {
            wrapper = mountLayout();

            expect(wrapper.find('[data-testid="view-as-banner"]').exists()).toBe(false);
        });

        it('shows a status banner naming the person and their unit while viewing as someone', () => {
            wrapper = mountLayout({ viewAs: AS_PERSON });

            const banner = wrapper.find('[data-testid="view-as-banner"]');
            expect(banner.attributes('role')).toBe('status');
            expect(banner.text()).toContain('You are viewing as SGT Vasquez.R (2/1/A/1-7). Changes are disabled.');
            expect(banner.attributes('data-tone')).toBe('gold');
        });

        it('names the person with their billet when they have one', () => {
            wrapper = mountLayout({ viewAs: { ...AS_PERSON, label: 'Lieutenant General Tharen.R', billet: 'Chief of Staff', designation: 'COS' } });

            const banner = wrapper.find('[data-testid="view-as-banner"]');
            expect(banner.text()).toContain('You are viewing as Lieutenant General Tharen.R (Chief of Staff)');
        });

        it('names a unit preview as its leader\'s view', () => {
            wrapper = mountLayout({ viewAs: AS_UNIT });

            expect(wrapper.find('[data-testid="view-as-banner"]').text()).toContain('You are viewing as the leader of 1/A/1-7 (1st Platoon)');
        });

        it('keeps the banner inside the sticky top bar, above the header', () => {
            wrapper = mountLayout({ viewAs: AS_PERSON });

            // The bar sits in the shell bar's motion wrapper, inside the sticky top.
            const bar = wrapper.find('[data-testid="view-as-banner"]').element.closest('.sticky');
            expect(bar).not.toBeNull();
            expect(bar.querySelector('header')).not.toBeNull();
        });

        // Sticky page parts (the rollcall stepper, the report asides) offset from --shell-top, so
        // the bar's height has to grow with the banner or they slide under it.
        it('sets the sticky bar height for the page, taller while the banner shows', () => {
            const shellTop = () => wrapper.find('[data-slot="sidebar-wrapper"]').element.style.getPropertyValue('--shell-top');

            wrapper = mountLayout();
            expect(shellTop()).toBe('3rem');
            wrapper.unmount();

            wrapper = mountLayout({ viewAs: AS_PERSON });
            expect(shellTop()).toBe('5.25rem');
            wrapper.unmount();

            // The changelog notice sits with the page now (Story 10.3), so it no longer adds to the bar.
            wrapper = mountLayout({ changelogOutdated: true });
            expect(shellTop()).toBe('3rem');
        });

        it('exits view-as from the banner with a DELETE', async () => {
            wrapper = mountLayout({ viewAs: AS_PERSON });

            await wrapper.find('[data-testid="view-as-exit"]').trigger('click');

            expect(mockRouter.delete).toHaveBeenCalledWith('/view-as', expect.objectContaining({ preserveScroll: true }));
            expect(wrapper.find('[data-testid="view-as-exit"]').attributes('disabled')).toBeDefined();
        });

        it('enables View as in the user menu, and adds Exit while a preview is on', async () => {
            wrapper = mountLayout({ viewAs: AS_UNIT });
            await openMenu(wrapper, 'user-menu');

            expect(inBody('[data-testid="view-as"]').getAttribute('aria-disabled')).toBeNull();

            inBody('[data-testid="view-as-menu-exit"]').dispatchEvent(new Event('click', { bubbles: true }));
            await flushPromises();

            expect(mockRouter.delete).toHaveBeenCalledWith('/view-as', expect.anything());
        });

        it('offers Act as in the user menu only to a leader with people below them (#432)', async () => {
            wrapper = mountLayout({ canActAs: true });
            await openMenu(wrapper, 'user-menu');

            expect(inBody('[data-testid="act-as"]').textContent).toContain('Act as');
        });

        it('hides Act as from everyone else', async () => {
            wrapper = mountLayout({ canActAs: false });
            await openMenu(wrapper, 'user-menu');

            expect(inBody('[data-testid="act-as"]')).toBeNull();
        });

        it('opens the picker from the account menu', async () => {
            vi.stubGlobal('fetch', vi.fn(() => new Promise(() => {})));
            try {
                wrapper = mountLayout();
                await openMenu(wrapper, 'user-menu');
                inBody('[data-testid="view-as"]').dispatchEvent(new Event('click', { bubbles: true }));
                await flushPromises();
                expect(inBody('[data-testid="view-as-picker"]')).not.toBeNull();
            } finally {
                vi.unstubAllGlobals();
            }
        });

        it('shows the viewed person on the account chip while viewing as', () => {
            wrapper = mountLayout({ profile: ENRICHED, viewAs: AS_PERSON });

            expect(wrapper.get('[data-testid="user-menu-name"]').text()).toBe('SGT Vasquez.R');
            expect(wrapper.get('[data-testid="user-menu"]').attributes('data-viewing')).toBe('true');
        });

        it('hides Admin-only navigation while an Admin previews a leader', () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Gryspeert.J', is_admin: true }, viewAs: AS_PERSON });

            expect(wrapper.find('[data-testid="nav-group-administration"]').exists()).toBe(false);
        });

        it('hides Administration even when the previewed person is an Admin too, as the preview is read only', () => {
            wrapper = mountLayout({ user: { id: 1, username: 'Gryspeert.J', is_admin: true }, viewAs: { ...AS_PERSON, admin: true } });

            expect(wrapper.find('[data-testid="nav-group-administration"]').exists()).toBe(false);
        });
    });

    describe('the shell, Story 10.5', () => {
        it('says in the account menu which scope the portal is drawn for, and why', async () => {
            const scopeOf = async (options) => {
                wrapper = mountLayout(options);
                await openMenu(wrapper, 'user-menu');
                const line = inBody('[data-testid="account-scope"]');
                const text = `${line.textContent.trim()}|${line.getAttribute('title')}`;
                wrapper.unmount();
                document.body.innerHTML = '';

                return text;
            };

            // One line in the menu's header (look and feel 0.11.0), the full sentence as its title.
            expect(await scopeOf({ user: { id: 1, username: 'Hale.S', is_admin: true } })).toMatch(/Sees .+ and below · Admin\|.+ and all units under it\. As an Admin/);
            expect(await scopeOf({ extra: { scopeTop: [{ id: 4, designation: '1/A/1-7', name: '1st Platoon' }] } })).toMatch(/Sees 1\/A\/1-7 and below · from your billets\|1\/A\/1-7 and all units under it\. From the billets you hold on the Cav roster/);
            expect(await scopeOf({ viewAs: AS_PERSON })).toMatch(/Sees .+ and below · preview\|.+As SGT Vasquez\.R sees it/);
        });

        it('links Help and release notes to the docs, or to the changelog while the docs are off', async () => {
            for (const [docs, href] of [[true, '/docs'], [false, '/changelog']]) {
                wrapper = mountLayout({ features: { docs } });
                await openMenu(wrapper, 'user-menu');
                expect(inBody('[data-testid="account-help"]').getAttribute('href')).toBe(href);
                wrapper.unmount();
                document.body.innerHTML = '';
            }
        });

        it('collapses the nav to icons from its foot, and says Expand once it is', async () => {
            wrapper = mountLayout();
            const button = () => wrapper.get('[data-testid="sidebar-collapse"]');

            expect(button().text()).toBe('Collapse');
            expect(button().attributes('aria-expanded')).toBe('true');
            await button().trigger('click');

            expect(button().text()).toBe('Expand');
            expect(button().attributes('aria-expanded')).toBe('false');
            expect(document.cookie).toContain('sidebar_state=false');
        });

        it('gives the act-as bar its height in the sticky top too, and both bars together', () => {
            const shellTop = () => wrapper.find('[data-slot="sidebar-wrapper"]').element.style.getPropertyValue('--shell-top');
            const acting = { kind: 'user', label: 'SGT Vasquez.R', admin: 'Gryspeert.J' };

            wrapper = mountLayout({ extra: { actingAs: acting } });
            expect(shellTop()).toBe('5.25rem');
            wrapper.unmount();
            wrapper = mountLayout({ viewAs: AS_PERSON, extra: { actingAs: acting } });
            expect(shellTop()).toBe('7.5rem');
        });

        it('shows the tutorial as a bar across the top, above the header, and leaves the page notice to the report due', () => {
            wrapper = mountLayout({
                extra: {
                    tutorialMode: { title: 'Run a roll call', steps: [{ id: 'a', title: 'Open it', done: false }] },
                    reportsDue: { due: '2026-10-10T23:59:00+00:00', reports: [{ kind: 'unit', label: '1/A/1-7', href: '/reports/4/2026-10-10' }] },
                },
            });

            const bar = wrapper.get('[data-testid="tutorial-banner"]');
            expect(bar.attributes('data-slot')).toBe('shell-bar');
            expect(bar.element.compareDocumentPosition(wrapper.get('[data-testid="global-header"]').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
            expect(wrapper.get('[data-slot="notice-stack"]').find('[data-testid="report-due-banner"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="tutorial-frame"]').exists()).toBe(true);
        });
    });

    describe('trooper search', () => {
        afterEach(() => {
            useTrooperSearch().searchOpen.value = false;
        });

        const pressSlash = (target = document.body) =>
            target.dispatchEvent(new KeyboardEvent('keydown', { key: '/', bubbles: true, cancelable: true }));

        it('opens from the header search, which advertises / and the ⌘K or Ctrl K chord', async () => {
            wrapper = mountLayout();
            const trigger = wrapper.find('header [data-testid="trooper-search-trigger"]');

            expect(trigger.attributes('aria-keyshortcuts')).toMatch(/^\/ (Meta|Control)\+K$/);
            expect(trigger.find('kbd').text()).toMatch(/⌘K|Ctrl K/);

            await trigger.trigger('click');
            await flushPromises();

            expect(inBody('[data-testid="trooper-search"]')).not.toBeNull();
        });

        it('leaves Ctrl K to a page that took it for its own search', async () => {
            wrapper = mountLayout();
            const claim = (event) => event.preventDefault();
            document.addEventListener('keydown', claim, { capture: true });
            try {
                document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true, cancelable: true }));
                await flushPromises();

                expect(inBody('[data-testid="trooper-search"]')).toBeNull();
            } finally {
                document.removeEventListener('keydown', claim, { capture: true });
            }
        });

        it('leaves Ctrl K to a docs page opened after the shell, which the persistent layout outlives', async () => {
            const { useDocsSearch, useDocsSearchShortcut } = await import('@/composables/useDocsSearch');
            wrapper = mountLayout();
            const docs = mount({ setup: () => useDocsSearchShortcut(), template: '<div />' });
            try {
                document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true, cancelable: true }));
                await flushPromises();

                expect(useDocsSearch().searchOpen.value).toBe(true);
                expect(inBody('[data-testid="trooper-search"]')).toBeNull();
            } finally {
                docs.unmount();
                useDocsSearch().searchOpen.value = false;
            }
        });

        it('opens on Ctrl K, even while typing in a field', async () => {
            wrapper = mountLayout();
            const field = document.createElement('input');
            document.body.appendChild(field);
            field.focus();

            field.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true }));
            await flushPromises();

            expect(inBody('[data-testid="trooper-search"]')).not.toBeNull();
        });

        it('opens on / from anywhere on the page', async () => {
            wrapper = mountLayout();

            pressSlash();
            await flushPromises();

            expect(useTrooperSearch().searchOpen.value).toBe(true);
            expect(inBody('[data-testid="trooper-search"]')).not.toBeNull();
        });

        it('leaves / alone while typing in a field', async () => {
            wrapper = mountLayout({ url: '/home' });
            const input = document.createElement('input');
            document.body.append(input);

            pressSlash(input);
            await flushPromises();

            expect(useTrooperSearch().searchOpen.value).toBe(false);
        });

        it('stops listening once the shell is gone', async () => {
            wrapper = mountLayout();
            wrapper.unmount();
            wrapper = null;

            pressSlash();
            await flushPromises();

            expect(useTrooperSearch().searchOpen.value).toBe(false);
        });
    });

    describe('a flashed notice', () => {
        beforeEach(() => mockToast.mockClear());

        it('shows it as a toast', () => {
            wrapper = mountLayout({ flash: { notice: 'A leave sync is already queued or running. Yours will run right after it.' } });

            expect(mockToast).toHaveBeenCalledWith('A leave sync is already queued or running. Yours will run right after it.');
        });

        it('shows the same notice again on the next response, and nothing when there is none', async () => {
            wrapper = mountLayout({ flash: { notice: 'Leave sync queued. Reload in a few minutes to see the result.' } });

            mockPage.props = { ...mockPage.props, flash: { notice: 'Leave sync queued. Reload in a few minutes to see the result.' } };
            await flushPromises();
            mockPage.props = { ...mockPage.props, flash: { notice: null } };
            await flushPromises();

            expect(mockToast).toHaveBeenCalledTimes(2);
        });
    });
});

// The shell's own notices (Story 10.3): the reports due today and the outdated changelog fold into one NoticeStack above the page.
describe('AppLayout notices', () => {
    let wrapper;

    afterEach(() => {
        wrapper?.unmount();
        mockRouter.post.mockClear();
    });

    const DUE = {
        due: '2026-10-10T23:59:00+00:00',
        reports: [
            { kind: 'unit', label: '1/A/1-7', href: '/reports/4/2026-10-03' },
            { kind: 'staff', label: null, href: '/staff-reports/9/2026-10-03' },
        ],
    };

    it('lists each report still owed, linked, with the 2359Z deadline, as a warning', async () => {
        wrapper = mountLayout();
        mockPage.props.reportsDue = DUE;
        await nextTick();

        const notice = wrapper.get('[data-testid="report-due-banner"]');
        const items = wrapper.findAll('[data-testid="report-due-item"]');

        expect(notice.attributes('role')).toBe('alert');
        expect(items).toHaveLength(2);
        expect(items[0].text()).toBe('Your 1/A/1-7 weekly report is due at 23 59Z today.');
        expect(items[0].get('a').attributes('href')).toBe('/reports/4/2026-10-03');
        expect(items[1].text()).toBe('Your staff report is due at 23 59Z today.');
        expect(items[1].get('a').attributes('href')).toBe('/staff-reports/9/2026-10-03');
    });

    it('shows no report notice when nothing is due', () => {
        wrapper = mountLayout();

        expect(wrapper.find('[data-testid="report-due-banner"]').exists()).toBe(false);
    });

    it('shows the outdated changelog as info with Add entry and Dismiss, and dismisses it for every editor', async () => {
        wrapper = mountLayout({ changelogOutdated: true });

        const notice = wrapper.get('[data-testid="changelog-outdated-banner"]');
        expect(notice.attributes('role')).toBe('status');
        expect(notice.text()).toContain('Changelog outdated');
        expect(notice.text()).toContain('A new version is live with no entry for it.');
        expect(wrapper.get('[data-testid="changelog-outdated-add"]').attributes('href')).toBe('/changelog?add=1');

        await wrapper.get('[data-testid="changelog-outdated-dismiss"]').trigger('click');
        expect(mockRouter.post).toHaveBeenCalledWith('/changelog/outdated/dismiss', {}, expect.objectContaining({ preserveScroll: true }));
    });

    it('folds the changelog under a due report, which is the more urgent', async () => {
        wrapper = mountLayout({ changelogOutdated: true });
        mockPage.props.reportsDue = DUE;
        await nextTick();

        expect(wrapper.find('[data-testid="report-due-banner"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="changelog-outdated-banner"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="notice-stack-more"]').text()).toBe('1 more');

        await wrapper.get('[data-testid="notice-stack-more"]').trigger('click');
        expect(wrapper.find('[data-testid="changelog-outdated-banner"]').exists()).toBe(true);
    });
});
