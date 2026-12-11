<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line entered in a developer console session (#834), as the screen showed it at Enter, and the keys typed for it
 * where those differ (`keys`, null otherwise), written with its `console.command` audit entry before the shell ever got
 * the Enter. What it printed is never kept.
 */
#[Fillable(['console_session_id', 'line', 'keys', 'entered_at'])]
class ConsoleCommand extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['entered_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConsoleSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(ConsoleSession::class, 'console_session_id');
    }
}
