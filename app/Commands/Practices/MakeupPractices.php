<?php

namespace App\Commands\Practices;

use App\Models\GameServer;
use App\Models\SectionPractice;
use App\Models\SectionPracticeSlot;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\GameRepository;
use App\Repositories\GameServerRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\SectionPracticeSlotRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitGame;
use App\Repositories\UnitRepository;
use App\Support\Time\PracticeWindow;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The make-up finder (0.9.0): the other sections' practices a trooper who owes a make-up could attend. Attending another
 * section's practice is a make-up for their own section's practice that Cav week (see `app/Rollcall/README.md`,
 * "Captured marks and makeups"), so the section leader can point them to one of these.
 *
 * Which practices: every other line section, in any battalion, that plays the same game as `$section` (its own or the
 * nearest unit's above it, {@see UnitGame}), has someone serving placed in it, and has a practice slot in the running Cav
 * week. Each is placed where the week really holds it: a one-off move ({@see ChangePracticeWeek}) wins over the slot, and
 * a cancelled week is left out. A slot that only starts in a later week counts as the one it replaces, or none.
 *
 * What it answers ({@see forSection()}), which the roll call receives once per page as `makeupPractices`, the same for
 * every trooper on it:
 * - `state`: `listed`, or `no_game` when the section plays no game, so no other section can share one. Only `listed`
 *   has practices.
 * - `game`: the game's name, null for `no_game`.
 * - `week`: the Cav week (`Y-m-d`) the practices are in. When every practice of the running week has ended, the next
 *   week's are listed instead, so the leader still has somewhere to send the trooper.
 * - `servers`: the names of the game's selected training servers, the ones every section shares, oldest first. Empty
 *   when none is selected.
 * - `items`: `[{sectionId, designation, start, ended, moved}]`, the practices still to come first, then the ones whose
 *   hour has ended, each earliest first: `start` as an ISO 8601 UTC time, `ended` once its hour is over (as of `$now`),
 *   `moved` when the week's practice was moved off its slot.
 *
 * Read-only, and a fixed number of queries however many sections play the game: the tree, the headcounts, the slots,
 * the week's practice rows (twice with next week) and the servers, each once.
 */
class MakeupPractices
{
    public const LISTED = 'listed';

    public const NO_GAME = 'no_game';

    public function __construct(
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly SectionPracticeSlotRepository $slots,
        private readonly SectionPracticeRepository $practices,
        private readonly GameRepository $games,
        private readonly GameServerRepository $servers,
    ) {}

    /**
     * @return array{state: string, game: ?string, week: string, servers: list<string>, items: list<array{sectionId: int, designation: string, start: string, ended: bool, moved: bool}>}
     */
    public function forSection(Unit $section, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $week = WeekOf::start($now);
        $tree = $this->units->tree();
        $played = UnitGame::resolve($tree);
        $gameId = $played[$section->id]->gameId ?? null;
        $game = $gameId === null ? null : $this->games->find($gameId);

        if ($game === null) {
            return ['state' => self::NO_GAME, 'game' => null, 'week' => $week->toDateString(), 'servers' => [], 'items' => []];
        }

        // A section nobody serves in holds no practice, whatever slot it still has.
        $counts = $this->troopers->countsBySection();
        $others = $tree
            ->filter(fn (Unit $unit) => $unit->type === UnitType::Section && $unit->isLine() && $unit->id !== $section->id)
            ->filter(fn (Unit $unit) => ($played[$unit->id]->gameId ?? null) === $game->id && $counts->get($unit->id, 0) > 0)
            ->keyBy('id');
        $slots = $others->isEmpty() ? collect() : $this->slots->forSections($others->keys()->all());

        $items = $this->week($others, $slots, $week, $now);

        // Nothing left to attend this week: next week's, so the trooper still has somewhere to go.
        if ($items !== [] && ! in_array(false, array_column($items, 'ended'), true)) {
            $week = WeekOf::next($week);
            $items = $this->week($others, $slots, $week, $now);
        }

        return [
            'state' => self::LISTED,
            'game' => $game->name,
            'week' => $week->toDateString(),
            'servers' => $this->servers->trainingServersFor($game)->map(fn (GameServer $server) => $server->name)->values()->all(),
            'items' => $items,
        ];
    }

    /**
     * The week's practices of `$sections`, still to come first, then the ended ones, each earliest first.
     *
     * @param  Collection<int, Unit>  $sections
     * @param  Collection<int, SectionPracticeSlot>  $slots
     * @return list<array{sectionId: int, designation: string, start: string, ended: bool, moved: bool}>
     */
    private function week(Collection $sections, Collection $slots, CarbonImmutable $week, CarbonImmutable $now): array
    {
        if ($slots->isEmpty()) {
            return [];
        }

        $practices = $this->practices->forSections($slots->keys()->all(), $week);

        return $slots
            ->map(function (SectionPracticeSlot $slot) use ($sections, $practices, $week, $now) {
                $window = $this->window($slot, $practices->get($slot->section_id), $week);

                return $window === null ? null : [
                    'sectionId' => $slot->section_id,
                    'designation' => $sections[$slot->section_id]->callsign ?? $sections[$slot->section_id]->name,
                    'start' => $window->start->toIso8601ZuluString(),
                    'ended' => $window->hasEnded($now),
                    'moved' => $practices->get($slot->section_id)?->slot_moved_to !== null,
                ];
            })
            ->filter()
            ->sortBy([['ended', 'asc'], ['start', 'asc'], ['designation', 'asc']])
            ->values()
            ->all();
    }

    /** Where the week holds the section's practice: the one-off move, else the slot in effect; null when cancelled or none. */
    private function window(SectionPracticeSlot $slot, ?SectionPractice $practice, CarbonImmutable $week): ?PracticeWindow
    {
        // A platoon FTX standing in for the week (13DEC26) places it over the FTX, cancelled or not.
        if ($practice?->replaced_by_ftx_id !== null && PracticeWindow::moved($practice->slot_moved_to, $practice->slot_moved_until) !== null) {
            return PracticeWindow::moved($practice->slot_moved_to, $practice->slot_moved_until);
        }

        if ($practice?->slot_cancelled === true) {
            return null;
        }

        if ($practice?->slot_moved_to !== null) {
            return PracticeWindow::moved($practice->slot_moved_to, $practice->slot_moved_until);
        }

        $placing = $slot->placingFor($week);

        return $placing === null ? null : PracticeWindow::inWeek($week, $placing[0], $placing[1]);
    }
}
