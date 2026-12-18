<?php

namespace App\Rollcall;

use App\Models\AwardGame;
use App\Models\Game;
use App\Models\Trooper;
use App\Models\TrooperQualification;
use App\Models\Unit;
use App\Repositories\CallsignRepository;
use App\Repositories\GameRepository;
use App\Repositories\TrooperQualificationRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitGame;
use App\Repositories\UnitRepository;
use Closure;
use Illuminate\Support\Collection;

/**
 * Which serving troopers hold wings in their AO but no aviator callsign there (18DEC26), so the AO's HQ can give them
 * one. The AO is the game their unit plays ({@see UnitGame}); wings are an Aviator or Aircrew badge earned in that game,
 * read as {@see TrooperCallsigns::hasWings()} reads them; a callsign counts once it is set in that game, whatever its story.
 *
 * Left out, as for {@see MissingGameIdentities}: a trooper not serving, one whose unit plays no game, a retired game,
 * and a trooper placed on a group rather than a line unit. Read-only, and a fixed number of queries however many troopers
 * are asked about. Whether the viewer is the AO's HQ is the caller's to say, from the ScopeResolver.
 */
class MissingCallsigns
{
    public function __construct(
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly GameRepository $games,
        private readonly TrooperQualificationRepository $qualifications,
        private readonly CallsignRepository $callsigns,
    ) {}

    /**
     * The AO each of `$troopers` has wings in but no callsign: its game and the unit that sets it (whose HQ gives
     * callsigns), by trooper id. A trooper not missing one is absent.
     *
     * @param  Collection<int, Trooper>  $troopers
     * @return array<int, array{game: Game, unit: Unit}>
     */
    public function forTroopers(Collection $troopers): array
    {
        $serving = $troopers->filter(fn (Trooper $trooper) => $trooper->status->isServing() && $trooper->primary_section_id !== null);

        if ($serving->isEmpty()) {
            return [];
        }

        $tree = $this->units->tree();
        $byId = $tree->keyBy('id');
        $unitGames = UnitGame::resolve($tree);
        $games = $this->games->all()->reject(fn (Game $game) => $game->isRetired())->keyBy('id');

        $expected = $serving->mapWithKeys(function (Trooper $trooper) use ($unitGames, $byId, $games) {
            $unitId = (int) $trooper->primary_section_id;
            $unit = $byId->get($unitId);
            $played = $unit !== null && $unit->isLine() ? ($unitGames[$unitId] ?? null) : null;
            $game = $played === null ? null : $games->get($played->gameId);

            return [$trooper->id => $game === null ? null : ['game' => $game, 'unit' => $played->from ?? $unit]];
        })->filter();

        if ($expected->isEmpty()) {
            return [];
        }

        $ids = $expected->keys()->map(fn ($id) => (int) $id)->all();
        $badges = $this->qualifications->forTroopers($ids);
        $held = $this->callsigns->heldBy($ids);

        return $expected->filter(function (array $ao, int $trooperId) use ($badges, $held) {
            if (isset($held["{$trooperId}|{$ao['game']->id}"])) {
                return false;
            }

            return $badges->get($trooperId, collect())->contains(fn (TrooperQualification $row) => ($row->badge()?->isWings() ?? false)
                && AwardGame::counts($row->details, $row->same_day_records, $ao['game']));
        })->all();
    }

    /**
     * {@see forTroopers()} for everyone placed in `$unitIds` whose AO's HQ `$isStaff` says the viewer is, grouped by AO
     * for an alert: each game with the HQ that gives its callsigns and the troopers missing one, sorted by name. Empty
     * when nobody is missing one.
     *
     * @param  iterable<int>  $unitIds
     * @param  Closure(Unit): bool  $isStaff
     * @return list<array{gameId: int, game: string, staff: string, count: int, troopers: list<array{id: int, name: string}>}>
     */
    public function summaryFor(iterable $unitIds, Closure $isStaff): array
    {
        $placed = $this->troopers->placedInAny($unitIds);
        $byId = $placed->keyBy('id');
        $staffOf = [];

        return collect($this->forTroopers($placed))
            ->filter(function (array $ao) use ($isStaff, &$staffOf) {
                return $staffOf[$ao['unit']->id] ??= $isStaff($ao['unit']);
            })
            ->groupBy(fn (array $ao) => $ao['game']->id, preserveKeys: true)
            ->map(fn (Collection $group) => [
                'gameId' => $group->first()['game']->id,
                'game' => $group->first()['game']->name,
                'staff' => TrooperCallsigns::staffLabel($group->first()['unit']),
                'count' => $group->count(),
                'troopers' => $group->keys()
                    ->map(fn (int $id) => ['id' => $id, 'name' => $byId->get($id)->display_name])
                    ->sortBy(fn (array $row) => mb_strtolower($row['name']))
                    ->values()
                    ->all(),
            ])
            ->sortBy('game')
            ->values()
            ->all();
    }
}
