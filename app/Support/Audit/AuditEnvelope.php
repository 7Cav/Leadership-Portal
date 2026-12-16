<?php

namespace App\Support\Audit;

use App\Repositories\AuditedBatch;
use App\Repositories\AuditLogRepository;
use Closure;

/**
 * The one path every state-changing Command routes through (AD-16): records actor, action,
 * target, reason, content digest, and timestamp in the same transaction as the mutation itself
 * (delegated to {@see AuditLogRepository}, since DB access stays Repository-only, AD-2).
 *
 * Reason-required actions are rejected here, before the mutation ever runs — a rejected action
 * leaves no state change and no log entry.
 *
 * While an Admin acts as someone (#379), an action done as that person is recorded with the Admin as actor and the
 * person as `on_behalf_of` ({@see ActingFor}), so the log always names who really did it.
 *
 * Each entry also keeps the portal page the change was made on ({@see AuditPage}), so the log can link to it.
 */
class AuditEnvelope
{
    public function __construct(
        private readonly AuditLogRepository $auditLog,
        private readonly ActingFor $acting,
    ) {}

    /**
     * @throws ReasonRequiredException when `$reasonRequired` is true and no reason is given.
     */
    public function record(int $actorId, string $action, ?string $reason, bool $reasonRequired, Closure $mutation): mixed
    {
        if ($reasonRequired && blank($reason)) {
            throw ReasonRequiredException::forAction($action);
        }

        [$actorId, $onBehalfOf, $onBehalfOfUnit] = $this->acting->attribute($actorId);

        return $this->auditLog->recordWithMutation($actorId, $action, $reason, $mutation, $onBehalfOf, $onBehalfOfUnit, page: AuditPage::current());
    }

    /**
     * {@see record()} for a change the portal makes itself, with nobody behind it (the nightly game identity link,
     * #1002): recorded with no actor, which the audit log shows as System, and never as on behalf of anyone. Only a
     * job that no person started may call this; a run someone started is recorded as theirs through {@see record()}.
     * `$notes` are shown under the entry's subject, as {@see recordEvent()}'s are (the retention purge's counts, #1089).
     *
     * @param  list<string>  $notes
     */
    public function recordAsSystem(string $action, Closure $mutation, array $notes = []): mixed
    {
        return $this->auditLog->recordWithMutation(null, $action, null, $mutation, notes: $notes, page: AuditPage::current());
    }

    /**
     * Something that happened to `$target` without changing it (a sign-in, a sign-out), recorded like any other entry.
     * `$notes` are shown under its subject ({@see AuditLogRepository::recordWithMutation()}). `$target` is the Eloquent
     * row it is about: typed loosely, since this layer may not name the database (Deptrac), and refused by the
     * Repository when it is anything else.
     *
     * @param  list<string>  $notes
     */
    public function recordEvent(int $actorId, string $action, object $target, array $notes = []): void
    {
        [$actorId, $onBehalfOf, $onBehalfOfUnit] = $this->acting->attribute($actorId);

        $this->auditLog->recordWithMutation($actorId, $action, null, fn () => $target, $onBehalfOf, $onBehalfOfUnit, $notes, AuditPage::current());
    }

    /**
     * {@see record()} for one action that writes many rows: `$mutation` returns an
     * {@see AuditedBatch} and the whole batch commits — or rolls back — with a single log entry
     * (delegated to {@see AuditLogRepository::recordBatchWithMutation()}).
     *
     * @throws ReasonRequiredException when `$reasonRequired` is true and no reason is given.
     */
    public function recordBatch(int $actorId, string $action, ?string $reason, bool $reasonRequired, Closure $mutation): AuditedBatch
    {
        if ($reasonRequired && blank($reason)) {
            throw ReasonRequiredException::forAction($action);
        }

        [$actorId, $onBehalfOf, $onBehalfOfUnit] = $this->acting->attribute($actorId);

        return $this->auditLog->recordBatchWithMutation($actorId, $action, $reason, $mutation, $onBehalfOf, $onBehalfOfUnit, AuditPage::current());
    }
}
