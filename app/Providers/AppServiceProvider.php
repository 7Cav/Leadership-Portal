<?php

namespace App\Providers;

use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\TelemetryCredentials;
use App\Commands\Discord\CopyNotificationToDiscord;
use App\Integration\BattleMetrics\BattleMetricsApi;
use App\Integration\Cav\CavApi;
use App\Integration\Cavbot\CavbotApi;
use App\Integration\Crcon\CrconApi;
use App\Integration\Dragnet\DragnetApi;
use App\Integration\Forum\ForumApi;
use App\Integration\GoogleDrive\GoogleDriveApi;
use App\Integration\GoogleSheets\GoogleSheetsApi;
use App\Integration\GoogleSheets\SheetsClient;
use App\Integration\MasterReportSheet\MasterReportSheetApi;
use App\Integration\Nightwatch\NightwatchApi;
use App\Integration\Steam\SteamApi;
use App\Kpi\EchelonReportKpiSource;
use App\Kpi\FirstWeek;
use App\Kpi\ReportKpiSource;
use App\Models\TelemetryInterface;
use App\Repositories\GameServerRepository;
use App\Tutorial\TutorialSandbox;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use Inertia\Directive;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The hands-on tutorial's isolation layer: one per process, so the request's own middleware and the
        // terminating callback below see the same state.
        $this->app->singleton(TutorialSandbox::class);
        $this->app->terminating(fn () => $this->app->make(TutorialSandbox::class)->leave());
        // The first week the portal was in use, read once per request (or job) however many pages and props ask.
        $this->app->scoped(FirstWeek::class);
        $this->separateSessionAndCacheConnection();

        // The Forum OAuth2 seam (AD-3). Config carries the client secret from env only
        // (AD-23); binding it here keeps that read in the composition root.
        $this->app->singleton(ForumApi::class, fn () => new ForumApi(config('services.sevencav')));

        // The Cav roster seam (AD-3). Same reasoning: the bearer key is read from config
        // (env only, AD-23) here in the composition root, not inside the seam.
        $this->app->singleton(CavApi::class, fn () => new CavApi(config('services.cav')));

        // The CRCON presence seam (AD-3, Story 7.3). Key and URL come from config (env only, AD-23).
        $this->app->singleton(CavbotApi::class, fn () => new CavbotApi(config('services.cavbot')));
        $this->app->singleton(CrconApi::class, fn () => new CrconApi(config('services.crcon')));

        // The BattleMetrics presence seam (AD-3, Story 7.4). Key and server id come from config (env only, AD-23).
        $this->app->singleton(BattleMetricsApi::class, fn () => new BattleMetricsApi(config('services.battlemetrics')));

        // The Steam ID check on save (AD-3, #174). The key comes from config (env only, AD-23).
        $this->app->singleton(SteamApi::class, fn () => new SteamApi(config('services.steam')));

        // Whether each telemetry interface has its credentials set in env (AD-23, #389), without handing them out.
        $this->app->singleton(TelemetryCredentials::class, fn () => new TelemetryCredentials([
            TelemetryInterface::Crcon->value => config('services.crcon'),
            TelemetryInterface::BattleMetrics->value => config('services.battlemetrics'),
            TelemetryInterface::Nightwatch->value => config('services.nightwatch'),
            TelemetryInterface::Dragnet->value => config('services.dragnet'),
        ]));

        // Which servers a practice capture reads (Story 7.5, #388, #389): a game's selected training servers, each by
        // its own interface, or, with none selected, the legacy env server of the interface an Admin picked for the
        // game (CRCON with BattleMetrics as fallback, BattleMetrics, Nightwatch). A new source (7.11) is a new
        // interface case and an entry in CaptureSources::default().
        $this->app->singleton(CaptureSources::class, fn ($app) => CaptureSources::default(
            $app->make(CrconApi::class),
            $app->make(BattleMetricsApi::class),
            config('services.crcon'),
            config('services.battlemetrics'),
            $app->make(NightwatchApi::class),
            config('services.nightwatch'),
            $app->make(GameServerRepository::class),
            $app->make(TelemetryCredentials::class),
            $app->make(DragnetApi::class),
        ));

        // The DCS Dragnet presence seam (AD-3, #155). Key and URL come from config (env only, AD-23).
        $this->app->singleton(DragnetApi::class, fn () => new DragnetApi(config('services.dragnet')));

        // The Nightwatch WARDOGS presence seam (AD-3, Story 7.10). Key and server ids come from config (env only, AD-23).
        $this->app->singleton(NightwatchApi::class, fn () => new NightwatchApi(config('services.nightwatch')));

        // The Google service account seam (AD-3) the Sheets push below signs in through. Its email and key come from
        // config (env only, AD-23).
        $this->app->singleton(GoogleDriveApi::class, fn () => new GoogleDriveApi(config('services.google_drive')));

        // The reports Google Sheet the weekly staff reports are copied to, signed in as the same service account. The
        // spreadsheet id and tab names come from config (env only, AD-23).
        $this->app->singleton(SheetsClient::class, fn ($app) => new GoogleSheetsApi($app->make(GoogleDriveApi::class), config('services.google_sheets')));

        // S6 HQ's endpoint for the Master report sheet (#185): every sent staff report and section report is posted to it.
        // The URL and API key come from config (env only, AD-23).
        $this->app->singleton(MasterReportSheetApi::class, fn () => new MasterReportSheetApi(config('services.master_report_sheet')));

        // Repository contracts (AD-2), each with exactly one implementation registered today,
        // bound by convention — see RepositoryServiceBinder.
        (new RepositoryServiceBinder)->bind($this->app);

        // Where a weekly report's KPIs come from, by echelon (5.6/5.7): a section's live KPIs, or
        // a non-leaf unit's roll-up of its children's sent snapshots.
        $this->app->bind(ReportKpiSource::class, EchelonReportKpiSource::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ORM hygiene (spine: Consistency Conventions; seeds AD-2). A query escaping a
        // Repository via lazy-loading throws loudly in dev/CI — and never ships a silent
        // N+1. Environment-gated: ON everywhere except production.
        Model::preventLazyLoading(! $this->app->isProduction());

        // A new notification in someone's bell also goes to their Discord when they asked for that (Epic 9, 9.4).
        Event::listen(NotificationSent::class, CopyNotificationToDiscord::class);

        // inertia-laravel prints the page object into <script type="application/json"> with a bare json_encode,
        // which leaves `<` as is. A prop holding `<!--<script` (a captured player name, a forum username) then
        // keeps the real </script> from closing the tag and the page never mounts on a full load. Re-register
        // @inertia with `<`, `>` and `&` written as <, > and &; JSON.parse reads them back unchanged.
        // Registered after resolving, like the package's own, so this one runs last and wins.
        $this->callAfterResolving('blade.compiler', function (BladeCompiler $blade) {
            $blade->directive('inertia', fn ($expression = '') => self::compileInertiaRoot((string) $expression));
        });

        // Sign-in throttle. Both halves of the OAuth handshake are reachable without a session:
        // `auth.redirect` mints and stores a state nonce per hit, and the callback spends a
        // forum token exchange per hit, so unthrottled either one lets a single client hammer
        // the session store and 7cav.us. Ten a minute per IP, counted separately for each
        // route so one real sign-in (one hit on each) costs one slot of each budget, which
        // leaves room for a handful of troopers signing in from behind one NAT.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)
            ->by($request->ip().'|'.$request->route()?->getName())
            // Both routes are browser navigations: a throttled user goes back to the login screen
            // with the same flash as every other sign-in failure, not the framework's bare 429.
            ->response(fn () => redirect()->route('login')
                ->with('error', 'Too many sign-in attempts. Try again in a minute.')));

        // Manual roster sync (Story 2.4). SyncRosterJob is unique, so extra clicks never queue
        // a second sync; this caps how often an Admin can even ask, per Admin. The org-structure import shares the
        // bucket: it reads the Cav position groups on the request, so it is a Cav fetch on the same terms.
        RateLimiter::for('roster-sync', fn (Request $request) => Limit::perMinute(5)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // The act as picker's list (#379): building it costs several queries for every billet holder below the leader,
        // so a regiment commander's list is a heavy read. The picker loads it once each time it opens, so 20 a minute per
        // user is out of reach by hand.
        RateLimiter::for('act-as-options', fn (Request $request) => Limit::perMinute(20)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // The sidebar's unit switcher (#426): its list is read each time the menu opens, and an Admin's is the whole
        // regiment, so 30 a minute per user is far above what opening it by hand reaches.
        RateLimiter::for('scope-units', fn (Request $request) => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // The shell's trooper search: the client waits for a pause in typing, so a person searching stays far below this.
        // CSV exports (roster, readiness matrix, roll-up): each builds a whole page's table, so a user gets a few a minute.
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(10)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('trooper-search', fn (Request $request) => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Every audited write without a bucket of its own below (#453): rollcall fireteams, unmatched players, confirming
        // and marking posted, guests, the platoon topic, training plans, game identities, templates, view as and act as,
        // and the Admin settings writes. Each request writes an audit row, so one account
        // looping them could flood the log. One bucket per user across all of them; a leader working through a rollcall
        // or an Admin through the settings stays far below this. AuditedWriteThrottleTest fails on a write route
        // without a throttle.
        RateLimiter::for('audited-writes', fn (Request $request) => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // The rollcall's mark autosave (3.8), sized so marking a whole section quickly never reaches it. The screen
        // debounces 700 ms and sends one batch at a time, so even a mark every 0.7 s is under 90 requests a minute, and a
        // section of 15 troopers with a practice mark and a signature each is at most 30. 240 leaves room for the
        // leave and moved-trooper resends on top. The screen reads `message` and keeps every change on a refusal.
        RateLimiter::for('rollcall-marks', fn (Request $request) => Limit::perMinute(240)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(
                ['message' => 'Too many saves in a minute. Your changes are kept; retry in a moment.'], 429, $headers,
            )));

        // The weekly report's draft autosave (5.5): debounced 800 ms after the last edit, so a leader typing with short
        // pauses sends well under 75 a minute. Its own bucket, so writing a long report never spends the shared one.
        RateLimiter::for('report-drafts', fn (Request $request) => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Sending a weekly report (5.5) freezes it, so a leader sends a handful a week. 10 a minute per user covers a
        // platoon leader sending several sections' reports back to back.
        RateLimiter::for('report-sends', fn (Request $request) => Limit::perMinute(10)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Fetching the game servers (#389) asks every telemetry interface over HTTP on the request, so it is capped
        // per Admin like the manual syncs.
        RateLimiter::for('server-fetch', fn (Request $request) => Limit::perMinute(5)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // "Fill in from game server" on Game identities asks the game's CRCON servers on the request, one player at a
        // time, so it is capped per user: 20 a minute is far above filling in identities by hand.
        RateLimiter::for('platform-lookup', fn (Request $request) => Limit::perMinute(20)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // "Find missing IDs" on Game identities (#1002) queues a run that reads every training server over weeks, so
        // it is capped per user: a few an hour is plenty, since the run takes minutes and the result waits on the page.
        RateLimiter::for('game-identity-auto-link', fn (Request $request) => Limit::perHour(4)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Manual leave sync (Story 4.2), on the same terms. SyncLoasJob is unique too, but a full
        // run reads a year of forum threads, so asking for one is capped the same way, per Admin.
        RateLimiter::for('loa-sync', fn (Request $request) => Limit::perMinute(5)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Echelon sync requests, per user. This runs before the controller's leader check, so it is per user only: a
        // shared bucket here would let members who may not sync spend it and lock every leader out. What bounds the
        // Cav calls is the controller's per-unit cooldown, which only accepted requests reach.
        RateLimiter::for('unit-roster-sync', fn (Request $request) => Limit::perMinute(3)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Rollcall "Try again" (Story 7.9). The handler already allows one request per practice a
        // minute; this caps how many practices one leader can queue captures for, since every run
        // spends calls on an external game-server API.
        // The roll call result images the forum embeds (#641): public, so keyed by address. The forum's image cache
        // and each reader's browser fetch them, so the bucket is generous; every response also carries an ETag.
        RateLimiter::for('rollcall-images', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        // The public unit patches (#757): a page of forum posts or a wiki table shows many at once, cached for an hour.
        RateLimiter::for('unit-patches', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));

        // What the wiki shows from the portal (#888): a wiki page shows several guidons and an order of battle at once,
        // and each answer is cached, so the bucket is as generous as the patches'.
        RateLimiter::for('wiki-feed', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));

        // Patch uploads (#757): each one is decoded and redrawn, and a unit changes its patch rarely, so one a minute per
        // person (07DEC26).
        RateLimiter::for('patch-uploads', fn (Request $request) => Limit::perMinute(1)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // The pages anyone may open without signing in (`/`, the login screen, the security report link), keyed by
        // address like the sign-in handshake next to them. A person opens each a few times a visit. Applied by
        // ThrottlePublicPages, which runs before the session starts.
        RateLimiter::for('public-pages', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        // Starting the tutorial, or starting it over, builds a fresh practice copy each time, so the two share a small
        // bucket of their own per person rather than the general one.
        RateLimiter::for('tutorial-starts', fn (Request $request) => Limit::perMinute(6)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('practice-capture', fn (Request $request) => Limit::perMinute(10)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            // The screen posts in the background and reads `message`; the framework's 429 would be
            // an HTML page here, since this app renders JSON errors only on api/*.
            ->response(fn (Request $request, array $headers) => response()->json(
                ['message' => 'Too many capture requests. Try again in a minute.'], 429, $headers,
            )));
    }

    /**
     * The package's @inertia output with the page JSON escaped for a script element. Fails loudly if a
     * package upgrade changes that output, so the escaping can't silently fall off.
     */
    private static function compileInertiaRoot(string $expression): string
    {
        $compiled = str_replace(
            'json_encode($page)',
            'json_encode($page, JSON_HEX_TAG | JSON_HEX_AMP)',
            Directive::compile($expression),
            $count,
        );

        if ($count !== 1) {
            throw new LogicException('inertia-laravel changed its @inertia output; re-check the page JSON escaping in AppServiceProvider.');
        }

        return $compiled;
    }

    /**
     * The session and the database cache keep their own connection to the portal's database (`portal_state`), a copy of
     * the default one. In the tutorial the default connection is the practice copy and the real one is guarded (any
     * query on it throws), while the session must still be saved: only the session and the cache use this one. Left
     * alone when either names a connection of its own, and for an in-memory database, which a second connection would
     * not share.
     */
    private function separateSessionAndCacheConnection(): void
    {
        $default = (string) config('database.default');
        $connection = config("database.connections.{$default}");

        if (! is_array($connection) || ($connection['database'] ?? null) === ':memory:') {
            return;
        }

        config(['database.connections.portal_state' => $connection]);

        if (config('session.driver') === 'database' && config('session.connection') === null) {
            config(['session.connection' => 'portal_state']);
        }
        if (config('cache.stores.database.connection') === null) {
            config(['cache.stores.database.connection' => 'portal_state']);
        }
        if (config('cache.stores.database.lock_connection') === null) {
            config(['cache.stores.database.lock_connection' => 'portal_state']);
        }
    }
}
