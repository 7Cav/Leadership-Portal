<?php

namespace App\Commands\Demo;

use App\Authorization\DemoModeState;
use App\Authorization\ScopeResolver;
use App\Commands\Attendance\RollcallTestSigner;
use App\Models\User;
use App\Support\Audit\AuditEnvelope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;

/**
 * Demo mode: an Admin's switch on Settings > Demo data, for showing the portal live. While it is on, Admins can set a
 * test signer on a posted roll call ({@see RollcallTestSigner}) and Sign and mark reads the
 * thread's replies by itself every few seconds. Off unless an Admin turns it on, and only where the demo tools are
 * (`portal.demo_tools`). Kept in the cache, so a cache flush turns it off. Each change is an audit entry.
 */
class DemoMode
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly AuditEnvelope $audit,
        private readonly DemoModeState $state,
    ) {}

    public function isOn(): bool
    {
        return $this->state->isOn();
    }

    /** When demo mode was last turned on; null while off. */
    public function since(): ?CarbonImmutable
    {
        return $this->state->since();
    }

    /** @throws AuthorizationException when the actor is not an Admin */
    public function set(User $actor, bool $on): bool
    {
        if (! $this->scope->isAdmin($actor)) {
            throw new AuthorizationException('Only an Admin can turn demo mode on or off.');
        }

        if (! $on) {
            Cache::forget(DemoModeState::KEY);
        } elseif (! $this->isOn()) {
            Cache::forever(DemoModeState::KEY, CarbonImmutable::now()->toIso8601String());
        }

        $this->audit->recordEvent($actor->id, $on ? 'demo-mode.on' : 'demo-mode.off', $actor);

        return $this->isOn();
    }
}
