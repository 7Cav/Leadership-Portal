<?php

namespace App\Models;

use Database\Factories\SyncRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per cache sync run (AD-4, AD-16, AD-22): source-agnostic so the roster sync (2.2/2.3)
 * and the future Epic 4 LOA sync share this table rather than each growing their own. Written
 * only by `Repositories\SyncRunRepository` — every attribute here is computed there, so nothing
 * is mass-assignable.
 *
 * No `updated_at`: `started_at`/`finished_at` already carry the run's timing, and a second,
 * framework-managed timestamp would just be a redundant third clock on the same row.
 */
#[Fillable([])]
class SyncRun extends Model
{
    /** @use HasFactory<SyncRunFactory> */
    use HasFactory;

    /** The `source` the LOA sync records its runs under, and the LOA readers look them up by. */
    public const SOURCE_LOA = 'loa';

    /** The `source` the roster sync records its runs under, and `Milpac\RosterProvenance` reads them by. */
    public const SOURCE_ROSTER = 'roster';

    /** The `source` the 7Cav calendar sync records its runs under (#751), and the roll call reads them by. */
    public const SOURCE_CALENDAR = 'calendar';

    /** An echelon leader's sync of one unit; recorded apart so it never moves the roster-wide stamp. */
    public const SOURCE_ROSTER_UNIT = 'roster-unit';

    /** The `source` the reader of the roll call threads' replies records its runs under. */
    public const SOURCE_ROLLCALL_REPLIES = 'rollcall-replies';

    /** The `source` the daily sync of the skill badges on the milpacs records its runs under (`{{qualification}}`). */
    public const SOURCE_QUALIFICATIONS = 'qualifications';

    /** The `source` the link of troopers to their game IDs from the training servers records its runs under (#1002). */
    public const SOURCE_GAME_IDENTITIES = 'game-identities';

    /** The `source` the daily check of which troopers have a Discord account linked records its runs under (Epic 9). */
    public const SOURCE_DISCORD_LINKS = 'discord-links';

    /** The `source` the daily purge of departed troopers' data past its retention period records its runs under (#1089). */
    public const SOURCE_RETENTION = 'retention';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'status' => SyncRunStatus::class,
            'internal_error' => 'boolean',
            'cursor' => 'array',
        ];
    }
}
