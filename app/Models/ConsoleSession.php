<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One developer console tab (#834): a `sh` in portal-app opened by someone with console access, with the reason they
 * gave. Open while `closed_at` is null. The token columns hold only a hash and are never shown.
 *
 * @property ?ConsoleSessionEnd $ended
 */
#[Fillable(['user_id', 'reason', 'tab', 'ip', 'user_agent', 'sso_confirmed_at', 'web_session_hash', 'token_hash', 'token_expires_at', 'expires_at'])]
class ConsoleSession extends Model
{
    protected $hidden = ['token_hash', 'web_session_hash'];

    protected function casts(): array
    {
        return [
            'tab' => 'integer',
            'lines' => 'integer',
            'sso_confirmed_at' => 'immutable_datetime',
            'token_expires_at' => 'immutable_datetime',
            'connected_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'ended' => ConsoleSessionEnd::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ConsoleCommand, $this> */
    public function commands(): HasMany
    {
        return $this->hasMany(ConsoleCommand::class);
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }
}
