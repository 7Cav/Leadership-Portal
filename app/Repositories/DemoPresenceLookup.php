<?php

namespace App\Repositories;

use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use Illuminate\Support\Facades\DB;

/** The troopers a demo mode fake server read names, by username, with their identity on the game (or none). */
class DemoPresenceLookup
{
    /**
     * @param  list<string>  $usernames
     * @return array<string, array{trooperId: int, name: string, platformId: ?string}> keyed by the lower-cased username
     */
    public function find(array $usernames, int $gameId): array
    {
        $lower = array_values(array_unique(array_map('mb_strtolower', $usernames)));
        $troopers = Trooper::query()->whereIn(DB::raw('lower(username)'), $lower)->get();
        $ids = TrooperGameIdentity::query()->where('game_id', $gameId)->whereIn('trooper_id', $troopers->pluck('id'))->pluck('platform_id', 'trooper_id');
        $found = [];

        foreach ($troopers as $trooper) {
            $found[mb_strtolower((string) $trooper->username)] = [
                'trooperId' => (int) $trooper->id,
                'name' => (string) $trooper->username,
                'platformId' => $ids[$trooper->id] ?? null,
            ];
        }

        return $found;
    }
}
