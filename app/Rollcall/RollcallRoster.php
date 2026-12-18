<?php

namespace App\Rollcall;

use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\CrossSectionSighting;
use App\Models\RollcallReply;
use App\Models\Trooper;
use App\Models\Unit;
use App\Repositories\AttendanceRepository;
use App\Repositories\CrossSectionSightingRepository;
use App\Repositories\RollcallReplyRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\SectionWeekRoster;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The section, week and troopers a rollcall is drawn from (3.7), shaped as the props the rollcall page reads and its
 * forum post is filled from (`lib/rollcallBbcode.js`). One builder, so the rollcall page and the template editor's preview
 * of a real section (Settings, Templates) send the same rows and the post they show cannot drift apart.
 *
 * Read-only. Who may open a section is the Controller's ScopeResolver gate (AD-8), checked before this is called.
 */
final class RollcallRoster
{
    public function __construct(
        private readonly TrooperRepository $troopers,
        private readonly SectionPracticeRepository $practices,
        private readonly AttendanceRepository $attendance,
        private readonly SectionFireteams $fireteams,
        private readonly CrossSectionSightingRepository $sightings,
        private readonly RollcallReplyRepository $replies,
        private readonly SectionQualifications $qualifications,
        private readonly MakeupEvidence $makeupEvidence,
        private readonly SectionAirframes $airframes,
        private readonly TrooperCallsigns $callsigns,
    ) {}

    /**
     * The sections a picker offers, with the platoon each sits under.
     *
     * @param  Collection<int, Unit>  $sections  sections with `parent` loaded ({@see UnitRepository::sectionsAmong()})
     * @return list<array{id: int, designation: string, name: string, platoon: ?string, label: ?string}>
     */
    public function options(Collection $sections): array
    {
        return $sections->map(fn (Unit $section) => $this->section($section, $sections))->values()->all();
    }

    /**
     * @param  Collection<int, Unit>  $sections  the sections in the viewer's scope, with `parent` loaded
     * @return array{id: int, designation: string, name: string, platoon: ?string, platoonName: ?string, company: ?string, companyName: ?string, label: ?string}
     */
    public function section(Unit $section, Collection $sections): array
    {
        $parent = $sections->firstWhere('id', $section->id)?->parent;
        // The platoon's company, when the sections came with it ({@see UnitRepository::sectionsAmong()}), for the week
        // list's company headings (11DEC26): never a lazy load.
        $company = $parent !== null && $parent->relationLoaded('parent') ? $parent->parent : null;

        return [
            'id' => $section->id,
            'designation' => $section->callsign ?? $section->name,
            'name' => $section->name,
            'platoon' => $parent ? ($parent->callsign ?? $parent->name) : null,
            // Its name ("1st Platoon") for the week list's group heading, with the callsign beside it (Story 10.12 review findings).
            'platoonName' => $parent?->name,
            'company' => $company ? ($company->callsign ?? $company->name) : null,
            'companyName' => $company?->name,
            // The team label an Admin set (2026-10-24): the section's own, else its platoon's.
            'label' => $section->label ?? $parent?->label,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function week(CarbonImmutable $weekStart, CarbonImmutable $currentWeek): array
    {
        return [
            // Saturday 00:00 UTC (AD-11); the rollcall thread's signatures close the Friday after.
            'start' => $weekStart->toIso8601String(),
            'date' => $weekStart->toDateString(),
            'closes' => $weekStart->addWeek()->subMinute()->toIso8601String(),
            'isCurrent' => $weekStart->equalTo($currentWeek),
            'previous' => $weekStart->subWeek()->toDateString(),
            // Up to next week, whose roll call may be created and posted early.
            'next' => $weekStart->lessThanOrEqualTo($currentWeek) ? $weekStart->addWeek()->toDateString() : null,
            // Next week: only create and post are open until it starts.
            'upcoming' => $weekStart->greaterThan($currentWeek),
            'current' => $currentWeek->toDateString(),
        ];
    }

    /**
     * The section's troopers with this week's marks and last week's practice marks (the pre-fill suggestion, 3.7).
     * For a week that has ended they are the troopers the placement history puts in the section when it ended
     * ({@see TrooperRepository::onRollcall()}), so a move or a departure after the week drops nobody from it.
     */
    public function forWeek(Unit $section, CarbonImmutable $weekStart): RollcallRosterWeek
    {
        $practice = $this->practices->find($section->id, $weekStart);
        $marks = $practice ? $this->attendance->forPractice($practice)->keyBy('trooper_id') : collect();
        // Each trooper's latest reply on the week's thread, as the reply reader last found it.
        $replies = $practice?->rollcall_thread_url ? $this->replies->forPractice($practice) : collect();
        // The signatures a reply gave after the week ended, for leadership only: the post never reads them.
        $late = LateSignature::forPractice($marks, $replies, $weekStart);

        $priorPractice = $this->practices->find($section->id, $weekStart->subWeek());
        $prior = $priorPractice
            ? $this->attendance->forPractice($priorPractice)->filter(fn (Attendance $row) => $row->status !== null)->keyBy('trooper_id')
            : collect();

        // Who is placed in the section now, or for a week that has ended, who was in it when that week ended.
        $roster = $this->troopers->onRollcall($section, $weekStart);
        $placed = $roster->troopers;
        $roles = $this->fireteams->roles($section, $placed);
        $guests = $this->sightings->firstGuestInWeek($placed->pluck('id')->all(), $weekStart);
        $badges = $this->qualifications->forSection($section, $placed);
        $placedIds = $placed->pluck('id')->map(fn ($id) => (int) $id)->all();
        $airframes = $this->airframes->namesFor($placedIds);
        $wingsCallsigns = $this->callsigns->forSection($section, $placedIds);
        $classes = $this->makeupEvidence->classesSeen($placedIds, $weekStart);
        // The platoon FTXs the servers saw them at (13DEC26), but not the one standing in for this section's own practice.
        $ownFtx = $practice?->replaced_by_ftx_id;
        $ftxes = $this->makeupEvidence->ftxesSeen($placedIds, $weekStart, $ownFtx === null ? [] : array_fill_keys($placedIds, (int) $ownFtx));
        foreach ($ftxes as $trooperId => $items) {
            foreach ($items as $item) {
                $classes[$trooperId][] = ['eventId' => "ftx:{$item['ftxId']}", 'kind' => 'ftx', 'name' => $item['name'], 'url' => $item['url'], 'minutes' => $item['minutes']];
            }
        }

        $troopers = $placed->map(fn (Trooper $trooper) => [
            'id' => $trooper->id,
            'cavId' => $trooper->cav_id,
            // The synced forum identity (2.10): `rankShort` + `name` render as `displayName`
            // ("SGT Vasquez.R", "SGT #1234" until the username syncs).
            'rank' => $trooper->rank,
            'rankShort' => $trooper->rank_short,
            // The synced rank insignia (an https URL on 7cav.us, or null), printed by the template's `{{rank_icon}}`.
            'rankIcon' => $trooper->rank_image_url,
            // The highest skill badge their MOS counts, earned in the section's game ({@see SectionQualifications}), printed by
            // `{{qualification}}` (its image) and `{{qualification_name}}`; null with none.
            'qualification' => $badges[$trooper->id] ?? null,
            // The airframe or vehicle their section leaders picked from the approved list ({@see SectionAirframes}), printed
            // by `{{airframe}}` and `{{vehicle}}`; null with none.
            'airframe' => $airframes[$trooper->id] ?? null,
            // Their aviator callsign in the AO of this section ({@see TrooperCallsigns}), printed by `{{wings_callsign}}`; null
            // with none. Never its story, which is for the AO's HQ alone.
            'wingsCallsign' => $wingsCallsigns[$trooper->id] ?? null,
            'name' => $trooper->username,
            'displayName' => $trooper->display_name,
            // Their milpac page, linked by the template's `{{name_link}}` and printed by `{{milpac_url}}`.
            'milpacUrl' => $trooper->milpacUrl(),
            'rollcall' => $marks->get($trooper->id)?->rollcall->value ?? 'unsigned',
            // Who set the signature: `manual` (a leader), `reply` (read from the thread), or null with none.
            'rollcallSource' => $marks->get($trooper->id)?->rollcall_source?->value,
            // Their latest reply on the thread, with the answer read from it (null when none was recognised).
            'reply' => $this->reply($replies->get($trooper->id)),
            // When a late signature was given ({@see LateSignature}), null when in time or set by hand. For the roll call
            // page only: neither the post (`lib/rollcallBbcode.js`) nor the result images read it.
            'lateSignedAt' => $late[$trooper->id] ?? null,
            'status' => $marks->get($trooper->id)?->status?->value,
            'source' => $marks->get($trooper->id)?->source?->value,
            // An automatic make-up names the practice that earned it, and whether the game server saw them there (#558).
            'makeupFrom' => $this->makeupFrom($marks->get($trooper->id), $guests),
            // What a make-up stands for (#661), as marked by hand or given for an operation, and whether the game servers
            // back it; "No source recorded" on a hand-marked one from before 0.10.0. Null for any other mark.
            'makeupSource' => $this->makeupEvidence->forMark($marks->get($trooper->id), $weekStart),
            // The S7 classes the game servers saw them at this week (#891), while their mark is still open (none, or
            // missed): the leader confirms with S7 or the graduation post, then marks the make-up. Empty otherwise. Platoon
            // FTXs they were seen at (13DEC26) are listed here too, with `kind: 'ftx'` and `eventId` `ftx:{id}`.
            'classesSeen' => in_array($marks->get($trooper->id)?->status, [null, AttendanceStatus::Missed], true) ? ($classes[$trooper->id] ?? []) : [],
            'priorStatus' => $prior->get($trooper->id)?->status->value,
            // The Cav join date, so a week before it reads "not in the unit yet" as on the roster matrix.
            'joined' => $trooper->tis?->toDateString(),
            // `sl`, `asl`, `ftl` or null, whether they lead a fireteam, its letter, and the leader of the fireteam they are in:
            // the screen and the post list the section leader-first from these (resources/js/lib/fireteams.js).
            'role' => $roles[$trooper->id]['role'],
            'leadsFireteam' => $roles[$trooper->id]['leadsFireteam'],
            // The letter of the fireteam they lead (0 = Alpha), or null.
            'fireteam' => $roles[$trooper->id]['fireteam'],
            'fireteamLeaderId' => $roles[$trooper->id]['fireteamLeaderId'],
            // In a section that groups by flights (17DEC26), the trooper's flight and seat (1-2 is flight 1, seat 2;
            // seat 1 leads the flight), or null. Always null in a section that groups by fireteams.
            'flight' => $roles[$trooper->id]['flight'],
            'seat' => $roles[$trooper->id]['seat'],
            // On a week that has ended, how the row differs from the section now: `departed` (left the Cav since),
            // `moved_out` (placed elsewhere now), `joined` (moved in partway through that week), else null.
            'placement' => $this->placementNote($section, $trooper, $roster),
        ])->sortBy(fn (array $row) => mb_strtolower($row['name'] ?? "~{$row['cavId']}"))->values()->all();

        return new RollcallRosterWeek($practice, $marks, $troopers, $prior->isNotEmpty());
    }

    /**
     * @return array{answer: ?string, url: ?string, postedAt: string}|null
     */
    private function reply(?RollcallReply $reply): ?array
    {
        return $reply === null ? null : [
            'answer' => $reply->answer?->value,
            'url' => $reply->post_url,
            'postedAt' => $reply->posted_at->toIso8601String(),
        ];
    }

    /**
     * Where an automatic make-up came from (#558): the host practice of the trooper's first guest sighting that week, and
     * whether the game server saw them there or a host leader added them. Null for any other mark.
     *
     * @return array{section: string, fromServer: bool}|null
     */
    private function makeupFrom(?Attendance $mark, Collection $guests): ?array
    {
        // An automatic make-up for an operation (#891) names its event in `makeupSource` instead.
        if ($mark?->status !== AttendanceStatus::Makeup || $mark->source !== AttendanceSource::Auto || $mark->makeup_kind !== null) {
            return null;
        }

        $sighting = $guests->get($mark->trooper_id);
        $section = $sighting?->practice?->section;

        return $section === null ? null : [
            'section' => $section->callsign ?? $section->name,
            'fromServer' => $sighting->source === CrossSectionSighting::SOURCE_CAPTURE,
        ];
    }

    private function placementNote(Unit $section, Trooper $trooper, SectionWeekRoster $roster): ?string
    {
        return match (true) {
            ! $roster->asPlaced => null,
            ! $trooper->status->isServing() => 'departed',
            (int) $trooper->primary_section_id !== $section->id => 'moved_out',
            in_array($trooper->id, $roster->joined, true) => 'joined',
            default => null,
        };
    }
}
