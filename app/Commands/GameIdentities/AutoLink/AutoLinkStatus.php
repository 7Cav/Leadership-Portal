<?php

namespace App\Commands\GameIdentities\AutoLink;

use Illuminate\Support\Facades\Cache;

/**
 * Where the result of a run someone started from Game identities waits for them (#1002): "queued" while it is on the
 * queue, then what it did. Kept for a day, per person; a later run replaces it. Only what Game identities shows, so
 * nothing here is the record: that is the `sync_runs` row and the audit log.
 */
final class AutoLinkStatus
{
    private const HOURS = 24;

    public static function queued(int $userId): void
    {
        Cache::put(self::key($userId), ['status' => 'queued', 'at' => now()->toIso8601ZuluString()], now()->addHours(self::HOURS));
    }

    public static function finished(int $userId, AutoLinkResult $result): void
    {
        Cache::put(self::key($userId), ['status' => 'done', 'at' => now()->toIso8601ZuluString(), ...$result->toArray()], now()->addHours(self::HOURS));
    }

    public static function failed(int $userId): void
    {
        Cache::put(self::key($userId), ['status' => 'failed', 'at' => now()->toIso8601ZuluString()], now()->addHours(self::HOURS));
    }

    /** @return array<string, mixed>|null the person's latest run, or null when they started none in the last day */
    public static function of(int $userId): ?array
    {
        $value = Cache::get(self::key($userId));

        return is_array($value) ? $value : null;
    }

    private static function key(int $userId): string
    {
        return "game-identity-auto-link:{$userId}";
    }
}
