<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One press of "Did this answer your question?" on a guide (`guide` is `{section}/{slug}`): who pressed and whether it
 * was Yes (`helpful`). Rows are only added, never changed, so the table is the log Admins read on the guide.
 */
#[Fillable(['user_id', 'guide', 'helpful', 'created_at'])]
class GuideFeedback extends Model
{
    protected $table = 'guide_feedback';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'helpful' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
