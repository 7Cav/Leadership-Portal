<?php

namespace App\Rollcall;

use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\CalendarEvent;
use App\Models\CrossSectionSighting;
use App\Models\MakeupKind;
use App\Repositories\CalendarEventRepository;
use App\Repositories\CrossSectionSightingRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;

/**
 * What a make-up stands for, and whether the game servers back it (#661): the line under a trooper's name on the roll
 * call, and the check the Admins' make-up checks page counts. Read only; never blocks a mark (the leader's word is
 * enough, decided 13DEC26), it only shows what the portal saw.
 *
 * The evidence, for a trooper in a Cav week:
 * - `seen`: the game server saw them there (a capture of the host practice's slot hour).
 * - `listed`: not read from a server, but the host section's leader listed them as a guest.
 * - `not_seen`: the portal read the servers for it and they were not there.
 * - `unknown`: the portal has nothing to compare (the host practice was never read, or the kind is not read at all).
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

        return [
            'kind' => $mark->makeup_kind->value,
            'label' => $this->label($mark->makeup_kind, $mark->makeup_section_id, $event, $mark->makeup_note),
            'url' => $event?->url,
            'note' => $event !== null ? $mark->makeup_note : null,
            'confirmed' => $mark->makeup_confirmed,
            'link' => $mark->makeup_link,
            'evidence' => $this->evidence($mark->trooper_id, $weekStart, $mark->makeup_kind, $mark->makeup_section_id, $mark->makeup_event_id),
            'auto' => $auto,
        ];
    }

    /**
     * Whether the game servers back a make-up of `$kind` for `$trooperId` in the Cav week of `$weekStart`.
     */
    public function evidence(int $trooperId, CarbonImmutable $weekStart, MakeupKind $kind, ?int $hostSectionId, ?int $eventId): string
    {
        if ($kind === MakeupKind::Practice) {
            return $hostSectionId === null ? self::UNKNOWN : $this->practiceEvidence($trooperId, $weekStart, $hostSectionId);
        }

        return self::UNKNOWN;
    }

    /** "Make-up at 2-1's practice", "Operation: Op Thunder", "S7 class: Basic Rifleman", "Server hour: …". */
    public function label(MakeupKind $kind, ?int $hostSectionId, ?CalendarEvent $event, ?string $note): string
    {
        return match ($kind) {
            MakeupKind::Practice => 'Practice at '.$this->sectionName($hostSectionId),
            MakeupKind::ServerHour => 'Server hour: '.($note ?? ''),
            default => $kind->label().': '.($event?->title ?? $note ?? 'event no longer on the calendar'),
        };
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
