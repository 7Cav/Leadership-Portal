<?php

namespace App\Repositories;

use App\Models\ConsoleCommand;
use App\Models\ConsoleSession;
use App\Models\ConsoleSessionEnd;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The developer console's sessions and the lines entered in them (#834). Every write of a session's state or a line is
 * reached through an audited Command, with two exceptions that change nothing anyone reviews: {@see claim()}, which
 * uses up the token and marks the session connected (a refused claim is logged), and {@see seen()}, the bridge's
 * every-2-seconds heartbeat.
 */
interface ConsoleSessionRepository
{
    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): ConsoleSession;

    public function find(int $id): ?ConsoleSession;

    /**
     * Use up the session's single-use token: only while the hash matches, the token has not expired and the session is
     * open. One query, so two claims of the same token cannot both win. Null when it was refused.
     */
    public function claim(int $id, string $tokenHash, CarbonImmutable $now): ?ConsoleSession;

    /**
     * Store one line and count it on the session, only while it is open and inside its limit; null when it no longer
     * is. Run inside the audit entry's transaction.
     */
    public function addCommand(ConsoleSession $session, string $line, ?string $keys, CarbonImmutable $now): ?ConsoleCommand;

    /**
     * Close the session if it is still open: true when this call closed it, false when it was closed already, so a
     * session is closed, and audited, once however many things end it at the same moment.
     */
    public function close(ConsoleSession $session, ConsoleSessionEnd $ended, CarbonImmutable $now): bool;

    /** The bridge still holds it. */
    public function seen(ConsoleSession $session, CarbonImmutable $now): void;

    /**
     * Open sessions nothing is holding any more: claimed but not heard from since `$silentSince`, never claimed and their
     * token expired before `$silentSince`, or past their 4-hour limit.
     *
     * @return Collection<int, ConsoleSession>
     */
    public function stale(CarbonImmutable $silentSince, CarbonImmutable $now): Collection;

    /**
     * The open sessions opened in one portal session (by the SHA-256 of its id), to close when it signs out.
     *
     * @return Collection<int, ConsoleSession>
     */
    public function openInWebSession(string $webSessionHash): Collection;

    /**
     * Someone's most recent sessions, newest first.
     *
     * @return Collection<int, ConsoleSession>
     */
    public function recentFor(User $user, int $limit): Collection;

    /**
     * Every session, newest first, with who opened it, filtered by person and by the day it opened (`Y-m-d`, UTC).
     *
     * @return LengthAwarePaginator<int, ConsoleSession>
     */
    public function history(?int $userId, ?string $from, ?string $to, int $perPage): LengthAwarePaginator;

    /**
     * The people who ever opened a session, for the history's person filter.
     *
     * @return Collection<int, User>
     */
    public function openers(): Collection;

    /** One session with who opened it and every line, in order. */
    public function withCommands(int $id): ?ConsoleSession;
}
