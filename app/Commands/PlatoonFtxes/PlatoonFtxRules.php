<?php

namespace App\Commands\PlatoonFtxes;

use App\Authorization\ScopeResolver;
use App\Kpi\Headcount;
use App\Models\PlatoonFtx;
use App\Models\SectionPractice;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\PlatoonFtxRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitRepository;
use App\Repositories\WeeklyReportRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * The rules every platoon FTX write and the training plan page share (13DEC26), so the page offers exactly what the
 * handlers accept:
 *
 *  - a platoon FTX is scheduled by whoever commands the platoon (its PL or PSG, an acting lead, the company or battalion
 *    above it) or an Admin; a staff grant only reads, and nothing is written while previewing someone else;
 *  - it may stand in for the practice of any of the platoon's own sections in the Cav week it starts in;
 *  - a section's practice can no longer be replaced or put back once its report for the week is sent (AD-12) or the
 *    practice was read from the game servers (its window is history), nor while another FTX replaces it;
 *  - an FTX lasts from {@see MIN_MINUTES} to {@see MAX_HOURS} hours, and starts from the week floor up to a year ahead.
 */
class PlatoonFtxRules
{
    public const MIN_MINUTES = 30;

    public const MAX_HOURS = 12;

    public const MONTHS_AHEAD = 12;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly SectionPracticeRepository $practices,
        private readonly WeeklyReportRepository $reports,
        private readonly PlatoonFtxRepository $ftxes,
        private readonly Headcount $headcount,
    ) {}

    public function mayWrite(User $actor, Unit $platoon): bool
    {
        return $platoon->type === UnitType::Platoon
            && $this->scope->writeScope($actor)->contains($platoon->id)
            && $this->scope->commandsUnit($actor, $platoon);
    }

    /**
     * The platoon's own sections, in tree order.
     *
     * @return Collection<int, Unit>
     */
    public function sectionsOf(Unit $platoon): Collection
    {
        return $this->units->children($platoon)->filter(fn (Unit $unit) => $unit->type === UnitType::Section)->values();
    }

    public static function inRange(DateTimeInterface $start): bool
    {
        $start = CarbonImmutable::instance($start)->utc();

        return ! WeekOf::isBeforeFloor($start) && $start->lessThanOrEqualTo(CarbonImmutable::now('UTC')->addMonthsNoOverflow(self::MONTHS_AHEAD));
    }

    /**
     * Why `$section`'s practice in the week of `$weekStart` cannot be replaced by `$ftx` (null for a new one), or put
     * back on its slot, or null when it can. `$practice` is that week's practice, when there is one.
     */
    public function sectionRefusal(Unit $section, CarbonImmutable $weekStart, ?SectionPractice $practice, ?PlatoonFtx $ftx): ?string
    {
        $name = $section->callsign ?? $section->name;

        if ($this->reports->isSentFor($section->id, $weekStart)) {
            return InvalidPlatoonFtxException::weekSent($name, $weekStart)->getMessage();
        }

        if ($practice?->captured_at !== null) {
            return InvalidPlatoonFtxException::practiceRead($name)->getMessage();
        }

        if ($practice?->replaced_by_ftx_id !== null && $practice->replaced_by_ftx_id !== $ftx?->id) {
            $other = $this->ftxes->find($practice->replaced_by_ftx_id);

            return InvalidPlatoonFtxException::replacedByAnother($name, $other === null ? 'another FTX' : "\"{$other->title}\"")->getMessage();
        }

        return null;
    }

    /**
     * Each of the platoon's sections for the week of `$weekStart`, for the page's ticks: whether `$ftx` stands in for
     * its practice, and why it cannot be changed, if it cannot. A section with nobody placed in it is left out, as the
     * roster leaves it out (#442), unless `$ftx` already stands in for its practice.
     *
     * @return list<array{id: int, name: string, replaced: bool, locked: ?string}>
     */
    public function sectionChoices(Unit $platoon, CarbonImmutable $weekStart, ?PlatoonFtx $ftx): array
    {
        $sections = $this->sectionsOf($platoon);
        $practices = $this->practices->forSections($sections->pluck('id')->map(fn ($id) => (int) $id)->all(), $weekStart)->keyBy('section_id');
        $replaced = $ftx === null ? [] : $practices
            ->filter(fn (SectionPractice $practice) => $practice->replaced_by_ftx_id === $ftx->id)
            ->map(fn (SectionPractice $practice) => (int) $practice->section_id)->values()->all();
        $sections = $this->headcount->withoutEmptyLineUnits($sections, keep: $replaced);

        return $sections->map(function (Unit $section) use ($weekStart, $practices, $ftx) {
            $practice = $practices->get($section->id);

            return [
                'id' => $section->id,
                'name' => $section->callsign ?? $section->name,
                'replaced' => $ftx !== null && $practice?->replaced_by_ftx_id === $ftx->id,
                'locked' => $this->sectionRefusal($section, $weekStart, $practice, $ftx),
            ];
        })->values()->all();
    }
}
