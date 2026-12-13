import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import Login from '../Login.vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({ ...(await importOriginal()), Head: { template: '<head></head>' } }));

// The sign-in card (Story 1.4; the picked Enterprise console card since Story 10.6). <Head> needs an Inertia app, so
// it is stubbed; everything else renders for real.
describe('Login page', () => {
    const factory = (props = {}) => mount(Login, { props });

    it('presents a single gold "Continue with 7Cav SSO" pointing at the redirect route (AC #1)', () => {
        const wrapper = factory();
        const sso = wrapper.findAll('a[href="/auth/redirect"]');

        expect(sso).toHaveLength(1);
        expect(sso[0].text()).toBe('Continue with 7Cav SSO');
        expect(sso[0].classes()).toContain('bg-primary');
        expect(wrapper.get('h1').text()).toBe('Sign in to Leadership Portal');
        // The lock note: where the button goes, and what the portal reads.
        expect(wrapper.text()).toContain('The portal reads only your forum identity, never your password.');
    });

    it('sets the panel off with a hairline border, never a shadow', () => {
        const panel = factory().get('[data-testid="sign-in-panel"]');

        expect(panel.classes()).toContain('border');
        expect(panel.classes().some((name) => name.startsWith('shadow'))).toBe(false);
    });

    it('shows no problem notice on a clean visit', () => {
        expect(factory().find('[data-testid="sign-in-error"]').exists()).toBe(false);
    });

    it('shows a failed sign-in as a critical notice with the reason and Try again (AC #5)', () => {
        const wrapper = factory({ error: 'Sign-in was cancelled.' });
        const notice = wrapper.get('[data-testid="sign-in-error"]');

        expect(notice.attributes('role')).toBe('alert');
        expect(notice.attributes('data-tone')).toBe('critical');
        expect(notice.text()).toContain('We couldn’t sign you in');
        expect(notice.text()).toContain('Sign-in was cancelled.');
        expect(notice.get('[data-testid="sign-in-retry"]').attributes('href')).toBe('/auth/redirect');
        // The main button stays beside it.
        expect(wrapper.get('[data-testid="sso-button"]').text()).toBe('Continue with 7Cav SSO');
    });

    it('keeps the trouble, recruitment, S6 ticket and bug report links under the card', () => {
        const links = factory().findAll('nav a').map((a) => a.attributes('href'));

        expect(links).toEqual(['https://7cav.us/help/', 'https://7cav.us/enlist', 'https://7cav.us/tickets/categories/31/create', '/.well-known/security.txt']);
    });
});
