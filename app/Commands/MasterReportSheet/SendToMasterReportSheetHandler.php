<?php

namespace App\Commands\MasterReportSheet;

use App\Integration\MasterReportSheet\MasterReportSheetApi;
use App\Integration\MasterReportSheet\MasterReportSheetUnavailable;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\WeeklyReportStatus;
use App\Repositories\StaffReportRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use App\Repositories\WeeklyReportRepository;

/**
 * Post one sent report to S6 HQ's Master report sheet ({@see MasterReportRecord}) and note that it went, with a digest
 * of the record (`master_sheet_digest`). A record whose digest matches the one that went last is not sent again, so a
 * retry after a success it did not see, or a report sent again unchanged, adds nothing; an edited report is sent as its
 * new version. A staff report's `sheet_pushed_at` is set too, so its page reads "Sent to the sheet".
 *
 * Nothing happens when the endpoint is not configured, when the report is gone or not sent, for a weekly report of
 * anything but a section (a roll-up has no record type), for a generated demo report, and when the trooper or HQ a
 * staff report names is gone. A failure is rethrown for the queue to retry; the send it came from stands either way.
 *
 * The digest and the time are the send's own bookkeeping, as the Google Sheets copy's are, not a personnel action: not
 * audited (AD-16's carve-out for system jobs). The report's send is.
 */
class SendToMasterReportSheetHandler
{
    public function __construct(
        private readonly MasterReportSheetApi $sheet,
        private readonly StaffReportRepository $staffReports,
        private readonly WeeklyReportRepository $weeklyReports,
        private readonly TrooperRepository $troopers,
        private readonly UnitRepository $units,
        private readonly UserRepository $users,
    ) {}

    /** Whether the endpoint is set up. When it is, staff reports go there and not to the Google Sheets copy. */
    public function isConfigured(): bool
    {
        return $this->sheet->isConfigured();
    }

    /**
     * Returns whether a record was posted.
     *
     * @throws MasterReportSheetUnavailable when the endpoint did not take it
     */
    public function handle(SendToMasterReportSheet $command): bool
    {
        if (! $this->sheet->isConfigured()) {
            return false;
        }

        return match ($command->kind) {
            SendToMasterReportSheet::STAFF_REPORT => $this->staffReport($command->reportId),
            SendToMasterReportSheet::WEEKLY_REPORT => $this->weeklyReport($command->reportId),
            default => false,
        };
    }

    private function staffReport(int $id): bool
    {
        $report = $this->staffReports->findById($id);
        $trooper = $report === null ? null : $this->troopers->find($report->trooper_id);
        $units = $this->units->tree()->keyBy('id');
        $hq = $report?->unit_id === null ? null : $units->get($report->unit_id);

        // An HQ deleted since the send leaves no record type to pick: there is nothing sound to write.
        if ($report === null || $trooper === null || ! $hq instanceof Unit) {
            return false;
        }

        $record = MasterReportRecord::forStaffReport($report, $trooper, $hq, $units);
        $digest = MasterReportRecord::digest($record);

        if ($report->master_sheet_digest === $digest) {
            // Already there as it stands: only the page's marker, which an edit clears, is put back.
            if ($report->sheet_pushed_at === null) {
                $this->staffReports->markSentToMasterSheet($report->id, $digest);
            }

            return false;
        }

        $this->sheet->send($record['type'], $record['data']);
        $this->staffReports->markSentToMasterSheet($report->id, $digest);

        return true;
    }

    private function weeklyReport(int $id): bool
    {
        $report = $this->weeklyReports->findById($id);

        if ($report === null || $report->status !== WeeklyReportStatus::Sent || $report->is_demo) {
            return false;
        }

        $units = $this->units->tree()->keyBy('id');
        $section = $units->get($report->unit_id);

        if (! $section instanceof Unit || $section->type !== UnitType::Section) {
            return false;
        }

        $troopers = array_values(array_map(fn (array $row) => (int) $row['trooper_id'], $report->unaccounted ?? []));
        $names = $this->troopers->byIds($troopers)->map(fn ($trooper) => filled($trooper->username) ? (string) $trooper->username : $trooper->display_name)->all();
        $sender = $report->sent_by === null ? '' : (string) ($this->users->usernamesByIds([(int) $report->sent_by])->get((int) $report->sent_by) ?? '');

        $record = MasterReportRecord::forSectionReport($report, $section, $units, $sender, $names);
        $digest = MasterReportRecord::digest($record);

        if ($report->master_sheet_digest === $digest) {
            return false;
        }

        $this->sheet->send($record['type'], $record['data']);
        $this->weeklyReports->markSentToMasterSheet($report->id, $digest);

        return true;
    }
}
