<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A unit's patch (#757): the portal's PNG of it on the private `unit-patches` disk (`path`, a name the portal made
 * up), its size in pixels and its SHA-256. `source` is `upload` or `wiki`, with `source_url` the wiki image it was
 * read from. UNIQUE on `unit_id`. Portal-owned (AD-22): the Repository layer is its only writer, for the audited patch
 * Commands. A unit without one shows the patch of the nearest unit above it that has one.
 */
#[Fillable(['unit_id', 'path', 'width', 'height', 'sha256', 'source', 'source_url', 'updated_by'])]
class UnitPatch extends Model
{
    public const SOURCE_UPLOAD = 'upload';

    public const SOURCE_WIKI = 'wiki';

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
