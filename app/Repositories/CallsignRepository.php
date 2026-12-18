<?php

namespace App\Repositories;

use App\Models\TrooperCallsign;

/**
 * Sole DB access for `trooper_callsigns` (AD-2): each trooper's aviator callsign per AO (game), with its story. Written
 * only by the audited `SetTrooperCallsign` Command; read by the trooper page and the roll call.
 */
interface CallsignRepository
{
    /**
     * The trooper's rows in every game, set or cleared, keyed by game id.
     *
     * @return array<int, TrooperCallsign>
     */
    public function allFor(int $trooperId): array;

    /**
     * Which of the troopers hold a callsign in which game, as `"{trooperId}|{gameId}"` keys. A cleared one is left out.
     *
     * @param  list<int>  $trooperIds
     * @return array<string, true>
     */
    public function heldBy(array $trooperIds): array;

    /**
     * The callsign each trooper has in the game, keyed by trooper id. Troopers with none, or one cleared, are left out.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, string>
     */
    public function callsignsIn(int $gameId, array $trooperIds): array;

    /**
     * Set or clear (`$callsign` null, which clears the story and the override too) the trooper's callsign in the game.
     * Returns the row as it now stands.
     */
    public function save(int $trooperId, int $gameId, ?string $callsign, ?string $story, bool $storyUnknown, bool $wingsOverride): TrooperCallsign;
}
