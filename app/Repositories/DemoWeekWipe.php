<?php

namespace App\Repositories;

use App\Commands\Demo\WipeDemoWeekHandler;
use App\Models\Attendance;
use App\Models\CrossSectionSighting;
use App\Models\PracticeCapturePlayer;
use App\Models\RollcallReply;
use App\Models\SectionPractice;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The writes behind demo mode's "Wipe demo changes" ({@see WipeDemoWeekHandler}): one section's week,
 * put back as it was before demo mode went on (`$since`). Only what was made, sent, posted or confirmed at or after
 * `$since` goes; a row that existed before keeps its values, even one changed during the demo.
 */
class DemoWeekWipe
{
    /**
     * Unsend the section's report for the week and unconfirm its practice when either happened during the demo, so the
     * week can change again. Answers whether the report was sent or deleted.
     */
    public function reopen(int $sectionId, CarbonImmutable $week, CarbonImmutable $since): array
    {
        return DB::transaction(function () use ($sectionId, $week, $since) {
            $done = ['report' => null];
            $report = WeeklyReport::query()->where('unit_id', $sectionId)->where('week_start', $week)->lockForUpdate()->first();

            if ($report !== null && $report->created_at?->greaterThanOrEqualTo($since)) {
                $report->delete();
                $done['report'] = 'deleted';
            } elseif ($report !== null && $report->sent_at?->greaterThanOrEqualTo($since)) {
                $report->forceFill(['status' => WeeklyReportStatus::Draft, 'sent_at' => null, 'sent_by' => null])->save();
                $done['report'] = 'unsent';
            }

            $practice = $this->practice($sectionId, $week);

            if ($practice?->confirmed_at?->greaterThanOrEqualTo($since)) {
                $practice->forceFill(['confirmed_at' => null, 'confirmed_by' => null])->save();
            }

            return $done;
        });
    }

    /** The trooper ids of the guests a leader added at the week's practice during the demo. */
    public function guestsAddedSince(int $sectionId, CarbonImmutable $week, CarbonImmutable $since): array
    {
        $practice = $this->practice($sectionId, $week);

        return $practice === null ? [] : CrossSectionSighting::query()
            ->where('section_practice_id', $practice->id)
            ->where('source', CrossSectionSighting::SOURCE_MANUAL)
            ->where('created_at', '>=', $since)
            ->pluck('trooper_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Remove what the demo made on the week's practice: marks, replies, sightings and capture rows made since `$since`;
     * the practice itself when it was made then, or else its posted and created stamps from then.
     *
     * @return array{marks: int, practiceRemoved: bool}
     */
    public function wipePractice(int $sectionId, CarbonImmutable $week, CarbonImmutable $since): array
    {
        return DB::transaction(function () use ($sectionId, $week, $since) {
            $practice = SectionPractice::query()->where('section_id', $sectionId)->where('week_start', $week)->lockForUpdate()->first();

            if ($practice === null) {
                return ['marks' => 0, 'practiceRemoved' => false];
            }

            $made = $practice->created_at?->greaterThanOrEqualTo($since) ?? false;
            $marks = Attendance::query()->where('section_practice_id', $practice->id)
                ->when(! $made, fn ($query) => $query->where('created_at', '>=', $since))
                ->delete();

            if ($made) {
                $practice->delete();

                return ['marks' => $marks, 'practiceRemoved' => true];
            }

            RollcallReply::query()->where('section_practice_id', $practice->id)->where('created_at', '>=', $since)->delete();
            CrossSectionSighting::query()->where('section_practice_id', $practice->id)->where('created_at', '>=', $since)->delete();
            PracticeCapturePlayer::query()->where('section_practice_id', $practice->id)->where('created_at', '>=', $since)->delete();

            $stamps = [];

            if ($practice->rollcall_posted_at?->greaterThanOrEqualTo($since)) {
                $stamps += ['rollcall_posted_at' => null, 'rollcall_posted_by' => null, 'rollcall_thread_url' => null, 'rollcall_post_undo' => null];
            }

            if ($practice->rollcall_created_at?->greaterThanOrEqualTo($since)) {
                $stamps += ['rollcall_created_at' => null, 'rollcall_created_by' => null];
            }

            if ($stamps !== []) {
                $practice->forceFill($stamps)->save();
            }

            return ['marks' => $marks, 'practiceRemoved' => false];
        });
    }

    private function practice(int $sectionId, CarbonImmutable $week): ?SectionPractice
    {
        return SectionPractice::query()->where('section_id', $sectionId)->where('week_start', $week)->first();
    }
}
