<?php

namespace App\Commands\Attendance;

use App\Commands\Units\AccountabilityRules;
use App\Kpi\Headcount;
use App\Models\CalendarEvent;
use App\Models\Game;
use App\Models\MakeupKind;
use App\Models\PlatoonFtx;
use App\Models\Unit;
use App\Repositories\CalendarEventRepository;
use App\Repositories\GameRepository;
use App\Repositories\PlatoonFtxRepository;
use App\Repositories\UnitRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a make-up marked by hand may stand for on a section's roll call for a Cav week (#661), and the check that one
 * picked does: the one place both are worked out, so the picker offers nothing the save then refuses.
 *
 * A make-up stands for another section's practice that week (a section {@see AccountabilityRules::makeupHosts()}
 * allows), or an event from the 7Cav calendar that starts that week and is the section's game's
 * ({@see Game::claimsEvent()}): an operation, S7 class or FTX by the calendar it is filed in, or any of the game's events
 * as another official event. A class or other event not on the calendar is named in a note; a server hour always is.
 * Each kind needs its accountability option ticked ({@see AccountabilityRules::makeupRefusal()}).
 */
final class MakeupSources
{
    public function __construct(
        private readonly AccountabilityRules $accountability,
        private readonly UnitRepository $units,
        private readonly GameRepository $games,
        private readonly CalendarEventRepository $events,
        private readonly PlatoonFtxRepository $ftxes,
        private readonly Headcount $headcount,
    ) {}

    /**
     * Why `$basis` cannot be a make-up for a trooper of `$section` in the Cav week of `$weekStart`, or null when it can.
     */
    public function refusal(Unit $section, CarbonImmutable $weekStart, MakeupBasis $basis): ?string
    {
        if (($why = $this->accountability->makeupRefusal($section->id, $basis->kind, $basis->sectionId)) !== null) {
            return $why;
        }

        if ($basis->kind === MakeupKind::Ftx && $basis->ftxId !== null) {
            $ftx = $this->ftxes->find($basis->ftxId);
            $game = $this->gameOf($section);

            return $ftx === null || $game === null || $ftx->game_id !== $game->id || ! WeekOf::start($ftx->starts_at)->equalTo($weekStart->utc()->startOfDay())
                ? "That platoon FTX is not one of {$this->name($section)}'s game this week. Pick it again."
                : null;
        }

        if ($basis->kind === MakeupKind::Practice || $basis->eventId === null) {
            return null;
        }

        $event = $this->events->find($basis->eventId);
        $game = $this->gameOf($section);

        if ($event === null || $game === null || ! $this->inWeek($event, $weekStart) || ! $game->claimsEvent($event)) {
            return "That event is not on {$this->name($section)}'s calendar for this week. Pick it again.";
        }

        $kind = $basis->kind->calendarKind();

        if ($kind !== null && $game->eventKind($event) !== $kind) {
            return "\"{$event->title}\" is not filed as ".match ($basis->kind) {
                MakeupKind::Operation => 'an operation',
                MakeupKind::ClassType => 'an S7 class',
                default => 'an FTX',
            }.' on the calendar. Pick it under '.($game->eventKind($event) === null ? 'Other official event' : self::kindLabel($game->eventKind($event))).'.';
        }

        return null;
    }

    /**
     * The `makeupChoices` prop: each kind with whether it counts here and why not, the sections whose practice counts,
     * and the week's calendar events of the section's game, earliest first. A section with nobody placed in it holds no
     * practice, so the picker leaves it out ({@see Headcount::withoutEmptyLineUnits()}, 22DEC26), as the training plan
     * does; the save check does not, so a make-up already marked at a section emptied since stays valid.
     *
     * @return array{kinds: list<array{kind: string, label: string, allowed: bool, reason: ?string}>, practices: list<array{sectionId: int, designation: string}>, events: list<array{id: int|string, ftxId?: int, name: string, start: string, url: ?string, kind: ?string}>, game: ?string}
     */
    public function choices(Unit $section, CarbonImmutable $weekStart): array
    {
        $game = $this->gameOf($section);
        $events = $game === null ? collect() : $this->eventsOf($game, $weekStart);

        return [
            'kinds' => array_map(function (MakeupKind $kind) use ($section) {
                $why = $kind === MakeupKind::Practice ? null : $this->accountability->makeupRefusal($section->id, $kind);

                return ['kind' => $kind->value, 'label' => $kind->label(), 'allowed' => $why === null, 'reason' => $why];
            }, MakeupKind::cases()),
            'practices' => $this->headcount->withoutEmptyLineUnits($this->accountability->makeupHosts($section->id))
                ->map(fn (Unit $host) => ['sectionId' => $host->id, 'designation' => $host->callsign ?? $host->name])
                ->values()->all(),
            'events' => [
                ...$events->map(fn (CalendarEvent $event) => [
                    'id' => $event->id,
                    'name' => $event->title,
                    'start' => $event->starts_at->utc()->toIso8601ZuluString(),
                    'url' => $event->url,
                    'kind' => $game?->eventKind($event),
                ])->values()->all(),
                // The week's platoon FTXs of the same game (13DEC26), picked as an FTX; `ftx:{id}` keeps them apart from
                // calendar events.
                ...($game === null ? [] : $this->ftxesOf($game, $weekStart)->map(fn (PlatoonFtx $ftx) => [
                    'id' => "ftx:{$ftx->id}",
                    'ftxId' => $ftx->id,
                    'name' => ($ftx->platoon?->callsign ?? $ftx->platoon?->name ?? 'Platoon').': '.$ftx->title,
                    'start' => $ftx->starts_at->utc()->toIso8601ZuluString(),
                    'url' => $ftx->thread_url,
                    'kind' => 'ftx',
                ])->values()->all()),
            ],
            'game' => $game?->name,
        ];
    }

    /**
     * The calendar events of `$game` that start in the Cav week of `$weekStart`, earliest first.
     *
     * @return Collection<int, CalendarEvent>
     */
    public function eventsOf(Game $game, CarbonImmutable $weekStart): Collection
    {
        $start = $weekStart->utc()->startOfDay();

        return $this->events->startingBetween($start, $start->addDays(7))
            ->filter(fn (CalendarEvent $event) => $game->claimsEvent($event))
            ->values();
    }

    /**
     * The platoon FTXs of `$game` that start in the Cav week of `$weekStart`, earliest first.
     *
     * @return Collection<int, PlatoonFtx>
     */
    public function ftxesOf(Game $game, CarbonImmutable $weekStart): Collection
    {
        $start = $weekStart->utc()->startOfDay();

        return $this->ftxes->startingBetween($start, $start->addDays(7))
            ->filter(fn (PlatoonFtx $ftx) => $ftx->game_id === $game->id)
            ->values();
    }

    public function gameOf(Unit $section): ?Game
    {
        $played = $this->units->gameOf($section->id);

        return $played === null ? null : $this->games->find($played->gameId);
    }

    public static function kindLabel(?string $calendarKind): string
    {
        return match ($calendarKind) {
            'operation' => 'Operation',
            'class' => 'S7 class',
            'ftx' => 'FTX',
            default => 'Other official event',
        };
    }

    private function inWeek(CalendarEvent $event, CarbonImmutable $weekStart): bool
    {
        $start = $weekStart->utc()->startOfDay();
        $at = CarbonImmutable::instance($event->starts_at)->utc();

        return $at->greaterThanOrEqualTo($start) && $at->lessThan($start->addDays(7));
    }

    private function name(Unit $section): string
    {
        return $section->callsign ?? $section->name;
    }
}
