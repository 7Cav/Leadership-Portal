<?php

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The portal's own error page (13DEC26), for a page someone opens directly (a link, a bookmark, a reload) that ends in
 * one of {@see self::STATUSES}: the code, one plain sentence and a way back, in the portal's look, instead of the
 * framework's bare white page. It stands outside the app shell (resolveLayout), because a 404 for an unknown address
 * never reaches the session and so has no signed-in person to draw the shell for.
 *
 * Left as they are: a server error with debug mode on (the debug page), an Inertia visit (it already ends in a toast,
 * resources/js/lib/httpError.js), a request that wants JSON (background fetches), a write (its form shows the error),
 * and the public images, which answer with their status alone.
 */
final class ErrorPage
{
    /** The statuses that get the page. */
    public const STATUSES = [403, 404, 419, 429, 500, 503];

    /** The request attribute holding this request's error reference. */
    private const REFERENCE = 'portal.error_reference';

    public static function handles(Request $request, Response $response): bool
    {
        $status = $response->getStatusCode();

        return in_array($status, self::STATUSES, true)
            && ! ($status >= 500 && config('app.debug'))
            && $request->isMethodSafe()
            && ! $request->header('X-Inertia')
            && ! $request->expectsJson()
            && ! $request->is('api/*', 'rollcall-images/*', 'patches/*', 'up');
    }

    public static function render(Request $request, int $status): Response
    {
        $props = ['status' => $status];

        if ($status >= 500) {
            // Matches the log line for the same request ({@see self::reference()}), so S6 can find what went wrong.
            $props['reference'] = self::reference($request);
        }

        // The page reads nothing shared: a server error may have come from what the shared props read (the database,
        // the session), and the page stands outside the shell anyway. They are put back after, for a middleware further
        // out that draws its own page from this response (BlockedWhilePreviewing, while view as or act as is on).
        $shared = Inertia::getShared();
        Inertia::flushShared();

        try {
            return Inertia::render('Error', $props)->toResponse($request)->setStatusCode($status);
        } finally {
            Inertia::share($shared);
        }
    }

    /** A short reference for this request's error, the same each time it is asked for, logged with the exception. */
    public static function reference(Request $request): string
    {
        $ref = $request->attributes->get(self::REFERENCE);

        if (! is_string($ref)) {
            $ref = Str::upper(Str::random(8));
            $request->attributes->set(self::REFERENCE, $ref);
        }

        return $ref;
    }
}
