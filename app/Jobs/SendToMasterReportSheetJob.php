<?php

namespace App\Jobs;

use App\Commands\MasterReportSheet\SendToMasterReportSheet;
use App\Commands\MasterReportSheet\SendToMasterReportSheetHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queued wrapper for posting one sent report to S6 HQ's Master report sheet (#185): the call stays off the request that
 * sent the report, and a failure is retried with growing pauses (a minute, five, fifteen, an hour) before the job gives
 * up. {@see WithoutOverlapping} keyed on the report keeps two runs from posting the same record at once.
 *
 * The payload is the report's kind and id alone: no report content and no credential ever sit on the queue or in
 * `failed_jobs`.
 */
class SendToMasterReportSheetJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public readonly SendToMasterReportSheet $command) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(SendToMasterReportSheetHandler $handler): void
    {
        $handler->handle($this->command);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("master-report-sheet:{$this->command->kind}:{$this->command->reportId}"))->releaseAfter(60)->expireAfter(300)];
    }

    /** A trace for an operator once every retry is spent. The message is the seam's own, which carries no secret. */
    public function failed(Throwable $e): void
    {
        Log::error('A report could not be sent to the Master report sheet after every retry.', [
            'kind' => $this->command->kind,
            'reportId' => $this->command->reportId,
            'exception' => class_basename($e).': '.$e->getMessage(),
        ]);
    }
}
