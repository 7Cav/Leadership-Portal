<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A platoon's own FTX (13DEC26): scheduled in the portal by the platoon's PL or PSG, or anyone commanding above it,
 * since a platoon FTX is posted in the platoon's forum and never on the 7Cav calendar (company and battalion FTXs are
 * calendar operations). It belongs to the Cav week of its start. The game servers are read over `starts_at` to
 * `ends_at` like a calendar event ({@see EventCapture}), and it may stand in for some of the platoon's section
 * practices that week ({@see SectionPractice::$replaced_by_ftx_id}). Written only by `PlatoonFtxRepository` for the
 * audited platoon FTX Commands.
 */
#[Fillable(['platoon_id', 'game_id', 'title', 'starts_at', 'ends_at', 'thread_url', 'created_by', 'updated_by'])]
class PlatoonFtx extends Model
{
    protected $table = 'platoon_ftxes';

    protected function casts(): array
    {
        return [
            'platoon_id' => 'integer',
            'game_id' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function platoon(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'platoon_id');
    }

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The section practices it stands in for. @return HasMany<SectionPractice, $this> */
    public function replacedPractices(): HasMany
    {
        return $this->hasMany(SectionPractice::class, 'replaced_by_ftx_id');
    }

    /** @return HasMany<EventCapture, $this> */
    public function captures(): HasMany
    {
        return $this->hasMany(EventCapture::class, 'platoon_ftx_id');
    }
}
