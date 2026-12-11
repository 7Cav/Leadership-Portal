import { createHmac } from 'node:crypto';

// The bridge proves to Laravel that a call comes from it (#834). Both sides derive the same signing key from APP_KEY,
// which portal-app already holds, so the bridge needs no secret of its own; Laravel derives it the same way in
// App\Http\Middleware\VerifyConsoleBridge. A signature covers the time, the method, the path and the body, and Laravel
// refuses one more than 30 seconds old.

/** The signing key: HMAC-SHA256 of a fixed label under APP_KEY, as written in the environment (`base64:…` included). */
export function signingKey(appKey) {
    if (!appKey) throw new Error('APP_KEY is not set: the console bridge cannot sign its calls to Laravel.');

    return createHmac('sha256', appKey).update('portal-console-bridge').digest('hex');
}

/** The headers that sign one call. `timestamp` is in seconds. */
export function signatureHeaders(key, method, path, body, timestamp = Math.floor(Date.now() / 1000)) {
    const signature = createHmac('sha256', key).update(`${timestamp}\n${method.toUpperCase()}\n${path}\n${body}`).digest('hex');

    return { 'X-Console-Timestamp': String(timestamp), 'X-Console-Signature': signature };
}
