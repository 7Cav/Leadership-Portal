<?php

namespace App\Models;

use App\Rollcall\IcsMessage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The ICS message a unit's leaders wrote (B/2-7 feedback): the text a section sends a trooper who has just joined it,
 * with codes such as `{{display_name}}` filled in per trooper ({@see IcsMessage}). One per unit; a
 * section without one uses the nearest unit above it that has one. Written only by `IcsRepository`.
 */
#[Fillable(['unit_id', 'body', 'updated_by'])]
class IcsTemplate extends Model
{
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
