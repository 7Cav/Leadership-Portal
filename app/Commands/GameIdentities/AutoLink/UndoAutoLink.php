<?php

namespace App\Commands\GameIdentities\AutoLink;

use App\Models\Game;

/**
 * Undo an automatic link (#1002): remove the trooper's `auto` identity on the game, and never link them to that ID
 * automatically again. Handled by {@see UndoAutoLinkHandler}.
 */
final readonly class UndoAutoLink
{
    public function __construct(
        public int $trooperId,
        public Game $game,
    ) {}
}
