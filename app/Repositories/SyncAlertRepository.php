<?php

namespace App\Repositories;

use App\Models\SyncAlert;
use DateTimeInterface;

/** Sole DB access for `sync_alerts` (AD-2): which syncs S6 has been told are failing. */
interface SyncAlertRepository
{
    /** The alert S6 was sent for `$source`'s current streak of failed runs, or null when none is standing. */
    public function find(string $source): ?SyncAlert;

    /** Remember that S6 was told `$source` has been failing since `$failingSince`. Replaces an earlier one. */
    public function raise(string $source, DateTimeInterface $failingSince): void;

    /** Forget `$source`'s alert, once S6 was told it works again. */
    public function clear(string $source): void;
}
