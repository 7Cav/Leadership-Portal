<?php

namespace App\Commands\GameIdentities\AutoLink;

use App\Authorization\ScopeResolver;
use App\Commands\GameIdentities\AuthorizesGameIdentityChange;
use App\Commands\GameIdentities\GameIdentityForbiddenException;
use App\Models\IdentitySource;
use App\Models\User;
use App\Repositories\GameIdentityRejectionRepository;
use App\Repositories\TrooperGameIdentityRepository;
use App\Repositories\TrooperRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * A leader's Undo of an automatic link (#1002): the identity is removed and the trooper, game and ID are stored as
 * rejected, in one audited `game_identity.auto_rejected` action (AD-16) whose target is the removed row, so the nightly
 * link never makes the same pair again. A leader can still link the two by hand. Scope-gated like any identity change
 * (AD-8). Only an identity the link made (`auto`) can be undone this way: one a leader made is removed as ever. The
 * attendance an automatic link marked stays: it is the leader's to change on the roll call, like any automatic mark.
 * The row is read again under lock inside the transaction, so a link changed meanwhile is left alone and nothing is
 * logged.
 */
class UndoAutoLinkHandler
{
    use AuthorizesGameIdentityChange;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly TrooperRepository $troopers,
        private readonly TrooperGameIdentityRepository $identities,
        private readonly GameIdentityRejectionRepository $rejections,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @return bool true when an automatic link was undone; false when there is none (already undone or changed).
     *
     * @throws GameIdentityForbiddenException when the trooper is outside the actor's scope.
     */
    public function handle(User $actor, UndoAutoLink $command): bool
    {
        $this->authorizedTrooper($actor, $command->trooperId, $this->scope, $this->troopers);

        $existing = $this->identities->forTrooper($command->trooperId)->firstWhere('game_id', $command->game->id);

        if ($existing === null || $existing->source !== IdentitySource::Auto) {
            return false;
        }

        try {
            $this->audit->record(
                actorId: $actor->id,
                action: 'game_identity.auto_rejected',
                reason: null,
                reasonRequired: false,
                mutation: function () use ($command, $existing, $actor) {
                    // Read again under lock: a leader who replaced the link since the check above must not lose their
                    // identity, nor have the old ID stored as rejected.
                    $held = $this->identities->lockForTrooper($command->trooperId, $command->game);

                    if ($held === null || $held->source !== IdentitySource::Auto || $held->platform_id !== $existing->platform_id) {
                        throw new AutoLinkChangedException;
                    }

                    $this->rejections->reject($command->trooperId, $command->game, $held->platform_id, $actor->id);
                    $this->identities->unlink($command->trooperId, $command->game);

                    return $held;
                },
            );
        } catch (AutoLinkChangedException) {
            return false;
        }

        return true;
    }
}
