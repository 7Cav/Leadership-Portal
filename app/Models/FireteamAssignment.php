<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One trooper's fireteam role in a section: a fireteam leader (FTL), or a member of the FTL `leader_trooper_id` names.
 * A leader's `team` is the letter their fireteam goes by (0 = Alpha), null on members and on leaders lettered before
 * letters were kept.
 * Portal-owned (AD-22), written only through `FireteamRepository` by the audited `SetFireteamRole` Command.
 */
#[Fillable(['section_id', 'trooper_id', 'role', 'leader_trooper_id', 'team'])]
class FireteamAssignment extends Model
{
    protected function casts(): array
    {
        return [
            'role' => FireteamRole::class,
            'section_id' => 'integer',
            'trooper_id' => 'integer',
            'leader_trooper_id' => 'integer',
            'team' => 'integer',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'section_id');
    }
}
