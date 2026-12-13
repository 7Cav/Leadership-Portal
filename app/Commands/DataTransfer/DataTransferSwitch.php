<?php

namespace App\Commands\DataTransfer;

use App\Authorization\DataTransferAccess;
use App\Models\User;
use App\Support\Audit\AuditEnvelope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;

/**
 * "Data transfer options enabled": the switch on Settings > Data transfer, for moving one portal's data into another.
 * Off unless an Admin or S6 HQ turns it on, and it turns itself off {@see self::HOURS} hours later; while off, export
 * and import answer 404. Kept in the cache with that lifetime, so an import (which empties the cache) turns it off
 * too. Each change is an audit entry naming who made it. Temporary: removed with the rest of data transfer once the
 * move is done.
 */
class DataTransferSwitch
{
    public const KEY = 'portal:data-transfer';

    public const HOURS = 2;

    public function __construct(
        private readonly AuditEnvelope $audit,
        private readonly DataTransferAccess $access,
    ) {}

    public function isOn(): bool
    {
        return $this->until() !== null;
    }

    /** When the switch turns itself off, or null while it is off. */
    public function until(): ?CarbonImmutable
    {
        $until = Cache::get(self::KEY);

        return is_string($until) && $until !== '' ? CarbonImmutable::parse($until) : null;
    }

    /** @throws AuthorizationException when the actor is neither an Admin nor S6 HQ */
    public function set(User $actor, bool $on): bool
    {
        if (! $this->access->mayFlip($actor)) {
            throw new AuthorizationException('Only an Admin or S6 HQ can turn data transfer options on or off.');
        }

        if ($on === $this->isOn()) {
            return $on;
        }

        if ($on) {
            $until = now()->addHours(self::HOURS);
            Cache::put(self::KEY, $until->toIso8601String(), $until);
        } else {
            Cache::forget(self::KEY);
        }
        $this->audit->recordEvent($actor->id, $on ? 'data-transfer.on' : 'data-transfer.off', $actor);

        return $on;
    }
}
