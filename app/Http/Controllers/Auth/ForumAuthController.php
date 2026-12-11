<?php

namespace App\Http\Controllers\Auth;

use App\Authorization\ActAs;
use App\Authorization\ServingSession;
use App\Commands\ActAs\StopActingAs;
use App\Commands\Auth\Admission;
use App\Commands\Auth\AdmitServingMember;
use App\Commands\Auth\BeginForumLogin;
use App\Commands\Auth\CavEnrichmentException;
use App\Commands\Auth\CompleteForumLogin;
use App\Commands\Auth\EnrichCavProfile;
use App\Commands\Auth\ForumLoginException;
use App\Commands\Auth\RecordSignIn;
use App\Commands\Console\CloseSignedOutConsoleSessions;
use App\Commands\ViewAs\ExitViewAs;
use App\Http\Controllers\Controller;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Orchestration only (AD-1): no business logic, no HTTP-out. External calls run
 * through the Commands (→ Forum seam); this controller just moves the browser and
 * owns the session/auth lifecycle.
 */
class ForumAuthController extends Controller
{
    /** The session key holding the single-use OAuth CSRF `state` nonce. */
    private const STATE_KEY = 'forum_oauth_state';

    /** The session key holding the address the sign-in was started from, for its audit entry. */
    private const VIA_KEY = 'forum_oauth_via';

    /** How much of the page someone was headed to goes into the audit entry. */
    private const HEADED_TO_LIMIT = 300;

    /**
     * The session key holding when this portal session last completed the 7cav.us sign-in (#834), ISO 8601. Opening a
     * developer console session needs one from the last 15 minutes.
     */
    public const SSO_CONFIRMED_KEY = 'sso_confirmed_at';

    /** The session key naming the user a console re-confirmation was started for: the same account must come back. */
    private const RECONFIRM_KEY = 'forum_oauth_reconfirm';

    /**
     * The key the developer console's tabs are filed under in this portal session (#834), so signing out closes them.
     * A random value kept in the session rather than the session id, which a 7cav.us re-confirmation regenerates: a tab
     * opened before one must still close when the person signs out after it. Set only at a 7cav.us sign-in (kept by a
     * re-confirmation), never while opening a tab: a request running beside that one (the Logs panel's poll) writes
     * the whole session back when it ends, and would drop a key added meanwhile.
     */
    public const CONSOLE_KEY = 'console_web_key';

    /** This portal session's console key; null for one signed in before the console existed, which must sign in again. */
    public static function consoleKey(Session $session): ?string
    {
        $key = $session->get(self::CONSOLE_KEY);

        return is_string($key) && $key !== '' ? $key : null;
    }

    /** The session key holding this login's Cav roster snapshot (Story 1.6). */
    private const CAV_PROFILE_KEY = 'cav_profile';

    /**
     * The session key holding why enrichment produced nothing, as the string value of the
     * Integration layer's failure-reason enum (no type reference here on purpose — the
     * controller must not depend on `Integration/`). `auth.profile === null` alone conflates "roster down", "holds no milpac", "no key
     * configured" and "session predates 1.6" — Story 1.7 needs to tell those apart to say
     * anything useful to the user.
     */
    private const CAV_UNAVAILABLE_KEY = 'cav_profile_unavailable';

    /**
     * Provenance label shown wherever the enriched values render (AD-20 rule 1). Names the
     * system that owns the facts, so a stale rank is never mistaken for a portal assertion.
     */
    private const CAV_PROFILE_SOURCE = 'Cav roster (api.7cav.us)';

    /**
     * The login screen. Surfaces any error flashed by a failed callback (AC #5).
     */
    public function show(Request $request): Response
    {
        return Inertia::render('Auth/Login', [
            'error' => $request->session()->get('error'),
        ]);
    }

    /**
     * Begin the flow: mint state, stash it in the session, and send the browser to
     * the forum authorize endpoint (AC #1).
     */
    public function redirect(Request $request, BeginForumLogin $command): RedirectResponse
    {
        $result = $command->handle();

        $request->session()->put(self::STATE_KEY, $result->state);
        $request->session()->put(self::VIA_KEY, $request->getSchemeAndHttpHost());

        return redirect()->away($result->authorizeUrl);
    }

    /**
     * Send someone already signed in through the 7cav.us sign-in again (#834), to confirm it is them before a developer
     * console session opens. The callback signs them in as usual, refuses a different forum account coming back, and
     * returns to the developer console.
     */
    public function reconfirm(Request $request, BeginForumLogin $command): RedirectResponse
    {
        $request->session()->put(self::RECONFIRM_KEY, $request->user()->getAuthIdentifier());
        $request->session()->put('url.intended', route('settings.console'));

        return $this->redirect($request, $command);
    }

    /**
     * Handle the OAuth2 callback (AC #2, #5). Reject a denied/errored consent or a
     * missing/mismatched `state` BEFORE any token work — no partial session is ever
     * created; failures redirect back to login with a clear message (never a 500).
     *
     * A good handshake is not enough on its own: any 7cav.us forum account completes one. The
     * session starts only for an Admin or a user linked to a serving trooper
     * ({@see AdmitServingMember}); everyone else goes back to the login screen with the reason.
     */
    public function callback(Request $request, CompleteForumLogin $command, EnrichCavProfile $enrich, AdmitServingMember $admit, ServingSession $serving, RecordSignIn $record): RedirectResponse
    {
        $expectedState = $request->session()->pull(self::STATE_KEY);
        // Where the sign-in started, for the audit entry: the callback's own address when the session lost it.
        $via = $request->session()->pull(self::VIA_KEY);
        $via = is_string($via) ? $via : $request->getSchemeAndHttpHost();
        // The page they were sent to sign in from, which `intended()` below still reads.
        $headedTo = $request->session()->get('url.intended');
        $headedTo = is_string($headedTo) ? mb_strimwidth($headedTo, 0, self::HEADED_TO_LIMIT, '...') : null;
        $providedState = $request->query('state');
        // Set when a signed-in user is confirming their sign-in for the developer console (#834).
        $reconfirmFor = $request->session()->pull(self::RECONFIRM_KEY);

        $stateOk = is_string($expectedState)
            && is_string($providedState)
            && hash_equals($expectedState, $providedState);

        // A cancelled consent is benign; a state mismatch (CSRF / expired session) and a
        // code-less, error-less callback (OAuth protocol violation) are not — log those
        // so they're observable, while all three share one generic user message (AC #5).
        if ($request->filled('error')) {
            return $this->backToLogin('Sign-in was cancelled or could not be verified. Try again.');
        }

        if (! $stateOk) {
            Log::warning('Forum OAuth callback rejected: state missing or mismatched (possible CSRF or expired session).');

            return $this->backToLogin('Sign-in was cancelled or could not be verified. Try again.');
        }

        // `filled()` is true for `?code[]=x`, which the string cast below would turn into a 500.
        if (! $request->filled('code') || ! is_string($request->query('code'))) {
            Log::warning('Forum OAuth callback rejected: no authorization code and no error parameter.');

            return $this->backToLogin('Sign-in was cancelled or could not be verified. Try again.');
        }

        try {
            $user = $command->handle((string) $request->query('code'));
        } catch (ForumLoginException $e) {
            // Generic message to the user; the cause chain (HTTP status / stage) is
            // reported so a wrong secret or a changed forum payload is debuggable.
            report($e);

            return $this->backToLogin('Could not complete sign-in with the 7Cav forum. Try again.');
        }

        // A console re-confirmation must bring back the account that started it, still signed in: anything else changes
        // nobody's session and opens no console.
        if ($reconfirmFor !== null && ($user->getKey() !== $reconfirmFor || Auth::id() !== $reconfirmFor)) {
            Log::warning('Console sign-in confirmation refused: a different 7cav.us account came back.', [
                'started_for' => $reconfirmFor,
                'came_back_as' => $user->getKey(),
            ]);

            return Auth::check()
                ? redirect()->route('settings.console')->with('error', 'That was a different 7cav.us account. Confirm with the account you are signed in with.')
                : $this->backToLogin('Sign-in was cancelled or could not be verified. Try again.');
        }

        // Enrich before deciding anything: it is what links (or re-confirms, or drops) the milpac id,
        // and what may confirm the trooper's roster live — both inputs to the admission check. The
        // portal identity row exists by now whatever the outcome; only the session is withheld.
        $cav = $this->enrichCavProfile($user, $enrich);

        $admission = $admit->handle($user, rosterUnavailable: $cav['roster_unavailable'], live: $cav['live']);

        if ($admission !== Admission::Admitted) {
            Log::log($admission === Admission::Unverifiable ? 'warning' : 'info', 'Sign-in refused: the forum identity is not a confirmed serving 7th Cavalry member.', [
                'user_id' => $user->getKey(),
                'forum_user_id' => $user->forum_user_id,
                'admission' => $admission->name,
            ]);

            $record->refused($user, $admission === Admission::Unverifiable
                ? 'Refused: the Cav roster could not be reached'
                : 'Refused: not linked to a serving 7Cav milpac', $via, $headedTo);

            return $this->backToLogin($admission === Admission::Unverifiable
                ? 'Could not reach the Cav roster to confirm your membership. Try again in a few minutes.'
                : 'Your forum account is not linked to a serving 7Cav milpac.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        $record->signedIn($user, $via, $headedTo);
        $request->session()->put(self::SSO_CONFIRMED_KEY, now()->toIso8601String());
        $request->session()->put(self::CONSOLE_KEY, self::consoleKey($request->session()) ?? Str::random(40));

        $this->attachCavProfile($request, $cav);

        // Admitted on Cav's live roster, which can be ahead of the cache: the session check reads the
        // cache, so it needs to know not to bounce a re-enlisted trooper before the next sync. An Admin got in on
        // the flag, whatever roster Cav named, so their note would keep a departed trooper in once the flag goes.
        if ($cav['live'] !== null && ! $user->is_admin) {
            $serving->admittedLive($user);
        }

        return redirect()->intended(route('home'));
    }

    /**
     * Resolve the trooper's Cav roster context (Story 1.6 AC #1), as the session-shaped snapshot
     * {@see attachCavProfile()} stores, or the reason there is none.
     *
     * Runs *before* `Auth::login()`: the admission check that follows reads the milpac link this
     * discovers and the roster Cav reports. It still cannot break the callback — every failure
     * becomes a reason, never an exception — and a failure on its own refuses nobody: a trooper
     * whose stored link the local roster cache confirms as serving signs in unenriched while Cav is
     * down (Story 1.7).
     *
     * The values are Cav's, not the portal's (AD-5), so they are stored with their source
     * and fetch time and never persisted as portal facts — whatever renders them can show
     * how fresh they are (AD-20, NFR7).
     *
     * Only genuine faults are reported. A forum member who holds no milpac is a normal,
     * expected population, and an ERROR with a stack trace on every one of their logins would
     * bury the case that matters — an actual outage — in noise operators learn to ignore.
     *
     * `unavailable` is the failure reason's string value (Story 1.7's input); `roster_unavailable`
     * is whether that failure says nothing about the user — anything but "holds no milpac"; `live`
     * is the profile Cav returned, for the admission check (deliberately untyped here: the
     * controller must not name an `Integration/` type).
     *
     * @return array{profile: ?array<string, mixed>, unavailable: ?string, roster_unavailable: bool, live: mixed}
     */
    private function enrichCavProfile(User $user, EnrichCavProfile $enrich): array
    {
        try {
            $profile = $enrich->handle($user);
        } catch (CavEnrichmentException $e) {
            if ($e->reason->isFault()) {
                report($e);
            } else {
                Log::info('Cav roster context unavailable at sign-in: the trooper holds no milpac.', [
                    'user_id' => $user->getKey(),
                    'forum_user_id' => $user->forum_user_id,
                ]);
            }

            return ['profile' => null, 'unavailable' => $e->reason->value, 'roster_unavailable' => $e->reason->isFault(), 'live' => null];
        } catch (Throwable $e) {
            // The one place in this codebase where a bare `Throwable` catch is the correct call.
            // Everything below promises that enrichment cannot break a login, but that promise
            // currently rests on four layers each being individually exhaustive — one new logging
            // handler, container binding or DB driver quirk on this path re-breaks it silently.
            // Roster context is optional and the admission check reads the local cache, so there is
            // no failure here worth trading a working login for. It proves nothing about the user,
            // so it counts as the roster being unavailable.
            report($e);

            return ['profile' => null, 'unavailable' => 'unexpected', 'roster_unavailable' => true, 'live' => null];
        }

        return [
            'profile' => [
                'rank_short' => $profile->rankShort,
                'rank_full' => $profile->rankFull,
                'billet' => $profile->billet,
                'mos' => $profile->mos,
                // The label, not the wire token: `ROSTER_TYPE_COMBAT` should never reach a view.
                'roster' => $profile->roster?->label(),
                'source' => self::CAV_PROFILE_SOURCE,
                'fetched_at' => $profile->fetchedAt->format(DateTimeInterface::ATOM),
            ],
            'unavailable' => null,
            'roster_unavailable' => false,
            // Handed to the admission check as is: Cav's live answer on which roster the trooper
            // stands, which outranks the cache when there is one. Never stored in the session.
            'live' => $profile,
        ];
    }

    /**
     * Attach the resolved roster context to the now-established session. Story 1.7 owns what the
     * *user* is told about a missing one; the reason is stashed alongside so that story is a view
     * change rather than a re-plumbing of this callback.
     *
     * @param  array{profile: ?array<string, mixed>, unavailable: ?string, roster_unavailable: bool, live: mixed}  $cav
     */
    private function attachCavProfile(Request $request, array $cav): void
    {
        // Clear first, so no path can leave a previous snapshot standing. `session()->regenerate()`
        // migrates the session id but carries its attributes across, so on a shared browser the
        // prior trooper's rank would otherwise survive into this login and render — stamped with a
        // source and fetch time that make it look authoritative.
        $request->session()->forget([self::CAV_PROFILE_KEY, self::CAV_UNAVAILABLE_KEY]);

        if ($cav['profile'] !== null) {
            $request->session()->put(self::CAV_PROFILE_KEY, $cav['profile']);
        } else {
            $request->session()->put(self::CAV_UNAVAILABLE_KEY, $cav['unavailable']);
        }
    }

    /**
     * End the session (Story 1.5 AC #1). Dropping the auth state is not enough on its own:
     * `invalidate()` flushes the payload and migrates the session id so the old one cannot
     * be replayed, and `regenerateToken()` rotates the CSRF token so a token captured
     * while signed in is worthless afterwards (NFR5, proposal §10.2). Order matters —
     * `Auth::logout()` first, so nothing writes the user back into the fresh session.
     *
     * `clearHistory()` is what actually satisfies AC #2 on this stack. Killing the session
     * and sending `no-store` govern what the *server* answers and what the *HTTP cache*
     * keeps — but pressing "back" in an Inertia SPA fires `popstate`, and the client
     * re-renders the stored page object without issuing a request at all. Clearing the
     * history discards the key those stored pages were encrypted with, so they can no longer
     * be decrypted and "back" has to hit the server, which bounces to login. That only holds
     * because `history.encrypt` is on in config/inertia.php: with it off there is no key to
     * discard and the plaintext pages repaint. It runs last because the flag lives in the
     * new session.
     *
     * A view-as preview still on is recorded as stopped first (AD-16), while the user is still known, and the sign-out
     * itself last, as the real user's. Developer console tabs opened in this session close before anything else.
     */
    public function logout(Request $request, ExitViewAs $exitViewAs, StopActingAs $stopActingAs, RecordSignIn $record, CloseSignedOutConsoleSessions $closeConsole): RedirectResponse
    {
        // The developer console tabs opened in this session end with it (#834), those opened before a re-confirmation
        // too; their bridge kills the shells within one check.
        $consoleKey = self::consoleKey($request->session());
        if ($consoleKey !== null) {
            $closeConsole->handle($consoleKey);
        }

        // Acting as someone (#379) ends with the session, recorded as stopped like any other stop.
        $admin = $request->attributes->get(ActAs::ADMIN_ATTRIBUTE);
        if ($admin !== null) {
            $stopActingAs->handle($admin);
        }

        if ($request->user() !== null) {
            $exitViewAs->handle($request->user());
        }

        $signedIn = $admin ?? $request->user();
        if ($signedIn !== null) {
            $record->signedOut($signedIn);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Inertia::clearHistory();

        return redirect()->route('login');
    }

    private function backToLogin(string $message): RedirectResponse
    {
        return redirect()->route('login')->with('error', $message);
    }
}
