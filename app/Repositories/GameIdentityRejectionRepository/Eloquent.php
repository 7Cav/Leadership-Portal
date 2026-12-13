<?php

namespace App\Repositories\GameIdentityRejectionRepository;

use App\Models\Game;
use App\Models\GameIdentityRejection;
use App\Repositories\GameIdentityRejectionRepository;

class Eloquent implements GameIdentityRejectionRepository
{
    public function reject(int $trooperId, Game $game, string $platformId, int $userId): void
    {
        GameIdentityRejection::query()->updateOrCreate(
            ['trooper_id' => $trooperId, 'game_id' => $game->id, 'platform_id' => $platformId],
            ['rejected_by' => $userId],
        );
    }

    public function pairsFor(Game $game): array
    {
        return GameIdentityRejection::query()
            ->where('game_id', $game->id)
            ->get(['trooper_id', 'platform_id'])
            ->map(fn (GameIdentityRejection $row) => "{$row->trooper_id}|{$row->platform_id}")
            ->all();
    }
}
