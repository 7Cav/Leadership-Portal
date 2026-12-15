<?php

namespace App\Milpac;

use App\Models\Game;
use App\Models\PracticeCapturePlayer;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Repositories\GameRepository;
use App\Repositories\PracticeCapturePlayerRepository;
use App\Repositories\TrooperGameIdentityRepository;

/**
 * A trooper's game connections panel (#175, variant B "nine-game grid"): every game the portal keeps, with the ID
 * the trooper is linked by and the last Cav week a capture saw them in it. Read-only: links are changed through the
 * link-identity routes, whose handler checks scope again (AD-8). A retired game is shown only while it holds a link.
 */
class GameConnections
{
    public function __construct(
        private readonly GameRepository $games,
        private readonly TrooperGameIdentityRepository $identities,
        private readonly PracticeCapturePlayerRepository $captures,
    ) {}

    /**
     * @return array{canEdit: bool, games: list<array<string, mixed>>}
     */
    public function for(Trooper $trooper, bool $canEdit): array
    {
        $linked = $this->identities->forTrooper($trooper->id)->keyBy('game_id');

        // seenTrooper() is newest week first, so the first row per game is the last time they were seen in it.
        $lastSeen = [];
        foreach ($this->captures->seenTrooper($trooper->id) as $row) {
            /** @var PracticeCapturePlayer $row */
            $lastSeen[$row->game_id] ??= $row->practice?->week_start?->format('Y-m-d');
        }

        $games = $this->games->all()
            ->filter(fn (Game $game) => $game->retired_at === null || $linked->has($game->id))
            ->map(function (Game $game) use ($linked, $lastSeen, $canEdit) {
                /** @var TrooperGameIdentity|null $identity */
                $identity = $linked->get($game->id);

                return [
                    'slug' => $game->slug,
                    'name' => $game->name,
                    'abbreviation' => $game->abbreviation,
                    'idKinds' => $game->id_kinds ?? [],
                    'retired' => $game->retired_at !== null,
                    'linked' => $identity === null ? null : [
                        'platformId' => $identity->platform_id,
                        'idKind' => $identity->id_kind,
                        'gamertag' => $identity->gamertag,
                        'source' => $identity->source->value,
                    ],
                    'lastSeenWeek' => $lastSeen[$game->id] ?? null,
                    'editable' => $canEdit && $game->retired_at === null,
                ];
            })
            ->values()
            ->all();

        return ['canEdit' => $canEdit, 'games' => $games];
    }
}
