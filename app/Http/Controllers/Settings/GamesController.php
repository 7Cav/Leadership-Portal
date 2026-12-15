<?php

namespace App\Http\Controllers\Settings;

use App\Authorization\PageAccess;
use App\Authorization\ScopeResolver;
use App\Commands\Capture\CaptureSources;
use App\Commands\GameIdentities\GameRetiredException;
use App\Commands\Games\AddGame;
use App\Commands\Games\ApplySharedAccountLinks;
use App\Commands\Games\DeleteGame;
use App\Commands\Games\InvalidGameException;
use App\Commands\Games\RetireGame;
use App\Commands\Games\SetGameEventCalendars;
use App\Commands\Games\SetGameEventTags;
use App\Commands\Games\UpdateGame;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GameIdentityText;
use App\Models\IdKindFormat;
use App\Models\SharedAccount;
use App\Models\SyncRun;
use App\Models\TelemetryInterface;
use App\Models\TrooperGameIdentity;
use App\Models\UnitType;
use App\Repositories\GameInUseException;
use App\Repositories\GameRepository;
use App\Repositories\SyncRunRepository;
use App\Repositories\TelemetryConnectionRepository;
use App\Repositories\TrooperGameIdentityRepository;
use App\Repositories\UnitGame;
use App\Repositories\UnitRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The games the regiment plays (#388): an Admin adds a game, renames it, sets the kinds of player id it asks for, picks
 * which built-in telemetry interface reads its attendance (AD-3: the interfaces stay code), and retires or deletes
 * it. Reads `GameRepository` directly; every write is an audited Command (AD-16). Viewing is open to anyone signed
 * in, matching the other Settings screens; every write is Admin-only, checked here against the real Admin rule (`ScopeResolver::isAdmin()`)
 * flag (AD-6) before anything else, so a non-Admin gets a 403 whether or not the game exists.
 *
 * Each game also has the calendar title tags that mark its events on the 7Cav calendar (#751), set with the rest of
 * the game in the same form and saved as their own audited action ({@see SetGameEventTags}) when they change.
 *
 * An Admin also sees the identities saved before the rules of #450 that break them (an ID without its kind's shape,
 * hidden characters, a name that mixes alphabets), to fix on Game identities. Listing them changes nothing.
 */
class GamesController extends Controller
{
    public function __construct(
        private readonly GameRepository $games,
        private readonly ScopeResolver $scope,
        private readonly PageAccess $pages,
    ) {}

    public function index(
        Request $request,
        ScopeResolver $scope,
        TrooperGameIdentityRepository $identities,
        UnitRepository $units,
        ServersController $servers,
        CaptureSources $sources,
        TelemetryConnectionRepository $connections,
        SyncRunRepository $syncRuns,
    ): Response {
        // Open to everyone signed in (PageAccess::openSetting); the page shows a non-Admin only what is theirs.
        $this->pages->openSetting($request->user())->orAbort();
        $inUse = array_flip($this->games->inUseIds());
        $isAdmin = $scope->actsAsAdmin($request->user());
        $all = $isAdmin ? $identities->all() : null;
        // The regiment-wide counts are for an Admin deciding what a game change touches: nobody else is sent them.
        $identityCounts = $isAdmin ? $identities->countsByGame() : null;
        $sectionCounts = $isAdmin ? $this->sectionsByGame($units) : null;
        // Admin only: the forum calendars the last calendar sync could not read, id => why (SyncCalendarHandler).
        $unreadCalendars = $isAdmin ? ($syncRuns->latestCursor(SyncRun::SOURCE_CALENDAR)['unread_calendars'] ?? []) : [];

        // Games and servers (Story 10.19): the games, and for an Admin the Servers tab and how each game's reading
        // stands. The servers stay Admin-only, as on their own page before: nobody else is sent any of it.
        return Inertia::render('Settings/GamesAndServers', [
            'tab' => $isAdmin && $request->query('tab') === 'servers' ? 'servers' : 'games',
            'telemetry' => $isAdmin ? $servers->telemetry($request, $sources, $connections) : null,
            'games' => $this->games->all()->map(fn (Game $game) => [
                'id' => $game->id,
                // Admin only: how many identities are linked for it and how many active sections play it, own or inherited.
                'identities' => $identityCounts === null ? null : ($identityCounts[$game->id] ?? 0),
                'sections' => $sectionCounts === null ? null : ($sectionCounts[$game->id] ?? 0),
                'slug' => $game->slug,
                'name' => $game->name,
                'abbreviation' => $game->abbreviation,
                'idKinds' => $game->id_kinds,
                // The kinds whose IDs are checked for a shape (#450); the others take any value.
                'checkedKinds' => array_values(array_filter($game->id_kinds, fn (string $kind) => IdKindFormat::for($kind) !== null)),
                'interface' => $game->interface->value,
                // The text in a calendar event's title that marks it as this game's, for the roll call's events (#751).
                'eventTags' => $game->eventTags(),
                // The forum calendars its operations, classes and FTXs are filed in, by kind: what ties an event to it.
                'eventCalendars' => $game->eventCalendars(),
                // Admin only: those of them the last calendar sync could not read, each with why, so its events there
                // are not being kept up to date.
                'unreadCalendars' => array_values(array_map(
                    fn (int $id) => ['id' => $id, 'reason' => (string) $unreadCalendars[$id]],
                    array_filter($game->eventCalendarIds(), fn (int $id) => isset($unreadCalendars[$id])),
                )),
                'retired' => $game->isRetired(),
                // A game in use can be retired, not deleted: the page offers only what the server would accept.
                'inUse' => isset($inUse[$game->id]),
                // The shared accounts it asks for (Steam, Epic) and, for an Admin, how many troopers the backfill would
                // link (#174). Offered, never run on its own.
                'accounts' => array_values(array_unique(array_filter(array_map(fn (string $kind) => SharedAccount::of($kind)?->label(), $game->id_kinds)))),
                'pendingAccountLinks' => $all === null ? 0 : ApplySharedAccountLinks::pending($game, $all)->count(),
            ])->values()->all(),
            'interfaces' => array_map(fn (TelemetryInterface $interface) => [
                'value' => $interface->value,
                'label' => $interface->label(),
            ], TelemetryInterface::cases()),
            // Follows a view-as preview (Story 1.13), like the other Settings screens; the write gates read the real flag.
            'isAdmin' => $isAdmin,
            // Admin only: the identities to check, with what is wrong with each. Nobody else is sent any.
            'identitiesToCheck' => $all !== null ? $all
                ->map(fn (TrooperGameIdentity $identity) => ['identity' => $identity, 'problems' => $identity->problems()])
                ->filter(fn (array $row) => $row['problems'] !== [])
                ->map(fn (array $row) => [
                    'id' => $row['identity']->id,
                    'trooper' => $row['identity']->trooper?->display_name,
                    'game' => $row['identity']->game->name,
                    'idKind' => $row['identity']->id_kind,
                    // Hidden characters written out, so the Admin sees what is stored.
                    'platformId' => GameIdentityText::reveal($row['identity']->platform_id),
                    'problems' => $row['problems'],
                ])->values()->all() : [],
        ]);
    }

    /**
     * How many active sections play each game, by game id: a section's own game, else the one it inherits.
     *
     * @return array<int, int>
     */
    private function sectionsByGame(UnitRepository $units): array
    {
        $tree = $units->tree()->keyBy('id');

        return collect(UnitGame::resolve($tree))
            ->filter(fn (UnitGame $game) => $tree->get($game->unitId)?->type === UnitType::Section)
            ->countBy(fn (UnitGame $game) => $game->gameId)
            ->all();
    }

    public function store(Request $request, AddGame $command, SetGameEventTags $setTags, SetGameEventCalendars $setCalendars): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->validate($this->rules());

        try {
            $game = $command->handle($request->user(), $data['name'], $data['id_kinds'], TelemetryInterface::from($data['interface']), $data['abbreviation'] ?? null);
        } catch (InvalidGameException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        $this->saveEventTags($request, $data, $game, $setTags);
        $this->saveEventCalendars($request, $data, $game, $setCalendars);

        return redirect()->route('settings.games');
    }

    public function update(Request $request, int $game, UpdateGame $command, SetGameEventTags $setTags, SetGameEventCalendars $setCalendars): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $game = $this->games->find($game) ?? abort(404);

        $data = $request->validate($this->rules($game));

        try {
            $game = $command->handle($request->user(), $game, $data['name'], $data['id_kinds'], TelemetryInterface::from($data['interface']), $data['abbreviation'] ?? null);
        } catch (InvalidGameException $e) {
            throw ValidationException::withMessages(['id_kinds' => $e->getMessage()]);
        }

        $this->saveEventTags($request, $data, $game, $setTags);
        $this->saveEventCalendars($request, $data, $game, $setCalendars);

        return redirect()->route('settings.games');
    }

    /**
     * The calendar title tags, when the form sent them (#751). A blank row of the form arrives as null and is dropped,
     * like a blank tag.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveEventTags(Request $request, array $data, Game $game, SetGameEventTags $setTags): void
    {
        if (! array_key_exists('event_tags', $data)) {
            return;
        }

        $setTags->handle($request->user(), $game, array_values(array_filter($data['event_tags'] ?? [], 'is_string')));
    }

    /**
     * The forum calendars, by kind, when the form sent them. A blank row arrives as null and is dropped.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveEventCalendars(Request $request, array $data, Game $game, SetGameEventCalendars $setCalendars): void
    {
        if (! array_key_exists('event_calendars', $data)) {
            return;
        }

        $setCalendars->handle($request->user(), $game, is_array($data['event_calendars']) ? $data['event_calendars'] : []);
    }

    public function retire(Request $request, int $game, RetireGame $command): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $command->handle($request->user(), $this->games->find($game) ?? abort(404), true);

        return redirect()->route('settings.games');
    }

    public function reinstate(Request $request, int $game, RetireGame $command): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $command->handle($request->user(), $this->games->find($game) ?? abort(404), false);

        return redirect()->route('settings.games');
    }

    /** Link the Steam or Epic accounts troopers have on other games to this one (#174), when an Admin asks. */
    public function applyAccountLinks(Request $request, int $game, ApplySharedAccountLinks $command): RedirectResponse
    {
        $this->authorizeAdmin($request);

        try {
            $command->handle($request->user(), $this->games->find($game) ?? abort(404));
        } catch (GameRetiredException $e) {
            throw ValidationException::withMessages(['game' => $e->getMessage()]);
        }

        return redirect()->route('settings.games');
    }

    public function destroy(Request $request, int $game, DeleteGame $command): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $game = $this->games->find($game) ?? abort(404);

        try {
            $command->handle($request->user(), $game);
        } catch (GameInUseException $e) {
            throw ValidationException::withMessages(['game' => $e->getMessage()]);
        }

        return redirect()->route('settings.games');
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $this->scope->isAdmin($request->user())) {
            abort(403, 'Only an Admin may manage games.');
        }
    }

    /**
     * Two games may not share a name, or the identity screen's game picker could not tell them apart.
     *
     * @return array<string, list<mixed>>
     */
    private function rules(?Game $game = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('games', 'name')->ignore($game?->id)],
            // The short code on a battalion's game chip. Left blank, a new game gets one made from its name and an
            // existing game keeps its own. Two games may not share one.
            'abbreviation' => ['nullable', 'string', 'regex:'.Game::ABBREVIATION_PATTERN, Rule::unique('games', 'abbreviation')->ignore($game?->id)],
            // The kinds of player ID the game asks for ("Steam ID", "Epic ID"), the first being the default (#428).
            'id_kinds' => ['required', 'array', 'min:1', 'max:8'],
            'id_kinds.*' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'interface' => ['required', Rule::enum(TelemetryInterface::class)],
            // The text in a 7Cav calendar event's title that marks it as this game's (#751). Optional: a request without
            // it leaves the tags as they are.
            'event_tags' => ['sometimes', 'nullable', 'array', 'max:'.Game::MAX_EVENT_TAGS],
            'event_tags.*' => ['nullable', 'string', 'max:'.Game::MAX_EVENT_TAG_LENGTH],
            // The forum calendars its operations, classes and FTXs are filed in, each as its link or id. Optional: a
            // request without them leaves them as they are.
            'event_calendars' => ['sometimes', 'nullable', 'array:'.implode(',', Game::EVENT_KINDS)],
            ...collect(Game::EVENT_KINDS)->mapWithKeys(fn (string $kind) => [
                "event_calendars.$kind" => ['nullable', 'array', 'max:'.Game::MAX_EVENT_CALENDARS],
                "event_calendars.$kind.*" => ['nullable', 'string', 'max:200', 'regex:'.SetGameEventCalendars::PATTERN],
            ])->all(),
        ];
    }
}
