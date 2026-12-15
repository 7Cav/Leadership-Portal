<?php

namespace App\Commands\Capture;

use App\Models\CalendarEvent;
use App\Models\EventCapture;
use App\Models\Game;
use App\Models\PlatoonFtx;
use App\Repositories\CalendarEventRepository;
use App\Repositories\EventCaptureRepository;
use App\Repositories\GameRepository;
use App\Repositories\PlatoonFtxRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Which calendar events the scheduler should read from the game servers now (#891): each event that ended in the last
 * {@see LOOKBACK_DAYS} days, once for each game that files it as an operation, FTX or S7 class
 * ({@see Game::eventKind()}), that was not read cleanly yet. A failed read is tried again on the next run until the event
 * falls out of the lookback. A read queued but not started yet counts as tried for {@see QUEUED_MINUTES}.
 *
 * Platoon FTXs (13DEC26) that ended in the same lookback are read the same way, once, for the game each was scheduled in.
 *
 * Skipped, with the reason (for `--dry-run`): an event in a week before the portal's first week, one with no end time
 * on the calendar (the event's length is what is read; such events are never among those that ended), one only its
 * title ties to a game (no kind to read it as), a retired game, and a game with no game server set up to read.
 */
class CaptureEventsDue
{
    public const LOOKBACK_DAYS = 8;

    public const QUEUED_MINUTES = 60;

    public function __construct(
        private readonly CalendarEventRepository $events,
        private readonly GameRepository $games,
        private readonly EventCaptureRepository $captures,
        private readonly CaptureSources $sources,
        private readonly PlatoonFtxRepository $ftxes,
    ) {}

    /**
     * @return array{due: list<array{event: string, capture: CaptureEvent}>, skipped: list<array{event: string, reason: string}>}
     */
    public function at(DateTimeInterface $now): array
    {
        $now = CarbonImmutable::instance($now)->utc();
        $events = $this->events->endingBetween($now->subDays(self::LOOKBACK_DAYS), $now);
        $captures = $this->captures->forEvents($events->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->keyBy(fn (EventCapture $capture) => "{$capture->calendar_event_id}:{$capture->game_id}");
        $games = $this->games->all()->filter(fn (Game $game) => ! $game->isRetired());
        $due = [];
        $skipped = [];

        foreach ($events as $event) {
            foreach ($games as $game) {
                if (! $game->claimsEvent($event)) {
                    continue;
                }

                $name = "{$game->abbreviation}: {$event->title} (".$event->starts_at->utc()->format('D d M Hi').'Z)';
                $verdict = $this->verdict($event, $game, $captures->get("{$event->id}:{$game->id}"));

                if ($verdict === null) {
                    $due[] = ['event' => $name, 'capture' => new CaptureEvent($event->id, $game->id)];
                } else {
                    $skipped[] = ['event' => $name, 'reason' => $verdict];
                }
            }
        }

        // Platoon FTXs (13DEC26): scheduled in the portal, read for the game they were scheduled in.
        $ftxes = $this->ftxes->endingBetween($now->subDays(self::LOOKBACK_DAYS), $now);
        $ftxCaptures = $this->captures->forFtxes($ftxes->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->keyBy(fn (EventCapture $capture) => "{$capture->platoon_ftx_id}:{$capture->game_id}");

        foreach ($ftxes as $ftx) {
            $name = ($ftx->platoon?->callsign ?? $ftx->platoon?->name ?? 'A platoon').": {$ftx->title} (".$ftx->starts_at->utc()->format('D d M Hi').'Z)';
            $game = $ftx->game_id === null ? null : $games->firstWhere('id', $ftx->game_id);
            $verdict = $game === null
                ? 'its game is gone or retired'
                : $this->ftxVerdict($ftx, $game, $ftxCaptures->get("{$ftx->id}:{$game->id}"));

            if ($verdict === null) {
                $due[] = ['event' => $name, 'capture' => CaptureEvent::forFtx($ftx->id, $game->id)];
            } else {
                $skipped[] = ['event' => $name, 'reason' => $verdict];
            }
        }

        return ['due' => $due, 'skipped' => $skipped];
    }

    private function ftxVerdict(PlatoonFtx $ftx, Game $game, ?EventCapture $capture): ?string
    {
        if (WeekOf::isBeforeFloor($ftx->starts_at)) {
            return 'before the portal\'s first week';
        }

        if ($capture?->status === EventCapture::CAPTURED) {
            return 'already read';
        }

        if (Cache::has(self::queuedKey(CaptureEvent::forFtx($ftx->id, $game->id)))) {
            return 'already queued';
        }

        $configured = array_filter(CaptureEventHandler::serversOf($this->sources, $game), fn (CaptureServer $server) => $server->configuredSources() !== []);

        return $configured === [] ? "no game server set up for {$game->name}" : null;
    }

    public function markQueued(CaptureEvent $capture): void
    {
        Cache::put(self::queuedKey($capture), true, now()->addMinutes(self::QUEUED_MINUTES));
    }

    private static function queuedKey(CaptureEvent $capture): string
    {
        return "event-capture-queued:{$capture->key()}";
    }

    private function verdict(CalendarEvent $event, Game $game, ?EventCapture $capture): ?string
    {
        if (! in_array($game->eventKind($event), CaptureEventHandler::KINDS, true)) {
            return 'only its title ties it to the game: file it in an operation, FTX or class calendar to read it';
        }

        if (WeekOf::isBeforeFloor($event->starts_at)) {
            return 'before the portal\'s first week';
        }

        if ($capture?->status === EventCapture::CAPTURED) {
            return 'already read';
        }

        if (Cache::has(self::queuedKey(new CaptureEvent($event->id, $game->id)))) {
            return 'already queued';
        }

        $configured = array_filter(CaptureEventHandler::serversOf($this->sources, $game), fn (CaptureServer $server) => $server->configuredSources() !== []);

        return $configured === [] ? "no game server set up for {$game->name}" : null;
    }
}
