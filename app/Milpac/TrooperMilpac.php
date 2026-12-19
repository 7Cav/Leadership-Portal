<?php

namespace App\Milpac;

use App\Models\CourseStatus;
use App\Models\Trooper;
use App\Models\TrooperCourse;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\TrooperCourseRepository;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What the trooper detail page (the milpac) shows for one trooper (Stories 6.3 to 6.7): the ID block, the
 * courses and qualifications panel, the awards history, the service-record timeline and the leadership quick actions,
 * read through the repositories and shaped as page props. Read-only, and it
 * never decides who may look: the caller gates that with the ScopeResolver (AD-8) before asking.
 *
 * The ID block is the cached Cav roster, so the page can show where it came from and how fresh it is (AD-20).
 * Durations are counted on the server's UTC day (AD-11) so every viewer reads the same figure.
 */
final class TrooperMilpac
{
    /** The order the course groups are shown in. `none` is left out: it means the trooper has nothing on the course. */
    private const GROUPS = [CourseStatus::Qualified, CourseStatus::InProgress, CourseStatus::Required];

    public function __construct(
        private readonly UnitRepository $units,
        private readonly TrooperCourseRepository $trooperCourses,
        private readonly RosterProvenance $rosterSync,
        private readonly ServiceTimeline $timeline,
        private readonly PlacementHistory $placements,
    ) {}

    /**
     * @param  Collection<int, int>  $scope  the unit ids the viewer may read, from the ScopeResolver (AD-8)
     * @param  list<string>  $missedWeeks  the weeks the trooper missed a section practice in the KPI window, from the caller
     * @return array{crumb: string, trooper: array<string, mixed>, actions: list<array{key: string, label: string, href: string}>, makeup: ?array{username: string, missedWeeks: list<string>}, transfers: list<array{at: string, from: ?string, to: ?string}>, timeline: array<string, mixed>, awards: array{available: bool, items: list<array{name: string, awardedAt: ?string, citation: ?string}>}, courses: array{groups: list<array{status: string, label: string, courses: list<array{code: string, name: string, awardedAt: ?string}>}>, qualified: int, total: int}, sync: array<string, mixed>}
     */
    public function for(Trooper $trooper, Collection $scope, array $missedWeeks = []): array
    {
        // One clock for the whole page, so the ID block's durations and the timeline's date rules always agree.
        $today = CarbonImmutable::now('UTC');
        $rows = $this->trooperCourses->forTrooper($trooper->id);
        $awards = $this->awards();
        // Someone placed in an inactive unit reads as unplaced, as they count nowhere until an Admin moves them.
        $section = $trooper->primary_section_id === null ? null : $this->units->findActive($trooper->primary_section_id);

        return [
            // The page's last breadcrumb crumb (the shell reads `crumb` for a page nested under a nav item).
            'crumb' => $trooper->display_name,
            'trooper' => $this->idBlock($trooper, $section, $today),
            'courses' => $this->courses($rows),
            'awards' => $awards,
            'timeline' => $this->timeline->build($trooper, $rows, $awards['items'], $today),
            'actions' => $this->actions($trooper, $section, $scope),
            'makeup' => $this->makeup($trooper, $section, $scope, $missedWeeks),
            // Their moves between units, newest first (2026-10-27).
            'transfers' => $this->placements->transfersOf($trooper->id),
            // Where the ID block came from and how current it is (AD-20, AD-4), by the one roster rule.
            'sync' => $this->rosterSync->current()->toArray(),
        ];
    }

    /**
     * The ID block. A trooper the sync could not place has no section, and says so with `section: null`
     * rather than an error; a trooper who has left every roster still renders, as departed, from their
     * last cached identity.
     *
     * @return array<string, mixed>
     */
    private function idBlock(Trooper $trooper, ?Unit $section, CarbonImmutable $today): array
    {
        $departed = ! $trooper->status->isServing();

        return [
            'id' => $trooper->id,
            'cavId' => $trooper->cav_id,
            'displayName' => $trooper->display_name,
            'username' => $trooper->username,
            'rank' => $trooper->rank,
            'rankShort' => $trooper->rank_short,
            'billet' => $trooper->billet,
            'mos' => $trooper->mos,
            'status' => $trooper->status->value,
            'departed' => $departed,
            // When the sync saw them leave (#623): the attendance weeks from then on read "Left the Cav".
            'departedAt' => $departed ? $trooper->departed_at?->toDateString() : null,
            'tis' => $trooper->tis?->toDateString(),
            // The roster records no departure date, so a departed trooper's tenure to today would be wrong
            // and ever-growing: leave it unknown rather than show that figure.
            'tisMonths' => $departed ? null : $this->monthsSince($trooper->tis?->toDateString(), $today),
            'tig' => $trooper->tig?->toDateString(),
            'tigMonths' => $departed ? null : $this->monthsSince($trooper->tig?->toDateString(), $today),
            'section' => $section === null ? null : ['id' => $section->id, 'name' => $section->name, 'callsign' => $section->callsign, 'type' => $section->type->value],
            // Their unit in words up to the company, the unit itself first ("2nd Section", "1st Platoon", "Alpha
            // Company"), for the page's subtitle and facts strip (Story 10.10); empty when not placed.
            'unitPath' => $section === null ? [] : $this->unitPath($section),
            'milpacUrl' => $trooper->milpacUrl(),
            // The contact links beside the "7cav.us" button (#1228): null where the trooper has no forum account or
            // no Discord id.
            'pmTo' => $trooper->pmRecipient(),
            'discordId' => $trooper->discord_id,
        ];
    }

    /**
     * The names of `$section` and the units above it up to its company, the section first. A unit above every company
     * (a battalion, the regiment) ends the path, so a trooper placed straight under a battalion reads that unit alone.
     *
     * @return list<string>
     */
    private function unitPath(Unit $section): array
    {
        $names = [];

        foreach ($this->units->chainOf($section) as $unit) {
            if (! in_array($unit->type, [UnitType::Section, UnitType::Platoon, UnitType::Company], true)) {
                break;
            }

            $names[] = $unit->name;

            if ($unit->type === UnitType::Company) {
                break;
            }
        }

        return $names === [] ? [$section->name] : $names;
    }

    /**
     * Whole months from a date to today, or null when the date is unknown or is in the future (a bad sync
     * value is not shown as a negative time in service).
     */
    private function monthsSince(?string $date, CarbonImmutable $today): ?int
    {
        if ($date === null) {
            return null;
        }

        $interval = CarbonImmutable::parse($date, 'UTC')->diff($today);

        return $interval->invert === 1 ? null : $interval->y * 12 + $interval->m;
    }

    /**
     * The courses panel: the trooper's courses grouped as qualified, in progress and required, each group in
     * the catalog's order. `none` rows and absent rows are the same thing and are not listed, and a group
     * with nothing in it is not returned. `qualified` and `total` are counted from the groups returned, so the
     * header count can never disagree with the list under it.
     *
     * @param  Collection<int, TrooperCourse>  $rows
     * @return array{groups: list<array{status: string, label: string, courses: list<array{code: string, name: string, awardedAt: ?string}>}>, qualified: int, total: int}
     */
    private function courses(Collection $rows): array
    {

        $groups = collect(self::GROUPS)
            ->map(fn (CourseStatus $status) => [
                'status' => $status->value,
                'label' => $status->label(),
                'courses' => $rows
                    ->filter(fn (TrooperCourse $row) => $row->status === $status)
                    ->map(fn (TrooperCourse $row) => [
                        'code' => $row->course->code,
                        'name' => $row->course->name,
                        'awardedAt' => $row->awarded_at?->toDateString(),
                    ])
                    ->values()
                    ->all(),
            ])
            ->reject(fn (array $group) => $group['courses'] === [])
            ->values();

        return [
            'groups' => $groups->all(),
            'qualified' => count($groups->firstWhere('status', CourseStatus::Qualified->value)['courses'] ?? []),
            'total' => $groups->sum(fn (array $group) => count($group['courses'])),
        ];
    }

    /**
     * The earned-awards history (Story 6.5): read-only, from the Cav-authoritative roster (AD-5), never a
     * recommendation workflow (FR17). The roster cache holds no awards today (`/lite` carries none and AD-3 rules
     * out a new outbound read for them), so `available` is false and the page says the awards are not synced
     * rather than claiming the trooper has none: unknown is not the same as none. Once a source exists this is
     * where it is read, newest first, as `{name, awardedAt, citation}`, with `available` true.
     *
     * @return array{available: bool, items: list<array{name: string, awardedAt: ?string, citation: ?string}>}
     */
    private function awards(): array
    {
        return ['available' => false, 'items' => []];
    }

    /**
     * The leadership quick actions (Story 6.7): links from the milpac to the rest of the portal, shown only to a
     * viewer whose scope holds the trooper's section. Hiding is cosmetic (AD-6): every target route authorizes the
     * request itself, so a link typed by hand is refused the same way. Nothing here changes a trooper: leave on
     * someone's behalf, medal recommendations and promotions are not read-only and are not offered (the makeup PM,
     * below, only opens the forum's own form). A
     * trooper the sync has not placed in a section has no unit to act on, so has no actions. The platoon readiness
     * matrix (6.9) is offered only to a viewer whose scope holds the platoon above the section, so a section leader
     * does not see a link that would be refused.
     *
     * The rollcall link opens this week's rollcall of the section on the trooper's own card (`?focus=`, which the
     * rollcall page scrolls to and focuses). A departed trooper has no card on it, so their link opens the section's
     * rollcall plainly. Both are the same scope check the rollcall page makes: the section in the viewer's scope.
     *
     * @param  Collection<int, int>  $scope
     * @return list<array{key: string, label: string, href: string}>
     */
    private function actions(Trooper $trooper, ?Unit $section, Collection $scope): array
    {
        if ($section === null) {
            return [];
        }

        $actions = [];

        if ($scope->contains($section->id)) {
            $actions[] = ['key' => 'section-roster', 'label' => 'Open section roster', 'href' => route('roster.index', $section->id, absolute: false)];
            // Only a section has a rollcall (#622): a trooper on HQ staff, in ELOA or the Reservists has none to open.
            // Only a serving trooper has a card on the rollcall (the serving allow-list, `TrooperStatus::serving()`).
            if ($section->type === UnitType::Section) {
                $actions[] = $trooper->status?->isServing() !== true
                    ? ['key' => 'rollcall', 'label' => 'Open in roll call', 'href' => route('rollcall.show', $section->id, absolute: false)]
                    : ['key' => 'rollcall', 'label' => 'Open in roll call', 'href' => route('rollcall.show', ['unit' => $section->id, 'focus' => $trooper->id], absolute: false)];
            }
        }

        $platoon = $section->parent_id === null ? null : $this->units->find($section->parent_id);

        if ($platoon?->type === UnitType::Platoon && $scope->contains($platoon->id)) {
            $actions[] = ['key' => 'readiness-matrix', 'label' => 'Platoon training', 'href' => route('readiness.matrix', $platoon->id, absolute: false)];
        }

        return $actions;
    }

    /**
     * What the page needs to offer a makeup PM (Command Brief principle 2, "send a makeup PM directly from the
     * row"): the trooper's forum username and the weeks they missed. The page only opens the forum's own "start
     * conversation" form, pre-filled, and the leader sends it there; the portal never writes to the forum. Offered
     * on the same terms as the section actions above (the viewer's scope holds the trooper's section), and only for a
     * trooper with a forum account who missed a practice in the KPI window.
     *
     * @param  Collection<int, int>  $scope
     * @param  list<string>  $missedWeeks
     * @return array{username: string, missedWeeks: list<string>}|null
     */
    private function makeup(Trooper $trooper, ?Unit $section, Collection $scope, array $missedWeeks): ?array
    {
        if ($section === null || ! $scope->contains($section->id) || blank($trooper->username) || $missedWeeks === []) {
            return null;
        }

        return ['username' => $trooper->username, 'missedWeeks' => array_values($missedWeeks)];
    }
}
