<?php

namespace App\Commands\Attendance;

use Carbon\CarbonImmutable;

/** One Admin standing in for one trooper on one roll call, for testing ({@see RollcallTestSigner}). */
final readonly class TestSigner
{
    public function __construct(
        public int $userId,
        public int $forumUserId,
        public int $trooperId,
        public CarbonImmutable $until,
    ) {}

    /** @return array{userId: int, forumUserId: int, trooperId: int, until: string} */
    public function toArray(): array
    {
        return ['userId' => $this->userId, 'forumUserId' => $this->forumUserId, 'trooperId' => $this->trooperId, 'until' => $this->until->toIso8601String()];
    }

    /** @param  array<string, mixed>  $value */
    public static function fromArray(array $value): ?self
    {
        if (! isset($value['userId'], $value['forumUserId'], $value['trooperId'], $value['until'])) {
            return null;
        }

        return new self((int) $value['userId'], (int) $value['forumUserId'], (int) $value['trooperId'], CarbonImmutable::parse((string) $value['until']));
    }
}
