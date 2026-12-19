<?php

namespace App\Commands\Units;

use App\Authorization\ScopeResolver;
use App\Models\MakeupKind;
use App\Models\Unit;
use App\Models\UnitAccountabilitySetting;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitAccountabilitySettingRepository;
use App\Repositories\UnitGame;
use App\Repositories\UnitRepository;
use Illuminate\Support\Collection;

/**
 * What counts for accountability on a unit, set per unit in two tiers. An Admin or Regimental HQ staff ticks a
 * battalion's options on the org structure page: what counts for its battalion HQ staff report, and the most any unit
 * under it may use. Its HQ staff (and Admins and Regimental HQ staff) tick each company, platoon and section under it on
 * its roster page, inside that set: on a company or platoon what counts for its HQ staff report, on a section what
 * counts as a makeup for its troopers. Each unit is set on its own; one with nothing set takes the default for its
 * echelon ({@see defaultFor()}, today's rules), and every unit under a battalion is cut down to the battalion's set.
 * With nothing set, nothing changes. Read-only; the write is {@see SetAccountabilityOptions}, which asks
 * {@see mayChange()}.
 *
 * Where each option is read: the staff report offers SP (either SP option), FTX, operation, class and event, and its
 * section picker follows the SP options and "another game". A section's makeups (another section's practice) follow
 * the SP options and "another game". Every option may be ticked: one with no automatic effect (the server hour on the
 * staff report) is stored and shown like the others. On a section every option is a kind of make-up (#661): a make-up
 * marked by hand names what it stands for and is refused when its option is not ticked ({@see makeupRefusal()}); an
 * operation can also be given automatically from the game servers (#891).
 */
class AccountabilityRules
{
    public const SP_OWN_UNIT = 'sp_own_unit';

    public const SP_BATTALION = 'sp_battalion';

    public const FTX = 'ftx';

    public const OPERATION = 'operation';

    public const CLASS_TYPE = 'class';

    public const EVENT = 'event';

    public const SERVER_HOUR = 'server_hour';

    public const SP_OTHER_GAME = 'sp_other_game';

    /** Every option, in the order the tick list shows them, with its label. */
    public const OPTIONS = UnitAccountabilitySetting::OPTION_LABELS;

    public function __construct(
        private readonly UnitRepository $units,
        private readonly UnitAccountabilitySettingRepository $settings,
        private readonly TrooperRepository $troopers,
        private readonly ScopeResolver $scope,
    ) {}

    /** Whether a unit of this echelon has options at all: a battalion, company, platoon or section. */
    public static function configurable(Unit $unit): bool
    {
        return in_array($unit->type, [UnitType::Battalion, UnitType::Company, UnitType::Platoon, UnitType::Section], true);
    }

    /**
     * Today's rules, per echelon: a battalion HQ counts a section practice in the battalion, an operation, a class or
     * another event; a company or platoon HQ a section practice in its own unit or an FTX; a section takes a makeup at
     * any other section's practice, an operation or an S7 class.
     *
     * @return list<string>
     */
    public static function defaultFor(UnitType $type): array
    {
        return match ($type) {
            UnitType::Battalion => [self::SP_OWN_UNIT, self::SP_BATTALION, self::OPERATION, self::CLASS_TYPE, self::EVENT],
            UnitType::Company, UnitType::Platoon => [self::SP_OWN_UNIT, self::FTX],
            // Operations and S7 classes count as a section's make-up from 0.10.0 (#661, #891); a battalion may untick them.
            default => [self::SP_OWN_UNIT, self::SP_BATTALION, self::OPERATION, self::CLASS_TYPE, self::SP_OTHER_GAME],
        };
    }

    /**
     * The options in effect on `$unit`, where they come from (`own` or `default`; `from` is always null), and the
     * most it may use (`allowed`: its battalion's own set, else every option; a battalion may use every option).
     * `$tree` and `$own` save the reads when the caller has them.
     *
     * @param  array<int, list<string>>|null  $own
     * @return array{options: list<string>, source: string, from: ?Unit, allowed: list<string>}
     */
    public function effective(Unit $unit, ?Collection $tree = null, ?array $own = null): array
    {
        $byId = ($tree ?? $this->units->tree())->keyBy('id');
        $own ??= $this->settings->all();
        $battalion = self::battalionOf($unit, $byId);
        $allowed = $unit->type === UnitType::Battalion || $battalion === null || ! isset($own[$battalion->id])
            ? array_keys(self::OPTIONS) : self::ordered($own[$battalion->id]);

        if ($unit->type === UnitType::Battalion) {
            return isset($own[$unit->id])
                ? ['options' => self::ordered($own[$unit->id]), 'source' => 'own', 'from' => null, 'allowed' => $allowed]
                : ['options' => self::defaultFor($unit->type), 'source' => 'default', 'from' => null, 'allowed' => $allowed];
        }

        // Each unit under a battalion is set on its own; one with nothing set takes its echelon's default. Either way it
        // is cut to the battalion's set.
        $source = isset($own[$unit->id]) ? 'own' : 'default';
        $options = array_values(array_intersect(self::ordered($own[$unit->id] ?? self::defaultFor($unit->type)), $allowed));

        return ['options' => $options, 'source' => $source, 'from' => null, 'allowed' => $allowed];
    }

    /**
     * Whether a trooper of section `$ownSectionId` takes a makeup for attending `$hostSectionId`'s practice. A section
     * on the default with nothing set on its battalion takes every makeup, as before. Otherwise the host must be in
     * the section's own company ("in own unit") or elsewhere in its battalion, each as ticked, and play the same game
     * unless "another game" is ticked. A host outside the battalion never counts then.
     */
    public function makeupCounts(int $ownSectionId, int $hostSectionId): bool
    {
        $own = $this->settings->all();

        if ($own === []) {
            return true;
        }

        $tree = $this->units->tree();
        $byId = $tree->keyBy('id');
        $section = $byId->get($ownSectionId);
        $host = $byId->get($hostSectionId);

        if ($section === null || $host === null) {
            return true;
        }

        $rules = $this->effective($section, $tree, $own);
        $battalion = self::battalionOf($section, $byId);

        if ($rules['source'] === 'default' && ($battalion === null || ! isset($own[$battalion->id]))) {
            return true;
        }

        $company = $section;
        for ($guard = 0; $company !== null && $company->type !== UnitType::Company && $guard < 10; $guard++) {
            $company = $company->parent_id === null ? null : $byId->get($company->parent_id);
        }

        return self::sectionCounts($rules['options'], $company ?? $section, $battalion, $host, UnitGame::resolve($tree));
    }

    /**
     * Why a make-up of `$kind` does not count for a trooper of section `$ownSectionId` (#661), or null when it does: the
     * one check a make-up marked by hand goes through, whatever it stands for. Another section's practice
     * (`$hostSectionId`) is checked as {@see makeupCounts()} checks an automatic one, and never the trooper's own
     * section; any other kind needs its option ticked. With nothing set anywhere, or a section on the default under a
     * battalion with nothing set, every kind counts, as before.
     */
    public function makeupRefusal(int $ownSectionId, MakeupKind $kind, ?int $hostSectionId = null): ?string
    {
        $tree = $this->units->tree();
        $byId = $tree->keyBy('id');
        $section = $byId->get($ownSectionId);
        $name = $section === null ? 'This section' : ($section->callsign ?? $section->name);

        if ($kind === MakeupKind::Practice) {
            $host = $hostSectionId === null ? null : $byId->get($hostSectionId);

            if ($host === null || $host->type !== UnitType::Section) {
                return 'That practice is not a section practice the portal knows. Pick it again.';
            }

            if ($host->id === $ownSectionId) {
                return "A practice at {$name} itself is attendance, not a make-up.";
            }

            return $this->makeupCounts($ownSectionId, $host->id)
                ? null
                : "{$name}'s accountability options don't count a practice at ".($host->callsign ?? $host->name).' as a make-up.';
        }

        $options = $this->makeupOptions($ownSectionId);

        return $options === null || in_array($kind->value, $options, true)
            ? null
            : "{$name}'s accountability options don't count {$kind->plural()} as make-ups.";
    }

    /**
     * The sections whose practice counts as a make-up for a trooper of section `$sectionId`, in tree order: every other
     * section where {@see makeupCounts()} says yes, in the section's own game unless its own options tick "another game".
     * Read once, for the roll call's make-up picker (#661).
     *
     * @return Collection<int, Unit>
     */
    public function makeupHosts(int $sectionId): Collection
    {
        $tree = $this->units->tree();
        $byId = $tree->keyBy('id');
        $section = $byId->get($sectionId);
        $games = UnitGame::resolve($tree);
        $options = $this->makeupOptions($sectionId);
        // The picker keeps to the trooper's own AO (18DEC26): a section of another game is listed only when the
        // section's own options tick "another game", not when it comes from the default or with nothing set. A section
        // with no game anywhere above it plays nothing, so it holds no practice to make up at and is never listed.
        $otherGames = $options !== null && isset($this->settings->all()[$sectionId]) && in_array(self::SP_OTHER_GAME, $options, true);
        $ownGame = $section === null ? null : ($games[$section->id] ?? null)?->gameId;
        $sections = $tree->filter(function (Unit $unit) use ($sectionId, $games, $ownGame, $otherGames) {
            if ($unit->type !== UnitType::Section || $unit->id === $sectionId) {
                return false;
            }
            $hostGame = ($games[$unit->id] ?? null)?->gameId;

            return $hostGame !== null && ($otherGames || $ownGame === null || $hostGame === $ownGame);
        })->values();

        if ($section === null || $options === null) {
            return $sections;
        }

        $battalion = self::battalionOf($section, $byId);
        $company = $section;
        for ($guard = 0; $company !== null && $company->type !== UnitType::Company && $guard < 10; $guard++) {
            $company = $company->parent_id === null ? null : $byId->get($company->parent_id);
        }

        return $sections->filter(fn (Unit $host) => self::sectionCounts($options, $company ?? $section, $battalion, $host, $games))->values();
    }

    /**
     * The options a section's make-ups follow, or null when every make-up counts (nothing set anywhere, or the section
     * on the default under a battalion with nothing set), as {@see makeupCounts()} reads them.
     *
     * @return list<string>|null
     */
    public function makeupOptions(int $sectionId): ?array
    {
        $own = $this->settings->all();

        if ($own === []) {
            return null;
        }

        $tree = $this->units->tree();
        $section = $tree->keyBy('id')->get($sectionId);

        if ($section === null) {
            return null;
        }

        $rules = $this->effective($section, $tree, $own);
        $battalion = self::battalionOf($section, $tree->keyBy('id'));

        return $rules['source'] === 'default' && ($battalion === null || ! isset($own[$battalion->id])) ? null : $rules['options'];
    }

    /**
     * Whether a practice of `$host` counts under `$options` for someone whose own unit is `$own`: inside `$own` with
     * "in own unit", inside `$battalion` but not `$own` with "elsewhere in the battalion", and in the same game as
     * `$own` unless "another game" is ticked (a unit with no game on its chain matches any).
     *
     * @param  list<string>  $options
     * @param  array<int, UnitGame>  $games
     */
    public static function sectionCounts(array $options, Unit $own, ?Unit $battalion, Unit $host, array $games): bool
    {
        $inOwn = str_starts_with((string) $host->path, (string) $own->path);
        $inBattalion = $battalion !== null && str_starts_with((string) $host->path, (string) $battalion->path);
        $place = ($inOwn && in_array(self::SP_OWN_UNIT, $options, true))
            || (! $inOwn && $inBattalion && in_array(self::SP_BATTALION, $options, true));
        $ownGame = ($games[$own->id] ?? null)?->gameId;
        $hostGame = ($games[$host->id] ?? null)?->gameId;

        return $place && ($ownGame === null || $hostGame === null || $ownGame === $hostGame || in_array(self::SP_OTHER_GAME, $options, true));
    }

    /**
     * What `$hq`'s staff report offers under its options: the accountability `types` (`sp` with either SP option, then
     * `ftx`, `operation`, `class`, `event` as ticked; the staff report's own values), whether the section picker
     * takes sections in the HQ's own unit (`own`), elsewhere in its battalion (`battalion`) and in another game
     * (`otherGames`), and `counts`, which says whether a section may be picked.
     *
     * @return array{types: list<string>, own: bool, battalion: bool, otherGames: bool, counts: \Closure(Unit): bool}
     */
    public function staff(Unit $hq): array
    {
        $tree = $this->units->tree();
        $options = $this->effective($hq, $tree)['options'];
        $battalion = self::battalionOf($hq, $tree->keyBy('id'));
        $games = UnitGame::resolve($tree);
        $has = fn (string $option) => in_array($option, $options, true);
        $types = array_values(array_filter([
            $has(self::SP_OWN_UNIT) || $has(self::SP_BATTALION) ? 'sp' : null,
            $has(self::FTX) ? 'ftx' : null,
            $has(self::OPERATION) ? 'operation' : null,
            $has(self::CLASS_TYPE) ? 'class' : null,
            $has(self::EVENT) ? 'event' : null,
        ]));

        return [
            'types' => $types,
            'own' => $has(self::SP_OWN_UNIT),
            // A battalion HQ's own unit is the battalion: "elsewhere" adds nothing there.
            'battalion' => $has(self::SP_BATTALION) && $hq->type !== UnitType::Battalion,
            'otherGames' => $has(self::SP_OTHER_GAME),
            'counts' => fn (Unit $section) => self::sectionCounts($options, $hq, $battalion, $section, $games),
        ];
    }

    /**
     * Whether `$user` may change `$unit`'s options: an Admin or Regimental HQ staff on any battalion and any company,
     * platoon or section under one; that battalion's HQ staff (a serving trooper placed on the battalion node itself,
     * the user's own milpac or the one they act as) on the units under it. A view-as preview never changes anything.
     */
    public function mayChange(User $user, Unit $unit, ?Collection $tree = null): bool
    {
        if (! self::configurable($unit) || $this->scope->activeViewAs($user) !== null) {
            return false;
        }

        $battalion = $unit->type === UnitType::Battalion ? $unit : self::battalionOf($unit, ($tree ?? $this->units->tree())->keyBy('id'));

        if ($battalion === null) {
            return false;
        }

        if ($this->scope->isAdmin($user) || $this->scope->isRegimentalHqStaff($user)) {
            return true;
        }

        if ($unit->type === UnitType::Battalion) {
            return false;
        }

        $trooper = $user->cav_id === null ? null : $this->troopers->byCavId([(int) $user->cav_id])->first();

        return $trooper !== null && $trooper->status->isServing() && $trooper->primary_section_id === $battalion->id;
    }

    /**
     * The `accountability` prop: the options in effect and where they come from, the tick list (the options the unit
     * may use), and whether the viewer may change it. On the roster a
     * battalion's set is read only: it is changed on the org structure page ({@see battalions()}). Null for a unit
     * that has none.
     *
     * @return array{unitId: int, label: string, kind: string, options: list<string>, source: string, from: ?string, choices: list<array{key: string, label: string}>, canEdit: bool}|null
     */
    public function props(User $user, Unit $unit, bool $onRoster = true, ?Collection $tree = null, ?array $own = null, ?bool $mayChange = null): ?array
    {
        if (! self::configurable($unit)) {
            return null;
        }

        $rules = $this->effective($unit, $tree, $own);

        return [
            'unitId' => $unit->id,
            'label' => $unit->callsign ?? $unit->name,
            'type' => $unit->type->value,
            'kind' => $unit->type === UnitType::Section ? 'makeup' : 'staff',
            'options' => $rules['options'],
            'source' => $rules['source'],
            'from' => null,
            'choices' => array_map(fn (string $key) => ['key' => $key, 'label' => self::OPTIONS[$key]], $rules['allowed']),
            'canEdit' => ! ($onRoster && $unit->type === UnitType::Battalion) && ($mayChange ?? $this->mayChange($user, $unit, $tree)),
        ];
    }

    /**
     * On a company's or platoon's roster Admin tab, the platoons and sections under it that `$user` may change, each as
     * its `accountability` prop, in tree order: `platoons` (on a company) and `sections`. Empty lists for any other
     * unit. The tree and the stored options are read once; the right is asked once per battalion.
     *
     * @return array{platoons: list<array<string, mixed>>, sections: list<array<string, mixed>>}
     */
    public function children(User $user, Unit $unit): array
    {
        $out = ['platoons' => [], 'sections' => []];

        if (! in_array($unit->type, [UnitType::Company, UnitType::Platoon], true)) {
            return $out;
        }

        $tree = $this->units->tree();
        $own = $this->settings->all();
        $byId = $tree->keyBy('id');
        $rights = [];

        foreach ($tree as $child) {
            if ($child->id === $unit->id || ! str_starts_with((string) $child->path, (string) $unit->path)
                || ! in_array($child->type, [UnitType::Platoon, UnitType::Section], true)) {
                continue;
            }

            $battalionId = self::battalionOf($child, $byId)?->id ?? 0;
            $rights[$battalionId] ??= $this->mayChange($user, $child, $tree);

            if ($rights[$battalionId]) {
                $out[$child->type === UnitType::Platoon ? 'platoons' : 'sections'][] = $this->props($user, $child, true, $tree, $own, true);
            }
        }

        return $out;
    }

    /**
     * Every battalion's `accountability` prop for the org structure page, where Admins and Regimental HQ staff set
     * them, in tree order. Each also carries `units`: what its companies, platoons and sections use now, read only
     * there; they are changed on each unit's roster Admin tab.
     *
     * @return list<array<string, mixed>>
     */
    public function battalions(User $user): array
    {
        $tree = $this->units->tree();
        $own = $this->settings->all();

        return $tree
            ->filter(fn (Unit $unit) => $unit->type === UnitType::Battalion)
            ->map(fn (Unit $unit) => [...$this->props($user, $unit, onRoster: false), 'units' => $this->under($unit, $tree, $own)])
            ->values()
            ->all();
    }

    /**
     * The companies, platoons and sections under `$battalion`, in tree order, each with the options in effect and
     * whether they are its own or the default.
     *
     * @param  array<int, list<string>>  $own
     * @return list<array{id: int, label: string, type: string, options: list<string>, source: string}>
     */
    private function under(Unit $battalion, Collection $tree, array $own): array
    {
        $types = [UnitType::Company, UnitType::Platoon, UnitType::Section];

        return $tree
            ->filter(fn (Unit $unit) => in_array($unit->type, $types, true)
                && str_starts_with((string) $unit->path, (string) $battalion->path) && $unit->id !== $battalion->id)
            ->map(function (Unit $unit) use ($tree, $own) {
                $rules = $this->effective($unit, $tree, $own);

                return ['id' => $unit->id, 'label' => $unit->callsign ?? $unit->name, 'type' => $unit->type->value, 'options' => $rules['options'], 'source' => $rules['source']];
            })
            ->values()
            ->all();
    }

    /** The battalion `$unit` sits in (itself when it is one), walking up `$byId`; null for one under none. */
    public static function battalionOf(Unit $unit, Collection $byId): ?Unit
    {
        for ($at = $unit, $guard = 0; $at !== null && $guard < 10; $guard++) {
            if ($at->type === UnitType::Battalion) {
                return $at;
            }
            $at = $at->parent_id === null ? null : $byId->get($at->parent_id);
        }

        return null;
    }

    /**
     * Known options only, each once, in tick-list order.
     *
     * @param  list<string>  $options
     * @return list<string>
     */
    public static function ordered(array $options): array
    {
        return array_values(array_filter(array_keys(self::OPTIONS), fn (string $key) => in_array($key, $options, true)));
    }
}
