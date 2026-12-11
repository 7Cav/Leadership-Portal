// @vitest-environment node
import { describe, expect, it, vi } from 'vitest';
import { LaravelError, createLaravel } from '../src/laravel.js';
import { signatureHeaders, signingKey } from '../src/sign.js';

const key = signingKey('base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');

describe('createLaravel', () => {
    it('signs each call for its exact path and body, for the APP_URL host', async () => {
        const post = vi.fn(async () => ({ status: 200, text: '{"id":4}' }));
        const laravel = createLaravel({ baseUrl: 'http://127.0.0.1:8080', host: 'portal.7cav.us', key, post });

        await expect(laravel.line(4, 'ls', null)).resolves.toEqual({ id: 4 });

        const [url, headers, body] = post.mock.calls[0];
        expect(url).toBe('http://127.0.0.1:8080/console/internal/sessions/4/line');
        expect(body).toBe('{"line":"ls","keys":null}');
        expect(headers.Host).toBe('portal.7cav.us');
        expect(headers['X-Console-Signature']).toBe(signatureHeaders(key, 'POST', '/console/internal/sessions/4/line', body, headers['X-Console-Timestamp'])['X-Console-Signature']);
    });

    it.each([
        ['a refusal', { status: 409, text: '{"refused":true}' }, 409],
        ['an error page', { status: 500, text: '<html>Server Error</html>' }, 500],
        ['a redirect', { status: 302, text: '' }, 302],
    ])('fails a line on %s, so it never runs', async (_, answer, status) => {
        const laravel = createLaravel({ baseUrl: 'http://x', key, post: async () => answer });

        await expect(laravel.line(4, 'ls')).rejects.toMatchObject({ status });
        await expect(laravel.line(4, 'ls')).rejects.toBeInstanceOf(LaravelError);
    });

    it('fails a line Laravel could not be reached for', async () => {
        const laravel = createLaravel({ baseUrl: 'http://x', key, post: async () => Promise.reject(new Error('no answer within 5000 ms')) });

        await expect(laravel.line(4, 'ls')).rejects.toThrow(/could not be reached/);
    });
});
