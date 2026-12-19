<?php

namespace App\Http\Controllers;

use App\Authorization\PageAccess;
use App\Authorization\ScopeResolver;
use App\Commands\Practices\PresenceMinimum;
use App\Commands\Units\AccountabilityRules;
use App\Commands\Units\SaveUnitGuidonHandler;
use App\Kpi\Headcount;
use App\Models\Unit;
use App\Models\UnitKind;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitGuidonRepository;
use App\Repositories\UnitPatchRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\SectionAirframes;
use App\Rollcall\SectionFireteams;
use App\Tutorial\TutorialSandbox;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Unit settings (18DEC26): every setting a unit's leadership changes, on one page the sidebar links to, where they used
 * to sit behind the roster's More menu (Admin), at the foot of the Attendance tab and inside roll call step 3. Grouped
 * as Make-ups and attendance (what counts as a make-up or for HQ accountability, the units under it, a battalion's
 * presence minimum), Roll call (the company's fireteam and flight policy, approved airframes or vehicles) and Unit look
 * (guidon, patch).
 *
 * Read-only: each panel saves through the write route it always used, which checks the actor for itself (AD-6). Any
 * unit in the viewer's scope opens (one answer for "no such unit" and "outside your scope", AD-8); the unit picker
 * lists only the units the viewer may change something on, and a panel the viewer may only read says so.
 */
class UnitSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly PageAccess $pages,
        private readonly UnitRepository $units,
        private readonly UnitCommandMappingRepository $commands,
        private readonly UnitGuidonRepository $guidons,
        private readonly UnitPatchRepository $patches,
        private readonly AccountabilityRules $accountability,
        private readonly PresenceMinimum $presenceMinimum,
        private readonly SectionAirframes $airframes,
        private readonly SectionFireteams $fireteams,
        private readonly Headcount $headcount,
        private readonly TutorialSandbox $sandbox,
    ) {}

    public function show(Request $request, ?int $unit = null): Response
    {
        // The route keeps this controller between requests: read the guidons afresh each time.
        $this->guidonsByUnit = null;
        $user = $request->user();
        $scope = $this->scope->resolve($user);
        $tree = $this->units->tree();

        if ($unit !== null) {
            $this->pages->roster($user, $unit, $scope)->orAbort();
        }

        $options = $this->options($user, $this->headcount->withoutEmptyLineUnits($tree), $scope);
        $selected = $unit !== null ? $tree->firstWhere('id', $unit) : $this->defaultUnit($user, $tree, $scope, $options);

        if ($selected === null) {
            return Inertia::render('UnitSettings', ['unit' => null, 'options' => [], 'settings' => null, 'can' => ['editGuidon' => false, 'editPatch' => false]]);
        }

        // Writes never follow a view-as preview (1.13), so a preview shows every panel read only.
        $commands = $this->scope->activeViewAs($user) === null && $this->scope->commandsUnit($user, $selected);
        $accountability = $this->accountability->props($user, $selected);
        $editsAccountability = $accountability !== null && $accountability['canEdit'];

        return Inertia::render('UnitSettings', [
            'unit' => $this->summary($selected),
            'options' => $options,
            'settings' => [
                // What counts as a make-up (a section) or for the HQ staff report (a battalion, company or platoon).
                'accountability' => $accountability,
                // The platoons and sections under a company or platoon that the viewer may change, each the same way.
                'accountabilityUnits' => $editsAccountability
                    ? $this->shownOnly($this->accountability->children($user, $selected), $this->headcount->withoutEmptyLineUnits($tree))
                    : ['platoons' => [], 'sections' => []],
                // A battalion's practice presence minimum (#558); null below a battalion.
                'presenceMinimum' => $this->presenceMinimum->props($user, $selected),
                // A company's fireteam and flight policy, for whoever commands it.
                'fireteamPolicy' => $commands ? $this->fireteamPolicy($selected, $tree) : null,
                // What a company or platoon flies or drives (aviation, armor, combined arms); null elsewhere and for a reader.
                'arms' => $this->sandbox->entered() ? null : $this->airframes->armsProps($selected, $commands),
                // A company's or platoon's approved airframes or vehicles, where it flies or drives; null otherwise.
                'airframes' => $this->sandbox->entered() ? null : $this->airframes->rosterProps($selected, $commands),
                // The unit's patch (#757), its own or the nearest one above it.
                'patch' => $commands && ! $this->sandbox->entered() ? $this->patchProps($selected) : null,
            ],
            'can' => [
                // Make and save the unit's guidon (#446): a company or above the viewer commands.
                'editGuidon' => $commands && in_array($selected->type, SaveUnitGuidonHandler::TYPES, true),
                // Upload or remove the unit's patch: whoever commands it, never in the tutorial.
                'editPatch' => $commands && ! $this->sandbox->entered(),
            ],
        ]);
    }

    /**
     * The units the picker offers, depth-first: for an Admin or Regimental HQ staff every unit in scope; for anyone
     * else the units they command and everything under them, plus the battalion whose HQ staff they are on. Empty line
     * units are left out, as on the roster (#442).
     *
     * @param  Collection<int, Unit>  $tree
     * @param  Collection<int, int>  $scope
     * @return list<array<string, mixed>>
     */
    private function options(User $user, Collection $tree, Collection $scope): array
    {
        $viewing = $this->scope->activeViewAs($user) !== null;

        if (! $viewing && ($this->scope->isAdmin($user) || $this->scope->isRegimentalHqStaff($user))) {
            $roots = $tree->filter(fn (Unit $u) => $scope->contains($u->id) && ! $scope->contains($u->parent_id));
        } else {
            $roots = $viewing ? collect() : $this->scope->commandedBy($user);
            $battalion = $viewing ? null : $this->scope->battalionHqStaffOf($user);
            if ($battalion !== null && ($unit = $tree->firstWhere('id', $battalion)) !== null) {
                $roots = $roots->push($unit);
            }
            // A unit already under another root is listed once, under it.
            $paths = $roots->pluck('path')->all();
            $roots = $roots->unique('id')->reject(fn (Unit $u) => collect($paths)->contains(fn (string $p) => $p !== $u->path && str_starts_with((string) $u->path, $p)));
        }

        $children = $tree->groupBy('parent_id');
        $kept = $tree->pluck('id')->flip();
        $walk = function (Unit $u) use (&$walk, $children): array {
            return [$u, ...$children->get($u->id, collect())->sortBy('id')->flatMap(fn (Unit $c) => $walk($c))->all()];
        };

        return $roots->sortBy('id')
            ->filter(fn (Unit $root) => $kept->has($root->id))
            ->flatMap(fn (Unit $root) => $walk($tree->firstWhere('id', $root->id)))
            ->filter(fn (Unit $u) => $scope->contains($u->id))
            ->unique('id')
            ->map(fn (Unit $u) => [...$this->summary($u), 'depth' => substr_count((string) $u->path, '/') - 1])
            ->values()
            ->all();
    }

    /**
     * The unit the page opens on without one in the URL: the one the viewer's billet commands, else the first the
     * picker offers, else the top of their scope.
     *
     * @param  Collection<int, Unit>  $tree
     * @param  Collection<int, int>  $scope
     * @param  list<array<string, mixed>>  $options
     */
    private function defaultUnit(User $user, Collection $tree, Collection $scope, array $options): ?Unit
    {
        $account = $this->scope->landingAccount($user);
        $commanded = $account === null ? null : $this->commands->commandedUnitFor($account);

        if ($commanded !== null && $scope->contains($commanded->id)) {
            return $tree->firstWhere('id', $commanded->id) ?? $commanded;
        }

        if ($options !== []) {
            return $tree->firstWhere('id', $options[0]['id']);
        }

        return $tree->filter(fn (Unit $u) => $scope->contains($u->id))
            ->sortBy(fn (Unit $u) => [substr_count((string) $u->path, '/'), $u->id])
            ->first();
    }

    /**
     * A company's fireteam and flight policy, as the roll call's Fireteams panel shows it, with a section under the
     * company to send changes through (the policy write takes a section and finds its company). Null for any other
     * unit, and for a company with no section.
     *
     * @param  Collection<int, Unit>  $tree
     * @return array<string, mixed>|null
     */
    private function fireteamPolicy(Unit $unit, Collection $tree): ?array
    {
        if ($unit->type !== UnitType::Company) {
            return null;
        }

        $section = $tree
            ->filter(fn (Unit $u) => $u->type === UnitType::Section && str_starts_with((string) $u->path, (string) $unit->path))
            ->sortBy('id')
            ->first(fn (Unit $u) => $this->fireteams->companyOf($u)?->id === $unit->id);

        if ($section === null) {
            return null;
        }

        $company = $this->fireteams->options($section, false, true)['company'];

        return $company === null ? null : [...$company, 'sectionId' => $section->id];
    }

    /**
     * @param  array{platoons: list<array<string, mixed>>, sections: list<array<string, mixed>>}  $children
     * @param  Collection<int, Unit>  $shown
     * @return array{platoons: list<array<string, mixed>>, sections: list<array<string, mixed>>}
     */
    private function shownOnly(array $children, Collection $shown): array
    {
        $ids = $shown->pluck('id')->flip();

        return array_map(
            fn (array $units) => array_values(array_filter($units, fn (array $unit) => $ids->has($unit['unitId']))),
            $children,
        );
    }

    /**
     * The patch the unit shows (#757), its own or the nearest one above it.
     *
     * @return array<string, mixed>
     */
    private function patchProps(Unit $unit): array
    {
        $patch = $this->patches->nearest($this->units->chainOf($unit));

        return [
            // The address the forum and the wiki use, the same whether the patch is the unit's own or inherited.
            'address' => route('unit.patch', ['unit' => $unit->id]),
            'current' => $patch === null ? null : [
                // The hash shows a new patch at once, past the hour a cache may keep the old one.
                'url' => route('unit.patch', ['unit' => $unit->id]).'?v='.substr($patch->sha256, 0, 12),
                'own' => $patch->unit_id === $unit->id,
                'from' => $patch->unit?->callsign ?? $patch->unit?->name ?? '',
                'source' => $patch->source,
                'updatedAt' => $patch->updated_at?->toIso8601String(),
                'updatedBy' => $patch->updatedBy?->username,
            ],
        ];
    }

    /** @var Collection<int, mixed>|null */
    private ?Collection $guidonsByUnit = null;

    /**
     * @return array<string, mixed>
     */
    private function summary(Unit $u): array
    {
        $this->guidonsByUnit ??= $this->guidons->all();

        return [
            'id' => $u->id,
            'type' => $u->type->value,
            'kind' => ($u->kind ?? UnitKind::Line)->value,
            'name' => $u->name,
            'callsign' => $u->callsign,
            'label' => $u->label,
            'guidon' => $this->guidonsByUnit->get($u->id)?->design(),
        ];
    }
}
