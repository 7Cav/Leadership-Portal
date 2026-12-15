<?php

namespace App\Repositories;

use App\Models\Game;
use App\Models\PracticeCapturePlayer;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `practice_capture_players` (AD-2): what a capture run saw but did not credit,
 * kept for the leader's review (Story 7.7). The capture handler is its one writer.
 */
interface PracticeCapturePlayerRepository
{
    /**
     * Replace everything stored for `$practiceId` with this run's findings, atomically: a re-run
     * never leaves the earlier run's players behind or duplicates them. A player listed twice is
     * stored once, and so is an ID listed in two letter cases (the first is kept).
     *
     * `id_source` marks an ID that is not a game ID (`CrconPlayer::$idSource`); absent or null for a game ID. `minutes`
     * is the player's time on the server inside the window (`CrconPlayer::$minutes`); absent or null when not known.
     *
     * @param  list<array{platform_id: string, player_name: string, trooper_id: ?int, id_source?: ?string, minutes?: ?int}>  $players
     */
    public function replaceForPractice(int $practiceId, Game $game, array $players): void;

    /**
     * How many players the practice's latest capture saw, matched or not (Story 10.13: "x of y players matched").
     */
    public function seenCountFor(int $practiceId): int;

    /**
     * The practice's players still needing a trooper: unmatched, not dismissed, and not linked
     * since the run. By name.
     *
     * @return Collection<int, PracticeCapturePlayer>
     */
    public function unmatchedFor(int $practiceId): Collection;

    /**
     * The practice's unmatched players a leader has dismissed and nobody has linked since: the
     * drawer's "Dismissed" list, where a dismissal can be undone (#176). Only players this
     * practice's capture saw, since the capture stores dismissed players too. By name.
     *
     * @return Collection<int, PracticeCapturePlayer>
     */
    public function dismissedFor(int $practiceId): Collection;

    /**
     * The practice's players linked to a trooper who has left (no longer serving), with the trooper loaded: the
     * drawer lists them as departed, with nothing to link or mark. By name.
     *
     * @return Collection<int, PracticeCapturePlayer>
     */
    public function departedFor(int $practiceId): Collection;

    /**
     * One stored unmatched player of the practice, however it has been resolved since.
     */
    public function findUnmatched(int $practiceId, Game $game, string $platformId): ?PracticeCapturePlayer;

    /**
     * The practices whose latest capture saw `$trooperId` without crediting them (#448): what a staff member's milpac
     * lists as seen by the game server, and their staff report's hint. Matched at capture, or through an ID linked since
     * (a player linked from the roll call's unmatched list after the read). One row per practice (a trooper linked through two identities is seen once),
     * with the practice's section loaded, newest week first. Given `$weekStart`, only that Cav week's practices.
     *
     * @return Collection<int, PracticeCapturePlayer>
     */
    public function seenTrooper(int $trooperId, ?CarbonInterface $weekStart = null): Collection;

    /**
     * The sections whose practice capture in the Cav week of `$weekStart` saw each of `$trooperIds`, matched on the row's
     * trooper or through a game identity linked to them since: trooper id => [section id => section label]. A trooper
     * seen nowhere has no key. One query, however many troopers.
     *
     * @param  list<int>  $trooperIds
     * @return array<int, array<int, string>>
     */
    public function seenInWeek(array $trooperIds, CarbonInterface $weekStart): array;

    /**
     * The players the captures of `$game`'s practices since `$since` saw without crediting anyone (`trooper_id` null), with
     * their practice loaded: the sessions the automatic link reads names and IDs from (#1002). Every section's practices,
     * since a trooper may be cadre at another. Newest practice first. Two queries: the rows and their practices.
     *
     * @return Collection<int, PracticeCapturePlayer>
     */
    public function unmatchedSince(Game $game, CarbonInterface $since): Collection;
}
