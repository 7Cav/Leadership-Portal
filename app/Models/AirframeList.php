<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A unit's approved airframes or vehicles (17DEC26): the names its section leaders pick from for each trooper, in the
 * order its leadership gave them. Every unit under it without a list of its own uses it. Portal-owned (AD-22), written
 * only through `AirframeRepository` by the audited `SetAirframeList` Command.
 *
 * @property list<string> $items
 */
#[Fillable(['unit_id', 'kind', 'items'])]
class AirframeList extends Model
{
    /** At most this many names on one list. */
    public const MAX_ITEMS = 40;

    /** The longest name, in characters. */
    public const MAX_NAME = 40;

    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'kind' => AirframeKind::class,
            'items' => 'array',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
