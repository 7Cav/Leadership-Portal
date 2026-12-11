<?php

namespace App\Http\Controllers\Settings;

use App\Authorization\ActAs;
use App\Authorization\ConsoleAccess;
use App\Commands\Console\CloseConsoleSession;
use App\Commands\Console\ConsoleRefused;
use App\Commands\Console\OpenConsoleSession;
use App\Http\Controllers\Auth\ForumAuthController;
use App\Http\Controllers\Controller;
use App\Models\ConsoleSession;
use App\Models\ConsoleSessionEnd;
use App\Models\User;
use App\Repositories\ConsoleSessionRepository;
use App\Support\Logs\LogFeed;
use App\Tutorial\TutorialSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Developer › Console (#834): a real `sh` in portal-app, for the people granted console access from the host
 * shell. Anyone else gets a 404, as does a granted Admin acting as someone, previewing, or in the tutorial. The page
 * opens a session (a reason, and a 7cav.us sign-in from the last 15 minutes, or the round trip to get one), then talks
 * to the PTY bridge over `/console/ws` with the single-use token it was handed. The controller only authorises and
 * hands over: opening, closing and the audit entries are Commands, and the shell is the bridge's.
 */
class DeveloperConsoleController extends Controller
{
    private const PENDING_REASON_KEY = 'console_pending_reason';

    public function __construct(
        private readonly ConsoleAccess $access,
        private readonly ConsoleSessionRepository $sessions,
        private readonly TutorialSession $tutorial,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->gate($request);
        $signedInAt = $this->signedInAt($request);
        $now = CarbonImmutable::now();
        // Back from the 7cav.us round trip: the reason they typed before it, to open the session with straight away.
        $pending = $request->session()->pull(self::PENDING_REASON_KEY);

        return Inertia::render('Settings/DeveloperConsole', [
            'signIn' => [
                'at' => $signedInAt?->toIso8601String(),
                'fresh' => OpenConsoleSession::fresh($signedInAt, $now),
                'freshMinutes' => OpenConsoleSession::SIGN_IN_FRESH_MINUTES,
            ],
            'resume' => is_string($pending) && OpenConsoleSession::fresh($signedInAt, $now) ? $pending : null,
            'error' => $request->session()->get('error'),
            'recent' => $this->sessions->recentFor($user, 5)->map(fn (ConsoleSession $session) => [
                'id' => $session->id,
                'reason' => $session->reason,
                'openedAt' => $session->created_at->toIso8601String(),
                'lasted' => $session->closed_at !== null ? CloseConsoleSession::lasted($session->created_at, $session->closed_at) : null,
            ])->values(),
            'limits' => [
                'idleMinutes' => 30,
                'warnMinutes' => 2,
                'limitHours' => OpenConsoleSession::LIMIT_HOURS,
            ],
        ]);
    }

    /** Open a tab: its session id and single-use token, or 409 when the 7cav.us sign-in must be confirmed first. */
    public function open(Request $request, OpenConsoleSession $open): JsonResponse
    {
        $user = $this->gate($request);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
            'tab' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        // A portal session signed in before the console existed has no key to file the tab under, so sign-out could not
        // find it: such a session confirms on 7cav.us first, which sets one.
        $consoleKey = ForumAuthController::consoleKey($request->session());
        if ($consoleKey === null) {
            return response()->json(['refused' => ConsoleRefused::SIGN_IN_STALE, 'message' => 'Confirm your 7cav.us sign-in to open a console session.'], 409);
        }

        try {
            $opened = $open->handle(
                $user,
                $data['reason'],
                (int) $data['tab'],
                $request->ip(),
                $request->userAgent(),
                $this->signedInAt($request),
                $consoleKey,
            );
        } catch (ConsoleRefused $refused) {
            return response()->json(['refused' => $refused->why, 'message' => $refused->getMessage()], $refused->why === ConsoleRefused::NO_ACCESS ? 404 : 409);
        }

        return response()->json([
            'session' => $opened->session->id,
            'token' => $opened->token,
            'tab' => $opened->session->tab,
            'openedAt' => $opened->session->created_at->toIso8601String(),
            'expiresAt' => $opened->session->expires_at->toIso8601String(),
        ]);
    }

    /** Keep the reason across the 7cav.us round trip and start it: a full page visit, as it leaves the portal. */
    public function confirm(Request $request): HttpResponse
    {
        $this->gate($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $request->session()->put(self::PENDING_REASON_KEY, $data['reason']);

        return Inertia::location(route('auth.reconfirm'));
    }

    /** End session: closed here, and the bridge kills the shell on its next check. Someone else's session is a 404. */
    public function end(Request $request, int $session, CloseConsoleSession $close): JsonResponse
    {
        $user = $this->gate($request);
        $own = $this->sessions->find($session);
        if ($own === null || $own->user_id !== $user->id) {
            abort(404);
        }

        $close->handle($own, ConsoleSessionEnd::ByUser);

        return response()->json(['ended' => $own->ended?->value]);
    }

    /** The Logs panel: the shared log file from an offset, or its end. */
    public function logs(Request $request): JsonResponse
    {
        $this->gate($request);
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'offset' => ['nullable', 'integer', 'min:0'],
        ]);

        $feed = new LogFeed(storage_path('app/logs'));

        return response()->json($feed->read($data['date'] ?? CarbonImmutable::now()->toDateString(), isset($data['offset']) ? (int) $data['offset'] : null));
    }

    private function gate(Request $request): User
    {
        $user = $request->user();
        $actingAs = $request->attributes->get(ActAs::ADMIN_ATTRIBUTE) !== null;

        if ($user === null || ! $this->access->mayOpenPage($user, $actingAs, $this->tutorial->activeFor((int) $user->id))) {
            abort(404);
        }

        return $user;
    }

    private function signedInAt(Request $request): ?CarbonImmutable
    {
        $at = $request->session()->get(ForumAuthController::SSO_CONFIRMED_KEY);

        try {
            return is_string($at) ? CarbonImmutable::parse($at) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
