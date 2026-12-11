<?php

namespace App\Commands\Users;

use App\Models\User;
use App\Repositories\UserRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * Grant or revoke developer console access (#834): a shell in portal-app from the portal, so it is held only alongside
 * the `is_admin` flag and only ever changed from the host shell (`php artisan portal:console`). Each change goes
 * through the audited envelope (AD-16) with a reason; a no-op never reaches it, as with {@see SetAdminFlag}.
 *
 * The flag alone, not Admin by billet: a Regimental HQ billet that makes someone an Admin is worked out per request and
 * can come and go with a roster sync, which is not a grant anyone made from the host shell.
 */
class SetConsoleAccess
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @return bool whether anything changed
     *
     * @throws ConsoleAccessRefused when granting to someone without the Admin flag
     */
    public function handle(User $actor, User $target, bool $hasAccess, string $reason): bool
    {
        if ((bool) $target->has_console_access === $hasAccess) {
            return false;
        }

        if ($hasAccess && ! $target->is_admin) {
            throw new ConsoleAccessRefused("{$target->username} is not an Admin. Only an Admin can hold console access.");
        }

        $this->audit->record(
            actorId: $actor->id,
            action: $hasAccess ? 'user.console_granted' : 'user.console_revoked',
            reason: $reason,
            reasonRequired: true,
            mutation: fn () => $this->users->setConsoleAccess($target, $hasAccess),
        );

        return true;
    }
}
