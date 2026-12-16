<?php

use App\Authorization\ActAs;
use App\Http\ErrorPage;
use App\Http\Middleware\ActAsUser;
use App\Http\Middleware\BlockedWhilePreviewing;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventCachingAuthenticatedResponses;
use App\Http\Middleware\ReadOnlyWhileViewingAs;
use App\Http\Middleware\RecordPageVisit;
use App\Http\Middleware\RunInTutorial;
use App\Http\Middleware\SetSecurityHeaders;
use App\Http\Middleware\ThrottlePublicPages;
use App\Http\Middleware\TrimStrings;
use App\Http\Middleware\TrustProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\TrimStrings as BaseTrimStrings;
use Illuminate\Http\Middleware\TrustProxies as BaseTrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global rather than `web`-only, and prepended so it is the outermost global middleware: the
        // responses the others produce (maintenance, a body too large, a CORS preflight) carry the
        // headers too (see the class docblock).
        $middleware->prepend(SetSecurityHeaders::class);

        // Behind a load balancer or reverse proxy `$request->ip()` is the proxy's address, which
        // would put every user in one sign-in throttle bucket and leave HSTS unable to see HTTPS.
        // The subclass reads `portal.trusted_proxies` per request: this callback runs before `.env`
        // and the config are loaded, so neither `env()` nor `config()` can be read here (see its
        // docblock).
        $middleware->replace(BaseTrustProxies::class, TrustProxies::class);

        // Also drops bidi controls and turns a value of only invisible characters into '', so `required` refuses it.
        $middleware->replace(BaseTrimStrings::class, TrimStrings::class);

        // Playwright supplies a short-lived, localhost-only cookie before the app starts.
        // Laravel cannot decrypt that externally generated value, so leave this one cookie
        // untouched for the guarded e2e sign-in route to compare with its per-run token.
        $middleware->encryptCookies(except: ['e2e_login_token']);

        // In production the app answers only for the APP_URL host. Otherwise redirects are built from whatever Host
        // the request carried, so `Host: evil.example` got `Location: http://evil.example/login`. An unknown host is
        // refused before routing. Other environments stay open (local tools, e2e on 127.0.0.1); the framework also
        // skips the check under local and testing.
        $middleware->trustHosts(at: function () {
            $host = parse_url((string) config('app.url'), PHP_URL_HOST);

            return app()->isProduction() && is_string($host) && $host !== '' ? ['^'.preg_quote($host).'$'] : [];
        }, subdomains: false);

        // Prepended, so it wraps the whole group: appended it would be the innermost pipe and
        // any response produced further out — a 419 CSRF rejection, Inertia's 409 version
        // bounce — would slip past uncached-unmarked. With APP_DEBUG on, that 419 is a debug
        // page rendering the session payload (Story 1.5).
        $middleware->web(prepend: [
            PreventCachingAuthenticatedResponses::class,
        ]);

        $middleware->web(append: [
            // The hands-on tutorial (App\Tutorial): runs the request on the person's own practice copy, every outbound
            // path faked. Moved by the priority list below to run right before route model binding.
            RunInTutorial::class,
            // Runs the request as the person an Admin is acting as (#379), before anything reads the user.
            ActAsUser::class,
            HandleInertiaRequests::class,
            // While view as or act as is on, a page the identity may not open renders as the shell with a blocked
            // state rather than an error page, so the banner stays. Inside HandleInertiaRequests, for its shared props.
            BlockedWhilePreviewing::class,
            // Refuses writes while a view-as preview is active (Story 1.13). Runs after routing,
            // so it can let the view-as exit and logout routes through by name.
            ReadOnlyWhileViewingAs::class,
            // Logs the page for the Admin-only activity log (#382). It records in terminate(), after the response,
            // and reads who acted as whom from the attributes ActAsUser set.
            RecordPageVisit::class,
        ]);

        // The tutorial must switch databases before route model binding reads a model, and after the session and the
        // signed-in user are known: right before SubstituteBindings, which the priority list puts after both.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: RunInTutorial::class);

        // The limit on the pages anyone may open without signing in runs before the session starts, so a request over
        // it is refused without a session write.
        $middleware->prependToPriorityList(before: StartSession::class, prepend: ThrottlePublicPages::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A background `fetch` (the rollcall autosave, the capture retry, the trooper Sheet) asks for
        // JSON, and must get its 401/403/419 as JSON rather than an HTML error page or a 302 to the
        // login screen it cannot follow. An Inertia visit also sends `X-Requested-With`, but wants
        // Inertia's own handling (a redirect it follows, an error page it renders), so it is left out.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || ($request->expectsJson() && ! $request->header('X-Inertia')),
        );

        // A refused request (a 403, or a scope check's 404) is never reported: the handler ignores HTTP exceptions
        // before any report callback runs. So it is logged here, on the way to rendering, after policy denials and
        // missing bound models have become 403/404. Only for a signed-in person on a named route, so a guest or a
        // missing asset stays quiet. Returning null leaves the response exactly as before (#1081).
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            $user = $request->attributes->get(ActAs::ADMIN_ATTRIBUTE) ?? $request->user();
            $route = $request->route()?->getName();

            if (in_array($e->getStatusCode(), [403, 404], true) && $user !== null && $route !== null) {
                Log::channel('security')->warning('Access refused', [
                    'status' => $e->getStatusCode(),
                    'user_id' => $user->getAuthIdentifier(),
                    'route' => $route,
                    'path' => $request->path(),
                    'ip' => $request->ip(),
                ]);
            }

            return null;
        });

        // A page opened directly that ends in an error shows the portal's own error page, not the framework's bare
        // one (ErrorPage says which). A server error's log line carries the reference the page shows.
        $exceptions->context(fn () => app()->bound('request') ? ['ref' => ErrorPage::reference(request())] : []);
        $exceptions->respond(fn (SymfonyResponse $response, Throwable $e, Request $request) => ErrorPage::handles($request, $response)
            ? ErrorPage::render($request, $response->getStatusCode())
            : $response);
    })->create();
