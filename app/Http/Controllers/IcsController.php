<?php

namespace App\Http\Controllers;

use App\Authorization\ScopeResolver;
use App\Commands\Ics\InvalidIcsException;
use App\Commands\Ics\MarkIcsSent;
use App\Commands\Ics\MarkIcsSentHandler;
use App\Commands\Ics\SaveIcsTemplate;
use App\Commands\Ics\SaveIcsTemplateHandler;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\User;
use App\Repositories\IcsRepository;
use App\Repositories\TrooperPlacementRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitDesignationOrder;
use App\Repositories\UnitRepository;
use App\Rollcall\IcsMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The ICS page (B/2-7 feedback, CPT Swanson 29OCT26): a section's leaders see who in their section was sent the ICS,
 * the section's new message to send, and mark each trooper sent. The portal never sends it: "Copy message" and
 * "Open forum PM" hand it to the forum's own new conversation form, and the leader sends it there.
 *
 * One section at a time, picked from the sections in the viewer's scope (AD-8). A section uses its own message, else
 * the nearest unit above it with one, else {@see IcsMessage::STARTER}; the leaders of any unit on that chain that is in
 * their write scope may save one on it. Every write is an audited Command, scope-gated in its handler.
 */
class IcsController extends Controller
{
    /** A trooper who joined the section this many days ago or less is listed as new. */
    public const NEW_DAYS = 30;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly TrooperPlacementRepository $placements,
        private readonly IcsRepository $ics,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tree = $this->units->tree();
        $sections = $this->units->sectionsAmong($this->scope->resolve($user));
        $section = $this->section($request, $user, $sections, $tree);
        $writable = $this->scope->writeScope($user)->flip();

        return Inertia::render('Ics', [
            'sections' => UnitDesignationOrder::sort($sections, $tree)->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'designation' => $unit->callsign ?? $unit->name,
                'name' => $unit->name,
                'platoon' => $unit->parent?->callsign ?? $unit->parent?->name,
            ])->values()->all(),
            'codes' => IcsMessage::CODES,
            'starter' => IcsMessage::STARTER,
            'newDays' => self::NEW_DAYS,
            ...($section === null ? ['section' => null] : $this->sectionProps($user, $section, $writable)),
        ]);
    }

    public function mark(Request $request, int $section, int $trooper, MarkIcsSentHandler $handler): RedirectResponse
    {
        $data = $request->validate(['sent' => ['required', 'boolean']]);

        try {
            $handler->handle($request->user(), new MarkIcsSent($section, $trooper, (bool) $data['sent']));
        } catch (InvalidIcsException $e) {
            throw ValidationException::withMessages(['ics' => $e->getMessage()]);
        }

        return back();
    }

    public function template(Request $request, int $unit, SaveIcsTemplateHandler $handler): RedirectResponse
    {
        // `remove` takes the unit's own message off; otherwise a message is needed.
        $data = $request->validate([
            'remove' => ['sometimes', 'boolean'],
            'body' => ['exclude_if:remove,true', 'required', 'string', 'max:'.(IcsMessage::MAX_LENGTH * 2)],
        ], ['body.required' => 'Write the message first.']);

        try {
            $handler->handle($request->user(), new SaveIcsTemplate($unit, ($data['remove'] ?? false) ? null : $data['body']));
        } catch (InvalidIcsException $e) {
            throw ValidationException::withMessages(['body' => $e->getMessage()]);
        }

        return back();
    }

    /**
     * @param  Collection<int, Unit>  $sections  the sections in the viewer's scope
     * @param  Collection<int, Unit>  $tree
     */
    private function section(Request $request, User $user, Collection $sections, Collection $tree): ?Unit
    {
        if ($request->filled('section')) {
            return $sections->firstWhere('id', (int) $request->query('section')) ?? abort(404);
        }

        // The section the viewer leads, else the one they are in, else the first in designation order.
        $account = $this->scope->landingAccount($user);
        $led = $account === null ? null : $this->scope->ledBy($account);
        $own = $account?->cav_id === null ? null : $this->troopers->byCavId([(int) $account->cav_id])->first()?->primary_section_id;

        return ($led === null ? null : $sections->firstWhere('id', $led->id))
            ?? ($own === null ? null : $sections->firstWhere('id', $own))
            ?? UnitDesignationOrder::sort($sections, $tree)->first();
    }

    /**
     * @param  Collection<int, int>  $writable  the viewer's write scope, flipped
     * @return array<string, mixed>
     */
    private function sectionProps(User $user, Unit $section, Collection $writable): array
    {
        $chain = $this->units->chainOf($section);
        $platoon = $chain->get(1);
        $templates = $this->ics->templatesOn($chain->pluck('id'));
        $used = $chain->map(fn (Unit $unit) => $templates->get($unit->id))->filter()->first();
        $body = $used?->body ?? IcsMessage::STARTER;

        $members = $this->troopers->placedIn($section->id);
        $ids = $members->modelKeys();
        $since = $this->placements->placedSinceIn($section->id, $ids);
        $records = $this->ics->recordsIn($section->id, $ids);
        $sender = $this->sender($user);
        $newFrom = CarbonImmutable::now()->subDays(self::NEW_DAYS);

        $rows = $members->map(function (Trooper $trooper) use ($since, $records, $section, $platoon, $body, $sender, $newFrom) {
            $joined = $since[$trooper->id] ?? null;
            $record = $records->get($trooper->id);

            return [
                'id' => $trooper->id,
                'displayName' => $trooper->display_name,
                'username' => $trooper->username,
                'joinedAt' => $joined?->toIso8601String(),
                'isNew' => $joined !== null && $joined->greaterThanOrEqualTo($newFrom),
                'sent' => $record === null ? null : [
                    'at' => $record->sent_at->toIso8601String(),
                    'by' => $record->sentBy?->username,
                ],
                'message' => IcsMessage::render($body, $trooper, $section, $platoon, $sender),
            ];
        })
            // Who still needs it first: new and not sent, then the rest not sent, then those sent, newest joiner first.
            ->sortBy(fn (array $row) => [$row['sent'] === null ? ($row['isNew'] ? 0 : 1) : 2, -strtotime($row['joinedAt'] ?? '1970-01-01'), mb_strtolower($row['displayName'])])
            ->values();

        return [
            'section' => [
                'id' => $section->id,
                'designation' => $section->callsign ?? $section->name,
                'name' => $section->name,
            ],
            'title' => IcsMessage::title($section),
            'canMark' => $writable->has($section->id),
            'message' => [
                'body' => $body,
                // Where it comes from: the unit that saved it, or null for the portal's starting text.
                'from' => $used === null ? null : [
                    'unitId' => $used->unit_id,
                    'designation' => $used->unit->callsign ?? $used->unit->name,
                    'own' => $used->unit_id === $section->id,
                    'updatedAt' => $used->updated_at?->toIso8601String(),
                    'updatedBy' => $used->updatedBy?->username,
                ],
            ],
            // The units on the chain the viewer may save a message on, the section first: each with its own message, if any.
            'editable' => $chain->filter(fn (Unit $unit) => $writable->has($unit->id))->map(fn (Unit $unit) => [
                'unitId' => $unit->id,
                'designation' => $unit->callsign ?? $unit->name,
                'name' => $unit->name,
                'body' => $templates->get($unit->id)?->body,
            ])->values()->all(),
            'troopers' => $rows->all(),
            'counts' => [
                'total' => $rows->count(),
                'sent' => $rows->whereNotNull('sent')->count(),
                'newWaiting' => $rows->filter(fn (array $row) => $row['sent'] === null && $row['isNew'])->count(),
            ],
        ];
    }

    /** The viewer's own name for `{{sender}}`: their roster name, else their forum username. */
    private function sender(User $user): string
    {
        $cavId = $this->scope->ownCavId($user) ?? ($user->cav_id === null ? null : (int) $user->cav_id);

        return ($cavId === null ? null : $this->troopers->byCavId([$cavId])->first()?->display_name) ?? (string) $user->username;
    }
}
