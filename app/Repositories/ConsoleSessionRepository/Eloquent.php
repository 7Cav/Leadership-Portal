<?php

namespace App\Repositories\ConsoleSessionRepository;

use App\Models\ConsoleCommand;
use App\Models\ConsoleSession;
use App\Models\ConsoleSessionEnd;
use App\Models\User;
use App\Repositories\ConsoleSessionRepository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class Eloquent implements ConsoleSessionRepository
{
    public function create(array $attributes): ConsoleSession
    {
        return ConsoleSession::query()->create($attributes);
    }

    public function find(int $id): ?ConsoleSession
    {
        return ConsoleSession::query()->with('user')->find($id);
    }

    public function claim(int $id, string $tokenHash, CarbonImmutable $now): ?ConsoleSession
    {
        $claimed = ConsoleSession::query()
            ->whereKey($id)
            ->where('token_hash', $tokenHash)
            ->where('token_expires_at', '>', $now)
            ->whereNull('closed_at')
            ->update(['token_hash' => null, 'token_expires_at' => null, 'connected_at' => $now, 'last_seen_at' => $now, 'updated_at' => $now]);

        return $claimed === 1 ? $this->find($id) : null;
    }

    public function addCommand(ConsoleSession $session, string $line, ?string $keys, CarbonImmutable $now): ?ConsoleCommand
    {
        // Counted first, and only while still open and inside its limit: the row stays locked until the audit entry
        // commits, so a close that lands meanwhile waits for it, and one that landed first leaves nothing to count.
        $counted = ConsoleSession::query()
            ->whereKey($session->id)
            ->whereNull('closed_at')
            ->where('expires_at', '>', $now)
            ->increment('lines', 1, ['last_seen_at' => $now]);

        if ($counted !== 1) {
            return null;
        }

        return ConsoleCommand::query()->create(['console_session_id' => $session->id, 'line' => $line, 'keys' => $keys, 'entered_at' => $now]);
    }

    public function close(ConsoleSession $session, ConsoleSessionEnd $ended, CarbonImmutable $now): bool
    {
        $closed = ConsoleSession::query()
            ->whereKey($session->id)
            ->whereNull('closed_at')
            ->update(['closed_at' => $now, 'ended' => $ended->value, 'token_hash' => null, 'token_expires_at' => null, 'updated_at' => $now]);

        if ($closed === 1) {
            $session->forceFill(['closed_at' => $now, 'ended' => $ended, 'token_hash' => null, 'token_expires_at' => null])->syncOriginal();
        }

        return $closed === 1;
    }

    public function seen(ConsoleSession $session, CarbonImmutable $now): void
    {
        ConsoleSession::query()->whereKey($session->id)->whereNull('closed_at')->update(['last_seen_at' => $now]);
    }

    public function stale(CarbonImmutable $silentSince, CarbonImmutable $now): Collection
    {
        return ConsoleSession::query()
            ->with('user')
            ->whereNull('closed_at')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $claimed) => $claimed->whereNotNull('connected_at')->where('last_seen_at', '<', $silentSince))
                ->orWhere(fn (Builder $unclaimed) => $unclaimed->whereNull('connected_at')->where('created_at', '<', $silentSince)->where(
                    fn (Builder $token) => $token->whereNull('token_expires_at')->orWhere('token_expires_at', '<', $silentSince),
                ))
                ->orWhere('expires_at', '<=', $now))
            ->get();
    }

    public function openInWebSession(string $webSessionHash): Collection
    {
        return ConsoleSession::query()->with('user')->whereNull('closed_at')->where('web_session_hash', $webSessionHash)->get();
    }

    public function recentFor(User $user, int $limit): Collection
    {
        return ConsoleSession::query()->where('user_id', $user->id)->latest('id')->limit($limit)->get();
    }

    public function history(?int $userId, ?string $from, ?string $to, int $perPage): LengthAwarePaginator
    {
        return ConsoleSession::query()
            ->with('user')
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId))
            ->when($from !== null, fn (Builder $query) => $query->where('created_at', '>=', CarbonImmutable::parse($from, 'UTC')->startOfDay()))
            ->when($to !== null, fn (Builder $query) => $query->where('created_at', '<', CarbonImmutable::parse($to, 'UTC')->addDay()->startOfDay()))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function openers(): Collection
    {
        return User::query()->whereIn('id', ConsoleSession::query()->select('user_id'))->orderBy('username')->get();
    }

    public function withCommands(int $id): ?ConsoleSession
    {
        return ConsoleSession::query()->with(['user', 'commands' => fn ($query) => $query->orderBy('id')])->find($id);
    }
}
