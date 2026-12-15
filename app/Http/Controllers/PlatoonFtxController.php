<?php

namespace App\Http\Controllers;

use App\Authorization\ScopeResolver;
use App\Commands\PlatoonFtxes\DeletePlatoonFtxHandler;
use App\Commands\PlatoonFtxes\InvalidPlatoonFtxException;
use App\Commands\PlatoonFtxes\PlatoonFtxRules;
use App\Commands\PlatoonFtxes\SavePlatoonFtx;
use App\Commands\PlatoonFtxes\SavePlatoonFtxHandler;
use App\Models\EventCapture;
use App\Models\PlatoonFtx;
use App\Models\Unit;
use App\Models\User;
use App\Repositories\EventCaptureRepository;
use App\Repositories\GameRepository;
use App\Repositories\PlatoonFtxRepository;
use App\Repositories\UnitRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Platoon FTXs (13DEC26), scheduled from a platoon's training plan page by whoever commands the platoon: its PL or PSG,
 * the company or battalion above it, or an Admin. A platoon FTX is posted in the platoon's forum and never on the 7Cav
 * calendar, so this is how the portal learns of it, reads its game servers, and lets it stand in for the section
 * practices the PL or PSG ticks. The page's props come from {@see props()}; the writes go through the audited Commands,
 * which check authority again.
 */
class PlatoonFtxController extends Controller
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly PlatoonFtxRepository $ftxes,
        private readonly PlatoonFtxRules $rules,
        private readonly EventCaptureRepository $captures,
        private readonly GameRepository $games,
    ) {}

    public function store(Request $request, SavePlatoonFtxHandler $handler, int $unit): RedirectResponse
    {
        $platoon = $this->platoonInScope($request, $unit);
        $ftx = $this->asFormErrors(fn () => $handler->handle($request->user(), $this->command($request, $platoon, null)));

        return $this->back($platoon, $ftx);
    }

    public function update(Request $request, SavePlatoonFtxHandler $handler, int $unit, int $ftx): RedirectResponse
    {
        $platoon = $this->platoonInScope($request, $unit);
        $saved = $this->asFormErrors(fn () => $handler->handle($request->user(), $this->command($request, $platoon, $ftx)));

        return $this->back($platoon, $saved);
    }

    public function destroy(Request $request, DeletePlatoonFtxHandler $handler, int $unit, int $ftx): RedirectResponse
    {
        $platoon = $this->platoonInScope($request, $unit);
        $month = $this->ftxes->find($ftx)?->starts_at->utc()->format('Y-m');
        $this->asFormErrors(fn () => $handler->handle($request->user(), $platoon->id, $ftx));

        return redirect()->route('training-plans.show', array_filter(['unit' => $platoon->id, 'month' => $month]));
    }

    /**
     * The training plan page's FTX props for a platoon and the Cav weeks of a month: `ftxes`, the FTXs starting in those
     * weeks with where their read stands and their sections' ticks; `ftxWeeks`, each week's sections for a new FTX;
     * `ftxGame`, the game it would be read for; and `canScheduleFtx`.
     *
     * @param  list<CarbonImmutable>  $weeks
     * @return array<string, mixed>
     */
    public function props(User $viewer, Unit $platoon, array $weeks, bool $previewing): array
    {
        $first = $weeks[0];
        $end = end($weeks)->addWeek();
        $ftxes = $this->ftxes->forPlatoon($platoon->id, $first, $end);
        $reads = $this->captures->forFtxes($ftxes->pluck('id')->map(fn ($id) => (int) $id)->all())->groupBy('platoon_ftx_id');
        $played = $this->units->gameOf($platoon->id);
        $game = $played === null ? null : $this->games->find($played->gameId);

        return [
            'ftxes' => $ftxes->map(fn (PlatoonFtx $ftx) => [
                'id' => $ftx->id,
                'title' => $ftx->title,
                'start' => $ftx->starts_at->utc()->toIso8601ZuluString(),
                'end' => $ftx->ends_at->utc()->toIso8601ZuluString(),
                'week' => WeekOf::start($ftx->starts_at)->toDateString(),
                'threadUrl' => $ftx->thread_url,
                'scheduledBy' => $ftx->createdBy?->username,
                'read' => $this->readState($reads->get($ftx->id)),
                'sections' => $this->rules->sectionChoices($platoon, WeekOf::start($ftx->starts_at), $ftx),
            ])->values()->all(),
            'ftxWeeks' => collect($weeks)->mapWithKeys(fn (CarbonImmutable $week) => [
                $week->toDateString() => $this->rules->sectionChoices($platoon, $week, null),
            ])->all(),
            'ftxGame' => $game?->name,
            'canScheduleFtx' => ! $previewing && $this->rules->mayWrite($viewer, $platoon),
        ];
    }

    /**
     * Where the FTX's read of the game servers stands: `scheduled` (not read yet), `read` with how many linked troopers
     * were seen, or `failed` (the next run tries again).
     *
     * @param  Collection<int, EventCapture>|null  $reads
     * @return array{state: string, seen: ?int}
     */
    private function readState($reads): array
    {
        $captured = $reads?->firstWhere('status', EventCapture::CAPTURED);

        return match (true) {
            $captured !== null => ['state' => 'read', 'seen' => (int) $captured->sightings_count],
            $reads !== null && $reads->isNotEmpty() => ['state' => 'failed', 'seen' => null],
            default => ['state' => 'scheduled', 'seen' => null],
        };
    }

    private function command(Request $request, Unit $platoon, ?int $ftxId): SavePlatoonFtx
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'thread_url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'replaces' => ['present', 'array', 'max:20'],
            'replaces.*' => ['integer'],
        ], [
            'title.required' => 'Give the FTX a name.',
            'title.max' => 'Keep the name to :max characters.',
            'thread_url.url' => 'The forum thread link has to be a web address.',
        ]);

        return new SavePlatoonFtx(
            platoonId: $platoon->id,
            ftxId: $ftxId,
            title: $data['title'],
            startsAt: CarbonImmutable::parse($data['starts_at'])->utc(),
            endsAt: CarbonImmutable::parse($data['ends_at'])->utc(),
            threadUrl: $data['thread_url'] ?? null,
            replacesSectionIds: array_map('intval', $data['replaces']),
        );
    }

    /**
     * A Command's refusal the leader can act on is a form error; an authority refusal stays a 403.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function asFormErrors(callable $write): mixed
    {
        try {
            return $write();
        } catch (InvalidPlatoonFtxException $e) {
            throw ValidationException::withMessages(['ftx' => $e->getMessage()]);
        }
    }

    private function back(Unit $platoon, PlatoonFtx $ftx): RedirectResponse
    {
        return redirect()->route('training-plans.show', ['unit' => $platoon->id, 'month' => $ftx->starts_at->utc()->format('Y-m')]);
    }

    private function platoonInScope(Request $request, int $unitId): Unit
    {
        $unit = $this->scope->resolve($request->user())->contains($unitId) ? $this->units->find($unitId) : null;

        abort_if($unit === null, 403, 'That unit is outside your scope.');

        return $unit;
    }
}
