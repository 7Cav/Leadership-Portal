<?php

namespace App\Repositories\CallsignRepository;

use App\Models\TrooperCallsign;
use App\Repositories\CallsignRepository;
use Illuminate\Support\Facades\DB;

/**
 * A write reads its row with a lock inside a transaction and then saves it, so two leaders changing the same callsign
 * queue one after the other. Two first writes for the same trooper and game at the same moment can both find no row;
 * the UNIQUE key then refuses the second, which the leader sees as an error and saves again.
 */
class Eloquent implements CallsignRepository
{
    public function allFor(int $trooperId): array
    {
        return TrooperCallsign::query()->where('trooper_id', $trooperId)->get()->keyBy('game_id')->all();
    }

    public function heldBy(array $trooperIds): array
    {
        if ($trooperIds === []) {
            return [];
        }

        return TrooperCallsign::query()
            ->whereIn('trooper_id', $trooperIds)
            ->whereNotNull('callsign')
            ->get(['trooper_id', 'game_id'])
            ->mapWithKeys(fn (TrooperCallsign $row) => ["{$row->trooper_id}|{$row->game_id}" => true])
            ->all();
    }

    public function callsignsIn(int $gameId, array $trooperIds): array
    {
        if ($trooperIds === []) {
            return [];
        }

        return TrooperCallsign::query()
            ->where('game_id', $gameId)
            ->whereIn('trooper_id', $trooperIds)
            ->whereNotNull('callsign')
            ->pluck('callsign', 'trooper_id')
            ->map(fn ($callsign) => (string) $callsign)
            ->all();
    }

    public function save(int $trooperId, int $gameId, ?string $callsign, ?string $story, bool $storyUnknown, bool $wingsOverride): TrooperCallsign
    {
        return DB::transaction(function () use ($trooperId, $gameId, $callsign, $story, $storyUnknown, $wingsOverride) {
            $row = TrooperCallsign::query()->where('trooper_id', $trooperId)->where('game_id', $gameId)->lockForUpdate()->first()
                ?? new TrooperCallsign(['trooper_id' => $trooperId, 'game_id' => $gameId]);
            $row->callsign = $callsign;
            $row->story = $callsign === null ? null : $story;
            $row->story_unknown = $callsign !== null && $storyUnknown;
            $row->wings_override = $callsign !== null && $wingsOverride;
            $row->save();

            return $row;
        }, 2);
    }
}
