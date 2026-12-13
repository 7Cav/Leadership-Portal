<?php

namespace App\Commands\GameIdentities\AutoLink;

use App\Authorization\ScopeResolver;
use App\Commands\Attendance\MarkAttendanceHandler;
use App\Commands\Capture\CaptureServer;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\CaptureSourceUnavailable;
use App\Commands\GameIdentities\GameIdentityForbiddenException;
use App\Commands\GameIdentities\GameRetiredException;
use App\Commands\GameIdentities\InvalidGameIdentityException;
use App\Commands\GameIdentities\SetTrooperGameIdentity;
use App\Commands\GameIdentities\SetTrooperGameIdentityHandler;
use App\Commands\GameIdentities\UnknownIdKindException;
use App\Commands\GameIdentities\UnmatchedPlayerResolutionException;
use App\Commands\Practices\PresenceMinimum;
use App\Models\Game;
use App\Models\IdentitySource;
use App\Models\PracticeCapturePlayer;
use App\Models\SectionPractice;
use App\Models\SyncRun;
use App\Models\Trooper;
use App\Models\User;
use App\Notifications\IdentitiesAutoLinked;
use App\Repositories\GameIdentityLinkException;
use App\Repositories\GameIdentityRejectionRepository;
use App\Repositories\GamePlayerDismissalRepository;
use App\Repositories\GameRepository;
use App\Repositories\PracticeCapturePlayerRepository;
use App\Repositories\SyncRunRepository;
use App\Repositories\TrooperGameIdentityRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Links each trooper with no identity on a game to their in-game ID when their recent sessions on the game's training
 * servers name them beyond doubt (#1002, the amended AD-19). The rules of "beyond doubt" are {@see IdentityMatcher}'s;
 * this reads the sessions, writes the links, and tells the leaders.
 *
 * **Sessions**, per game that reads attendance from a server and is not retired:
 * 1. The practices captured since {@see self::CAPTURED_WEEKS} weeks ago, every section's (a trooper may be cadre at
 *    another), each one session: the players a capture saw and credited to nobody.
 * 2. For the troopers those captures never named, or named with only a service number (a capture taken before
 *    BattleMetrics' player lookup) or in too few practices, the game's training servers ({@see CaptureSources::for()},
 *    never a public one) read live over the last {@see self::LIVE_DAYS} days, each day of each server one session. Nightwatch keeps its
 *    matches for 48 hours, so it is read over its last two 23-hour spans. A span none of a server's sources answers is
 *    named in the result, with why and how many of the server's spans were lost, and the run goes on with what the
 *    other spans and servers answered (the issue's "still links what the other sources prove"): the matcher's rules
 *    still hold over what was read, but an ID seen only in a lost span cannot raise a doubt.
 *
 * **Links** go through the one identity writer ({@see SetTrooperGameIdentityHandler}) as `auto`, recorded as System for
 * the nightly run and as the person who started it otherwise, and only ever onto a trooper with no identity on the game:
 * the write names the ID itself as the one it may replace, so one made meanwhile is refused, never overwritten. A new
 * link pre-marks the trooper present ({@see MarkAttendanceHandler::preMark()}) at the captured practices of their own
 * section that saw the ID for at least the presence minimum ({@see PresenceMinimum}, or seen at all where the source
 * gives no minutes), in weeks from the floor on; a sent or confirmed week, and a manual or leave mark, are kept. The
 * stored capture does not say whether it read the slot's hour or the whole week, so the minimum is always asked: a
 * system write marks no one the capture itself might not have.
 *
 * **Who:** the serving troopers placed in the starter's write scope (AD-8), or everyone for the nightly run. A practice
 * roster trooper ({@see Trooper::PRACTICE_CAV_IDS}) is never linked. Whether a name fits two troopers is judged against
 * every serving trooper, whatever the scope.
 *
 * The captured practices are read first and win: an ID they linked is taken for the live read, so a trooper the live
 * read gives the same ID is left as "another trooper has it". Each section's leader (the holder of its commanding
 * billet, unless they started the run and so see its result) is told in the bell who was linked, once per game as its links are written, so a run that
 * fails later still tells them about the links already made. A dry run reads the same and writes nothing: no link, no
 * mark, no bell, no `sync_runs` row. A run is otherwise one `sync_runs` row under {@see SyncRun::SOURCE_GAME_IDENTITIES}.
 */
class LinkMissingIdentitiesHandler
{
    public const CAPTURED_WEEKS = 26;

    public const LIVE_DAYS = 45;

    /** Lost spans in a row after which a server is not read further this run: it is down, and each try waits a timeout. */
    public const MAX_LOST_IN_A_ROW = 3;

    /**
     * How long the live reads of one run may take, in seconds, so the run ends inside its job's timeout
     * (900 s, `App\Jobs\LinkMissingIdentitiesJob`) with room to write its links: spans not read by then are lost.
     */
    public const READ_BUDGET_SECONDS = 600;

    /** When this run's live reads started, the start of {@see self::READ_BUDGET_SECONDS}. */
    private ?CarbonImmutable $readsStarted = null;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly TrooperGameIdentityRepository $identities,
        private readonly GameRepository $games,
        private readonly GamePlayerDismissalRepository $dismissals,
        private readonly GameIdentityRejectionRepository $rejections,
        private readonly PracticeCapturePlayerRepository $captured,
        private readonly CaptureSources $sources,
        private readonly IdentityMatcher $matcher,
        private readonly SetTrooperGameIdentityHandler $writer,
        private readonly MarkAttendanceHandler $attendance,
        private readonly SyncRunRepository $syncRuns,
        private readonly UnitCommandMappingRepository $commands,
        private readonly UserRepository $users,
        private readonly PresenceMinimum $minimum,
    ) {}

    /**
     * @param  User|null  $startedBy  the leader or Admin who started it, null for the nightly run
     *
     * @throws Throwable the failure that stopped the run, after it has been recorded
     */
    public function handle(?User $startedBy = null, bool $dryRun = false): AutoLinkResult
    {
        // A run killed by its timeout leaves its row open; close it before starting another, as every sync does.
        if (! $dryRun) {
            $this->syncRuns->failOrphaned(SyncRun::SOURCE_GAME_IDENTITIES);
        }

        $run = $dryRun ? null : $this->syncRuns->open(SyncRun::SOURCE_GAME_IDENTITIES, $startedBy?->id ?? 'system');

        try {
            $result = $this->link($startedBy, $dryRun);
        } catch (Throwable $e) {
            if ($run !== null) {
                $this->syncRuns->fail($run, $e->getMessage());
            }

            throw $e;
        }

        if ($run !== null) {
            $this->syncRuns->complete(
                $run,
                inserted: count($result->linked),
                updated: 0,
                inactivated: 0,
                errored: count($result->failures),
                error: $result->failures === [] ? null : 'Could not read: '.implode('; ', $result->failures),
                needsReview: count($result->doubtful),
            );
        }

        return $result;
    }

    /**
     * The queued job's entry: `'system'` for the nightly run, else the id of the person
     * who started it from Game identities, whose result is kept for them ({@see AutoLinkStatus}). A person who no longer
     * exists starts nothing.
     *
     * @throws Throwable the failure that stopped the run, after it has been recorded
     */
    public function handleStartedBy(int|string $triggeredBy): ?AutoLinkResult
    {
        if (! is_int($triggeredBy)) {
            return $this->handle();
        }

        $user = $this->users->find($triggeredBy);

        if ($user === null) {
            AutoLinkStatus::failed($triggeredBy);

            return null;
        }

        try {
            $result = $this->handle($user);
        } catch (Throwable $e) {
            AutoLinkStatus::failed($user->id);

            throw $e;
        }

        AutoLinkStatus::finished($user->id, $result);

        return $result;
    }

    private function link(?User $startedBy, bool $dryRun): AutoLinkResult
    {
        $this->readsStarted = null;
        $allUnits = $this->units->tree()->modelKeys();
        $serving = $this->troopers->placedInAny($allUnits)->keyBy('id');
        $inScope = $startedBy === null ? $serving : $this->troopers->placedInAny($this->scope->writeScope($startedBy)->all())->keyBy('id');
        $candidates = $inScope->filter(fn (Trooper $t) => filled($t->username) && ! self::isPracticeTrooper($t));
        $usernames = $serving->filter(fn (Trooper $t) => filled($t->username))->map(fn (Trooper $t) => (string) $t->username)->all();
        $held = $this->identities->forTroopers($candidates->keys()->all())->groupBy('trooper_id');

        $linked = [];
        $doubtful = [];
        $failures = [];

        foreach ($this->games->all() as $game) {
            if ($game->isRetired() || ! ($game->interface?->reads() ?? false)) {
                continue;
            }

            $unlinked = $candidates
                ->reject(fn (Trooper $t) => ($held->get($t->id) ?? collect())->contains('game_id', $game->id))
                ->map(fn (Trooper $t) => (string) $t->username)
                ->all();

            if ($unlinked === []) {
                continue;
            }

            $rejected = $this->rejections->pairsFor($game);
            $rows = $this->captured->unmatchedSince($game, CarbonImmutable::now()->subWeeks(self::CAPTURED_WEEKS));
            $captured = $this->decide($game, $unlinked, $usernames, $this->capturedSightings($rows), $rejected, []);

            // The troopers the captures did not settle: those they never named, and those they only proved too little
            // about (a service number, or too few practices), which the servers' own days may prove. A doubt the
            // captures did raise (two IDs under one name, a name that fits another trooper) stands.
            $settled = array_diff_key($captured->doubtful, array_flip($captured->unproven));
            $remaining = array_diff_key($unlinked, $captured->links, $settled);
            $live = $remaining === [] ? new MatchOutcome([], []) : $this->decide(
                $game, $remaining, $usernames, $this->liveSightings($game, $failures), $rejected,
                array_column($captured->links, 'platformId'),
            );

            $links = $captured->links + $live->links;
            $notify = [];
            $reasons = array_diff_key(array_replace($captured->doubtful, $live->doubtful), $links);

            foreach ($links as $trooperId => $link) {
                $trooper = $serving->get($trooperId);

                if (! $dryRun) {
                    $refused = $this->write($startedBy, $game, $trooperId, $link['platformId']);

                    if ($refused !== null) {
                        $reasons[$trooperId] = $refused;

                        continue;
                    }

                    $this->preMark($startedBy, $trooper, $link['platformId'], $rows);
                    $notify[(int) $trooper->primary_section_id][] = "{$trooper->display_name} on {$game->name}: {$link['platformId']}";
                }

                $linked[] = ['trooperId' => $trooperId, 'trooper' => $trooper->display_name, 'game' => $game->name, 'platformId' => $link['platformId'], 'sessions' => $link['sessions']];
            }

            $this->notify($startedBy, $notify);

            foreach ($reasons as $trooperId => $reason) {
                $doubtful[] = ['trooperId' => $trooperId, 'trooper' => $serving->get($trooperId)->display_name, 'game' => $game->name, 'reason' => $reason];
            }
        }

        return new AutoLinkResult($linked, $doubtful, $failures, $dryRun);
    }

    /**
     * @param  array<int, string>  $unlinked
     * @param  array<int, string>  $usernames
     * @param  list<Sighting>  $sightings
     * @param  list<string>  $rejected
     * @param  list<string>  $takenThisRun  IDs already linked earlier in this run, which nobody else may get
     */
    private function decide(Game $game, array $unlinked, array $usernames, array $sightings, array $rejected, array $takenThisRun): MatchOutcome
    {
        $ids = array_values(array_unique(array_map(fn (Sighting $s) => $s->platformId, $sightings)));

        return $this->matcher->match(
            $unlinked,
            $usernames,
            $sightings,
            [...$this->identities->findByPlatformIds($game, $ids)->pluck('platform_id')->all(), ...$takenThisRun],
            $this->dismissals->dismissedAmong($game, $ids),
            $rejected,
        );
    }

    /**
     * @param  Collection<int, PracticeCapturePlayer>  $rows
     * @return list<Sighting>
     */
    private function capturedSightings(Collection $rows): array
    {
        return $rows->map(fn (PracticeCapturePlayer $row) => new Sighting(
            "practice:{$row->section_practice_id}",
            CarbonImmutable::instance($row->practice->captured_at ?? $row->practice->week_start)->toDateTimeImmutable(),
            (string) $row->player_name,
            (string) $row->platform_id,
            $row->id_source === null,
        ))->values()->all();
    }

    /**
     * The game's training servers read live, one session per server and span. A span no source of a server answered
     * adds that server to `$failures`.
     *
     * @param  list<string>  $failures
     * @return list<Sighting>
     */
    private function liveSightings(Game $game, array &$failures): array
    {
        $sightings = [];
        $now = CarbonImmutable::now()->toDateTimeImmutable();

        foreach ($this->sources->for($game) as $server) {
            $sources = $server->configuredSources();

            if ($sources === []) {
                continue;
            }

            [$spans, $hours] = $sources[0]->name === 'nightwatch' ? [2, 23] : [self::LIVE_DAYS, 24];
            $lost = 0;
            $inARow = 0;
            $why = null;
            $stopped = null;

            for ($span = 0; $span < $spans; $span++) {
                // A server down for several spans in a row, or a run out of time, is not read further: the spans left
                // are lost, so the run ends inside its job's timeout and still links what was read.
                $this->readsStarted ??= CarbonImmutable::now();
                $stopped ??= match (true) {
                    $inARow >= self::MAX_LOST_IN_A_ROW => "stopped after {$inARow} in a row",
                    $this->readsStarted->diffInSeconds(CarbonImmutable::now()) >= self::READ_BUDGET_SECONDS => 'out of time',
                    default => null,
                };

                if ($stopped !== null) {
                    $lost += $spans - $span;

                    break;
                }

                $end = $now->modify('-'.($span * $hours).' hours');
                $start = $end->modify("-{$hours} hours");
                $presence = $this->readSpan($server, $start, $end, $why);

                if ($presence === null) {
                    $lost++;
                    $inARow++;

                    continue;
                }

                $inARow = 0;

                foreach ($presence->players as $player) {
                    $sightings[] = new Sighting("live:{$server->label}:{$span}", $end, $player->playerName, $player->platformId, $player->idSource === null);
                }
            }

            if ($lost > 0) {
                $reasons = implode('; ', array_filter([$why, $stopped]));
                $failures[] = "{$game->name} server {$server->label}: {$lost} of {$spans} ".($hours === 24 ? 'days' : 'spans')." unread ({$reasons})";
            }
        }

        return $sightings;
    }

    /** The first answer of the server's sources over the span, or null when none answered, with the last reason in `$why`. */
    private function readSpan(CaptureServer $server, DateTimeImmutable $start, DateTimeImmutable $end, ?string &$why): mixed
    {
        foreach ($server->configuredSources() as $source) {
            try {
                return ($source->fetch)($start, $end);
            } catch (CaptureSourceUnavailable $e) {
                $why = $e->getMessage();
            }
        }

        return null;
    }

    /** Write the link; the refusal as a sentence when it could not be made (linked or taken meanwhile), else null. */
    private function write(?User $startedBy, Game $game, int $trooperId, string $platformId): ?string
    {
        $command = new SetTrooperGameIdentity(
            $trooperId, $game, $platformId,
            replacing: $platformId,
            idKind: $game->idKindOf($platformId),
            reportedByServer: true,
            source: IdentitySource::Auto,
        );

        try {
            $startedBy === null ? $this->writer->handleAsSystem($command) : $this->writer->handle($startedBy, $command);
        } catch (GameIdentityLinkException) {
            return 'Their ID was linked to another trooper meanwhile.';
        } catch (UnmatchedPlayerResolutionException) {
            return 'They were given an identity on the game meanwhile.';
        } catch (GameIdentityForbiddenException|GameRetiredException|InvalidGameIdentityException|UnknownIdKindException $e) {
            return 'The link was refused: '.$e->getMessage();
        }

        return null;
    }

    /**
     * @param  Collection<int, PracticeCapturePlayer>  $rows
     */
    private function preMark(?User $startedBy, Trooper $trooper, string $platformId, Collection $rows): void
    {
        $rows
            ->filter(fn (PracticeCapturePlayer $row) => mb_strtolower((string) $row->platform_id) === mb_strtolower($platformId)
                && (int) $row->practice->section_id === (int) $trooper->primary_section_id
                && ! WeekOf::isBeforeFloor($row->practice->week_start)
                && ($row->minutes === null || $row->minutes >= $this->minimum->forUnit((int) $row->practice->section_id)))
            ->map(fn (PracticeCapturePlayer $row) => $row->practice)
            ->unique('id')
            ->each(fn (SectionPractice $practice) => $this->attendance->preMark($practice, [$trooper->id], $startedBy?->id ?? 'system'));
    }

    /**
     * One bell notification per section to its leader, listing who was linked. The person who started the run already
     * sees the result, so they are not told again.
     *
     * @param  array<int, list<string>>  $bySection
     */
    private function notify(?User $startedBy, array $bySection): void
    {
        if ($bySection === []) {
            return;
        }

        $leaders = $this->commands->commandersOf(array_keys($bySection));
        $users = $this->users->withCavIds($leaders->pluck('cav_id')->map(fn ($id) => (int) $id)->values()->all())->keyBy('cav_id');
        $sections = $this->units->tree()->keyBy('id');

        foreach ($bySection as $sectionId => $lines) {
            $leader = $leaders->get($sectionId);
            $user = $leader === null ? null : $users->get((int) $leader->cav_id);

            if ($user === null || $user->id === $startedBy?->id) {
                continue;
            }

            $section = $sections->get($sectionId);
            $user->notify(new IdentitiesAutoLinked($section?->callsign ?? $section?->name ?? 'your section', $lines, route('game-identities.index')));
        }
    }

    private static function isPracticeTrooper(Trooper $trooper): bool
    {
        [$from, $to] = Trooper::PRACTICE_CAV_IDS;

        return (int) $trooper->cav_id >= $from && (int) $trooper->cav_id <= $to;
    }
}
