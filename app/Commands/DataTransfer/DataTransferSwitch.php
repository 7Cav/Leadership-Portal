<?php

namespace App\Commands\DataTransfer;

use App\Authorization\ScopeResolver;
use App\Models\User;
use App\Support\Audit\AuditEnvelope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;

/**
 * "Data transfer options enabled": an Admin's switch on Settings > Data transfer, for moving one portal's data into
 * another. Off unless an Admin turns it on; while off, export and import answer 404. Kept in the cache, so an import
 * (which empties the cache) turns it off again. Each change is an audit entry. Temporary: removed once the move is done.
 */
class DataTransferSwitch
{
    public const KEY = 'portal:data-transfer';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly AuditEnvelope $audit,
    ) {}

    public function isOn(): bool
    {
        return filled(Cache::get(self::KEY));
    }

    /** @throws AuthorizationException when the actor is not an Admin */
    public function set(User $actor, bool $on): bool
    {
        if (! $this->scope->isAdmin($actor)) {
            throw new AuthorizationException('Only an Admin can turn data transfer options on or off.');
        }

        if ($on === $this->isOn()) {
            return $on;
        }

        $on ? Cache::forever(self::KEY, now()->toIso8601String()) : Cache::forget(self::KEY);
        $this->audit->recordEvent($actor->id, $on ? 'data-transfer.on' : 'data-transfer.off', $actor);

        return $on;
    }
}
