<?php

namespace App\Repositories;

use App\Models\PlacementSource;
use App\Models\Trooper;
use App\Models\TrooperPlacement;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Sole DB access for the placement history (AD-2, decided 2026-10-27): where each trooper was placed, and when.
 * Written by `TrooperRepository` and `UnitRepository` in the same transaction as the change to
 * `troopers.primary_section_id`, never on its own. Read by the KPI facts, so a past week counts against the section
 * the trooper was in that week, and by the milpac and the roster Sheet to show the moves.
 */
interface TrooperPlacementRepository
{
    /**
     * Record placement changes made at `$at`: for each trooper, the unit they leave and the unit they join (either
     * may be null: a first placement, or a trooper left unplaced). The open row is closed at `$at` and a new open row
     * starts there. A trooper with no history yet gets their old placement recorded first, open-ended into the past,
     * so their earlier weeks still read against it. A change to the same unit records nothing. `$by` is the Admin who
     * made a manual change, kept on the rows it opens (`placed_by`) and closes (`closed_by`) so Placement changes can
     * name them; null for the roster sync. With `$beforeHistory`, a first placement (no old unit, no open row) starts
     * before the history began (`placed_from` null) instead of at `$at`: the first roster sync on a new install.
     *
     * @param  array<int, array{0: ?int, 1: ?int}>  $changes  trooper id => [old unit id, new unit id]
     */
    public function record(array $changes, PlacementSource $source, CarbonInterface $at, ?int $by = null, bool $beforeHistory = false): void;

    /** Whether no placement has been recorded yet: a new install before its first roster sync places anyone. */
    public function isEmpty(): bool;

    /**
     * Every placement of one trooper, oldest first, each with its unit loaded (null for a unit since deleted).
     *
     * @return Collection<int, TrooperPlacement>
     */
    public function historyOf(int $trooperId): Collection;

    /**
     * Since when each of `$trooperIds` has been placed in `$unitId`, keyed by trooper id: the start of their open
     * placement there, or null when it began before the portal kept placement history (or none is open there). One
     * query. The ICS page reads it to tell a trooper who just joined from one who was always there.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, ?CarbonImmutable>
     */
    public function placedSinceIn(int $unitId, array $trooperIds): array;

    /**
     * How each of `$trooperIds` came to be placed in `$unitId` (06DEC26, read by the ICS page): `since`, as
     * {@see placedSinceIn()}, and `from`, the unit of the placement that ended last before it, in another unit. `from` is
     * null when the history has no placement before this one, or only ones in this same unit (out and straight back).
     * A trooper with no open placement there is absent. Two queries.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, array{since: ?CarbonImmutable, from: ?Unit}>
     */
    public function arrivalsIn(int $unitId, array $trooperIds): array;

    /**
     * {@see historyOf()} for every trooper whose placement changed at or after `$since` (and at or before `$until`, when
     * given), with their whole history so a move can be read against the one before it: trooper id => their rows,
     * oldest first, each with its unit and trooper loaded. Two queries, however many troopers. What the Admin's list of placement changes reads.
     *
     * @return Collection<int, Collection<int, TrooperPlacement>>
     */
    public function historiesChangedSince(CarbonInterface $since, ?CarbonInterface $until = null): Collection;

    /**
     * The units, of any type, one trooper was placed in at any moment of the Cav week starting `$weekStart` (audit
     * L3): a placement row that overlaps the week, in the order they were placed there. Read as {@see sectionsByWeek()}
     * reads it: a trooper with no history, or whose open row is not their current `primary_section_id`, is read as
     * placed in their current unit (none when unplaced).
     *
     * @return list<int>
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function unitIdsOfTrooperInWeek(Trooper $trooper, CarbonInterface $weekStart): array;

    /**
     * The unit one trooper was placed in when the Cav week starting `$weekStart` ended (for the running week, where
     * they are placed now): the staff report's "which HQ were they on that week". Read as
     * {@see unitIdsOfTrooperInWeek()} reads the history, and as placed in their current unit when the history only
     * began after the week ended; null when unplaced then.
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function unitOfTrooperAtWeekEnd(Trooper $trooper, CarbonInterface $weekStart): ?int;

    /**
     * {@see unitOfTrooperAtWeekEnd()} for many troopers at once, in one query: trooper id => unit id (null when
     * unplaced then), for every trooper given.
     *
     * @param  Collection<int, Trooper>  $troopers
     * @return array<int, ?int>
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function unitsOfTroopersAtWeekEnd(Collection $troopers, CarbonInterface $weekStart): array;

    /**
     * The troopers placed in `$unitId` when the Cav week starting `$weekStart` ended, by {@see unitOfTrooperAtWeekEnd()}:
     * a past week's HQ staff as they stood then, not as they stand now. Ordered by trooper id.
     *
     * @return list<int>
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function trooperIdsInUnitAtWeekEnd(int $unitId, CarbonInterface $weekStart): array;

    /**
     * {@see trooperIdsInUnitAtWeekEnd()} for many units at once, in a fixed number of queries: unit id => trooper ids,
     * for every unit given (an empty list for one nobody stood in then).
     *
     * @param  list<int>  $unitIds
     * @return array<int, list<int>>
     *
     * @throws InvalidArgumentException when `$weekStart` is not a Saturday 00:00 UTC.
     */
    public function trooperIdsInUnitsAtWeekEnd(array $unitIds, CarbonInterface $weekStart): array;

    /**
     * The sections each trooper was placed in during each Cav week from `$firstWeek` to `$lastWeek`, with their
     * current placement ({@see PlacementWeeks}). A week they were in no section (not placed yet, or on HQ staff or in
     * a group) is absent. A trooper placed nowhere now is left out.
     *
     * A trooper with no history, or whose open row is not their current `primary_section_id` (a placement written
     * around this repository, such as a seeder), is read as placed in their current unit for every week: the rule
     * from before the history existed. One query, however many troopers.
     *
     * @param  iterable<int>|Builder<Trooper>  $troopers  trooper ids, or a query of the troopers
     *
     * @throws InvalidArgumentException when either bound is not a Saturday 00:00 UTC.
     */
    public function sectionsByWeek(iterable|Builder $troopers, CarbonInterface $firstWeek, CarbonInterface $lastWeek): PlacementWeeks;

    /**
     * {@see sectionsByWeek()} for the troopers who count in `$unit` in the week `$lastWeek` (the 2026-10-29 audit): a
     * past week's roster, kept as it stood when that week ended rather than as it stands now. A trooper counts where
     * the history puts them at the end of the week ({@see PlacementWeeks::sectionIn()}), so a trooper who moved during
     * it is on one section's roster, the one they moved to, and a section anywhere under `$unit` must be that one. They
     * must also have served that week: serving now, or gone with a `departed_at` after the week opened. A trooper who
     * left before that date was recorded never counts in a past week. A section deactivated, or under a unit
     * deactivated, before the week ended counts nowhere in it ({@see Unit::activeThrough()}, #1022), as it counted
     * nowhere while the week ran; one deactivated only after the week ended still counts for it. One query, however
     * many troopers.
     *
     * @throws InvalidArgumentException when either bound is not a Saturday 00:00 UTC.
     */
    public function sectionsByWeekWithin(Unit $unit, CarbonInterface $firstWeek, CarbonInterface $lastWeek): PlacementWeeks;

    /**
     * {@see sectionsByWeekWithin()} for the sections `$sectionIds` rather than a subtree: the troopers on those sections'
     * rosters for the week `$lastWeek`, each on the one they ended it in. What a page about several sections' rollcalls
     * reads (the rollcall picker, Home's step matrix), so it agrees with each rollcall. One query.
     *
     * @param  list<int>  $sectionIds
     *
     * @throws InvalidArgumentException when either bound is not a Saturday 00:00 UTC.
     */
    public function sectionsByWeekAmong(array $sectionIds, CarbonInterface $firstWeek, CarbonInterface $lastWeek): PlacementWeeks;

    /**
     * The units that had someone in them in each Cav week from `$firstWeek` to `$lastWeek` (#442), by week start
     * (Y-m-d), read as a past week's roster reads them ({@see sectionsByWeekWithin()}, the 2026-10-29 audit), so the
     * report chain waits on the sections whose rollcall lists someone that week: a section when someone ended the week
     * in it ({@see PlacementWeeks::sectionIn()}), and another unit (HQ staff, a group) when someone was in it at any
     * moment of the week. A trooper who left the Cav counts for the weeks that opened before their `departed_at`, and
     * one who left before that date was recorded counts for none. A trooper whose join date (`tis`) falls after a week
     * does not count for it, as {@see TrooperRepository::onRollcall()} leaves them off it.
     *
     * A serving trooper with no history, or whose open row is not their current `primary_section_id`, counts in their
     * current unit for every week (the rule from before the history existed), and their rows are not read. A trooper
     * placed nowhere now with no open row (moved out of every unit) counts through their closed rows, the one case a
     * past roster does not list (it reads only troopers placed now). One query, however many weeks. Each week's ids
     * ascending.
     *
     * @return array<string, list<int>> every week of the span, earliest first
     *
     * @throws InvalidArgumentException when either bound is not a Saturday 00:00 UTC.
     */
    public function unitIdsPlacedByWeek(CarbonInterface $firstWeek, CarbonInterface $lastWeek): array;

    /**
     * Where each trooper ended each Cav week from `$firstWeek` to `$lastWeek`, read as {@see unitIdsPlacedByWeek()}
     * reads the history: the section they ended the week in, or else the last other unit (HQ staff, a group) they were
     * in during it. The strength trends and a past week's report rebuild that week's headcount from it
     * (`Kpi\Headcount::forUnit()`). Same troopers, the same join date rule and the same one query
     * as {@see unitIdsPlacedByWeek()}, however many weeks.
     *
     * @return array<string, array<int, int>> by week start (Y-m-d), earliest first: trooper id => unit id
     *
     * @throws InvalidArgumentException when either bound is not a Saturday 00:00 UTC.
     */
    public function unitOfEachTrooperByWeek(CarbonInterface $firstWeek, CarbonInterface $lastWeek): array;

    /**
     * {@see unitOfEachTrooperByWeek()} for the troopers `$trooperIds` only, by trooper: where each ended each Cav week
     * from `$firstWeek` to `$lastWeek`, the section they ended it in or else the last other unit (HQ staff, a group)
     * they were in during it. A week they were placed nowhere is absent, and so is a trooper placed nowhere now. Read
     * as {@see sectionsByWeek()} reads the history, so the two agree. One query, however many troopers and weeks.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, array<string, int>> trooper id => week start (Y-m-d) => unit id
     *
     * @throws InvalidArgumentException when either bound is not a Saturday 00:00 UTC.
     */
    public function unitsOfTroopersByWeek(array $trooperIds, CarbonInterface $firstWeek, CarbonInterface $lastWeek): array;

    /**
     * Which of `$trooperIds` moved out of `$unitId` from `$from` up to (not including) `$until`, and were not back in
     * it by `$until`: their last placement row there closed in that span. One who left and came back inside the span,
     * or is still placed there, is not among them. One query. Read for the weekly report's suggested reason ("moved
     * out this week").
     *
     * @param  list<int>  $trooperIds
     * @return list<int>
     */
    public function leftUnitBetween(int $unitId, array $trooperIds, CarbonInterface $from, CarbonInterface $until): array;

    /**
     * What starts a trooper's first Cav week somewhere new, for each of `$trooperIds`, from `$from` up to (not
     * including) `$until`, in one query (2026-10-30, read by `Kpi\AutoExcused`):
     *
     * - `transfer`: placed into a section, the start of a placement row in a unit of type section. A placement from
     *   before the history began (`placed_from` null) is not one. Nor is a move back into the section the trooper was
     *   already in when that Cav week began, or a stay they left again before the week was over: out and straight
     *   back is most likely a wrong milpac edit put right;
     * - `recruit`: joined the Cav, by their join date (`troopers.tis`).
     *
     * @param  list<int>  $trooperIds
     * @return array<int, list<array{at: CarbonImmutable, kind: string}>> trooper id => the events, oldest first
     */
    public function firstWeekEventsBetween(array $trooperIds, CarbonInterface $from, CarbonInterface $until): array;
}
