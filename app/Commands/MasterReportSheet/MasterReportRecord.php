<?php

namespace App\Commands\MasterReportSheet;

use App\Commands\StaffReports\StaffReportSheetRow;
use App\Integration\MasterReportSheet\MasterReportSheetApi;
use App\Models\StaffReport;
use App\Models\Trooper;
use App\Models\UnaccountedReason;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\WeeklyReport;
use App\Support\Time\WeekOf;
use Illuminate\Support\Collection;

/**
 * A sent report as one record for S6 HQ's Master report sheet endpoint (#185): `{type, data}`, `data` keyed and ordered
 * as the endpoint's contract names the sheet's columns.
 *
 * - `battalion`: a battalion HQ staff report, ACD included (ACD's in the `acd` fields).
 * - `staff`: a platoon or company HQ staff report.
 * - `section`: a section's weekly report.
 *
 * Staff records hold what the reports sheet's tabs hold ({@see StaffReportSheetRow}, one definition for both routes),
 * with the dates as `2026-10-16`. The staff record has no field for the other events, which the tab keeps in a column
 * of its own, so they end the platoon's or company's notes ("Other events: ..."). Email and score stay empty: the portal
 * has neither.
 */
final class MasterReportRecord
{
    /**
     * @param  Collection<int, Unit>  $units  the org tree keyed by id
     * @return array{type: string, data: array<string, string>}
     */
    public static function forStaffReport(StaffReport $report, Trooper $trooper, Unit $hq, Collection $units): array
    {
        if ($hq->type === UnitType::Battalion) {
            return ['type' => MasterReportSheetApi::TYPE_BATTALION, 'data' => StaffReportSheetRow::battalionFields($report, $trooper, $hq, isoDates: true)];
        }

        $data = StaffReportSheetRow::staffFields($report, $trooper, $hq, $units, isoDates: true);
        $events = StaffReportSheetRow::otherEvents($report);

        if ($events !== '') {
            $notes = $hq->type === UnitType::Platoon ? 'platoonNotes' : 'companyNotes';
            $data[$notes] = trim($data[$notes]."\nOther events: ".$events);
        }

        return ['type' => MasterReportSheetApi::TYPE_STAFF, 'data' => $data];
    }

    /**
     * A section's sent weekly report. `$sender` is the forum name of who sent it; `$names` the forum names of the
     * troopers it lists as unaccounted, by trooper id.
     *
     * @param  Collection<int, Unit>  $units  the org tree keyed by id
     * @param  array<int, string>  $names
     * @return array{type: string, data: array<string, string>}
     */
    public static function forSectionReport(WeeklyReport $report, Unit $section, Collection $units, string $sender, array $names): array
    {
        $platoon = StaffReportSheetRow::ancestor($section, UnitType::Platoon, $units);
        $company = StaffReportSheetRow::ancestor($section, UnitType::Company, $units);
        $battalion = StaffReportSheetRow::ancestor($section, UnitType::Battalion, $units);
        [$modern, $past] = StaffReportSheetRow::companyNames($company, $battalion);

        return ['type' => MasterReportSheetApi::TYPE_SECTION, 'data' => [
            'lastname' => $sender,
            'weekEnding' => WeekOf::start($report->week_start)->addDays(6)->toDateString(),
            'battalion' => StaffReportSheetRow::designation($battalion),
            'modernPhonicsCompany' => $modern,
            'pastPhonicsCompany' => $past,
            'platoon' => (string) $platoon?->name,
            'section' => (string) $section->name,
            'unaccountedTroopers' => self::unaccounted($report->unaccounted ?? [], $names),
            'trainingSubject' => (string) $report->training_subject,
            'sectionNotes' => (string) $report->notes,
        ]];
    }

    /** SHA-256 over the record, so the same record is never sent twice and an edited one is. */
    public static function digest(array $record): string
    {
        return hash('sha256', json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * "Okafor.B (Sick); Reyes.M (No notice, follow-up booked)", or "None".
     *
     * @param  list<array{trooper_id: int, reason: string}>  $rows
     * @param  array<int, string>  $names
     */
    private static function unaccounted(array $rows, array $names): string
    {
        $parts = array_map(function (array $row) use ($names) {
            $name = $names[(int) $row['trooper_id']] ?? '#'.$row['trooper_id'];
            $reason = UnaccountedReason::tryFrom((string) $row['reason'])?->label() ?? (string) $row['reason'];

            return "{$name} ({$reason})";
        }, $rows);

        return $parts === [] ? 'None' : implode('; ', $parts);
    }
}
