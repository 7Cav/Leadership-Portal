import { afterEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import TrooperContactLinks from '../TrooperContactLinks.vue';
import { useDiscordTarget } from '@/composables/useDiscordTarget';

let forum = { baseUrl: 'https://7cav.us' };
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    usePage: () => ({ props: { forum } }),
}));

// The dropdown's parts drawn plainly, so the "Open Discord in" choices are in the DOM and a click selects one.
const stubs = {
    DropdownMenu: { template: '<div><slot /></div>' },
    DropdownMenuTrigger: { template: '<button type="button" v-bind="$attrs"><slot /></button>', inheritAttrs: false },
    DropdownMenuContent: { template: '<div><slot /></div>' },
    DropdownMenuLabel: { template: '<div><slot /></div>' },
    DropdownMenuItem: { emits: ['select'], template: '<button type="button" @click="$emit(\'select\')"><slot /></button>' },
};

const trooper = (over = {}) => ({ milpacUrl: 'https://7cav.us/rosters/profile/4012/', pmTo: 'Ruiz.B', discordId: '100000000000000001', ...over });
const links = (props = {}) => mount(TrooperContactLinks, { props: { trooper: trooper(), name: 'Ruiz.B', ...props }, global: { stubs } });

afterEach(() => {
    forum = { baseUrl: 'https://7cav.us' };
    useDiscordTarget().setTarget(null);
    vi.restoreAllMocks();
});

describe('TrooperContactLinks', () => {
    it('links the milpac and a forum PM in a new tab, each named for the trooper', () => {
        const wrapper = links();
        const milpac = wrapper.get('[data-testid="contact-milpac"]');
        const pm = wrapper.get('[data-testid="contact-pm"]');

        expect(milpac.attributes()).toMatchObject({ href: 'https://7cav.us/rosters/profile/4012/', target: '_blank', rel: 'noopener noreferrer' });
        expect(milpac.text()).toBe("Ruiz.B's milpac on 7cav.us (opens in a new tab)");
        expect(pm.attributes()).toMatchObject({ href: 'https://7cav.us/conversations/add?to=Ruiz.B', target: '_blank' });
        expect(pm.text()).toBe('Send Ruiz.B a forum PM (opens in a new tab)');
    });

    it('opens Discord in the browser in a new tab once that is the choice', () => {
        useDiscordTarget().setTarget('browser');
        const discord = links().get('[data-testid="contact-discord"]');

        expect(discord.attributes()).toMatchObject({ href: 'https://discord.com/users/100000000000000001', target: '_blank' });
        expect(discord.text()).toBe('Ruiz.B on Discord (opens in a new tab)');
    });

    it('opens Discord in the app in this window, leaving no empty tab, once that is the choice', () => {
        useDiscordTarget().setTarget('app');
        const discord = links().get('[data-testid="contact-discord"]');

        expect(discord.attributes('href')).toBe('discord://-/users/100000000000000001');
        expect(discord.attributes('target')).toBeUndefined();
        expect(discord.text()).toBe('Ruiz.B on Discord (opens the Discord app)');
    });

    it('asks where Discord opens before a choice is made, then remembers the answer and opens the link', async () => {
        const open = vi.spyOn(window, 'open').mockImplementation(() => null);
        const wrapper = links();

        expect(wrapper.find('[data-testid="contact-discord"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="contact-discord-ask"]').attributes('aria-label')).toBe('Ruiz.B on Discord: choose where Discord opens');

        await wrapper.get('[data-testid="contact-discord-browser"]').trigger('click');

        expect(open).toHaveBeenCalledWith('https://discord.com/users/100000000000000001', '_blank', 'noopener,noreferrer');
        expect(useDiscordTarget().target.value).toBe('browser');
        expect(wrapper.get('[data-testid="contact-discord"]').attributes('href')).toBe('https://discord.com/users/100000000000000001');
    });

    it('opens the app in this window when that is the answer to the ask, never a new tab', async () => {
        const open = vi.spyOn(window, 'open').mockImplementation(() => null);
        const assign = vi.fn();
        vi.spyOn(window, 'location', 'get').mockReturnValue({ ...window.location, assign });
        const wrapper = links();

        await wrapper.get('[data-testid="contact-discord-app"]').trigger('click');

        expect(assign).toHaveBeenCalledWith('discord://-/users/100000000000000001');
        expect(open).not.toHaveBeenCalled();
        expect(useDiscordTarget().target.value).toBe('app');
    });

    it('draws no milpac link for an address that is not https', () => {
        for (const milpacUrl of ['javascript:alert(1)', 'http://7cav.us/rosters/profile/1/', '', null]) {
            expect(links({ trooper: trooper({ milpacUrl }) }).find('[data-testid="contact-milpac"]').exists()).toBe(false);
        }
    });

    it('shows no PM without a forum account, or without a forum address', () => {
        expect(links({ trooper: trooper({ pmTo: null }) }).find('[data-testid="contact-pm"]').exists()).toBe(false);

        forum = {};
        expect(links().find('[data-testid="contact-pm"]').exists()).toBe(false);
    });

    it('shows no Discord without a usable Discord id', () => {
        for (const discordId of [null, '', '12345']) {
            const wrapper = links({ trooper: trooper({ discordId }) });
            expect(wrapper.find('[data-testid="contact-discord"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="contact-discord-ask"]').exists()).toBe(false);
        }
    });

    it('always shows the milpac, and leaves it out where the page already links it', () => {
        const bare = links({ trooper: trooper({ pmTo: null, discordId: null }) });
        expect(bare.findAll('a').map((a) => a.attributes('data-testid'))).toEqual(['contact-milpac']);

        expect(links({ milpac: false }).find('[data-testid="contact-milpac"]').exists()).toBe(false);
    });

    it('draws nothing when there is nothing to link to', () => {
        expect(links({ milpac: false, trooper: trooper({ pmTo: null, discordId: null }) }).find('[data-testid="contact-links"]').exists()).toBe(false);
    });
});
