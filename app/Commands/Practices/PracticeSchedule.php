<?php

namespace App\Commands\Practices;

use App\Models\SectionPractice;
use App\Models\SectionPracticeSlot;
use App\Repositories\PlatoonFtxRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\SectionPracticeSlotRepository;
use App\Support\Time\PracticeWindow;
use Carbon\CarbonImmutable;

/**
 * Reads when a section's practice happens in a given week (#392): its slot placed in the week, or that week's one-off
 * move, or nothing when the week was cancelled or the section has no slot. A captured practice answers the window it
 * was captured for, so a later slot change never rewrites it. Read-only; the writes are {@see SetPracticeSlot} and
 * {@see ChangePracticeWeek}.
 */
class PracticeSchedule
{
    public function __construct(
        private readonly SectionPracticeSlotRepository $slots,
        private readonly SectionPracticeRepository $practices,
        private readonly PlatoonFtxRepository $ftxes,
    ) {}

    public function slotOf(int $sectionId): ?SectionPracticeSlot
    {
        return $this->slots->forSection($sectionId);
    }

    /**
     * The week's practice window, or null when the section has no slot or the week's practice is cancelled. Pass the
     * week's practice when the caller has it, to save the read.
     */
    public function windowFor(int $sectionId, CarbonImmutable $weekStart, ?SectionPractice $practice = null, ?SectionPracticeSlot $slot = null): ?PracticeWindow
    {
        $practice ??= $this->practices->find($sectionId, $weekStart);

        if ($practice?->window_start !== null && $practice->window_end !== null && $practice->captured_at !== null) {
            return PracticeWindow::between($practice->window_start, $practice->window_end);
        }

        return $this->scheduledWindow($sectionId, $weekStart, $practice, $slot);
    }

    /**
     * The week's scheduled hour as the slot and the week's move or cancellation place it now, whatever window an earlier
     * capture read (#558: a week first captured over the week so far, before it had a slot, can be captured again over
     * its hour). Null with no slot or a cancelled week.
     */
    public function scheduledWindow(int $sectionId, CarbonImmutable $weekStart, ?SectionPractice $practice = null, ?SectionPracticeSlot $slot = null): ?PracticeWindow
    {
        $practice ??= $this->practices->find($sectionId, $weekStart);
        // The slot in effect that week, from the change history (#630): a later change or removal never rewrites it.
        $placing = $this->slots->placingFor($sectionId, $weekStart);

        // A platoon FTX standing in for the week (13DEC26) is the week's practice, with or without a slot.
        if ($practice?->replaced_by_ftx_id !== null && PracticeWindow::moved($practice->slot_moved_to, $practice->slot_moved_until) !== null) {
            return PracticeWindow::moved($practice->slot_moved_to, $practice->slot_moved_until);
        }

        if ($placing === null || $practice?->slot_cancelled === true) {
            return null;
        }

        return $practice?->slot_moved_to !== null
            ? PracticeWindow::moved($practice->slot_moved_to, $practice->slot_moved_until)
            : PracticeWindow::inWeek($weekStart, $placing[0], $placing[1]);
    }

    /**
     * The roll call's `practiceSlot` prop: the slot and the week's practice, or null when the section has no slot.
     * `effectiveFrom` is the Cav week (`Y-m-d`) the slot starts with when that is after `$weekStart`, else null; the
     * week's `start` is then the slot it had before, or null when it had none.
     *
     * A week a platoon FTX stands in for has `week.ftx` (`{id, title, start, end, threadUrl}`), and is shown even for a
     * section with no slot, whose weekday and start minute are then null.
     *
     * @return array{weekday: int|null, startMinute: int|null, effectiveFrom: string|null, week: array{start: string|null, end: string|null, cancelled: bool, moved: bool, captured: bool, ftx: array<string, mixed>|null}}|null
     */
    public function props(int $sectionId, CarbonImmutable $weekStart, ?SectionPractice $practice): ?array
    {
        $slot = $this->slots->forSection($sectionId);
        // A past week keeps the slot it had, even one removed since (#630).
        $placing = $slot === null ? $this->slots->placingFor($sectionId, $weekStart) : null;
        $practice ??= $this->practices->find($sectionId, $weekStart);

        if ($slot === null && $placing === null && $practice?->replaced_by_ftx_id === null) {
            return null;
        }
        $window = $this->windowFor($sectionId, $weekStart, $practice, $slot);

        return [
            'weekday' => $slot?->weekday ?? $placing[0] ?? null,
            'startMinute' => $slot?->start_minute ?? $placing[1] ?? null,
            'effectiveFrom' => $slot?->startsLater($weekStart) ? $slot->effective_from?->toDateString() : null,
            'week' => [
                'start' => $window?->start->toIso8601ZuluString(),
                'end' => $window?->end->toIso8601ZuluString(),
                'cancelled' => $practice?->slot_cancelled === true,
                'moved' => $practice?->slot_moved_to !== null && $practice->replaced_by_ftx_id === null,
                'captured' => $practice?->captured_at !== null,
                // The platoon FTX standing in for this week's practice (13DEC26), or null.
                'ftx' => $practice?->replaced_by_ftx_id === null ? null : $this->ftxProps($practice),
            ],
        ];
    }

    /** @return array{id: int, title: string, start: string, end: string, threadUrl: ?string}|null */
    private function ftxProps(SectionPractice $practice): ?array
    {
        $ftx = $this->ftxes->find((int) $practice->replaced_by_ftx_id);

        return $ftx === null ? null : [
            'id' => $ftx->id,
            'title' => $ftx->title,
            'start' => $ftx->starts_at->utc()->toIso8601ZuluString(),
            'end' => $ftx->ends_at->utc()->toIso8601ZuluString(),
            'threadUrl' => $ftx->thread_url,
        ];
    }

    /**
     * The slots of `$sectionIds` as `{weekday, startMinute}`, keyed by section id, for the roster and Home rows.
     *
     * @param  list<int>  $sectionIds
     * @return array<int, array{weekday: int, startMinute: int}>
     */
    public function slotsOf(array $sectionIds): array
    {
        return $this->slots->forSections($sectionIds)
            ->map(fn (SectionPracticeSlot $slot) => ['weekday' => $slot->weekday, 'startMinute' => $slot->start_minute])
            ->all();
    }
}
