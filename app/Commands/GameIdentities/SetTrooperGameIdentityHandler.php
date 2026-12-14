<?php

namespace App\Commands\GameIdentities;

use App\Authorization\ScopeResolver;
use App\Models\IdKindFormat;
use App\Models\TrooperGameIdentity;
use App\Models\User;
use App\Repositories\GameIdentityLinkException;
use App\Repositories\GamePlayerDismissalRepository;
use App\Repositories\GameRepository;
use App\Repositories\TrooperGameIdentityRepository;
use App\Repositories\TrooperRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * The one writer of record for `trooper_game_identities` (AD-22): a leader links a trooper to an
 * in-game identity by hand, or the automatic link makes a sure match (AD-19 as amended by #1002): as the person who
 * started it, or through {@see handleAsSystem()} for the nightly run. Every link or correction is one audited action (AD-16).
 *
 * {@see handle()} refuses a trooper outside the actor's scope (AD-8) before anything else, except on a guest link,
 * which may only give a serving trooper their first ID on the game. A trooper holds one
 * identity per game, so setting it again replaces theirs: the row is updated, never added to. Saving what is already stored is a no-op that records
 * nothing, so a double-click leaves one audit entry. An identifier already linked to another
 * trooper is refused by the repository and rolls the whole action back, log entry included.
 * Linking never touches `attendance`, and clears any dismissal of that identifier (7.7). A retired
 * game is refused outright (#388), a correction of an identity it already has included: retiring
 * a game freezes its links, and removing one stays possible.
 *
 * The identity records which of the game's ID kinds it was entered as (#428): the one the command names, else the
 * kind the trooper's identity there already has for the same id, else the game's default; a kind the game does not have is refused.
 * Changing only the kind is an update and audited; the one-owner rule on a platform id ignores the kind, so the
 * same id is never linked twice on a game. The kind is part of the identity row, so it is in the audit entry's digest.
 *
 * An ID that is empty once cleaned is refused, and so is an ID without its kind's shape ({@see IdKindFormat}, #450),
 * unless a game server reported it; an Epic ID is stored lower case. A new or changed Steam ID is asked about on Steam
 * ({@see SteamAccountCheck}, #174) unless a game server reported it. All are checked before anything is written.
 *
 * A command carrying `replacing` is a conditional write (#176, see {@see SetTrooperGameIdentity}):
 * if the trooper's identity in that game has changed to something else since the leader was
 * shown it, the write is refused as `has_other_identity` with the identity they hold now, inside
 * the same transaction, so nothing is written and nothing is logged.
 */
class SetTrooperGameIdentityHandler
{
    use AuthorizesGameIdentityChange;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly TrooperRepository $troopers,
        private readonly TrooperGameIdentityRepository $identities,
        private readonly GamePlayerDismissalRepository $dismissals,
        private readonly GameRepository $games,
        private readonly AuditEnvelope $audit,
        private readonly SteamAccountCheck $steam,
    ) {}

    /**
     * @throws GameIdentityForbiddenException when the trooper is outside the actor's scope.
     * @throws GameRetiredException when the game is retired.
     * @throws UnknownIdKindException when the command names a kind the game does not have.
     * @throws InvalidGameIdentityException when the ID is empty once cleaned, lacks its kind's shape, or Steam has no such account.
     * @throws GameIdentityLinkException when the platform id already belongs to another trooper.
     * @throws UnmatchedPlayerResolutionException `has_other_identity`, when `replacing` is set and
     *                                            the trooper's identity changed to another since.
     */
    public function handle(User $actor, SetTrooperGameIdentity $command): TrooperGameIdentity
    {
        $command->guestLink
            ? $this->servingTrooper($command->trooperId, $this->troopers)
            : $this->authorizedTrooper($actor, $command->trooperId, $this->scope, $this->troopers);

        return $this->write($actor->id, $command);
    }

    /**
     * The nightly game identity link's write (#1002): the same rules and the same audited write as {@see handle()}, with
     * no actor and so no scope, since no person started it. Recorded as System. The trooper must still be serving and
     * placed, as {@see handle()}'s scope gate requires.
     *
     * @throws GameIdentityForbiddenException when the trooper is not serving or not placed.
     * @throws GameRetiredException|UnknownIdKindException|InvalidGameIdentityException|GameIdentityLinkException|UnmatchedPlayerResolutionException as {@see handle()}.
     */
    public function handleAsSystem(SetTrooperGameIdentity $command): TrooperGameIdentity
    {
        $trooper = $this->troopers->find($command->trooperId);

        if ($trooper === null || ! $trooper->status->isServing() || $trooper->primary_section_id === null) {
            throw GameIdentityForbiddenException::forTrooper($command->trooperId);
        }

        return $this->write(null, $command);
    }

    /** The checks and the audited write {@see handle()} and {@see handleAsSystem()} share; `$actorId` null is System. */
    private function write(?int $actorId, SetTrooperGameIdentity $command): TrooperGameIdentity
    {

        if ($command->game->isRetired()) {
            throw GameRetiredException::for($command->game);
        }

        if ($command->platformId === '') {
            throw InvalidGameIdentityException::emptyId();
        }

        $existing = $this->identities->forTrooper($command->trooperId)->firstWhere('game_id', $command->game->id);

        // A different id is a different player id, so it does not inherit the old one's kind.
        $inherited = $existing?->platform_id === $command->platformId ? $existing->id_kind : null;
        $idKind = $command->idKind ?? $inherited ?? $command->game->defaultIdKind();

        if (! $command->game->hasIdKind($idKind)) {
            throw UnknownIdKindException::for($command->game, $idKind);
        }

        $platformId = $command->platformId;
        // An ID kept under the kind it already has is not checked again: an older row (linked from an unmatched player,
        // or given the first kind by the #428 migration) may not fit its kind's shape, and a leader who saves it again
        // should not be refused for an ID they never touched. Changing the ID or the kind is checked as ever.
        $unchanged = $existing !== null && $existing->platform_id === $command->platformId && $existing->id_kind === $idKind;
        $format = $command->reportedByServer || $unchanged ? null : IdKindFormat::for($idKind);

        if ($format !== null) {
            $platformId = $format->canonical($platformId);

            if (! $format->accepts($platformId)) {
                throw InvalidGameIdentityException::badFormat($format);
            }
        }

        $sameGamertag = $command->gamertag === null
            || ($existing?->gamertag === $command->gamertag->value && ($command->gamertag->value === null || $existing->gamertag_from_server === $command->gamertag->fromServer));

        if ($existing?->platform_id === $platformId && $existing->id_kind === $idKind && $sameGamertag) {
            return $existing;
        }

        if (! $command->reportedByServer && $existing?->platform_id !== $platformId) {
            $this->steam->check($idKind, $platformId);
        }

        // A change of kind keeps how the row was made; a new ID is a new link, made the way this command makes one (#174).
        $source = $existing?->platform_id === $platformId ? $existing->source : $command->source;

        $mutation = function () use ($command, $idKind, $platformId, $source) {
            // The kind is checked again against the game as stored, with its row locked shared, so a kind an
            // Admin removed since the check above (UpdateGame takes the lock exclusive) is refused, not stored.
            $game = $this->games->lock($command->game->id, exclusive: false);

            if (! $game->hasIdKind($idKind)) {
                throw UnknownIdKindException::for($game, $idKind);
            }

            // A conditional write (#176): the leader agreed to replace the identity they were
            // shown, not whatever the trooper holds by the time the request lands. Read under
            // lock first, so another leader's change (or the Game identities screen) either
            // committed before this check and is refused, or waits for this transaction. The
            // refusal carries what the trooper holds now, so the screen can ask again.
            // A guest link never replaces: only no ID yet, or already this one, gets through.
            $replacing = $command->guestLink ? $platformId : $command->replacing;

            if ($replacing !== null) {
                $held = $this->identities->lockForTrooper($command->trooperId, $command->game);

                if ($held !== null && $held->platform_id !== $platformId && $held->platform_id !== $replacing) {
                    throw UnmatchedPlayerResolutionException::alreadyHasIdentity($held->platform_id, $command->game->name);
                }
            }

            $identity = $this->identities->link($command->trooperId, $command->game, $platformId, $idKind, $source, $command->gamertag);
            // Linking a player a leader once dismissed re-admits them (7.7), in the same transaction.
            $this->dismissals->forget($command->game, $platformId);

            return $identity;
        };

        $action = $existing === null ? 'game_identity.linked' : 'game_identity.updated';

        return $actorId === null
            ? $this->audit->recordAsSystem($action, $mutation)
            : $this->audit->record(actorId: $actorId, action: $action, reason: null, reasonRequired: false, mutation: $mutation);
    }
}
