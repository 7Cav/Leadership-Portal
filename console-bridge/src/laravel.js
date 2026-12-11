import http from 'node:http';
import { signatureHeaders } from './sign.js';

// The bridge's calls into Laravel (#834), over the image's own nginx on 127.0.0.1. Laravel answers only for the
// APP_URL host in production, so each call names that host: node:http rather than fetch, which drops a Host header.
// Every call is signed (sign.js) and times out: the bridge never waits on Laravel for long, because a line waits for its
// audit entry before it runs.

const TIMEOUT_MS = 5000;

export class LaravelError extends Error {
    constructor(message, status = null, body = null) {
        super(message);
        this.status = status;
        this.body = body;
    }
}

/** One POST over node:http: resolves `{ status, text }`, rejects when the call cannot be made or times out. */
export function httpPost(url, headers, body) {
    return new Promise((resolve, reject) => {
        const request = http.request(url, { method: 'POST', headers: { ...headers, 'Content-Length': Buffer.byteLength(body) }, timeout: TIMEOUT_MS }, (response) => {
            let text = '';
            response.setEncoding('utf8');
            response.on('data', (chunk) => (text += chunk));
            response.on('end', () => resolve({ status: response.statusCode, text }));
            response.on('error', reject);
        });
        // A whole-call deadline: `timeout` alone only notices a silent socket, not an answer that trickles in forever.
        const deadline = setTimeout(() => request.destroy(new Error(`no answer within ${TIMEOUT_MS} ms`)), TIMEOUT_MS);
        request.on('timeout', () => request.destroy(new Error(`no answer within ${TIMEOUT_MS} ms`)));
        request.on('error', reject);
        request.on('close', () => clearTimeout(deadline));
        request.end(body);
    });
}

export function createLaravel({ baseUrl, host, key, post = httpPost }) {
    async function call(path, payload = {}) {
        const body = JSON.stringify(payload);
        let response;

        try {
            response = await post(`${baseUrl}${path}`, {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                ...(host ? { Host: host } : {}),
                ...signatureHeaders(key, 'POST', path, body),
            }, body);
        } catch (error) {
            throw new LaravelError(`Laravel could not be reached for ${path}: ${error.message}`);
        }

        let json = null;
        try {
            json = response.text ? JSON.parse(response.text) : null;
        } catch {
            // Not JSON: an error page. The status says enough.
        }

        if (response.status < 200 || response.status >= 300) throw new LaravelError(`Laravel answered ${response.status} for ${path}`, response.status, json);

        return json;
    }

    return {
        /** Trade the page's single-use token for the session it opens; refused unless Laravel says yes. */
        claim: (session, token) => call('/console/internal/claim', { session, token }),
        /** Record one line before it runs, with the keys typed for it when they differ. Resolves only once the audit entry is written. */
        line: (session, line, keys = null) => call(`/console/internal/sessions/${session}/line`, { line, keys }),
        /** Whether the session may go on: `{ ok: true }`, or `{ ok: false, ended }` once Laravel closed it. */
        alive: (session) => call(`/console/internal/sessions/${session}/alive`),
        /** Record how the session ended. Laravel keeps the first ending it hears of. */
        close: (session, ended) => call(`/console/internal/sessions/${session}/close`, { ended }),
    };
}
