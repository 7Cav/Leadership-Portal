<?php

namespace App\Rollcall;

use App\Models\CalendarEvent;
use App\Models\Game;
use App\Models\SyncRun;
use App\Models\SyncRunStatus;
use App\Models\Unit;
use App\Repositories\CalendarEventRepository;
use App\Repositories\GameRepository;
use App\Repositories\SyncRunRepository;
use App\Repositories\UnitGame;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;

/**
 * The events on the 7Cav calendar that a section's roll call lists for a Cav week (#751): those that start in the week,
 * Saturday 0000Z to Saturday 0000Z a week later, that are the game's the section plays, its own or the nearest unit's above
 * it ({@see UnitRepository::gameOf()}): filed in a forum calendar the game names, or carrying one of its title tags
 * ({@see Game::claimsEvent()}). Read from the cache the calendar sync
 * keeps, never from the forum, so the page does not wait on it. Only listed: nothing here marks anyone as having been at
 * one.
 *
 * What it answers ({@see forSection()}), which the page shows and the post prints as `{{events}}`:
 * - `state`: `listed`, `no_game` (the section plays no game, so none can be its game's), or `unavailable` (the calendar
 *   has never been read, so the portal cannot say). Only `listed` has events.
 * - `game`: the game's name, for "No HLL events this week". Null for `no_game`.
 * - `items`: `[{name, start, url, kind}]`, earliest first: the title as the calendar has it, the start as an ISO 8601
 *   UTC time, the forum's page for the event, when it gave one, and what kind of event it is by its calendar
 *   (`operation`, `class`, `ftx`, {@see Game::eventKind()}), null when only its title ties it to the game.
 * - `readAt`: when the calendar was last read cleanly (ISO 8601), and `lastReadFailed`: whether the read after that
 *   failed, so the page can say the list may be out of date.
 *
 * The week's report freezes this answer when it is sent (`SendWeeklyReportHandler`), so the post keeps the events it
 * had. The staff report asks it for an HQ's unit too (#553), to offer the week's events as the FTX, operation or
 * class: any unit works, by the game it plays.
 */
final class WeekEvents
{
    public const LISTED = 'listed';

    public const NO_GAME = 'no_game';

    public const UNAVAILABLE = 'unavailable';

    public function __construct(
        private readonly UnitRepository $units,
        private readonly GameRepository $games,
        private readonly CalendarEventRepository $events,
        private readonly SyncRunRepository $syncRuns,
    ) {}

    /**
     * @return array{state: string, game: ?string, items: list<array{name: string, start: string, url: ?string, kind: ?string}>, readAt: ?string, lastReadFailed: bool}
     */
    public function forSection(Unit $section, CarbonImmutable $weekStart): array
    {
        $played = $this->units->gameOf($section->id);
        $game = $played === null ? null : $this->games->find($played->gameId);

        if ($game === null) {
            return ['state' => self::NO_GAME, 'game' => null, 'items' => [], 'readAt' => null, 'lastReadFailed' => false];
        }

        return $this->forGame($game, $weekStart);
    }

    /**
     * {@see forSection()} once for each game the line units among `$unitIds` play (their own or the nearest unit's above),
     * by game name: Home lists the week's events there (06DEC26), the roll call no longer does. Retired games are left
     * out, and so is everything when no unit plays a game.
     *
     * @param  iterable<int>  $unitIds
     * @return list<array{state: string, game: ?string, items: list<array{name: string, start: string, url: ?string, kind: ?string}>, readAt: ?string, lastReadFailed: bool}>
     */
    public function forUnits(iterable $unitIds, CarbonImmutable $weekStart): array
    {
        $tree = $this->units->tree();
        $played = UnitGame::resolve($tree);
        $line = $tree->filter(fn (Unit $unit) => $unit->isLine())->keyBy('id');

        return collect($unitIds)
            ->filter(fn ($id) => $line->has((int) $id) && isset($played[(int) $id]))
            ->map(fn ($id) => $played[(int) $id]->gameId)
            ->unique()
            ->map(fn (int $gameId) => $this->games->find($gameId))
            ->filter(fn (?Game $game) => $game !== null && ! $game->isRetired())
            ->sortBy(fn (Game $game) => mb_strtolower($game->name))
            ->map(fn (Game $game) => $this->forGame($game, $weekStart))
            ->values()
            ->all();
    }

    /**
     * @return array{state: string, game: ?string, items: list<array{name: string, start: string, url: ?string, kind: ?string}>, readAt: ?string, lastReadFailed: bool}
     */
    private function forGame(Game $game, CarbonImmutable $weekStart): array
    {
        $read = $this->syncRuns->latestSuccessful(SyncRun::SOURCE_CALENDAR);

        if ($read === null) {
            return ['state' => self::UNAVAILABLE, 'game' => $game->name, 'items' => [], 'readAt' => null, 'lastReadFailed' => false];
        }

        $start = $weekStart->utc()->startOfDay();
        $items = $this->events->startingBetween($start, $start->addDays(7))
            ->filter(fn (CalendarEvent $event) => $game->claimsEvent($event))
            ->map(fn (CalendarEvent $event) => [
                'name' => $event->title,
                'start' => $event->starts_at->utc()->toIso8601ZuluString(),
                'url' => $event->url,
                'kind' => $game->eventKind($event),
            ])
            ->values()
            ->all();

        return [
            'state' => self::LISTED,
            'game' => $game->name,
            'items' => $items,
            'readAt' => $read->finished_at?->utc()->toIso8601ZuluString(),
            'lastReadFailed' => $this->syncRuns->latestFinished(SyncRun::SOURCE_CALENDAR)?->status === SyncRunStatus::Failure,
        ];
    }
}
