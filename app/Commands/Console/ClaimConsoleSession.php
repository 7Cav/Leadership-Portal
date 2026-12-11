<?php

namespace App\Commands\Console;

use App\Authorization\ConsoleAccess;
use App\Models\ConsoleSession;
use App\Models\ConsoleSessionEnd;
use App\Repositories\ConsoleSessionRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * The bridge trades the page's single-use token for the session it opens (#834). Refused, and logged, when the token
 * does not match that session, was used before, has expired, or the session is closed or its user lost access: a
 * refused claim spawns no shell. A session whose user lost access is closed as revoked there and then, rather than left
 * claimed with no shell until the sweep calls it a dropped connection.
 */
class ClaimConsoleSession
{
    public function __construct(
        private readonly ConsoleSessionRepository $sessions,
        private readonly ConsoleAccess $access,
        private readonly CloseConsoleSession $close,
    ) {}

    /** @throws ConsoleRefused */
    public function handle(int $sessionId, #[\SensitiveParameter] string $token): ConsoleSession
    {
        $now = CarbonImmutable::now();
        $session = $token === '' ? null : $this->sessions->claim($sessionId, hash('sha256', $token), $now);

        if ($session === null) {
            $this->refuse($sessionId, $this->whyRefused($sessionId, $now));
        }

        if (! $this->access->holds($session->user)) {
            $this->close->handle($session, ConsoleSessionEnd::Revoked);
            $this->refuse($sessionId, 'the user no longer has console access');
        }

        return $session;
    }

    private function whyRefused(int $sessionId, CarbonImmutable $now): string
    {
        $session = $this->sessions->find($sessionId);

        return match (true) {
            $session === null => 'no such session',
            ! $session->isOpen() => 'the session is closed',
            $session->connected_at !== null => 'the token was already used',
            $session->token_expires_at !== null && ! $session->token_expires_at->isAfter($now) => 'the token expired',
            default => 'the token does not belong to this session',
        };
    }

    /** @throws ConsoleRefused */
    private function refuse(int $sessionId, string $why): never
    {
        Log::warning('Console session claim refused: '.$why.'.', ['console_session_id' => $sessionId]);

        throw new ConsoleRefused(ConsoleRefused::TOKEN, 'The console session could not be claimed.');
    }
}
