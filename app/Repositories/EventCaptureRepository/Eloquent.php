<?php

namespace App\Repositories\EventCaptureRepository;

use App\Models\EventCapture;
use App\Models\EventSighting;
use App\Repositories\EventCaptureRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Eloquent implements EventCaptureRepository
{
    public function find(int $eventId, int $gameId): ?EventCapture
    {
        return EventCapture::query()->where(['calendar_event_id' => $eventId, 'game_id' => $gameId])->first();
    }

    public function findById(int $id): ?EventCapture
    {
        return EventCapture::query()->with(['event', 'game', 'ftx.platoon'])->find($id);
    }

    public function forEvents(array $eventIds): Collection
    {
        if ($eventIds === []) {
            return collect();
        }

        return EventCapture::query()->whereIn('calendar_event_id', $eventIds)->orderBy('id')->get()->toBase();
    }

    public function saveCaptured(int $eventId, int $gameId, string $kind, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, array $minutesByTrooper): EventCapture
    {
        return $this->keepCaptured(['calendar_event_id' => $eventId, 'game_id' => $gameId], $kind, $start, $end, $syncRunId, $minutesByTrooper);
    }

    public function saveFtxCaptured(int $ftxId, int $gameId, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, array $minutesByTrooper): EventCapture
    {
        return $this->keepCaptured(['platoon_ftx_id' => $ftxId, 'game_id' => $gameId], 'ftx', $start, $end, $syncRunId, $minutesByTrooper);
    }

    public function saveFtxFailed(int $ftxId, int $gameId, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, string $error): EventCapture
    {
        return $this->keepFailed(['platoon_ftx_id' => $ftxId, 'game_id' => $gameId], 'ftx', $start, $end, $syncRunId, $error);
    }

    /** @param  array<string, int>  $key */
    private function keepCaptured(array $key, string $kind, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, array $minutesByTrooper): EventCapture
    {
        return DB::transaction(function () use ($key, $kind, $start, $end, $syncRunId, $minutesByTrooper) {
            $capture = EventCapture::query()->updateOrCreate(
                $key,
                [
                    'kind' => $kind,
                    'status' => EventCapture::CAPTURED,
                    'error' => null,
                    'window_start' => $start->utc(),
                    'window_end' => $end->utc(),
                    'captured_at' => CarbonImmutable::now('UTC'),
                    'sync_run_id' => $syncRunId,
                ],
            );

            EventSighting::query()->where('event_capture_id', $capture->id)->delete();

            ksort($minutesByTrooper);
            $rows = [];
            foreach ($minutesByTrooper as $trooperId => $minutes) {
                $rows[] = ['event_capture_id' => $capture->id, 'trooper_id' => (int) $trooperId, 'minutes' => $minutes];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                EventSighting::query()->insert($chunk);
            }

            return $capture;
        });
    }

    public function saveFailed(int $eventId, int $gameId, string $kind, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, string $error): EventCapture
    {
        return $this->keepFailed(['calendar_event_id' => $eventId, 'game_id' => $gameId], $kind, $start, $end, $syncRunId, $error);
    }

    /** @param  array<string, int>  $key */
    private function keepFailed(array $key, string $kind, CarbonImmutable $start, CarbonImmutable $end, ?int $syncRunId, string $error): EventCapture
    {
        return EventCapture::query()->updateOrCreate(
            $key,
            [
                'kind' => $kind,
                'status' => EventCapture::FAILED,
                'error' => mb_substr($error, 0, 500),
                'window_start' => $start->utc(),
                'window_end' => $end->utc(),
                'sync_run_id' => $syncRunId,
            ],
        );
    }

    public function trooperIdsSeenAt(int $eventId, array $trooperIds, int $minimum): array
    {
        if ($trooperIds === []) {
            return [];
        }

        return EventSighting::query()
            ->join('event_captures', 'event_captures.id', '=', 'event_sightings.event_capture_id')
            ->where('event_captures.calendar_event_id', $eventId)
            ->where('event_captures.status', EventCapture::CAPTURED)
            ->whereIn('event_sightings.trooper_id', $trooperIds)
            ->where('event_sightings.minutes', '>=', $minimum)
            ->distinct()
            ->orderBy('event_sightings.trooper_id')
            ->pluck('event_sightings.trooper_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function sightingOf(int $eventId, int $trooperId): array
    {
        return EventCapture::query()
            ->where('calendar_event_id', $eventId)
            ->where('status', EventCapture::CAPTURED)
            ->with(['sightings' => fn ($query) => $query->where('trooper_id', $trooperId)])
            ->orderBy('id')
            ->get()
            ->map(fn (EventCapture $capture) => [
                'captureId' => $capture->id,
                'seen' => $capture->sightings->isNotEmpty(),
                'minutes' => $capture->sightings->first()?->minutes,
            ])
            ->all();
    }

    public function seenBetween(array $trooperIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($trooperIds === []) {
            return [];
        }

        return EventSighting::query()
            ->join('event_captures', 'event_captures.id', '=', 'event_sightings.event_capture_id')
            ->join('calendar_events', 'calendar_events.id', '=', 'event_captures.calendar_event_id')
            ->where('event_captures.status', EventCapture::CAPTURED)
            ->whereIn('event_sightings.trooper_id', $trooperIds)
            ->where('calendar_events.starts_at', '>=', $from->utc())
            ->where('calendar_events.starts_at', '<', $to->utc())
            ->orderBy('calendar_events.starts_at')
            ->orderBy('event_captures.id')
            ->get(['event_sightings.trooper_id', 'event_captures.calendar_event_id', 'event_captures.game_id', 'event_captures.kind', 'event_sightings.minutes'])
            ->map(fn ($row) => [
                'trooperId' => (int) $row->trooper_id,
                'eventId' => (int) $row->calendar_event_id,
                'gameId' => (int) $row->game_id,
                'kind' => (string) $row->kind,
                'minutes' => $row->minutes === null ? null : (int) $row->minutes,
            ])
            ->all();
    }

    public function forFtxes(array $ftxIds): Collection
    {
        if ($ftxIds === []) {
            return collect();
        }

        return EventCapture::query()->withCount('sightings')->whereIn('platoon_ftx_id', $ftxIds)->orderBy('id')->get()->toBase();
    }

    public function trooperIdsSeenAtFtx(int $ftxId, array $trooperIds, int $minimum): array
    {
        if ($trooperIds === []) {
            return [];
        }

        return EventSighting::query()
            ->join('event_captures', 'event_captures.id', '=', 'event_sightings.event_capture_id')
            ->where('event_captures.platoon_ftx_id', $ftxId)
            ->where('event_captures.status', EventCapture::CAPTURED)
            ->whereIn('event_sightings.trooper_id', $trooperIds)
            ->where('event_sightings.minutes', '>=', $minimum)
            ->distinct()
            ->orderBy('event_sightings.trooper_id')
            ->pluck('event_sightings.trooper_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function sightingOfFtx(int $ftxId, int $trooperId): array
    {
        return EventCapture::query()
            ->where('platoon_ftx_id', $ftxId)
            ->where('status', EventCapture::CAPTURED)
            ->with(['sightings' => fn ($query) => $query->where('trooper_id', $trooperId)])
            ->orderBy('id')
            ->get()
            ->map(fn (EventCapture $capture) => [
                'captureId' => $capture->id,
                'seen' => $capture->sightings->isNotEmpty(),
                'minutes' => $capture->sightings->first()?->minutes,
            ])
            ->all();
    }

    public function ftxSeenBetween(array $trooperIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($trooperIds === []) {
            return [];
        }

        return EventSighting::query()
            ->join('event_captures', 'event_captures.id', '=', 'event_sightings.event_capture_id')
            ->join('platoon_ftxes', 'platoon_ftxes.id', '=', 'event_captures.platoon_ftx_id')
            ->where('event_captures.status', EventCapture::CAPTURED)
            ->whereIn('event_sightings.trooper_id', $trooperIds)
            ->where('platoon_ftxes.starts_at', '>=', $from->utc())
            ->where('platoon_ftxes.starts_at', '<', $to->utc())
            ->orderBy('platoon_ftxes.starts_at')
            ->orderBy('event_captures.id')
            ->get(['event_sightings.trooper_id', 'event_captures.platoon_ftx_id', 'event_sightings.minutes'])
            ->map(fn ($row) => [
                'trooperId' => (int) $row->trooper_id,
                'ftxId' => (int) $row->platoon_ftx_id,
                'minutes' => $row->minutes === null ? null : (int) $row->minutes,
            ])
            ->all();
    }

    public function failedSince(CarbonImmutable $since): Collection
    {
        return EventCapture::query()
            ->with(['event', 'game', 'ftx.platoon'])
            ->where('status', EventCapture::FAILED)
            ->where('window_end', '>=', $since->utc())
            ->orderByDesc('window_end')
            ->orderBy('id')
            ->get()
            ->toBase();
    }
}
