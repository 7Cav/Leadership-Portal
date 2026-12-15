<?php

namespace App\Models;

use Database\Factories\SectionPracticeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One section's Section Practice for one Cav week (AD-14): the anchor every trooper-week's single
 * counting attendance mark attaches to. Portal-owned (AD-22), with one creating writer — the
 * Repository layer, driven by 3.3's audited `MarkAttendance` Command.
 *
 * `week_start` is always a Saturday 00:00 UTC (AD-11); the Repository layer refuses anything
 * else. `server_ref`/`captured_at`/`capture_source` are the auto-capture seam (AD-19), null until
 * that work lands, so they are deliberately not mass-assignable. `rollcall_posted_at`/`_by` record
 * the leader marking the week's rollcall posted to the forum (3.10) — written only by the
 * Repository layer for the audited `MarkRollcallPosted` Command, so not mass-assignable either.
 * `confirmed_at`/`_by` record the leader confirming the practice's marks as reviewed (7.8), likewise
 * written only for the audited `ConfirmSectionPractice` Command, as is `not_held`, which says the leader confirmed the
 * practice did not take place (#634), and `rollcall_thread_url`, the forum thread it was posted in (#703). `flow_version` is the roll call flow the week follows (#703, `RollcallFlow`),
 * given once when the Repository layer makes the row; `rollcall_created_at`/`_by` record a flow 2 roll call being
 * created, written only for the audited `CreateRollcall` Command. `rollcall_post_check`/`_detail`/`_checked_at` are what
 * the reply reader last found about the roll call post itself ({@see RollcallPostCheck}), written only by the Repository
 * layer for that reader and cleared there when the thread link changes or the posted mark is undone.
 * `replaced_by_ftx_id` is the platoon FTX the PL or PSG said stands in for this week's practice ({@see PlatoonFtx}): the
 * practice is then held over the FTX's window, not the slot's hour: `slot_moved_to` is the FTX's start and
 * `slot_moved_until` its end, which `PracticeWindow::moved()` reads.
 */
#[Fillable(['section_id', 'week_start', 'flow_version'])]
class SectionPractice extends Model
{
    /** @use HasFactory<SectionPracticeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'week_start' => 'immutable_datetime',
            'captured_at' => 'immutable_datetime',
            // Demo history (#115): set only by the demo writer, never mass-assigned.
            'is_demo' => 'boolean',
            'rollcall_posted_at' => 'immutable_datetime',
            // The stamp a "mark posted" replaced, for Undo (`{at, by, threadUrl}`): written only by the Repository layer.
            'rollcall_post_undo' => 'array',
            // Whether the linked thread's opening post checked out, and when: written only by the Repository layer.
            'rollcall_post_check' => RollcallPostCheck::class,
            'rollcall_post_checked_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'flow_version' => 'integer',
            'rollcall_created_at' => 'immutable_datetime',
            // What the confirmation says (#634): held, or not held. Read only while `confirmed_at` is set.
            'not_held' => 'boolean',
            // The window a capture read (#392), and a one-off move or cancellation of this week's slot: written only by
            // the Repository layer, so not mass-assignable.
            'window_start' => 'immutable_datetime',
            'window_end' => 'immutable_datetime',
            'slot_moved_to' => 'immutable_datetime',
            'slot_moved_until' => 'immutable_datetime',
            'slot_cancelled' => 'boolean',
            // The platoon FTX that stands in for this week's practice (13DEC26): written only by the Repository layer
            // for the audited platoon FTX Commands.
            'replaced_by_ftx_id' => 'integer',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'section_id');
    }

    public function rollcallPostedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rollcall_posted_by');
    }

    public function rollcallCreatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rollcall_created_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** The platoon FTX this week's practice is replaced by, if any. @return BelongsTo<PlatoonFtx, $this> */
    public function replacedByFtx(): BelongsTo
    {
        return $this->belongsTo(PlatoonFtx::class, 'replaced_by_ftx_id');
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}
