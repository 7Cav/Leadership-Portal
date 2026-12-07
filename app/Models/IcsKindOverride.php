<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A section leader picked which ICS a trooper gets (07DEC26): new trooper, re-enlistment or incoming transfer, in place
 * of the kind the portal read from how they arrived. One per trooper and section. Written only by `IcsRepository`,
 * through the audited `SetIcsKind` Command.
 */
#[Fillable(['trooper_id', 'unit_id', 'type', 'from_unit', 'set_by'])]
class IcsKindOverride extends Model
{
    protected function casts(): array
    {
        return [
            'type' => ArtifactType::class,
        ];
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by');
    }
}
