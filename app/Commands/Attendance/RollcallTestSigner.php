<?php

namespace App\Commands\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The testing stand-in on a roll call: an Admin, who is on no section's roll call, has their own replies in one posted
 * roll call thread read as one trooper's on it, so the reply reader can be tried on a live thread. Kept in the cache,
 * one per roll call, and it lapses on its own after {@see HOURS} hours; nothing is set unless an Admin sets it.
 */
class RollcallTestSigner
{
    /** How long a stand-in lasts once set. */
    public const HOURS = 24;

    public function for(int $practiceId): ?TestSigner
    {
        $value = Cache::get($this->key($practiceId));

        if (! is_array($value) || ($signer = TestSigner::fromArray($value)) === null || $signer->until->isPast()) {
            return null;
        }

        return $signer;
    }

    public function set(int $practiceId, int $userId, int $forumUserId, int $trooperId): TestSigner
    {
        $signer = new TestSigner($userId, $forumUserId, $trooperId, CarbonImmutable::now()->addHours(self::HOURS));

        Cache::put($this->key($practiceId), $signer->toArray(), $signer->until);

        return $signer;
    }

    public function clear(int $practiceId): void
    {
        Cache::forget($this->key($practiceId));
    }

    private function key(int $practiceId): string
    {
        return "rollcall-test-signer:{$practiceId}";
    }
}
