<?php

namespace App\Repositories;

use App\Models\Game;

/**
 * Sole DB access for `game_identity_rejections` (AD-2): the automatic links a leader undid (#1002). Written by the
 * audited Undo Command, read by the automatic link.
 */
interface GameIdentityRejectionRepository
{
    /** Record the pair as rejected; rejecting it again keeps one row. */
    public function reject(int $trooperId, Game $game, string $platformId, int $userId): void;

    /**
     * The rejected pairs on `$game`, each as `"{trooperId}|{platformId}"`.
     *
     * @return list<string>
     */
    public function pairsFor(Game $game): array;
}
