<?php

namespace App\Repositories;

use App\Models\EventCapture;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `event_captures` and `event_sightings` (AD-2): operations, FTXs and S7 classes read from the game
 * servers (#891). Written only by `CaptureEventHandler`; read by the capture's schedule, the make-up evidence, the roll
 * call's class hint and Games and servers.
 */
interface EventCaptureRepository
{
    /** The read of `$eventId` for `$gameId`, or null when it was never tried. */
    public function find(int $eventId, int $gameId): ?EventCapture;

    public function findById(int $id): ?EventCapture;

    /**
     * Every read of the given events, keyed by nothing in particular.
     *
     * @param  list<int>  $eventIds
     * @return Collection<int, EventCapture>
     */
    public function forEvents(array $eventIds): Collection;

    /**
     * Keep a clean read: the capture row becomes `captured` and its sightings are replaced with `$minutesByTrooper`.
     *
     * @param  array<int, int|null>  $minutesByTrooper  trooper id => minutes (null when the server keeps no time)
     */
    public function saveCaptured(int $eventId, int $gameId, string $kind, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, array $minutesByTrooper): EventCapture;

    /** Keep a failed read. Sightings from an earlier clean read are left as they were. */
    public function saveFailed(int $eventId, int $gameId, string $kind, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, string $error): EventCapture;

    /**
     * Who of `$trooperIds` a clean read of `$eventId` saw for at least `$minimum` minutes, in id order.
     *
     * @param  list<int>  $trooperIds
     * @return list<int>
     */
    public function trooperIdsSeenAt(int $eventId, array $trooperIds, int $minimum): array;

    /**
     * The clean reads of `$eventId` (any game), and the minutes each saw `$trooperId` there; `seen` false when a read
     * did not see them. Empty when the event was never read cleanly.
     *
     * @return list<array{captureId: int, seen: bool, minutes: ?int}>
     */
    public function sightingOf(int $eventId, int $trooperId): array;

    /**
     * The events starting from `$from` up to (not including) `$to` that a clean read saw any of `$trooperIds` at, with
     * the game whose read it was: one row per trooper, event and game.
     *
     * @param  list<int>  $trooperIds
     * @return list<array{trooperId: int, eventId: int, gameId: int, kind: string, minutes: ?int}>
     */
    public function seenBetween(array $trooperIds, CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * Every read of the given platoon FTXs (13DEC26), with how many troopers each saw (`sightings_count`).
     *
     * @param  list<int>  $ftxIds
     * @return Collection<int, EventCapture>
     */
    public function forFtxes(array $ftxIds): Collection;

    /**
     * Keep a clean read of a platoon FTX (13DEC26), as {@see saveCaptured()} does for a calendar event.
     *
     * @param  array<int, int|null>  $minutesByTrooper
     */
    public function saveFtxCaptured(int $ftxId, int $gameId, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, array $minutesByTrooper): EventCapture;

    /** Keep a failed read of a platoon FTX. */
    public function saveFtxFailed(int $ftxId, int $gameId, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, string $error): EventCapture;

    /**
     * Who of `$trooperIds` a clean read of the platoon FTX saw for at least `$minimum` minutes, in id order.
     *
     * @param  list<int>  $trooperIds
     * @return list<int>
     */
    public function trooperIdsSeenAtFtx(int $ftxId, array $trooperIds, int $minimum): array;

    /**
     * {@see sightingOf()} for a platoon FTX.
     *
     * @return list<array{captureId: int, seen: bool, minutes: ?int}>
     */
    public function sightingOfFtx(int $ftxId, int $trooperId): array;

    /**
     * The platoon FTXs starting from `$from` up to (not including) `$to` that a clean read saw any of `$trooperIds` at.
     *
     * @param  list<int>  $trooperIds
     * @return list<array{trooperId: int, ftxId: int, minutes: ?int}>
     */
    public function ftxSeenBetween(array $trooperIds, CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * The failed reads of events (and platoon FTXs) that ended since `$since`, latest end first, with the event, FTX and
     * game loaded.
     *
     * @return Collection<int, EventCapture>
     */
    public function failedSince(CarbonImmutable $since): Collection;
}
