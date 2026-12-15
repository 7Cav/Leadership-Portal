<?php

namespace App\Commands\Capture;

use App\Commands\Attendance\MarkAttendanceHandler;
use App\Integration\Crcon\Data\CrconPlayer;
use App\Models\Game;
use App\Models\MakeupKind;
use App\Repositories\CalendarEventRepository;
use App\Repositories\EventCaptureRepository;
use App\Repositories\GameRepository;
use App\Repositories\GameServerRepository;
use App\Repositories\PlatoonFtxRepository;
use App\Repositories\SyncRunRepository;
use App\Repositories\TrooperGameIdentityRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Operations, FTXs and S7 classes as make-up data (#891): who the game servers saw during a calendar event.
 *
 * The event is read over its own length on the calendar (`starts_at` to `ends_at`, decided 13DEC26), on every server of
 * the game that claims it, training and public alike: an operation is often played on a public server. Each server is
 * read through its sources in order, as a practice capture reads it ({@see CaptureSources}); when any server cannot be
 * read the event is not read at all (a smaller list would under-report), the reasons are kept and the next run tries
 * again. A player on two servers has their minutes added, never past the event's length.
 *
 * Players are matched to troopers by their linked game identity for that game; an unmatched player is left out. What
 * follows depends on what the calendar files the event as ({@see Game::eventKind()}):
 * - an operation or an FTX: every trooper seen for {@see OPERATION_MINUTES} or more gets an automatic make-up on their
 *   own section's roll call for the event's Cav week, through {@see MarkAttendanceHandler::preMarkEventMakeups()}, where
 *   their section's accountability options count it (decided 13DEC26: operations need an hour on the server);
 * - an S7 class: only the sighting is kept. The roll call shows the leader that the trooper was seen there, and the
 *   leader confirms it with S7 or the graduation post before marking the make-up (decided 13DEC26).
 *
 * A platoon FTX scheduled in the portal (13DEC26) is read the same way: see {@see handleFtx()}.
 *
 * Every run is a `sync_runs` row ({@see SOURCE}), and each stored server's read is recorded against it, so Games and
 * servers shows the last read as it does for a practice.
 */
final class CaptureEventHandler
{
    public const SOURCE = 'event-capture';

    /** The time on the server an operation or FTX needs before it counts as a make-up. */
    public const OPERATION_MINUTES = 60;

    /** The calendar kinds that are read. */
    public const KINDS = ['operation', 'ftx', 'class'];

    public function __construct(
        private readonly CalendarEventRepository $events,
        private readonly GameRepository $games,
        private readonly CaptureSources $sources,
        private readonly TrooperGameIdentityRepository $identities,
        private readonly EventCaptureRepository $captures,
        private readonly SyncRunRepository $syncRuns,
        private readonly GameServerRepository $servers,
        private readonly MarkAttendanceHandler $attendance,
        private readonly PlatoonFtxRepository $ftxes,
        private readonly TrooperRepository $troopers,
        private readonly UnitRepository $units,
    ) {}

    /**
     * @throws InvalidArgumentException when the event or game is gone, the event has no end time, or the game does not
     *                                  file it as an operation, FTX or class.
     */
    public function handle(CaptureEvent $command): EventCaptureResult
    {
        if ($command->ftxId !== null) {
            return $this->handleFtx($command);
        }

        $event = $this->events->find($command->eventId) ?? throw new InvalidArgumentException("Calendar event {$command->eventId} is no longer on the calendar.");
        $game = $this->games->find($command->gameId) ?? throw new InvalidArgumentException("Game {$command->gameId} no longer exists.");
        $kind = $game->eventKind($event);

        if ($event->ends_at === null) {
            throw new InvalidArgumentException("Calendar event {$event->id} has no end time.");
        }
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Calendar event {$event->id} is not filed as an operation, FTX or class for {$game->name}.");
        }

        $start = $event->starts_at->utc();
        $end = $event->ends_at->utc();
        $run = $this->syncRuns->open(self::SOURCE, $command->triggeredBy);
        $label = "{$game->abbreviation} event {$event->id}";

        try {
            $reasons = [];
            $answers = [];

            foreach (self::serversOf($this->sources, $game) as $server) {
                $players = $this->read($server, $start, $end, $run->id, $reasons);

                if ($players !== null) {
                    $answers[] = $players;
                }
            }

            if ($reasons !== [] || $answers === []) {
                $reasons = $reasons === [] ? ['no game server set up'] : $reasons;
                $this->captures->saveFailed($event->id, $game->id, $kind, $start, $end, $run->id, implode('; ', $reasons));
                $this->syncRuns->fail($run, "event not read ({$label}): ".implode('; ', $reasons));

                return new EventCaptureResult(false, reasons: $reasons);
            }

            $byTrooper = $this->troopersOf($game, $this->merge($answers, intdiv($end->getTimestamp() - $start->getTimestamp(), 60)));
            $this->captures->saveCaptured($event->id, $game->id, $kind, $start, $end, $run->id, $byTrooper);
            $madeUp = 0;

            if ($kind !== 'class') {
                $eligible = array_keys(array_filter($byTrooper, fn (?int $minutes) => $minutes !== null && $minutes >= self::OPERATION_MINUTES));
                $madeUp = $this->attendance->preMarkEventMakeups($event->id, MakeupKind::from($kind), WeekOf::start($start), $eligible, self::OPERATION_MINUTES, $command->triggeredBy)->marked;
            }

            $this->syncRuns->complete($run, count($byTrooper), $madeUp, 0, 0);

            return new EventCaptureResult(true, count($byTrooper), $madeUp);
        } catch (Throwable $e) {
            Log::error('Event capture failed.', ['eventId' => $event->id, 'gameId' => $game->id, 'exception' => $e->getMessage()]);
            $this->syncRuns->fail($run, "the event capture hit an unexpected error ({$label}, ".class_basename($e).')', internal: true);

            throw $e;
        }
    }

    /**
     * A platoon FTX (13DEC26): read like an FTX on the calendar, over its own start and end, for the game it was
     * scheduled in. Who it gives an automatic FTX make-up: the platoon's own troopers seen for
     * {@see OPERATION_MINUTES} or more whose section's practice it did not stand in for (those are marked present by
     * their practice's own read of the FTX's window). Anyone else seen there is only kept as a sighting: their leader
     * sees it on the roll call and decides (another platoon's FTX counts at the company's discretion, 3BN SP policy).
     *
     * @throws InvalidArgumentException when the FTX or game is gone.
     */
    private function handleFtx(CaptureEvent $command): EventCaptureResult
    {
        $ftx = $this->ftxes->find((int) $command->ftxId) ?? throw new InvalidArgumentException("Platoon FTX {$command->ftxId} is no longer scheduled.");
        $game = $this->games->find($command->gameId) ?? throw new InvalidArgumentException("Game {$command->gameId} no longer exists.");
        $start = $ftx->starts_at->utc();
        $end = $ftx->ends_at->utc();
        $run = $this->syncRuns->open(self::SOURCE, $command->triggeredBy);
        $label = "{$game->abbreviation} platoon FTX {$ftx->id}";

        try {
            $reasons = [];
            $answers = [];

            foreach (self::serversOf($this->sources, $game) as $server) {
                $players = $this->read($server, $start, $end, $run->id, $reasons);

                if ($players !== null) {
                    $answers[] = $players;
                }
            }

            if ($reasons !== [] || $answers === []) {
                $reasons = $reasons === [] ? ['no game server set up'] : $reasons;
                $this->captures->saveFtxFailed($ftx->id, $game->id, $start, $end, $run->id, implode('; ', $reasons));
                $this->syncRuns->fail($run, "event not read ({$label}): ".implode('; ', $reasons));

                return new EventCaptureResult(false, reasons: $reasons);
            }

            $byTrooper = $this->troopersOf($game, $this->merge($answers, intdiv($end->getTimestamp() - $start->getTimestamp(), 60)));
            $this->captures->saveFtxCaptured($ftx->id, $game->id, $start, $end, $run->id, $byTrooper);

            $weekStart = WeekOf::start($start);
            $replaced = $ftx->replacedPractices->pluck('section_id')->map(fn ($id) => (int) $id)->all();
            $platoonSections = $ftx->platoon === null ? [] : $this->units->children($ftx->platoon)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $longEnough = array_keys(array_filter($byTrooper, fn (?int $minutes) => $minutes !== null && $minutes >= self::OPERATION_MINUTES));
            $eligible = [];

            foreach ($this->troopers->ownSectionsInWeek($longEnough, $weekStart) as $trooperId => $sectionId) {
                if (in_array($sectionId, $platoonSections, true) && ! in_array($sectionId, $replaced, true)) {
                    $eligible[] = $trooperId;
                }
            }

            $madeUp = $this->attendance->preMarkEventMakeups(0, MakeupKind::Ftx, $weekStart, $eligible, self::OPERATION_MINUTES, $command->triggeredBy, $ftx->id)->marked;
            $this->syncRuns->complete($run, count($byTrooper), $madeUp, 0, 0);

            return new EventCaptureResult(true, count($byTrooper), $madeUp);
        } catch (Throwable $e) {
            Log::error('Platoon FTX capture failed.', ['ftxId' => $ftx->id, 'gameId' => $game->id, 'exception' => $e->getMessage()]);
            $this->syncRuns->fail($run, "the event capture hit an unexpected error ({$label}, ".class_basename($e).')', internal: true);

            throw $e;
        }
    }

    /**
     * Every server an event of the game is read on: its training servers, then its public ones, each once.
     *
     * @return list<CaptureServer>
     */
    public static function serversOf(CaptureSources $sources, Game $game): array
    {
        $servers = [];

        foreach ([...$sources->for($game), ...$sources->publicFor($game)] as $server) {
            $servers[$server->gameServerId === null ? 'env:'.$server->label : (string) $server->gameServerId] ??= $server;
        }

        return array_values($servers);
    }

    /**
     * One server's players, or null when none of its sources answered (the reasons are added to `$reasons`).
     *
     * @param  list<string>  $reasons
     * @return list<CrconPlayer>|null
     */
    private function read(CaptureServer $server, CarbonImmutable $start, CarbonImmutable $end, int $runId, array &$reasons): ?array
    {
        $prefix = $server->gameServerId === null ? '' : "{$server->label}: ";
        $sources = $server->configuredSources();

        if ($sources === []) {
            $reasons[] = "{$prefix}credentials not set";

            return null;
        }

        $failures = [];

        foreach ($sources as $source) {
            try {
                $presence = ($source->fetch)($start->toDateTimeImmutable(), $end->toDateTimeImmutable());
            } catch (CaptureSourceUnavailable $e) {
                $failures[] = $prefix.$e->getMessage();

                if ($source->gameServerId !== null) {
                    $this->servers->recordRead($source->gameServerId, $runId, false, $e->getMessage());
                }

                continue;
            }

            if ($source->gameServerId !== null) {
                $this->servers->recordRead($source->gameServerId, $runId, true, null);
            }

            return $presence->players;
        }

        array_push($reasons, ...$failures);

        return null;
    }

    /**
     * Every server's players as one list, by ID without letter case: minutes on two servers add up, capped at the
     * event's length; unknown minutes add nothing, and stay unknown when no server knew them. Every ID is kept as the
     * servers spelled it too, to look the links up by.
     *
     * @param  list<list<CrconPlayer>>  $answers
     * @return array{0: array<string, int|null>, 1: list<string>}
     */
    private function merge(array $answers, int $cap): array
    {
        $minutes = [];
        $spellings = [];

        foreach ($answers as $players) {
            foreach ($players as $player) {
                $key = mb_strtolower($player->platformId);
                $spellings[$player->platformId] = true;

                if (! array_key_exists($key, $minutes)) {
                    $minutes[$key] = $player->minutes === null ? null : min($cap, $player->minutes);

                    continue;
                }

                if ($player->minutes !== null) {
                    $minutes[$key] = min($cap, ($minutes[$key] ?? 0) + $player->minutes);
                }
            }
        }

        return [$minutes, array_map('strval', array_keys($spellings))];
    }

    /**
     * The linked troopers among the players, with their minutes, looked up by every spelling the servers gave, as the
     * database compares IDs (without case on MySQL).
     *
     * @param  array{0: array<string, int|null>, 1: list<string>}  $merged
     * @return array<int, int|null>
     */
    private function troopersOf(Game $game, array $merged): array
    {
        [$minutesById, $spellings] = $merged;
        $byTrooper = [];

        foreach ($this->identities->findByPlatformIds($game, $spellings) as $identity) {
            $byTrooper[(int) $identity->trooper_id] = $minutesById[mb_strtolower((string) $identity->platform_id)] ?? null;
        }

        ksort($byTrooper);

        return $byTrooper;
    }
}
