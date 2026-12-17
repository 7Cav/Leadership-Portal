<?php

namespace App\Http\Controllers;

use App\Authorization\ScopeResolver;
use App\Commands\Ics\DeliverIcsViaBot;
use App\Commands\Ics\InvalidIcsException;
use App\Commands\Ics\JoinIcsConversation;
use App\Commands\Ics\JoinIcsConversationHandler;
use App\Commands\Ics\MarkIcsSent;
use App\Commands\Ics\MarkIcsSentHandler;
use App\Commands\Ics\SendIcsViaBot;
use App\Commands\Ics\SendIcsViaBotHandler;
use App\Commands\Ics\SetIcsAutoAdd;
use App\Commands\Ics\SetIcsAutoAddHandler;
use App\Commands\Ics\SetIcsKind;
use App\Commands\Ics\SetIcsKindHandler;
use App\Commands\Ics\StartIcs;
use App\Commands\Ics\StartIcsHandler;
use App\Commands\Practices\PracticeSchedule;
use App\Commands\Templates\InvalidTemplateException;
use App\Commands\Templates\PickSectionTemplate;
use App\Jobs\SendIcsViaBotJob;
use App\Models\ArtifactType;
use App\Models\IcsBotSend;
use App\Models\Template;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\IcsRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitDesignationOrder;
use App\Repositories\UnitRepository;
use App\Rollcall\ChainOfCommand;
use App\Rollcall\IcsArrivals;
use App\Rollcall\IcsMessage;
use App\Rollcall\ResolvedTemplate;
use App\Rollcall\SectionAirframes;
use App\Rollcall\SectionPatch;
use App\Rollcall\TemplateResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The ICS page (B/2-7 feedback, CPT Swanson 29OCT26): a section's leaders see who in their section was sent the ICS,
 * the message to send each one, and mark each trooper sent. The portal never sends it: "Copy message" and
 * "Open forum PM" hand it to the forum's own new conversation form, and the leader sends it there.
 *
 * The messages are templates in three kinds (06DEC26): for a new trooper, a re-enlistment and an incoming transfer,
 * written under Settings > Templates > ICS and resolved for the section as the roll call's is ({@see TemplateResolver}:
 * the section's pick, else the company default, else the regiment default). Each trooper gets the kind that matches how
 * they arrived ({@see IcsArrivals}). The section's leaders pick a template of each kind here.
 *
 * One section at a time, picked from the sections in the viewer's scope (AD-8). Every write is a Command scope-gated in
 * its handler, audited except the "started" note a leader leaves on copying a message (07DEC26). The page reloads the
 * list every few seconds, so two leaders see each other's notes and marks without a refresh.
 */
class IcsController extends Controller
{
    /** A trooper who joined the section this many days ago or less is listed as new. */
    public const NEW_DAYS = 30;

    /** How long "started by" shows after a leader copied the message or opened the PM, unless it is marked sent first. */
    public const STARTED_MINUTES = 30;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly IcsRepository $ics,
        private readonly TemplateResolver $resolver,
        private readonly IcsArrivals $arrivals,
        private readonly ChainOfCommand $chainOfCommand,
        private readonly SectionPatch $patch,
        private readonly PracticeSchedule $practice,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tree = $this->units->tree();
        $sections = $this->units->sectionsAmong($this->scope->resolve($user));
        $counts = $this->troopers->countsBySection();
        $section = $this->section($request, $user, $sections, $tree, $counts);
        $writable = $this->scope->writeScope($user)->flip();

        // The picker leaves out sections nobody is placed in (live feedback 11DEC26: about half the regiment's sections
        // are empty), except the one shown, and groups the rest by company.
        $byId = $tree->keyBy('id');
        $companyOf = function (Unit $unit) use ($byId): ?Unit {
            for ($at = $byId->get($unit->parent_id); $at !== null; $at = $byId->get($at->parent_id)) {
                if ($at->type === UnitType::Company) {
                    return $at;
                }
            }

            return null;
        };

        return Inertia::render('Ics', [
            'sections' => UnitDesignationOrder::sort($sections, $tree)
                ->filter(fn (Unit $unit) => $counts->get($unit->id, 0) > 0 || $unit->id === $section?->id)
                ->map(function (Unit $unit) use ($companyOf) {
                    $company = $companyOf($unit);

                    return [
                        'id' => $unit->id,
                        'designation' => $unit->callsign ?? $unit->name,
                        'name' => $unit->name,
                        'platoon' => $unit->parent?->callsign ?? $unit->parent?->name,
                        'company' => $company === null ? null : trim(($company->name).' '.($company->callsign ?? '')),
                    ];
                })->values()->all(),
            'newDays' => self::NEW_DAYS,
            'startedMinutes' => self::STARTED_MINUTES,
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

    /**
     * Send troopers their ICS through the portal (Epic 11): `messages` maps trooper id to the text the leader previewed.
     * Queued, one job per trooper; the row shows Sending until it went or failed ({@see SendIcsViaBotHandler}).
     */
    public function bot(Request $request, int $section, SendIcsViaBotHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:50'],
            'messages.*' => ['required', 'string', 'max:10000'],
        ]);

        try {
            $sends = $handler->handle($request->user(), new SendIcsViaBot($section, array_map('strval', $data['messages'])));
        } catch (InvalidIcsException $e) {
            throw ValidationException::withMessages(['ics' => $e->getMessage()]);
        }

        foreach ($sends as $send) {
            SendIcsViaBotJob::dispatch(new DeliverIcsViaBot($send->id));
        }

        return back();
    }

    /** Join the conversation the portal started with a trooper ({@see JoinIcsConversationHandler}). */
    public function join(Request $request, int $section, int $trooper, JoinIcsConversationHandler $handler): RedirectResponse
    {
        try {
            $handler->handle($request->user(), new JoinIcsConversation($section, $trooper));
        } catch (InvalidIcsException $e) {
            throw ValidationException::withMessages(['ics' => $e->getMessage()]);
        }

        return back();
    }

    /** "Auto-add me to new ICS PMs" on a platoon or company ({@see SetIcsAutoAddHandler}). */
    public function autoAdd(Request $request, int $unit, SetIcsAutoAddHandler $handler): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);

        try {
            $handler->handle($request->user(), new SetIcsAutoAdd($unit, (bool) $data['on']));
        } catch (InvalidIcsException $e) {
            throw ValidationException::withMessages(['ics' => $e->getMessage()]);
        }

        return back();
    }

    /**
     * A leader copied a trooper's message or opened the forum PM (07DEC26): noted for the section's other leaders, so no
     * second message goes out. Same rule as marking; not audited.
     */
    public function start(Request $request, int $section, int $trooper, StartIcsHandler $handler): RedirectResponse
    {
        try {
            $handler->handle($request->user(), new StartIcs($section, $trooper));
        } catch (InvalidIcsException $e) {
            throw ValidationException::withMessages(['ics' => $e->getMessage()]);
        }

        return back();
    }

    /**
     * Pick which ICS a trooper gets (07DEC26), or go back to the kind the portal read (`type` null). Same rule as marking;
     * audited ({@see SetIcsKindHandler}).
     */
    public function kind(Request $request, int $section, int $trooper, SetIcsKindHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['present', 'nullable', Rule::in(array_map(fn (ArtifactType $type) => $type->value, ArtifactType::ics()))],
            'from_unit' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $handler->handle($request->user(), new SetIcsKind($section, $trooper, $data['type'] === null ? null : ArtifactType::from($data['type']), $data['from_unit'] ?? null));
        } catch (InvalidIcsException $e) {
            throw ValidationException::withMessages(['ics' => $e->getMessage()]);
        }

        return back();
    }

    /**
     * Pick the section's template of one ICS kind, or clear the pick (`template_id` null) to use the company's. The roll
     * call's own Command ({@see PickSectionTemplate}): the section's write scope, audited.
     */
    public function pick(Request $request, int $section, PickSectionTemplate $command): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_map(fn (ArtifactType $type) => $type->value, ArtifactType::ics()))],
            'template_id' => ['present', 'nullable', 'integer'],
        ]);

        try {
            $command->handle($request->user(), $section, $data['template_id'] === null ? null : (int) $data['template_id'], ArtifactType::from($data['type']));
        } catch (InvalidTemplateException $e) {
            throw ValidationException::withMessages(['template' => $e->getMessage()]);
        }

        return back();
    }

    /**
     * @param  Collection<int, Unit>  $sections  the sections in the viewer's scope
     * @param  Collection<int, Unit>  $tree
     * @param  Collection<int, int>  $counts  troopers placed per unit
     */
    private function section(Request $request, User $user, Collection $sections, Collection $tree, Collection $counts): ?Unit
    {
        if ($request->filled('section')) {
            return $sections->firstWhere('id', (int) $request->query('section')) ?? abort(404);
        }

        // The section the viewer leads, else the one they are in, else the first in designation order that has troopers.
        $account = $this->scope->landingAccount($user);
        $led = $account === null ? null : $this->scope->ledBy($account);
        $own = $account?->cav_id === null ? null : $this->troopers->byCavId([(int) $account->cav_id])->first()?->primary_section_id;

        return ($led === null ? null : $sections->firstWhere('id', $led->id))
            ?? ($own === null ? null : $sections->firstWhere('id', $own))
            ?? UnitDesignationOrder::sort($sections, $tree)->first(fn (Unit $unit) => $counts->get($unit->id, 0) > 0)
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
        $company = $this->units->owningCompany($section);
        $resolved = collect(ArtifactType::ics())->mapWithKeys(fn (ArtifactType $type) => [$type->value => $this->resolver->forUnit($section, $type)]);
        $bodies = $resolved->map(fn (ResolvedTemplate $template, string $type) => $template->version?->body ?? IcsMessage::starter(ArtifactType::from($type)));

        $members = $this->troopers->placedIn($section->id);
        $ids = $members->modelKeys();
        $arrivals = $this->arrivals->in($section->id, $members);
        $records = $this->ics->recordsIn($section->id, $ids);
        $botSends = $this->ics->botSendsIn($section->id, $ids);
        $botOn = IcsBotSend::enabled();
        $starts = $this->ics->startsIn($section->id, $ids, CarbonImmutable::now()->subMinutes(self::STARTED_MINUTES));
        $names = $this->leaderNames($records->pluck('sentBy')->merge($starts->pluck('startedBy'))->filter());
        $sender = $this->sender($user);
        $newFrom = CarbonImmutable::now()->subDays(self::NEW_DAYS);
        // The codes that are the same for every trooper: the practice slot, the chain of command and the patch.
        $slot = $this->practice->slotOf($section->id);
        $sectionValues = IcsMessage::sectionValues(
            $slot === null ? null : [$slot->weekday, $slot->start_minute],
            $this->chainOfCommand->lines($section),
            $this->patch->url($section),
        );

        // The airframe or vehicle picked for each trooper on the roll call (17DEC26), for `{{airframe}}`.
        $airframes = app(SectionAirframes::class)->namesFor($ids);

        $rows = $members->map(function (Trooper $trooper) use ($arrivals, $records, $botSends, $botOn, $starts, $names, $user, $section, $platoon, $bodies, $sender, $newFrom, $sectionValues, $airframes) {
            $arrival = $arrivals[$trooper->id];
            $record = $records->get($trooper->id);
            $start = $record === null ? $starts->get($trooper->id) : null;
            $send = $botSends->get($trooper->id);

            return [
                'id' => $trooper->id,
                'displayName' => $trooper->display_name,
                'username' => $trooper->username,
                // How they arrived: the ICS kind, when, where from (a transfer), and what said so.
                'type' => $arrival['type']->value,
                'joinedAt' => $arrival['at']?->toIso8601String(),
                'from' => $arrival['from'],
                'signal' => $arrival['signal'],
                // What the portal read, shown beside a kind a leader picked so they can go back to it.
                'detected' => $arrival['detected']->value,
                'isNew' => $arrival['at'] !== null && $arrival['at']->greaterThanOrEqualTo($newFrom),
                'sent' => $record === null ? null : [
                    'at' => $record->sent_at->toIso8601String(),
                    'by' => $record->sentBy?->username,
                    'byName' => $names->get($record->sent_by),
                    'via' => $record->sent_via,
                    'conversationUrl' => $record->conversation_id === null ? null : IcsBotSend::conversationUrl($record->conversation_id),
                ],
                // The portal (Epic 11): whether the trooper can be sent one (a forum account), and its send, if any.
                'hasForum' => $trooper->forum_user_id !== null,
                'bot' => ! $botOn || $send === null ? null : [
                    'status' => $send->status,
                    'error' => $send->status === IcsBotSend::FAILED ? $send->error : null,
                    'joined' => $send->isOn($user->forum_user_id),
                ],
                // A leader who copied the message or opened the PM in the last STARTED_MINUTES, while it is not marked.
                'started' => $start === null ? null : [
                    'at' => $start->started_at->toIso8601String(),
                    'byName' => $names->get($start->started_by) ?? $start->startedBy?->username,
                    'byYou' => $start->started_by === $user->id,
                ],
                'message' => IcsMessage::render($bodies[$arrival['type']->value], $trooper, $section, $platoon, $sender, $arrival['from'], $sectionValues, $airframes[$trooper->id] ?? null),
            ];
        })
            // Who still needs it first: new and not sent, then the rest not sent, then those sent, newest arrival first.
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
            // The section's leaders pick a template of each kind; the same rule as marking (its write scope).
            'canPick' => $writable->has($section->id),
            'bot' => $this->botProps($user, $section, $botOn),
            // One per ICS kind, in order: the template the section uses, why, its text, and what it may pick from.
            'messages' => $resolved->map(fn (ResolvedTemplate $template, string $type) => [
                'type' => $type,
                'label' => ArtifactType::from($type)->short(),
                'name' => $template->template?->name,
                'source' => $template->source?->value,
                'version' => $template->version?->version,
                'body' => $bodies[$type],
                'count' => $rows->where('type', $type)->count(),
                'picker' => $this->resolver->pickerFor($section, ArtifactType::from($type)),
                'edit' => $this->editLink($template->template, $company, ArtifactType::from($type)),
            ])->values()->all(),
            // Where the section's own templates are written.
            'sectionTemplates' => route('settings.templates', ['type' => ArtifactType::IcsNewTrooper->value, 'section' => $section->id]),
            'troopers' => $rows->all(),
            'counts' => [
                'total' => $rows->count(),
                'sent' => $rows->whereNotNull('sent')->count(),
                'newWaiting' => $rows->filter(fn (array $row) => $row['sent'] === null && $row['isNew'])->count(),
            ],
        ];
    }

    /**
     * Whether the portal can send here, and the platoon and company above the section the viewer commands, each with their
     * "Auto-add me to new ICS PMs" switch.
     *
     * @return array<string, mixed>
     */
    private function botProps(User $user, Unit $section, bool $on): array
    {
        if (! $on) {
            return ['available' => false, 'autoAdd' => []];
        }

        $above = $this->units->chainOf($section)
            ->filter(fn (Unit $unit) => $unit->type !== UnitType::Section && $this->scope->commandsUnit($user, $unit) && ! $this->scope->isAdmin($user))
            ->values();
        $set = $this->ics->autoAddsOn($above->map(fn (Unit $unit) => $unit->id)->all())->where('user_id', $user->id)->pluck('unit_id')->flip();

        return [
            'available' => true,
            'autoAdd' => $above->map(fn (Unit $unit) => [
                'unitId' => $unit->id,
                'name' => $unit->callsign ?? $unit->name,
                'on' => $set->has($unit->id),
            ])->all(),
        ];
    }

    /** Where the template a section uses is written: under Settings > Templates > ICS, opened on it. */
    private function editLink(?Template $template, ?Unit $company, ArtifactType $type): string
    {
        $owner = match (true) {
            $template?->isSectionTemplate() => ['section' => $template->section_id],
            $template?->company_id !== null => ['company' => $template->company_id],
            default => ['company' => $company?->id],
        };

        return route('settings.templates', array_filter(['type' => $type->value, ...$owner, 'template' => $template?->id]));
    }

    /**
     * Each leader's roster name, such as "SGT Vasquez.R", keyed by user id; their forum username when no roster name.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, string>
     */
    private function leaderNames(Collection $users): Collection
    {
        $users = $users->unique('id');
        $roster = $this->troopers->byCavId($users->pluck('cav_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all())->keyBy('cav_id');

        return $users->mapWithKeys(fn (User $leader) => [$leader->id => $roster->get($leader->cav_id)?->display_name ?? (string) $leader->username]);
    }

    /** The viewer's own name for `{{sender}}`: their roster name, else their forum username. */
    private function sender(User $user): string
    {
        $cavId = $this->scope->ownCavId($user) ?? ($user->cav_id === null ? null : (int) $user->cav_id);

        return ($cavId === null ? null : $this->troopers->byCavId([$cavId])->first()?->display_name) ?? (string) $user->username;
    }
}
