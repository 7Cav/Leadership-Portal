// @vitest-environment node
import { describe, expect, it } from 'vitest';
import { signatureHeaders, signingKey } from '../src/sign.js';

// The same vector is checked on the Laravel side (tests/Feature/Console/ConsoleBridgeEndpointsTest.php), so the two
// sides cannot drift apart.
describe('sign', () => {
    it('derives the key from APP_KEY and signs time, method, path and body', () => {
        const key = signingKey('base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');

        expect(signatureHeaders(key, 'post', '/console/internal/claim', '{"session":1}', 1765000000)).toEqual({
            'X-Console-Timestamp': '1765000000',
            'X-Console-Signature': expect.stringMatching(/^[0-9a-f]{64}$/),
        });
        expect(signatureHeaders(key, 'POST', '/console/internal/claim', '{"session":1}', 1765000000)['X-Console-Signature']).toMatchInlineSnapshot(`"3c407e38f7eeffda90965d09c891cd4c2cab29a7597eb33bb06d552ff6ad2bec"`);
    });

    it('refuses to run without APP_KEY', () => {
        expect(() => signingKey('')).toThrow('APP_KEY is not set');
    });
});
