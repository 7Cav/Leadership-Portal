<?php

namespace App\Rollcall;

use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\CalendarEvent;
use App\Models\CrossSectionSighting;
use App\Models\MakeupKind;
use App\Models\PlatoonFtx;
use App\Repositories\CalendarEventRepository;
use App\Repositories\CrossSectionSightingRepository;
use App\Repositories\EventCaptureRepository;
use App\Repositories\PlatoonFtxRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;

/**
 * What a make-up stands for, and whether the game servers back it (#661): the line under a trooper's name on the roll
 * call, and the check the Admins' make-up checks page counts. Read only; never blocks a mark (the leader's word is
 * enough, decided 13DEC26), it only shows what the portal saw.
 *
 * The evidence, for a trooper in a Cav week:
 * - `seen`: the game server saw them there (a capture of the host practice's slot hour, or of the event, #891).
 * - `listed`: not read from a server, but the host section's leader listed them as a guest.
 * - `not_seen`: the portal read the servers for it and they were not there.
 * - `unknown`: the portal has nothing to compare (the host practice or event was never read, or the kind is not read
 *   at all: a server hour, an event off the calendar).
 */
final class MakeupEvidence
{
    public const SEEN = 'seen';

    public const LISTED = 'listed';

    public const NOT_SEEN = 'not_seen';

    public const UNKNOWN = 'unknown';

    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(
        private readonly SectionPracticeRepository $practices,
        private readonly CrossSectionSightingRepository $sightings,
        private readonly CalendarEventRepository $events,
        private readonly UnitRepository $units,
        private readonly EventCaptureRepository $eventCaptures,
        private readonly PlatoonFtxRepository $ftxes,
    ) {}

    /**
     * The `makeupSource` of a roll call row: what the make-up stands for, as the leader or the capture recorded it, and
     * the evidence. Null for any mark that is not a make-up, and for an automatic one from another section's practice,
     * which `makeupFrom` already names. A hand-marked make-up from before 0.10.0 reads `kind: null`, "No source
     * recorded", and is never checked.
     *
     * @return array{kind: ?string, label: string, url: ?string, note: ?string, confirmed: ?string, link: ?string, evidence: ?string, auto: bool}|null
     */
    public function forMark(?Attendance $mark, CarbonImmutable $weekStart): ?array
    {
        if ($mark?->status !== AttendanceStatus::Makeup) {
            return null;
        }

        $auto = $mark->source === AttendanceSource::Auto;

        if ($mark->makeup_kind === null) {
            return $auto ? null : ['kind' => null, 'label' => 'No source recorded', 'url' => null, 'note' => null, 'confirmed' => null, 'link' => null, 'evidence' => null, 'auto' => false];
        }

        $event = $mark->makeup_event_id === null ? null : $this->event($mark->makeup_event_id);
        $ftx = $mark->makeup_ftx_id === null ? null : $this->ftx($mark->makeup_ftx_id);

        return [
            'kind' => $mark->makeup_kind->value,
            'label' => $this->label($mark->makeup_kind, $mark->makeup_section_id, $event, $mark->makeup_note, $ftx, $mark->makeup_ftx_id !== null),
            'url' => $event?->url ?? $ftx?->thread_url,
            'note' => $event !== null || $ftx !== null ? $mark->makeup_note : null,
            'confirmed' => $mark->makeup_confirmed,
            'link' => $mark->makeup_link,
            'evidence' => $this->evidence($mark->trooper_id, $weekStart, $mark->makeup_kind, $mark->makeup_section_id, $mark->makeup_event_id, $mark->makeup_ftx_id),
            'auto' => $auto,
        ];
    }

    /**
     * Whether the game servers back a make-up of `$kind` for `$trooperId` in the Cav week of `$weekStart`.
     */
    public function evidence(int $trooperId, CarbonImmutable $weekStart, MakeupKind $kind, ?int $hostSectionId, ?int $eventId, ?int $ftxId = null): string
    {
        // A platoon FTX (13DEC26), once its own read has run.
        if ($ftxId !== null) {
            $reads = $this->eventCaptures->sightingOfFtx($ftxId, $trooperId);

            return match (true) {
                $reads === [] => self::UNKNOWN,
                in_array(true, array_column($reads, 'seen'), true) => self::SEEN,
                default => self::NOT_SEEN,
            };
        }

        if ($kind === MakeupKind::Practice) {
            return $hostSectionId === null ? self::UNKNOWN : $this->practiceEvidence($trooperId, $weekStart, $hostSectionId);
        }

        // An operation, FTX, class or other event on the calendar, once the event capture has read it (#891): seen on
        // any game's read of it, else not seen. Never read (no end time, no server, a server down): nothing to say.
        if ($eventId !== null && $kind !== MakeupKind::ServerHour) {
            $reads = $this->eventCaptures->sightingOf($eventId, $trooperId);

            return match (true) {
                $reads === [] => self::UNKNOWN,
                in_array(true, array_column($reads, 'seen'), true) => self::SEEN,
                default => self::NOT_SEEN,
            };
        }

        return self::UNKNOWN;
    }

    /**
     * The S7 classes the game servers saw each of `$trooperIds` at in the Cav week of `$weekStart` (#891), earliest
     * first: the roll call's hint to confirm with S7 or the graduation post before marking the make-up (decided 13DEC26:
     * a class is never a make-up on the servers' word alone).
     *
     * @param  list<int>  $trooperIds
     * @return array<int, list<array{eventId: int, kind: string, name: string, url: ?string, minutes: ?int}>>
     */
    public function classesSeen(array $trooperIds, CarbonImmutable $weekStart): array
    {
        $start = $weekStart->utc()->startOfDay();
        $seen = [];

        foreach ($this->eventCaptures->seenBetween($trooperIds, $start, $start->addDays(7)) as $row) {
            if ($row['kind'] !== 'class' || isset($seen[$row['trooperId']][$row['eventId']])) {
                continue;
            }

            $event = $this->event($row['eventId']);
            $seen[$row['trooperId']][$row['eventId']] = [
                'eventId' => $row['eventId'],
                'kind' => 'class',
                'name' => $event?->title ?? 'S7 class',
                'url' => $event?->url,
                'minutes' => $row['minutes'],
            ];
        }

        return array_map(array_values(...), $seen);
    }

    /**
     * "Make-up at 2-1's practice", "Operation: Op Thunder", "S7 class: Basic Rifleman", "Server hour: …", and for a platoon
     * FTX "FTX: 1st Platoon, Night raid". `$isFtx` says the make-up named a platoon FTX that may since have been deleted.
     */
    public function label(MakeupKind $kind, ?int $hostSectionId, ?CalendarEvent $event, ?string $note, ?PlatoonFtx $ftx = null, bool $isFtx = false): string
    {
        if ($ftx !== null || $isFtx) {
            return 'FTX: '.($ftx === null ? 'a platoon FTX no longer scheduled' : $this->ftxName($ftx));
        }

        return match ($kind) {
            MakeupKind::Practice => 'Practice at '.$this->sectionName($hostSectionId),
            MakeupKind::ServerHour => 'Server hour: '.($note ?? ''),
            default => $kind->label().': '.($event?->title ?? $note ?? 'event no longer on the calendar'),
        };
    }

    public function ftx(int $id): ?PlatoonFtx
    {
        $key = "ftx:{$id}";

        return array_key_exists($key, $this->memo) ? $this->memo[$key] : ($this->memo[$key] = $this->ftxes->find($id));
    }

    /** "1st Platoon, Night raid": the platoon's callsign, then the FTX's name. */
    public function ftxName(PlatoonFtx $ftx): string
    {
        return $this->sectionName($ftx->platoon_id).', '.$ftx->title;
    }

    /**
     * The platoon FTXs the game servers saw each of `$trooperIds` at in the Cav week of `$weekStart` (13DEC26), earliest
     * first, leaving out any FTX that stands in for the trooper's own practice that week (`$ownReplacedBy`, trooper id =>
     * FTX id) and the troopers that already hold a make-up for it: the roll call's hint to accept it as a make-up. A
     * platoon FTX gives an automatic make-up only to its own platoon's troopers; anyone else's leader decides.
     *
     * @param  list<int>  $trooperIds
     * @param  array<int, int>  $ownReplacedBy
     * @return array<int, list<array{ftxId: int, name: string, url: ?string, minutes: ?int}>>
     */
    public function ftxesSeen(array $trooperIds, CarbonImmutable $weekStart, array $ownReplacedBy = []): array
    {
        $start = $weekStart->utc()->startOfDay();
        $seen = [];

        foreach ($this->eventCaptures->ftxSeenBetween($trooperIds, $start, $start->addDays(7)) as $row) {
            if (isset($seen[$row['trooperId']][$row['ftxId']]) || ($ownReplacedBy[$row['trooperId']] ?? null) === $row['ftxId']) {
                continue;
            }

            $ftx = $this->ftx($row['ftxId']);
            $seen[$row['trooperId']][$row['ftxId']] = [
                'ftxId' => $row['ftxId'],
                'name' => $ftx === null ? 'Platoon FTX' : $this->ftxName($ftx),
                'url' => $ftx?->thread_url,
                'minutes' => $row['minutes'],
            ];
        }

        return array_map(array_values(...), $seen);
    }

    public function event(int $id): ?CalendarEvent
    {
        $key = "event:{$id}";

        return array_key_exists($key, $this->memo) ? $this->memo[$key] : ($this->memo[$key] = $this->events->find($id));
    }

    public function sectionName(?int $sectionId): string
    {
        if ($sectionId === null) {
            return 'another section';
        }

        $this->memo['units'] ??= $this->units->tree()->keyBy('id');
        $unit = $this->memo['units']->get($sectionId) ?? $this->units->find($sectionId);

        return $unit === null ? 'a section no longer listed' : ($unit->callsign ?? $unit->name);
    }

    private function practiceEvidence(int $trooperId, CarbonImmutable $weekStart, int $hostSectionId): string
    {
        $key = "practice:{$hostSectionId}:{$weekStart->toDateString()}";
        $host = array_key_exists($key, $this->memo) ? $this->memo[$key] : ($this->memo[$key] = $this->practices->find($hostSectionId, $weekStart));

        if ($host === null) {
            return self::UNKNOWN;
        }

        $sighting = $this->sightings->find($host->id, $trooperId);

        return match (true) {
            $sighting?->source === CrossSectionSighting::SOURCE_CAPTURE => self::SEEN,
            $sighting?->source === CrossSectionSighting::SOURCE_MANUAL => self::LISTED,
            $host->captured_at !== null => self::NOT_SEEN,
            default => self::UNKNOWN,
        };
    }
}
