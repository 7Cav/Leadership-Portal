<?php

namespace App\Commands\Retention;

use Carbon\CarbonImmutable;

/**
 * Remove what is past its retention period (#1089, `portal:purge-departed`), counted back from `$now`. `$dryRun`
 * counts what would go and writes nothing: no rows, no files, no run, no audit entry.
 */
final readonly class PurgeDepartedData
{
    public function __construct(
        public CarbonImmutable $now,
        public bool $dryRun = false,
    ) {}
}
