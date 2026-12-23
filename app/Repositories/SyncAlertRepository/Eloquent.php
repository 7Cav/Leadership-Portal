<?php

namespace App\Repositories\SyncAlertRepository;

use App\Models\SyncAlert;
use App\Repositories\SyncAlertRepository;
use DateTimeInterface;

class Eloquent implements SyncAlertRepository
{
    public function find(string $source): ?SyncAlert
    {
        return SyncAlert::query()->find($source);
    }

    public function raise(string $source, DateTimeInterface $failingSince): void
    {
        SyncAlert::query()->updateOrInsert(
            ['source' => $source],
            ['failing_since' => $failingSince, 'alerted_at' => now()],
        );
    }

    public function clear(string $source): void
    {
        SyncAlert::query()->whereKey($source)->delete();
    }
}
