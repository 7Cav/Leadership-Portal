<?php

namespace App\Repositories;

use App\Commands\Demo\DeleteDemoRecordHandler;
use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\CrossSectionSighting;
use App\Models\PracticeCapturePlayer;
use App\Models\RollcallReply;
use App\Models\SectionPractice;
use App\Models\StaffReport;
use App\Models\WeeklyReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The reads and writes behind demo mode's delete buttons ({@see DeleteDemoRecordHandler}): one record at a time, as if
 * it never happened. The handler decides whether a record may go; this class only finds and removes rows.
 */
class DemoRecordDeletes
{
    public function practice(int $sectionId, CarbonImmutable $week): ?SectionPractice
    {
        return SectionPractice::query()->where('section_id', $sectionId)->where('week_start', $week)->first();
    }

    public function report(int $sectionId, CarbonImmutable $week): ?WeeklyReport
    {
        return WeeklyReport::query()->where('unit_id', $sectionId)->where('week_start', $week)->first();
    }

    public function staffReport(int $trooperId, CarbonImmutable $week): ?StaffReport
    {
        return StaffReport::query()->where('trooper_id', $trooperId)->where('week_start', $week)->first();
    }

    /**
     * Whether anything on the practice was there before `$since`: the practice row itself when it holds no data yet
     * does not count, so a roll call made during the demo on a practice the hourly read had already opened can go.
     */
    public function hasRowsBefore(SectionPractice $practice, CarbonImmutable $since): bool
    {
        foreach ([Attendance::class, RollcallReply::class, CrossSectionSighting::class, PracticeCapturePlayer::class] as $model) {
            if ($model::query()->where('section_practice_id', $practice->id)->where('created_at', '<', $since)->exists()) {
                return true;
            }
        }

        foreach (['rollcall_created_at', 'rollcall_posted_at', 'captured_at', 'confirmed_at'] as $stamp) {
            if ($practice->{$stamp} !== null && $practice->{$stamp}->lessThan($since)) {
                return true;
            }
        }

        return false;
    }

    /** The trooper ids seen at the practice from another section (guests and staff, by hand or by a server read). */
    public function sightedTroopers(SectionPractice $practice, ?string $source = null): array
    {
        return CrossSectionSighting::query()->where('section_practice_id', $practice->id)
            ->when($source !== null, fn ($query) => $query->where('source', $source))
            ->pluck('trooper_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** The practice and everything on it. Answers how many marks went. */
    public function deletePractice(SectionPractice $practice): int
    {
        return DB::transaction(function () use ($practice) {
            // Attendance restricts the delete; replies, signatures, sightings and capture rows cascade with the practice.
            $marks = Attendance::query()->where('section_practice_id', $practice->id)->delete();
            $practice->delete();

            return $marks;
        });
    }

    /** The section's report for the week, and the practice's confirmation made with it. */
    public function deleteReport(WeeklyReport $report, ?SectionPractice $practice, CarbonImmutable $since): void
    {
        DB::transaction(function () use ($report, $practice, $since) {
            $report->delete();

            if ($practice?->confirmed_at?->greaterThanOrEqualTo($since)) {
                $practice->forceFill(['confirmed_at' => null, 'confirmed_by' => null])->save();
            }
        });
    }

    /**
     * What a made-up server read wrote on its practice: the automatic marks, the players it saw, the sightings it
     * recorded and the capture stamps. A leader's own marks stay. Answers how many marks went.
     */
    public function clearServerRead(SectionPractice $practice): int
    {
        return DB::transaction(function () use ($practice) {
            $marks = Attendance::query()->where('section_practice_id', $practice->id)->where('source', AttendanceSource::Auto)->delete();
            PracticeCapturePlayer::query()->where('section_practice_id', $practice->id)->delete();
            CrossSectionSighting::query()->where('section_practice_id', $practice->id)->where('source', '!=', CrossSectionSighting::SOURCE_MANUAL)->delete();
            $practice->forceFill(['captured_at' => null, 'capture_source' => null, 'server_ref' => null, 'window_start' => null, 'window_end' => null])->save();

            return $marks;
        });
    }

    public function deleteStaffReport(StaffReport $report): void
    {
        $report->delete();
    }
}
