<?php

namespace App\Commands\Console;

use App\Authorization\ConsoleAccess;
use App\Models\ConsoleSession;
use App\Models\User;
use App\Repositories\ConsoleSessionRepository;
use App\Support\Audit\AuditEnvelope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Open a developer console tab (#834): `console.session_opened` in the audit log with the reason, the address, the
 * browser and when the 7cav.us sign-in was confirmed, and a single-use token for the WebSocket, valid for 60 seconds.
 *
 * Opening takes a 7cav.us sign-in from the last 15 minutes, and gives the tab 4 hours. Another tab in a portal session
 * that already holds a live one (claimed and connected) may open without a fresh sign-in: it takes that session's sign-in time and its limit,
 * so it never outlives the session it was opened beside.
 */
class OpenConsoleSession
{
    public const SIGN_IN_FRESH_MINUTES = 15;

    public const TOKEN_SECONDS = 60;

    public const LIMIT_HOURS = 4;

    public function __construct(
        private readonly ConsoleSessionRepository $sessions,
        private readonly AuditEnvelope $audit,
        private readonly ConsoleAccess $access,
    ) {}

    /**
     * @param  ?CarbonImmutable  $signedInAt  when this portal session last completed the 7cav.us sign-in, if known
     * @param  string  $webSessionId  the console key of the portal session it opens in (ForumAuthController::consoleKey()); signing out of it closes the tab
     *
     * @throws ConsoleRefused without console access, or with a sign-in too old and no open session on the page
     */
    public function handle(User $user, string $reason, int $tab, ?string $ip, ?string $userAgent, ?CarbonImmutable $signedInAt, string $webSessionId): OpenedConsoleSession
    {
        if (! $this->access->holds($user)) {
            throw new ConsoleRefused(ConsoleRefused::NO_ACCESS, 'You do not have developer console access.');
        }

        $now = CarbonImmutable::now();
        $webSessionHash = hash('sha256', $webSessionId);

        if (self::fresh($signedInAt, $now)) {
            [$confirmedAt, $expiresAt] = [$signedInAt, $now->addHours(self::LIMIT_HOURS)];
        } else {
            $alongside = $this->sessions->openInWebSession($webSessionHash)
                // Live: claimed, and heard from by the bridge within the last minute, not a token still waiting.
                ->filter(fn (ConsoleSession $open) => $open->user_id === $user->id && $open->expires_at->isAfter($now)
                    && $open->connected_at !== null && $open->last_seen_at?->isAfter($now->subMinute()) === true)
                ->sortBy('id')
                ->first();

            if ($alongside === null) {
                throw new ConsoleRefused(ConsoleRefused::SIGN_IN_STALE, 'Confirm your 7cav.us sign-in to open a session.');
            }

            [$confirmedAt, $expiresAt] = [$alongside->sso_confirmed_at, $alongside->expires_at];
        }

        $token = Str::random(64);

        $session = $this->audit->record(
            actorId: $user->id,
            action: 'console.session_opened',
            reason: $reason,
            reasonRequired: true,
            mutation: fn () => $this->sessions->create([
                'user_id' => $user->id,
                'reason' => $reason,
                'tab' => $tab,
                'ip' => $ip,
                'user_agent' => $userAgent !== null ? Str::limit($userAgent, 250, '') : null,
                'sso_confirmed_at' => $confirmedAt,
                'web_session_hash' => $webSessionHash,
                'token_hash' => hash('sha256', $token),
                'token_expires_at' => $now->addSeconds(self::TOKEN_SECONDS),
                'expires_at' => $expiresAt,
            ]),
            notes: array_values(array_filter([
                "Tab {$tab}",
                $ip !== null ? "From {$ip}" : null,
                $userAgent !== null ? 'Browser '.Str::limit($userAgent, 120) : null,
                '7cav.us sign-in confirmed '.$confirmedAt->utc()->format('Y-m-d H:i:s').'Z',
            ])),
        );

        return new OpenedConsoleSession($session, $token);
    }

    /** Whether a sign-in at `$signedInAt` is recent enough to open a session at `$now`. */
    public static function fresh(?CarbonImmutable $signedInAt, CarbonImmutable $now): bool
    {
        return $signedInAt !== null && ! $signedInAt->isAfter($now) && $signedInAt->diffInMinutes($now) < self::SIGN_IN_FRESH_MINUTES;
    }
}
