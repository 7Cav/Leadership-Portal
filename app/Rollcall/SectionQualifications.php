<?php

namespace App\Rollcall;

use App\Models\AwardGame;
use App\Models\QualificationBadge;
use App\Models\Trooper;
use App\Models\TrooperQualification;
use App\Models\Unit;
use App\Repositories\GameRepository;
use App\Repositories\TrooperQualificationRepository;
use App\Repositories\UnitRepository;
use Illuminate\Support\Collection;

/**
 * The skill badge each trooper on a section's roll call shows (`{{qualification}}`): the highest badge on their milpac
 * that their MOS counts ({@see QualificationBadge::ladderFor()}), earned in the game the section plays, its own or the
 * nearest unit's above it. A badge earned in another game does not count (Arma wings in a DCS section): its citation says
 * which game, else the service records of the day it was awarded do; one where neither names a game counts
 * ({@see AwardGame::counts()}). Read from the cache the daily qualification sync keeps.
 */
final class SectionQualifications
{
    public function __construct(
        private readonly UnitRepository $units,
        private readonly GameRepository $games,
        private readonly TrooperQualificationRepository $qualifications,
    ) {}

    /**
     * Each trooper's badge by trooper id: its name and the image Cav serves for it (null when Cav sent none it could
     * use). A trooper with no badge that counts is absent.
     *
     * @param  Collection<int, Trooper>  $troopers
     * @return array<int, array{name: string, imageUrl: ?string}>
     */
    public function forSection(Unit $section, Collection $troopers): array
    {
        $withLadder = $troopers->filter(fn (Trooper $trooper) => QualificationBadge::ladderFor($trooper->mos) !== []);

        // Read for everyone on the roll call, not only those with a ladder, so the page costs the same queries
        // whatever MOS its troopers hold.
        $held = $this->qualifications->forTroopers($troopers->pluck('id')->map(fn ($id) => (int) $id)->values()->all());

        if ($held->isEmpty()) {
            return [];
        }

        $played = $this->units->gameOf($section->id);
        $game = $played === null ? null : $this->games->find($played->gameId);
        $badges = [];

        foreach ($withLadder as $trooper) {
            $theirs = $held->get($trooper->id, collect())
                ->filter(fn (TrooperQualification $row) => AwardGame::counts($row->details, $row->same_day_records, $game));

            foreach (QualificationBadge::ladderFor($trooper->mos) as $badge) {
                $row = $theirs->first(fn (TrooperQualification $row) => $row->badge() === $badge);

                if ($row !== null) {
                    $badges[$trooper->id] = ['name' => $badge->value, 'imageUrl' => $row->image_url];

                    break;
                }
            }
        }

        return $badges;
    }
}
