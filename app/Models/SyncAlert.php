<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A sync S6 was told is failing (`sync_alerts`), kept until S6 is told it works again. Written only by
 * `Repositories\SyncAlertRepository`, so nothing is mass-assignable.
 *
 * @property string $source
 * @property Carbon $failing_since
 * @property Carbon $alerted_at
 */
#[Fillable([])]
class SyncAlert extends Model
{
    protected $primaryKey = 'source';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'failing_since' => 'datetime',
            'alerted_at' => 'datetime',
        ];
    }
}
