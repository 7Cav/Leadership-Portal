<?php

namespace App\Rollcall;

use App\Models\MakeupCheck;
use App\Repositories\MakeupCheckRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The Admins' make-up checks (#661, decided 13DEC26): every make-up a leader marked by hand over the last weeks, set
 * against what the game servers saw ({@see MakeupEvidence}), counted per trooper who got the make-up and per leader who
 * marked it. A leader's word is enough to mark one, so nothing here blocks or flags anyone on the roll call: it is a
 * place to notice a pattern (the same trooper, or the same leader, over and over with nothing on the servers). Admins
 * only for now; S2 and JAG may be given it later.
 *
 * Read from `makeup_checks`, which keeps each one as entered, so changing the mark later does not hide it. The evidence
 * is read now, not when it was marked: a capture that lands after the leader marked it counts.
 */
final class MakeupDiscrepancies
{
    public function __construct(
        private readonly MakeupCheckRepository $checks,
        private readonly MakeupEvidence $evidence,
    ) {}

    /**
     * @return array{from: string, byTrooper: list<array<string, mixed>>, byLeader: list<array<string, mixed>>, checks: list<array<string, mixed>>}
     */
    public function lastWeeks(int $weeks): array
    {
        $until = WeekOf::start(CarbonImmutable::now('UTC'))->addWeek();
        $from = $until->subWeeks($weeks);
        $rows = $this->checks->between($from, $until)->map(fn (MakeupCheck $check) => $this->row($check));

        return [
            'from' => $from->toDateString(),
            'byTrooper' => $this->tally($rows, 'trooperId', 'trooper'),
            'byLeader' => $this->tally($rows, 'markedById', 'markedBy'),
            'checks' => $rows->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function row(MakeupCheck $check): array
    {
        $week = CarbonImmutable::instance($check->week_start)->utc();
        $event = $check->event_id === null ? null : $this->evidence->event($check->event_id);
        $ftx = $check->ftx_id === null ? null : $this->evidence->ftx($check->ftx_id);

        return [
            'id' => $check->id,
            'week' => $week->toDateString(),
            'trooperId' => $check->trooper_id,
            'trooper' => $check->trooper?->display_name ?? "#{$check->trooper_id}",
            'section' => $this->evidence->sectionName($check->section_id),
            'what' => $this->evidence->label($check->kind, $check->host_section_id, $event, $check->label, $ftx, $check->ftx_id !== null),
            'markedById' => $check->marked_by_trooper_id,
            'markedBy' => $check->markedByTrooper?->display_name ?? 'Someone without a milpac',
            'at' => $check->created_at?->toIso8601String(),
            'evidence' => $this->evidence->evidence($check->trooper_id, $week, $check->kind, $check->host_section_id, $check->event_id, $check->ftx_id),
        ];
    }

    /**
     * Per `$key`, how many make-ups and how many of them the servers did not show, most not seen first.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return list<array{id: ?int, name: string, total: int, notSeen: int, seen: int, unknown: int, share: int}>
     */
    private function tally(Collection $rows, string $key, string $name): array
    {
        return $rows->groupBy(fn (array $row) => $row[$key] ?? 0)
            ->map(function (Collection $group) use ($key, $name) {
                $count = fn (string ...$evidence) => $group->filter(fn (array $row) => in_array($row['evidence'], $evidence, true))->count();
                $notSeen = $count(MakeupEvidence::NOT_SEEN);
                $seen = $count(MakeupEvidence::SEEN, MakeupEvidence::LISTED);

                return [
                    'id' => $group->first()[$key],
                    'name' => $group->first()[$name],
                    'total' => $group->count(),
                    'notSeen' => $notSeen,
                    'seen' => $seen,
                    'unknown' => $group->count() - $notSeen - $seen,
                    // Of the make-ups the servers could have shown, the share they did not, in whole percent.
                    'share' => $notSeen + $seen === 0 ? 0 : (int) round(100 * $notSeen / ($notSeen + $seen)),
                ];
            })
            ->sortBy([['notSeen', 'desc'], ['total', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }
}
