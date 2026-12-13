<?php

namespace App\Http\Controllers;

use App\Authorization\RoadmapAccess;
use App\Commands\Roadmap\RoadmapBoard;
use App\Models\RoadmapEpic;
use App\Models\RoadmapItem;
use App\Models\RoadmapStatus;
use App\Models\User;
use App\Repositories\RoadmapRepository;
use App\Tutorial\TutorialSandbox;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * The roadmap board at /roadmap, for Admins, the roadmap editors and S6 HQ ({@see RoadmapAccess}); everyone else gets a
 * 403. A column of Topics (work not planned in a month yet), then one column per month. S6 HQ adds topics; the editors
 * drag them into months, set their status, and group them in epics that start in a month. Nobody writes it in the tutorial, whose practice copy would lose
 * every change on exit. Every write is audited (AD-16) and on the audited-writes throttle.
 */
class RoadmapController extends Controller
{
    /** Months shown after the current one, even when nothing is scheduled there yet. */
    private const MONTHS_AHEAD = 5;

    /** The most month columns the board shows. */
    private const MAX_MONTHS = 36;

    public function __construct(
        private readonly RoadmapRepository $roadmap,
        private readonly RoadmapAccess $access,
        private readonly TutorialSandbox $sandbox,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->access->mayView($user), 403, 'Only Admins, the roadmap editors and S6 HQ may open the roadmap.');
        $items = $this->roadmap->items();
        $epics = $this->roadmap->epics();
        $manager = $this->mayManage($user);
        $canAdd = $this->access->mayAdd($user) && ! $this->sandbox->entered();

        return Inertia::render('Roadmap', [
            // The month columns, `YYYY-MM`, oldest first: from the earliest month anything is scheduled or starts in (or
            // this month) to the latest (or five months on).
            'months' => $this->months($items, $epics),
            'currentMonth' => CarbonImmutable::now('UTC')->format('Y-m'),
            'items' => $items->map(fn (RoadmapItem $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'details' => $item->details,
                'month' => $item->month,
                'status' => $item->status->value,
                'epicId' => $item->epic_id,
                'issueNumber' => $item->issue_number,
                'author' => $item->author?->username,
                'mine' => $item->created_by === $user->id,
                'canChange' => $canAdd && $this->access->mayChange($user, $item),
            ])->values()->all(),
            'epics' => $epics->map(fn (RoadmapEpic $epic) => [
                'id' => $epic->id,
                'title' => $epic->title,
                'details' => $epic->details,
                'startsMonth' => $epic->starts_month,
                'issueNumber' => $epic->issue_number,
            ])->values()->all(),
            'statuses' => array_map(fn (RoadmapStatus $status) => ['value' => $status->value, 'label' => $status->label()], RoadmapStatus::cases()),
            'issueUrl' => RoadmapItem::ISSUE_URL,
            'canAdd' => $canAdd,
            'canManage' => $manager,
        ]);
    }

    public function store(Request $request, RoadmapBoard $board): RedirectResponse
    {
        $this->refuseInTutorial();
        $data = $request->validate([...$this->topicRules(), 'month' => ['nullable', 'string']]);

        $this->attempt(fn () => $board->addTopic(
            $request->user(),
            $data['title'],
            $data['details'] ?? null,
            $data['epic_id'] ?? null,
            $data['issue_number'] ?? null,
            $data['month'] ?? null,
            isset($data['status']) ? RoadmapStatus::from($data['status']) : null,
        ), 'title');

        return redirect()->route('roadmap.index');
    }

    public function update(Request $request, int $item, RoadmapBoard $board): RedirectResponse
    {
        $this->refuseInTutorial();
        $item = $this->roadmap->findItem($item) ?? abort(404);
        $data = $request->validate($this->topicRules());

        $this->attempt(fn () => $board->updateTopic(
            $request->user(),
            $item,
            $data['title'],
            $data['details'] ?? null,
            $data['epic_id'] ?? null,
            $data['issue_number'] ?? null,
            isset($data['status']) ? RoadmapStatus::from($data['status']) : null,
        ), 'title');

        return redirect()->route('roadmap.index');
    }

    public function move(Request $request, int $item, RoadmapBoard $board): RedirectResponse
    {
        $this->refuseInTutorial();
        $item = $this->roadmap->findItem($item) ?? abort(404);
        $data = $request->validate([
            'month' => ['nullable', 'string'],
            'index' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);

        $this->attempt(fn () => $board->moveTopic($request->user(), $item, $data['month'] ?? null, (int) $data['index']), 'month');

        return redirect()->route('roadmap.index');
    }

    public function destroy(Request $request, int $item, RoadmapBoard $board): RedirectResponse
    {
        $this->refuseInTutorial();
        $item = $this->roadmap->findItem($item) ?? abort(404);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $board->deleteTopic($request->user(), $item, $data['reason'] ?? null);

        return redirect()->route('roadmap.index');
    }

    public function storeEpic(Request $request, RoadmapBoard $board): RedirectResponse
    {
        $this->refuseInTutorial();
        $data = $request->validate($this->epicRules());

        $this->attempt(fn () => $board->addEpic($request->user(), $data['title'], $data['details'] ?? null, $data['starts_month'] ?? null, $data['issue_number'] ?? null), 'title');

        return redirect()->route('roadmap.index');
    }

    public function updateEpic(Request $request, int $epic, RoadmapBoard $board): RedirectResponse
    {
        $this->refuseInTutorial();
        $epic = $this->roadmap->findEpic($epic) ?? abort(404);
        $data = $request->validate($this->epicRules());

        $this->attempt(fn () => $board->updateEpic($request->user(), $epic, $data['title'], $data['details'] ?? null, $data['starts_month'] ?? null, $data['issue_number'] ?? null), 'title');

        return redirect()->route('roadmap.index');
    }

    public function destroyEpic(Request $request, int $epic, RoadmapBoard $board): RedirectResponse
    {
        $this->refuseInTutorial();
        $epic = $this->roadmap->findEpic($epic) ?? abort(404);

        $board->deleteEpic($request->user(), $epic);

        return redirect()->route('roadmap.index');
    }

    private function mayManage(User $user): bool
    {
        return $this->access->mayManage($user) && ! $this->sandbox->entered();
    }

    private function refuseInTutorial(): void
    {
        if ($this->sandbox->entered()) {
            abort(403, 'The roadmap cannot be changed in the tutorial. Exit the tutorial first.');
        }
    }

    /** Run a write, turning a refused value into a validation error on `$field`. */
    private function attempt(callable $write, string $field): void
    {
        try {
            $write();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    /** @return array<string, list<mixed>> */
    private function topicRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.RoadmapItem::MAX_TITLE_LENGTH],
            'details' => ['nullable', 'string', 'max:'.RoadmapItem::MAX_DETAILS_LENGTH],
            'epic_id' => ['nullable', 'integer'],
            'issue_number' => ['nullable', 'integer', 'min:1', 'max:999999'],
            'status' => ['nullable', Rule::enum(RoadmapStatus::class)],
        ];
    }

    /** @return array<string, list<mixed>> */
    private function epicRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.RoadmapItem::MAX_TITLE_LENGTH],
            'details' => ['nullable', 'string', 'max:'.RoadmapItem::MAX_DETAILS_LENGTH],
            'starts_month' => ['nullable', 'string'],
            'issue_number' => ['nullable', 'integer', 'min:1', 'max:999999'],
        ];
    }

    /**
     * @param  Collection<int, RoadmapItem>  $items
     * @param  Collection<int, RoadmapEpic>  $epics
     * @return list<string>
     */
    private function months(Collection $items, Collection $epics): array
    {
        $now = CarbonImmutable::now('UTC')->startOfMonth();
        $used = $items->pluck('month')->merge($epics->pluck('starts_month'))->filter()->sort()->values();

        $first = $used->isEmpty() ? $now : CarbonImmutable::createFromFormat('!Y-m', $used->first(), 'UTC')->min($now);
        $last = $used->isEmpty() ? $now : CarbonImmutable::createFromFormat('!Y-m', $used->last(), 'UTC');
        $last = $last->max($now->addMonths(self::MONTHS_AHEAD));

        $months = [];
        for ($month = $first; $month <= $last && count($months) < self::MAX_MONTHS; $month = $month->addMonth()) {
            $months[] = $month->format('Y-m');
        }

        return $months;
    }
}
