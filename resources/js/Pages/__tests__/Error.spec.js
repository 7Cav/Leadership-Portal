import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import ErrorPage from '../Error.vue';

// `<Head>` needs a real Inertia app instance; this unit test does not stand one up.
vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const actual = await importOriginal();

    return { ...actual, Head: { template: '<head></head>' } };
});

describe('Error', () => {
    it.each([
        [403, 'You do not have access to this page'],
        [404, 'This page does not exist'],
        [419, 'Your session expired'],
        [429, 'Too many requests'],
        [500, 'Something went wrong'],
        [503, 'The portal is being updated'],
    ])('names a %s in one plain line, with the code above it and Home below', (status, title) => {
        const page = mount(ErrorPage, { props: { status } });

        expect(page.get('[data-testid="error-status"]').text()).toBe(`Error ${status}`);
        expect(page.get('[data-testid="error-title"]').text()).toBe(title);
        expect(page.get('[data-testid="error-home"]').attributes('href')).toBe('/home');
    });

    it('gives a server error the reference S6 can find in the log, with the ticket link', () => {
        const page = mount(ErrorPage, { props: { status: 500, reference: 'K7Q2M9XA' } });

        const line = page.get('[data-testid="error-reference"]');
        expect(line.text()).toContain('K7Q2M9XA');
        expect(line.get('a').text()).toBe('Open a ticket for S6');
        expect(line.get('a').attributes('href')).toBe('https://7cav.us/tickets/categories/31/create');
    });

    it('shows no reference line without one', () => {
        expect(mount(ErrorPage, { props: { status: 404 } }).find('[data-testid="error-reference"]').exists()).toBe(false);
    });
});
