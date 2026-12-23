<?php

namespace App\Commands\Practices;

use App\Commands\Discord\DiscordOutbox;
use App\Commands\Discord\DiscordRecipient;
use App\Integration\Cavbot\CavbotUnavailable;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitRepository;
use App\Support\Time\PracticeWindow;
use App\Support\Time\WeekLabel;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Log;

/**
 * Clock changes on Discord (Epic 9, 9.2): the platoon leader who still has to keep or move their sections' practice
 * slots for a clock change ({@see ConfirmClockChange}) gets a Discord direct message from CavBot listing each section
 * still to confirm, with its practice time before and after the change and a link to its roll call, where the
 * question is answered. Sent by `portal:clock-change-messages` every hour.
 *
 * One message in the week before the change and one in the week of it, each only for the sections not confirmed yet,
 * so none once all are. Each goes out from 0000 on the Monday of that Cav week on the leader's own clock, or 48 hours
 * before the first of those practices when that comes sooner. A leader of two platoons gets one message for both.
 * A leader with no forum account, or known to have no Discord linked, gets nothing; Home and the roll call still ask.
 * Audited per message ({@see DiscordOutbox}) with the sections it named.
 */
class SendClockChangeMessages
{
    public const REASON = 'clock-change';

    public const HOURS_BEFORE_PRACTICE = 48;

    private const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function __construct(
        private readonly DiscordOutbox $outbox,
        private readonly ConfirmClockChange $clockChange,
        private readonly UnitRepository $units,
        private readonly UnitCommandMappingRepository $commands,
    ) {}

    /** Sends what is due at `$now`; how many platoon leaders were reached on Discord. */
    public function handle(CarbonImmutable $now): int
    {
        if (! $this->outbox->available()) {
            return 0;
        }

        $now = $now->utc();
        $weekStart = WeekOf::start($now);
        $sections = $this->units->tree()->filter(fn (Unit $unit) => $unit->type === UnitType::Section && $unit->parent_id !== null);
        $pending = $this->clockChange->pendingAmong($sections, $weekStart);

        if ($pending === []) {
            return 0;
        }

        $leaders = $this->commands->commandersOf(array_values(array_unique(array_map(fn (array $item) => (int) $item['notice']['platoonId'], $pending))));
        $byLeader = [];

        foreach ($pending as $item) {
            $leader = $leaders->get((int) $item['notice']['platoonId']);

            if ($leader instanceof Trooper && $leader->forum_user_id !== null && filled($leader->username)) {
                $byLeader[$leader->id] ??= ['leader' => $leader, 'items' => []];
                $byLeader[$leader->id]['items'][] = $item;
            }
        }

        $sent = 0;

        try {
            foreach ($byLeader as ['leader' => $leader, 'items' => $items]) {
                $sent += $this->sendTo($leader, $items, $weekStart, $now);
            }
        } catch (CavbotUnavailable $e) {
            Log::warning('Clock change messages stopped: CavBot could not be reached.', ['exception' => $e->getMessage()]);
        }

        return $sent;
    }

    /** @param  list<array{section: Unit, notice: array<string, mixed>}>  $items */
    private function sendTo(Trooper $leader, array $items, CarbonImmutable $weekStart, CarbonImmutable $now): int
    {
        $timezone = (string) $items[0]['notice']['timezone'];
        $zone = new DateTimeZone($timezone);
        $practices = array_map(fn (array $item) => PracticeWindow::inWeek($weekStart, ...$item['notice']['slot'])->start, $items);
        // The Cav week opens on Friday or Saturday on any clock, so its Monday is the next one after that.
        $monday = $weekStart->setTimezone($zone)->next('Monday');

        $from = min($monday->utc(), min($practices)->subHours(self::HOURS_BEFORE_PRACTICE));

        if ($now->lessThan($from)) {
            return 0;
        }

        $changeAt = CarbonImmutable::parse((string) $items[0]['notice']['at']);
        $lines = array_map(fn (array $item) => $this->line($item, $zone), $items);
        $labels = array_map(fn (array $item) => $item['section']->callsign ?? $item['section']->name, $items);
        $message = 'Clocks change on '.WeekLabel::date($changeAt->setTimezone($zone))." in {$timezone}. "
            .'Keep or move the practice slot of '.(count($items) === 1 ? 'this section' : 'these sections')
            .' on its roll call; their weekly reports wait for your answer.'
            ."\n".implode("\n", $lines);

        return $this->outbox->send(
            self::REASON,
            "clock:{$changeAt->format('Ymd\THi')}:{$weekStart->toDateString()}",
            [new DiscordRecipient((int) $leader->forum_user_id, (string) $leader->username, $leader->id)],
            $message,
            route('rollcall.show', ['unit' => $items[0]['section']->id, 'week' => $weekStart->toDateString()]),
            ['Sections: '.implode(', ', $labels)],
        );
    }

    /**
     * One section's line: its slot in Zulu, the time on the leader's clock before and after the change if it is kept,
     * the slot that keeps the local time, and its roll call.
     *
     * @param  array{section: Unit, notice: array<string, mixed>}  $item
     */
    private function line(array $item, DateTimeZone $zone): string
    {
        $notice = $item['notice'];
        $at = CarbonImmutable::parse((string) $notice['at']);
        [$weekday, $minute] = $notice['slot'];
        [$keepDay, $keepMinute] = $notice['keepLocal'];
        $before = $zone->getOffset($at->subSecond()) / 60;
        $after = $zone->getOffset($at->addSecond()) / 60;
        $label = $item['section']->callsign ?? $item['section']->name;
        $url = route('rollcall.show', ['unit' => $item['section']->id]);

        $start = $weekday * 1440 + $minute;

        return "- {$label}: ".self::when($start).'Z, '.self::when($start + $before).' your time before the change and '
            .self::when($start + $after).' after it if kept. Moving it to '.self::when($keepDay * 1440 + $keepMinute).'Z keeps '
            .self::when($start + $before).". {$url}";
    }

    /** A minute of the week (0 is Sunday 0000) as "Thursday 0200", wrapping across the week. */
    private static function when(int $minuteOfWeek): string
    {
        $minuteOfWeek = (($minuteOfWeek % 10080) + 10080) % 10080;

        return self::WEEKDAYS[intdiv($minuteOfWeek, 1440)].' '.self::hhmm($minuteOfWeek % 1440);
    }

    private static function hhmm(int $minute): string
    {
        $minute = (($minute % 1440) + 1440) % 1440;

        return sprintf('%02d%02d', intdiv($minute, 60), $minute % 60);
    }
}
