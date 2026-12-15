<?php

namespace App\Integration\MasterReportSheet;

use RuntimeException;

/**
 * The Master report sheet endpoint did not take a record: not configured, unreachable, an HTTP error, a redirect that
 * would resend the record, or an answer that says it failed. Every message is written here and names no URL, key or
 * record content, because the queued send logs it and `failed_jobs` keeps it.
 */
class MasterReportSheetUnavailable extends RuntimeException
{
    public static function misconfigured(): self
    {
        return new self('The Master report sheet is not configured: MASTER_REPORT_SHEET_URL (https) and MASTER_REPORT_SHEET_API_KEY must both be set.');
    }

    public static function unreachable(string $why): self
    {
        // Not the transport's own message: it can quote the URL it failed on.
        return new self("The Master report sheet could not be reached ({$why}).");
    }

    public static function httpError(int $status): self
    {
        return new self("The Master report sheet answered HTTP {$status}.");
    }

    public static function refused(string $why): self
    {
        return new self("The Master report sheet did not take the record: {$why}.");
    }
}
