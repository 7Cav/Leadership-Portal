<?php

namespace App\Commands\DataTransfer;

use App\Authorization\ScopeResolver;
use App\Models\User;
use App\Support\Audit\AuditEnvelope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;

/**
 * "Data transfer options enabled": an Admin's switch on Settings > Data transfer, for moving one portal's data into
 * another. Offered only while the host's `DATA_TRANSFER` setting is on ({@see offered()}), and then off unless an Admin
 * turns it on; while off, export and import answer 404. Kept in the cache, so an import
 * (which empties the cache) turns it off again. Each change is an audit entry. Temporary: removed once the move is done.
 */
class DataTransferSwitch
{
    public const KEY = 'portal:data-transfer';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly AuditEnvelope $audit,
    ) {}

    /** Whether this portal offers data transfer at all: the host's `DATA_TRANSFER` setting (`portal.data_transfer`). */
    public function offered(): bool
    {
        return (bool) config('portal.data_transfer');
    }

    public function isOn(): bool
    {
        return $this->offered() && filled(Cache::get(self::KEY));
    }

    /** @throws AuthorizationException when the actor is not an Admin */
    public function set(User $actor, bool $on): bool
    {
        if (! $this->scope->isAdmin($actor)) {
            throw new AuthorizationException('Only an Admin can turn data transfer options on or off.');
        }

        if ($on && ! $this->offered()) {
            throw new AuthorizationException('Data transfer is not set up on this portal.');
        }

        if ($on === $this->isOn()) {
            return $on;
        }

        $on ? Cache::forever(self::KEY, now()->toIso8601String()) : Cache::forget(self::KEY);
        $this->audit->recordEvent($actor->id, $on ? 'data-transfer.on' : 'data-transfer.off', $actor);

        return $on;
    }
}
