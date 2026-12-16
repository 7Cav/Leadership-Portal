<?php

namespace App\Commands\GameIdentities;

use App\Models\Game;

/**
 * Remove a trooper's identity in one game. Handled by {@see RemoveTrooperGameIdentityHandler}.
 *
 * `$guestLinkOf` is the Undo of a guest link ({@see SetTrooperGameIdentity::$guestLink}): the trooper need only be
 * serving, and only that very ID is removed, never one they hold now instead.
 */
final readonly class RemoveTrooperGameIdentity
{
    public function __construct(
        public int $trooperId,
        public Game $game,
        public ?string $guestLinkOf = null,
    ) {}
}
