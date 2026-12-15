<?php

namespace App\Commands\Practices;

use App\Commands\Capture\AutomaticAttendance;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\PracticeTelemetry;
use App\Models\ArtifactType;
use App\Models\Game;
use App\Models\TelemetryInterface;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\GameRepository;
use App\Repositories\GameServerRepository;
use App\Repositories\TemplateVersionRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitGame;
use App\Repositories\UnitRepository;
use App\Rollcall\TemplateResolution;
use App\Rollcall\TemplateResolver;
use Illuminate\Support\Collection;

/**
 * The setup a section's roll call needs and does not have (milestone 0.9.0, "Setup gaps say so"), the one place every
 * such gap is worked out, so the roll call page, Home's Needs you list and the docs never re-derive one. Each gap has a
 * stable code the leader passes on to S6 ("Contact S6 with code RC-101"), so S6 knows the fix without a screenshot.
 *
 * **The codes are stable.** A code names one gap for good: it is never renumbered or reused, and a gap that stops
 * existing leaves its number unused. A new gap takes the next free number. `docs/operations.md` lists them for S6
 * ("Roll call setup error codes"); keep the two in step.
 *
 * | Code     | Gap                                                                                   |
 * | -------- | ------------------------------------------------------------------------------------- |
 * | `RC-101` | No game is set on the section or any unit above it ({@see UnitGame}).                 |
 * | `RC-102` | The game it plays is retired: troopers cannot link new IDs for it.                    |
 * | `RC-103` | Its game's telemetry interface is `none`: reading is not set up.                      |
 * | `RC-104` | Its game reads a server, but none is selected and the legacy env server is not its own. |
 * | `RC-105` | Its game has a server to read, but the interface's env keys are not set.              |
 * | `RC-106` | No weekly practice slot ({@see SectionsWithoutSlot}). The section's leader can set it. |
 * | `RC-107` | No roll call template applies, not even the regiment default (`no_active_template`). |
 * | `RC-108` | The section sits under no company (`no_owning_company`), so no template can apply.   |
 *
 * Only a section that needs a roll call is asked about: a line section (not a group such as ELOA or Reservists) with
 * someone serving placed in it, as {@see SectionsWithoutSlot} counts them. A game whose interface is `impossible` is not a
 * gap: its attendance is self-reported by design. The capture gaps (RC-103 to RC-105) are decided on the game the
 * capture reads ({@see PracticeTelemetry::gameOf()}: the section's game, or with none set, the one most of its troopers
 * have linked), exactly as the practice step's telemetry notice decides "not configured", so the two always agree.
 *
 * Setup is about the section now, not about a week: a gap shows on every week of its roll call until it is fixed.
 * Read-only, and a fixed number of queries for many sections, plus one per section with no game set (the linked-identity
 * fallback) and one per section only while no regiment default template exists.
 */
class RollcallSetupGaps
{
    public const NO_GAME = 'RC-101';

    public const RETIRED_GAME = 'RC-102';

    public const READING_NOT_SET_UP = 'RC-103';

    public const NO_SERVER = 'RC-104';

    public const SERVER_KEYS_MISSING = 'RC-105';

    public const NO_PRACTICE_SLOT = 'RC-106';

    public const NO_TEMPLATE = 'RC-107';

    public const NO_COMPANY = 'RC-108';

    /**
     * What a gap stands in for on the roll call page, so the page shows it once: `telemetry` replaces the practice
     * step's "capture is not set up" notice, `slot` is the page's own practice slot notice, `post` is why the forum post
     * area is empty. Null for a gap with nothing to replace.
     */
    private const REPLACES = [
        self::READING_NOT_SET_UP => 'telemetry',
        self::NO_SERVER => 'telemetry',
        self::SERVER_KEYS_MISSING => 'telemetry',
        self::NO_PRACTICE_SLOT => 'slot',
        self::NO_TEMPLATE => 'post',
        self::NO_COMPANY => 'post',
    ];

    public function __construct(
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly GameRepository $games,
        private readonly GameServerRepository $servers,
        private readonly CaptureSources $sources,
        private readonly AutomaticAttendance $automatic,
        private readonly PracticeTelemetry $telemetry,
        private readonly SectionsWithoutSlot $withoutSlot,
        private readonly TemplateVersionRepository $versions,
        private readonly TemplateResolver $templates,
    ) {}

    /**
     * The gaps of one section, in code order; empty when it is fully set up or needs no roll call.
     *
     * @return list<array{code: string, short: string, title: string, message: string, replaces: ?string, fix: array{label: string, href: ?string}}>
     */
    public function forSection(Unit $section): array
    {
        return $this->among([$section->id])[$section->id] ?? [];
    }

    /**
     * The gaps of each section among `$unitIds` that has any, by section id, each list in code order. A unit that is
     * not a line section with someone serving in it is left out.
     *
     * Each gap: `code` (`RC-1xx`), `title` and `message` for the leader (the message ends "contact S6 with code ..."),
     * `short`, a few words for a list that names the section apart (Home's Needs you: "No game set"),
     * `replaces` ({@see REPLACES}) and `fix`, where an S6 member or Admin fixes it: the screen's `label` and its `href`,
     * null for a fix outside the portal. Who may read `fix` is the caller's call: the roll call sends it to Admins only.
     *
     * @param  iterable<int>  $unitIds
     * @return array<int, list<array{code: string, short: string, title: string, message: string, replaces: ?string, fix: array{label: string, href: ?string}}>>
     */
    public function among(iterable $unitIds): array
    {
        $wanted = collect($unitIds)->map(fn ($id) => (int) $id)->flip();

        if ($wanted->isEmpty()) {
            return [];
        }

        $tree = $this->units->tree();
        $counts = $this->troopers->countsBySection();
        $sections = $tree->filter(fn (Unit $unit) => $unit->type === UnitType::Section
            && $unit->isLine()
            && $wanted->has($unit->id)
            && $counts->get($unit->id, 0) > 0);

        if ($sections->isEmpty()) {
            return [];
        }

        $byId = $tree->keyBy('id');
        $played = UnitGame::resolve($tree);
        $games = $this->games->all()->keyBy('id');
        $noSlot = array_flip(array_column($this->withoutSlot->among($sections->pluck('id')), 'id'));
        // Without a regiment default, a company with no template of its own leaves its sections with none: only then is
        // a section's template resolved one by one.
        $hasDefault = $this->versions->regimentDefault(ArtifactType::RollcallBbcode)?->activeVersion !== null;

        $gaps = [];

        foreach ($sections as $section) {
            $found = [];
            $own = $played[$section->id] ?? null;
            $game = $own === null ? $this->telemetry->gameOf($section->id) : $games->get($own->gameId);

            if ($own === null) {
                $found[] = $this->gap(self::NO_GAME, 'No game set', 'This section has no game set', null, $this->orgFix($section));
            } elseif ($game?->isRetired()) {
                $found[] = $this->gap(self::RETIRED_GAME, 'Plays a retired game', 'This section plays a retired game', "{$game->name} is retired, so troopers can't link new IDs for it.", $this->orgFix($section));
            }

            if ($game !== null && ($capture = $this->captureGap($game)) !== null) {
                $found[] = $capture;
            }

            if (isset($noSlot[$section->id])) {
                $found[] = $this->gap(self::NO_PRACTICE_SLOT, 'No practice slot', 'This section has no practice slot set', 'Its SL or ASL can set it on this page. If that is not possible, contact S6 with code '.self::NO_PRACTICE_SLOT.'.', ['label' => 'Roll call, Set the practice slot', 'href' => null]);
            }

            if ($this->companyOf($section, $byId) === null) {
                $found[] = $this->gap(self::NO_COMPANY, 'Not under a company', 'This section is not under a company', 'No roll call template can apply to it, so the portal can\'t write the forum post.', $this->orgFix($section));
            } elseif (! $hasDefault && $this->templates->forUnit($section)->state === TemplateResolution::NoActiveTemplate) {
                $found[] = $this->gap(self::NO_TEMPLATE, 'No roll call template', 'No roll call template applies to this section', 'The portal can\'t write the forum post.', ['label' => 'Administration, Templates', 'href' => '/settings/templates']);
            }

            if ($found !== []) {
                $gaps[$section->id] = $found;
            }
        }

        return $gaps;
    }

    /**
     * Why the game's practice is not read from a server, when that is a gap: decided as {@see PracticeTelemetry::stateFor()}
     * decides "not configured". Null when the game is read, or can never be (`impossible`).
     *
     * @return array{code: string, short: string, title: string, message: string, replaces: ?string, fix: array{label: string, href: ?string}}|null
     */
    private function captureGap(Game $game): ?array
    {
        if ($game->interface === TelemetryInterface::Impossible || $this->automatic->reads($game)) {
            return null;
        }

        $byHand = 'Nothing is read from the game server, so mark attendance by hand.';
        $games = ['label' => 'Administration, Games and servers', 'href' => '/settings/games'];

        if ($game->interface === TelemetryInterface::None) {
            return $this->gap(self::READING_NOT_SET_UP, 'Attendance reading not set up', "Attendance reading is not set up for {$game->name}", $byHand, $games);
        }

        if (! $this->servers->hasSelectedFor($game) && ! $this->sources->readsEnvServer($game)) {
            return $this->gap(self::NO_SERVER, 'No game server selected', "No game server is selected for {$game->name}", $byHand, ['label' => 'Administration, Games and servers, Servers', 'href' => '/settings/games?tab=servers']);
        }

        return $this->gap(self::SERVER_KEYS_MISSING, 'Game server connection not set up', "The {$game->name} server connection is not set up", $byHand, ['label' => "The portal's practice capture env keys (docs/operations.md)", 'href' => null]);
    }

    /**
     * One gap. `$lead` is the sentence before "Contact S6 with code ...", which is added after it; a lead that already
     * names its code (the practice slot's, which the leader can fix first) is the whole message.
     *
     * @param  array{label: string, href: ?string}  $fix
     * @return array{code: string, short: string, title: string, message: string, replaces: ?string, fix: array{label: string, href: ?string}}
     */
    private function gap(string $code, string $short, string $title, ?string $lead, array $fix): array
    {
        return [
            'code' => $code,
            'short' => $short,
            'title' => $title,
            'message' => $lead !== null && str_contains($lead, $code) ? $lead : trim(($lead ?? '')." Contact S6 with code {$code}."),
            'replaces' => self::REPLACES[$code] ?? null,
            'fix' => $fix,
        ];
    }

    /** @return array{label: string, href: string} */
    private function orgFix(Unit $section): array
    {
        return ['label' => 'Administration, Org structure', 'href' => "/settings/org-structure?unit={$section->id}"];
    }

    /**
     * The company the section sits under, read off the tree already loaded, as {@see UnitRepository::owningCompany()}
     * reads it off the stored path; null for none.
     *
     * @param  Collection<int, Unit>  $byId
     */
    private function companyOf(Unit $section, Collection $byId): ?Unit
    {
        for ($unit = $section; $unit !== null; $unit = $unit->parent_id === null ? null : $byId->get($unit->parent_id)) {
            if ($unit->type === UnitType::Company) {
                return $unit;
            }
        }

        return null;
    }
}
