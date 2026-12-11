<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets through only the developer console's own bridge (#834) to the internal endpoints it calls: a request signed
 * with a key both sides derive from APP_KEY (console-bridge/src/sign.js), over the time, method, path and body, no
 * more than 30 seconds old. The image's nginx also refuses these paths to anything but 127.0.0.1, so this is the second
 * lock, not the only one. A bad signature is a plain 404, and logged.
 */
class VerifyConsoleBridge
{
    public const MAX_AGE_SECONDS = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $timestamp = (string) $request->header('X-Console-Timestamp', '');
        $signature = (string) $request->header('X-Console-Signature', '');
        $key = self::key();

        $fresh = ctype_digit($timestamp) && abs(time() - (int) $timestamp) <= self::MAX_AGE_SECONDS;
        $expected = $key === null ? null : self::signature($key, $timestamp, $request->method(), '/'.ltrim($request->path(), '/'), $request->getContent());

        // The signature covers the path and body, not a query string, so a call carrying one is refused outright: the
        // bridge never sends one, and the input bag would merge it in.
        if (! $fresh || $expected === null || $request->getQueryString() !== null || ! hash_equals($expected, $signature)) {
            Log::warning('Console bridge call refused: missing, stale or wrong signature.', ['path' => $request->path(), 'ip' => $request->ip()]);

            abort(404);
        }

        return $next($request);
    }

    /** The signing key, as the bridge derives it: null when there is no APP_KEY to derive it from. */
    public static function key(): ?string
    {
        $appKey = (string) config('app.key');

        return $appKey === '' ? null : hash_hmac('sha256', 'portal-console-bridge', $appKey);
    }

    public static function signature(string $key, string $timestamp, string $method, string $path, string $body): string
    {
        return hash_hmac('sha256', "{$timestamp}\n".strtoupper($method)."\n{$path}\n{$body}", $key);
    }
}
