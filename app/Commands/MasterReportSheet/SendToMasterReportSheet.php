<?php

namespace App\Commands\MasterReportSheet;

/**
 * Post one sent report to S6 HQ's Master report sheet (#185): a staff report (`staff_report`) or a section's weekly
 * report (`weekly_report`), by id. Queued by the send, never part of it.
 */
final readonly class SendToMasterReportSheet
{
    public const STAFF_REPORT = 'staff_report';

    public const WEEKLY_REPORT = 'weekly_report';

    public function __construct(public string $kind, public int $reportId) {}
}
