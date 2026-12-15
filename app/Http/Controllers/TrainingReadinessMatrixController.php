<?php

namespace App\Http\Controllers;

use App\Authorization\PageAccess;
use App\Authorization\ScopeResolver;
use App\Kpi\Headcount;
use App\Milpac\ReadinessMatrix;
use App\Models\Unit;
use App\Repositories\UnitRepository;
use App\Support\Time\WeekLabel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The training-readiness matrix for one unit (Story 6.9): who holds which course across it. It orchestrates only;
 * what the page shows comes from {@see ReadinessMatrix}.
 *
 * Which units a viewer may open is decided here by the single ScopeResolver (AD-8, AD-6): a unit outside the
 * viewer's effective scope is a 403 whatever link led there, and a view-as preview narrows it as it would for that
 * leader (AD-9). A unit id that does not exist gets the same 403, as on the report and rollcall screens, so the
 * answer never tells an out-of-scope unit from a missing one. The milpac's quick-action link to a trooper's
 * platoon is only a convenience; this gate is the boundary.
 */
class TrainingReadinessMatrixController extends Controller
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly ReadinessMatrix $matrix,
        private readonly UnitRepository $units,
        private readonly PageAccess $pages,
        private readonly Headcount $headcount,
    ) {}

    public function show(Request $request, int $unit): Response
    {
        $user = $request->user();
        $found = $this->pages->readiness($user, $unit)->orAbort();
        $scope = $this->scope->resolve($user);

        return Inertia::render('TrainingReadinessMatrix', [
            ...$this->matrix->for($found),
            // The unit picker (10.11): the units in the viewer's scope with somebody in or under them, as the roster's
            // picker lists them, in tree order. Each opens through the same gate as this one.
            'unitOptions' => $this->headcount->withoutEmptyLineUnits($this->units->tree())
                ->filter(fn (Unit $u) => $scope->contains($u->id))
                ->sortBy('path', SORT_NATURAL)
                ->map(fn (Unit $u) => ['id' => $u->id, 'name' => $u->name, 'callsign' => $u->callsign, 'depth' => substr_count($u->path, '/') - 1])
                ->values()
                ->all(),
        ]);
    }

    /** A course status as the matrix's legend names it, so the file reads as the page does. */
    private const STATUS_LABELS = [
        'qualified' => 'Qualified',
        'in_progress' => 'In progress',
        'required' => 'Required, not held',
        'none' => 'Not held',
    ];

    /**
     * The matrix as a CSV (`/readiness/{unit}/export`), under the same gate: one row per trooper with their section,
     * rank and billet, then one column per course (by its code) holding their status on it.
     */
    public function export(Request $request, int $unit): StreamedResponse
    {
        $found = $this->pages->readiness($request->user(), $unit)->orAbort();
        $matrix = $this->matrix->for($found);
        $sections = collect($matrix['sections'])->keyBy('id');

        return CsvDownload::make(
            CsvDownload::filename('readiness', $found->callsign ?? $found->name, WeekLabel::date(CarbonImmutable::now())),
            ['Section', 'Rank', 'Name', 'Billet', 'Role', ...array_column($matrix['courses'], 'code')],
            array_map(fn (array $t) => [
                ($section = $sections->get($t['sectionId'])) === null ? null : ($section['callsign'] ?? $section['name']),
                $t['rankShort'],
                $t['displayName'],
                $t['billet'],
                $t['role'],
                ...array_map(fn (array $course) => self::STATUS_LABELS[$status = $t['statuses'][$course['id']] ?? 'none'] ?? Str::ucfirst(str_replace('_', ' ', $status)), $matrix['courses']),
            ], $matrix['troopers']),
        );
    }
}
