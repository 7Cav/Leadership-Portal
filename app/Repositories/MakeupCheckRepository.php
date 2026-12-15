<?php

namespace App\Repositories;

use App\Models\MakeupCheck;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `makeup_checks` (AD-2): every make-up a leader marked by hand (#661), kept as entered. Written only
 * by `MarkAttendanceHandler`, inside the mark's own transaction; read by the Admins' make-up checks page.
 */
interface MakeupCheckRepository
{
    /**
     * Keep one hand-marked make-up.
     *
     * @param  array{trooper_id: int, section_id: ?int, week_start: CarbonInterface, kind: string, host_section_id: ?int, event_id: ?int, label: ?string, marked_by: ?int, marked_by_trooper_id: ?int}  $values
     */
    public function record(array $values): MakeupCheck;

    /**
     * The make-ups marked by hand in the Cav weeks from `$from` up to (not including) `$until`, newest first, with the
     * trooper and whoever marked it loaded.
     *
     * @return Collection<int, MakeupCheck>
     */
    public function between(CarbonInterface $from, CarbonInterface $until): Collection;
}
