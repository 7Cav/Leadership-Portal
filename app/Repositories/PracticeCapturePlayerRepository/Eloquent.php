<?php

namespace App\Repositories\PracticeCapturePlayerRepository;

use App\Models\Game;
use App\Models\PracticeCapturePlayer;
use App\Models\TrooperStatus;
use App\Repositories\PracticeCapturePlayerRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Eloquent implements PracticeCapturePlayerRepository
{
    /**
     * The length of `practice_capture_players.player_name` (Laravel's default `string`, `varchar(255)`). The name
     * is whatever the game server reports, and a strict MySQL refuses a longer value outright, which would fail
     * the whole capture run, so nothing longer is ever sent. The player is keyed on `platform_id`, so a cut name
     * still resolves.
     */
    private const NAME_LENGTH = 255;

    public function replaceForPractice(int $practiceId, Game $game, array $players): void
    {
        DB::transaction(function () use ($practiceId, $game, $players) {
            PracticeCapturePlayer::query()->where('section_practice_id', $practiceId)->delete();

            // Without case, as the unique key compares on MySQL: two spellings of one ID would fail the whole write.
            foreach (collect($players)->unique(fn (array $player) => mb_strtolower($player['platform_id'])) as $player) {
                PracticeCapturePlayer::query()->create([
                    'section_practice_id' => $practiceId,
                    'game_id' => $game->id,
                    'player_name' => mb_substr($player['player_name'], 0, self::NAME_LENGTH),
                    'platform_id' => $player['platform_id'],
                    'trooper_id' => $player['trooper_id'],
                    'id_source' => $player['id_source'] ?? null,
                    'minutes' => $player['minutes'] ?? null,
                    'hint_forum_name' => $player['hint_forum_name'] ?? null,
                    'hint_milpac_id' => $player['hint_milpac_id'] ?? null,
                ]);
            }
        });
    }

    public function seenCountFor(int $practiceId): int
    {
        return PracticeCapturePlayer::query()->where('section_practice_id', $practiceId)->count();
    }

    public function unmatchedFor(int $practiceId): Collection
    {
        return PracticeCapturePlayer::query()->with('game')
            ->where('section_practice_id', $practiceId)
            ->whereNull('trooper_id')
            ->whereNotExists(fn ($query) => $query->from('game_player_dismissals')
                ->whereColumn('game_player_dismissals.game_id', 'practice_capture_players.game_id')
                ->whereColumn('game_player_dismissals.platform_id', 'practice_capture_players.platform_id'))
            ->whereNotExists(fn ($query) => $query->from('trooper_game_identities')
                ->whereColumn('trooper_game_identities.game_id', 'practice_capture_players.game_id')
                ->whereColumn('trooper_game_identities.platform_id', 'practice_capture_players.platform_id'))
            ->orderBy('player_name')
            ->orderBy('id')
            ->get();
    }

    public function dismissedFor(int $practiceId): Collection
    {
        return PracticeCapturePlayer::query()->with('game')
            ->where('section_practice_id', $practiceId)
            ->whereNull('trooper_id')
            ->whereExists(fn ($query) => $query->from('game_player_dismissals')
                ->whereColumn('game_player_dismissals.game_id', 'practice_capture_players.game_id')
                ->whereColumn('game_player_dismissals.platform_id', 'practice_capture_players.platform_id'))
            ->whereNotExists(fn ($query) => $query->from('trooper_game_identities')
                ->whereColumn('trooper_game_identities.game_id', 'practice_capture_players.game_id')
                ->whereColumn('trooper_game_identities.platform_id', 'practice_capture_players.platform_id'))
            ->orderBy('player_name')
            ->orderBy('id')
            ->get();
    }

    public function departedFor(int $practiceId): Collection
    {
        return PracticeCapturePlayer::query()->with(['game', 'trooper'])
            ->where('section_practice_id', $practiceId)
            ->whereNotNull('trooper_id')
            ->whereHas('trooper', fn ($query) => $query->whereNotIn('status', TrooperStatus::servingValues()))
            ->orderBy('player_name')
            ->orderBy('id')
            ->get();
    }

    public function findUnmatched(int $practiceId, Game $game, string $platformId): ?PracticeCapturePlayer
    {
        return PracticeCapturePlayer::query()->with('game')
            ->where('section_practice_id', $practiceId)
            ->where('game_id', $game->id)
            ->where('platform_id', $platformId)
            ->whereNull('trooper_id')
            ->first();
    }

    public function seenTrooper(int $trooperId, ?CarbonInterface $weekStart = null): Collection
    {
        // Through the row's trooper (matched at capture), or an ID linked since (an unmatched player linked from the
        // roll call, a guest from outside the section included), as {@see seenInWeek()} reads it. Two lookups joined
        // by a UNION, so each walks its own index (`trooper_id`, then the identity's `(game_id, platform_id)`) where
        // an OR across the join would scan every capture row.
        $matched = DB::table('practice_capture_players')
            ->where('practice_capture_players.trooper_id', $trooperId)
            ->select('practice_capture_players.*');
        $linked = DB::table('practice_capture_players')
            ->join('trooper_game_identities', fn ($join) => $join
                ->on('trooper_game_identities.game_id', '=', 'practice_capture_players.game_id')
                ->on('trooper_game_identities.platform_id', '=', 'practice_capture_players.platform_id'))
            ->where('trooper_game_identities.trooper_id', $trooperId)
            ->select('practice_capture_players.*');

        return PracticeCapturePlayer::query()
            ->with('practice.section')
            ->fromSub($matched->union($linked), 'practice_capture_players')
            ->join('section_practices', 'section_practices.id', '=', 'practice_capture_players.section_practice_id')
            ->when($weekStart, fn ($query, CarbonInterface $week) => $query->where('section_practices.week_start', WeekOf::requireStart($week)))
            ->orderByDesc('section_practices.week_start')
            ->orderBy('practice_capture_players.id')
            ->select('practice_capture_players.*')
            ->get()
            ->unique('section_practice_id')
            ->values()
            ->toBase();
    }

    public function seenInWeek(array $trooperIds, CarbonInterface $weekStart): array
    {
        if ($trooperIds === []) {
            return [];
        }

        $rows = DB::table('practice_capture_players')
            ->join('section_practices', 'section_practices.id', '=', 'practice_capture_players.section_practice_id')
            ->join('units', 'units.id', '=', 'section_practices.section_id')
            ->leftJoin('trooper_game_identities', fn ($join) => $join
                ->on('trooper_game_identities.game_id', '=', 'practice_capture_players.game_id')
                ->on('trooper_game_identities.platform_id', '=', 'practice_capture_players.platform_id'))
            ->where('section_practices.week_start', WeekOf::requireStart($weekStart))
            ->where(fn ($query) => $query->whereIn('practice_capture_players.trooper_id', $trooperIds)
                ->orWhereIn('trooper_game_identities.trooper_id', $trooperIds))
            ->select([
                'practice_capture_players.trooper_id as seen_id',
                'trooper_game_identities.trooper_id as linked_id',
                'section_practices.section_id',
                'units.callsign',
                'units.name',
            ])
            ->get();

        $wanted = array_flip($trooperIds);
        $out = [];
        foreach ($rows as $row) {
            foreach (array_unique(array_filter([$row->seen_id, $row->linked_id], fn ($id) => $id !== null)) as $id) {
                if (isset($wanted[(int) $id])) {
                    $out[(int) $id][(int) $row->section_id] = (string) ($row->callsign ?? $row->name);
                }
            }
        }

        return $out;
    }

    public function unmatchedSince(Game $game, CarbonInterface $since): Collection
    {
        return PracticeCapturePlayer::query()->with('practice')
            ->select('practice_capture_players.*')
            ->join('section_practices', 'section_practices.id', '=', 'practice_capture_players.section_practice_id')
            ->where('practice_capture_players.game_id', $game->id)
            ->whereNull('practice_capture_players.trooper_id')
            ->where('section_practices.week_start', '>=', $since)
            ->orderByDesc('section_practices.week_start')
            ->orderByDesc('practice_capture_players.section_practice_id')
            ->orderBy('practice_capture_players.id')
            ->get();
    }
}
