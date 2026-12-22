<?php

namespace App\Rollcall;

use App\Models\AwardGame;
use App\Models\Game;
use App\Models\Trooper;
use App\Models\TrooperCallsign;
use App\Models\TrooperQualification;
use App\Models\Unit;
use App\Repositories\CallsignRepository;
use App\Repositories\GameRepository;
use App\Repositories\TrooperQualificationRepository;
use App\Repositories\UnitRepository;

/**
 * Aviator callsigns (17DEC26). A trooper's callsign belongs to an AO: the game their primary unit plays, its own or the
 * nearest unit's above it. The unit that sets that game is the AO's top unit, and its HQ is the AO staff: Company HQ for
 * a company that plays a game of its own, Battalion HQ once a battalion does. Only the AO staff (and Admins) read the
 * story behind a callsign; everyone who sees the trooper sees the callsign, and `{{wings_callsign}}` prints it on the
 * roll call. A trooper keeps a callsign per game, so one with wings in several AOs can hold several.
 *
 * A callsign asks for wings (an Aviator or Aircrew badge on the milpac) earned in the AO's game, read as
 * `{{qualification}}` reads it ({@see AwardGame::counts()}) whatever the trooper's MOS. The AO's HQ may override that and
 * give one to a trooper without them.
 *
 * Read-only. Who counts as AO staff is the caller's to say, from the ScopeResolver
 * (`commandsUnit()` on {@see aoOf()}'s unit).
 */
final class TrooperCallsigns
{
    public function __construct(
        private readonly UnitRepository $units,
        private readonly GameRepository $games,
        private readonly CallsignRepository $callsigns,
        private readonly TrooperQualificationRepository $qualifications,
    ) {}

    /**
     * The AO of the trooper's primary unit: the game it plays and the unit that sets that game. Null for a trooper not
     * placed, or placed where no unit up the chain plays a game.
     *
     * @return array{game: Game, unit: Unit}|null
     */
    public function aoOf(Trooper $trooper): ?array
    {
        return $trooper->primary_section_id === null ? null : $this->aoOfUnit((int) $trooper->primary_section_id);
    }

    /**
     * The AO a unit sits in, as {@see aoOf()}.
     *
     * @return array{game: Game, unit: Unit}|null
     */
    public function aoOfUnit(int $unitId): ?array
    {
        $played = $this->units->gameOf($unitId);
        $game = $played === null ? null : $this->games->find($played->gameId);
        $unit = $played === null ? null : ($played->from ?? $this->units->find($played->unitId));

        return $game === null || $unit === null ? null : ['game' => $game, 'unit' => $unit];
    }

    /**
     * Whether the trooper holds wings earned in the game: any Aviator or Aircrew badge in the cache the daily
     * qualification sync keeps, whose citation, same-day records or prior course name the game, or name no game at all.
     * Never in a game the regiment flies nothing in ({@see TrooperQualification::countsIn()}).
     */
    public function hasWings(Trooper $trooper, Game $game): bool
    {
        return $this->qualifications->forTroopers([$trooper->id])->get($trooper->id, collect())
            ->contains(fn (TrooperQualification $row) => ($row->badge()?->isWings() ?? false) && $row->countsIn($game));
    }

    /** Who reads the stories of an AO, in words: the HQ of the unit that sets its game, such as "Company HQ". */
    public static function staffLabel(Unit $aoUnit): string
    {
        return ucfirst($aoUnit->type->value).' HQ';
    }

    /**
     * The callsign each trooper holds in the AO of `$section`, keyed by trooper id, for `{{wings_callsign}}`.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, string>
     */
    public function forSection(Unit $section, array $trooperIds): array
    {
        $played = $this->units->gameOf($section->id);

        return $played === null ? [] : $this->callsigns->callsignsIn($played->gameId, $trooperIds);
    }

    /**
     * The trooper page's `callsign` prop. `$isStaff` says whether the viewer is the AO's staff, who alone get the story;
     * `$canEdit` whether they may change it now (not in a view-as preview or the tutorial). Null when there is nothing
     * to show this viewer: no AO and no callsign anywhere, or no callsign and nothing they may add.
     *
     * @return array<string, mixed>|null
     */
    public function panelProps(Trooper $trooper, bool $isStaff, bool $canEdit): ?array
    {
        $ao = $this->aoOf($trooper);
        $rows = $this->callsigns->allFor($trooper->id);
        $own = $ao === null ? null : ($rows[$ao['game']->id] ?? null);
        $own = $own?->callsign === null ? null : $own;
        $canEdit = $canEdit && $isStaff && $ao !== null;

        $others = [];
        foreach ($rows as $gameId => $row) {
            if ($row->callsign !== null && ($ao === null || $gameId !== $ao['game']->id)) {
                $others[] = ['game' => $this->games->find($gameId)?->name ?? 'A game since removed', 'callsign' => $row->callsign];
            }
        }

        if ($own === null && $others === [] && ! $canEdit) {
            return null;
        }

        return [
            'ao' => $ao === null ? null : [
                'game' => $ao['game']->name,
                'unit' => $ao['unit']->callsign ?? $ao['unit']->name,
                'staff' => self::staffLabel($ao['unit']),
            ],
            'callsign' => $own?->callsign,
            'hasStory' => $own !== null && ($own->story !== null || $own->story_unknown),
            // The story only ever leaves the server for the AO's staff.
            'story' => $isStaff ? $own?->story : null,
            'storyUnknown' => $isStaff ? (bool) $own?->story_unknown : null,
            // Whether they hold wings earned in the AO's game, and whether the AO's HQ gave the callsign without them.
            'hasWings' => $isStaff && $ao !== null ? $this->hasWings($trooper, $ao['game']) : null,
            'wingsOverride' => $isStaff ? (bool) $own?->wings_override : null,
            'others' => $others,
            'isStaff' => $isStaff && $ao !== null,
            'canEdit' => $canEdit,
            'maxCallsign' => TrooperCallsign::MAX_CALLSIGN,
            'maxStory' => TrooperCallsign::MAX_STORY,
        ];
    }
}
