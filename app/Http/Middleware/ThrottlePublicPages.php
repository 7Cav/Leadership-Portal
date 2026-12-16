<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * The `public-pages` limit (AppServiceProvider) on the pages anyone may open without signing in: `/`, the login screen
 * and the security report link. A class of its own rather than `throttle:public-pages`, so bootstrap/app.php can put it
 * ahead of the session in the middleware priority list: a request over the limit is answered before a session is
 * started, so it costs no session write.
 */
class ThrottlePublicPages
{
    public const LIMITER = 'public-pages';

    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->throttle->handle($request, $next, self::LIMITER);
    }
}
