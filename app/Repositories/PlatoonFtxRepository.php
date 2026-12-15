<?php

namespace App\Repositories;

use App\Models\PlatoonFtx;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `platoon_ftxes` and the practices they stand in for (13DEC26, AD-2). Written only for the audited
 * platoon FTX Commands; read by the training plan page, the roll call, the practice schedule and the event capture.
 */
interface PlatoonFtxRepository
{
    public function find(int $id): ?PlatoonFtx;

    /**
     * A platoon's FTXs starting from `$from` up to (not including) `$to`, earliest first, with the practices they stand
     * in for.
     *
     * @return Collection<int, PlatoonFtx>
     */
    public function forPlatoon(int $platoonId, CarbonImmutable $from, CarbonImmutable $to): Collection;

    /**
     * Every platoon FTX starting from `$from` up to (not including) `$to`, earliest first, with its platoon.
     *
     * @return Collection<int, PlatoonFtx>
     */
    public function startingBetween(CarbonImmutable $from, CarbonImmutable $to): Collection;

    /**
     * Every platoon FTX that ended from `$from` up to `$to`, earliest end first, with its platoon.
     *
     * @return Collection<int, PlatoonFtx>
     */
    public function endingBetween(CarbonImmutable $from, CarbonImmutable $to): Collection;

    /**
     * Make or change an FTX and set the practices it stands in for, in one transaction: every practice in
     * `$replace` (section id => that week's practice id) is moved to the FTX's window and marked as replaced by it;
     * every practice it stood in for before and not in `$replace` goes back to its slot (`$release`).
     *
     * @param  array<string, mixed>  $values
     * @param  list<int>  $replace  practice ids
     * @param  list<int>  $release  practice ids
     */
    public function save(?PlatoonFtx $ftx, array $values, array $replace, array $release): PlatoonFtx;

    /** Delete it; every practice it stood in for goes back to its slot. */
    public function delete(PlatoonFtx $ftx): void;

    /** Whether any read of its game servers is kept (clean or failed). */
    public function wasRead(PlatoonFtx $ftx): bool;
}
