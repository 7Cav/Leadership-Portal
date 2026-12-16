<?php

namespace App\Http\Controllers;

use App\Authorization\ScopeResolver;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The shell's search (Ctrl K or /): the troopers whose username contains the typed text, for a jump to their milpac,
 * plus the units in scope by callsign or name and the troopers whose linked game name matches. The
 * text may be written the way 7Cav names a member: a leading rank is ignored and a space stands for the username's dot,
 * so "SGT Vasquez" and "Vasquez R" both find `Vasquez.R`. A number (with or without `#`) also finds the trooper with that
 * exact `cav_id`, which is how a trooper with no forum username is named (`SGT #1234`).
 *
 * It offers exactly the troopers the milpac page would open for this viewer (AD-8): placed in a section of their
 * effective scope, which a view-as preview narrows (AD-9), and the unplaced ones only to an Admin, the same rule as
 * {@see ScopeResolver::canSee()}, plus the viewer themselves ({@see ScopeResolver::isOwnTrooper()}). A trooper the page
 * would answer 404 for is never in the list, so the search cannot be used to find out who exists outside the viewer's
 * scope. Throttled per user by the `trooper-search` limiter.
 */
class TrooperSearchController extends Controller
{
    /** The most troopers one search returns: enough to pick from, small enough to keep typing instead. */
    public const LIMIT = 10;

    /** The most units, and the most troopers found by a game name, one search returns. */
    public const UNIT_LIMIT = 6;

    public const IDENTITY_LIMIT = 5;

    /** Fewer characters than this match too much of the roster to be worth a query. */
    public const MIN_LENGTH = 2;

    public const MAX_LENGTH = 64;

    /** The rank abbreviations a search may start with, as `rank_short` holds them. */
    private const RANKS = [
        'RCT', 'PVT', 'PFC', 'SPC', 'CPL', 'SGT', 'SSG', 'SFC', 'MSG', '1SG', 'SGM', 'CSM',
        'WO1', 'CW2', 'CW3', 'CW4', 'CW5', '2LT', '1LT', 'CPT', 'MAJ', 'LTC', 'COL', 'BG', 'MG', 'LTG', 'GEN', 'GOA',
    ];

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly TrooperRepository $troopers,
        private readonly UnitRepository $units,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $term = $request->query('q');
        $term = is_string($term) ? trim($term) : '';

        // Answered as JSON here rather than through validate(), which would redirect: the app renders JSON errors for
        // api/* only, and the only caller of this route is the shell's fetch.
        if (mb_strlen($term) < self::MIN_LENGTH || mb_strlen($term) > self::MAX_LENGTH) {
            return response()->json(['message' => 'Search with '.self::MIN_LENGTH.' to '.self::MAX_LENGTH.' characters.'], 422);
        }

        $user = $request->user();

        // One row over the limit says whether there are more than shown, without counting them all.
        $admin = $this->scope->actsAsAdmin($user);
        // The viewer's own trooper too, as the milpac page opens it for them (ScopeResolver::isOwnTrooper(): never in a
        // view-as preview, never while acting as someone). Nobody else outside the scope.
        $own = $this->scope->ownCavId($user);
        $scope = $this->scope->resolve($user);
        $found = $this->troopers->searchByUsername($this->usernameTerms($term), $this->cavIdIn($term), $scope, $admin, self::LIMIT + 1, $own);
        $units = $this->units->tree()->keyBy('id');
        $shown = $found->take(self::LIMIT);
        // A trooper the username search already lists is not listed again under the game name that also matched.
        $byIdentity = $this->troopers->searchByGameIdentity($term, $scope, $admin, self::IDENTITY_LIMIT + $shown->count(), $own)
            ->reject(fn (Trooper $t) => $shown->contains('id', $t->id))
            ->take(self::IDENTITY_LIMIT);
        $row = fn (Trooper $t) => [
            'id' => $t->id,
            'rank' => $t->rank_short ?? $t->rank,
            'rankFull' => $t->rank,
            'name' => $t->username,
            'displayName' => $t->display_name,
            'section' => ($section = $units->get($t->primary_section_id)) instanceof Unit
                ? ['id' => $section->id, 'designation' => $section->callsign ?? $section->name, 'name' => $section->name]
                : null,
            'departed' => $t->status?->isServing() !== true,
        ];

        return response()->json([
            'troopers' => $shown->map($row)->values(),
            'more' => $found->count() > self::LIMIT,
            // Units in the viewer's scope by callsign or name, with the pages a unit has: every unit a roster, a line unit
            // its reports, a section its roll call. Each page checks scope again.
            'units' => $this->unitsMatching($term, $units->only($scope->all())->values()),
            // Troopers found by the in-game name (or exact ID) of a linked game identity, with the name that matched.
            'identities' => $byIdentity->map(fn (Trooper $t) => [...$row($t), 'identity' => (string) $t->getAttribute('matched_identity')])->values(),
            // Whether the list is limited to the viewer's units, so an empty answer can say so: everyone but an acting
            // Admin, who sees every trooper.
            'scoped' => ! $admin,
        ]);
    }

    /**
     * What a username should contain: the text with a leading rank dropped (only when more follows it), its words
     * joined by the username's dot and, for a username that has spaces of its own, by a space.
     *
     * @return list<string>
     */
    private function usernameTerms(string $term): array
    {
        $words = preg_split('/\s+/u', $term, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) > 1 && in_array(mb_strtoupper(rtrim($words[0], '.')), self::RANKS, true)) {
            array_shift($words);
        }

        return array_values(array_unique([implode('.', $words), implode(' ', $words)]));
    }

    /**
     * The units whose callsign or name contains the text, ignoring case: an exact callsign first, then a callsign that
     * starts with it, then the rest, each in org order. At most {@see UNIT_LIMIT}.
     *
     * @param  Collection<int, Unit>  $inScope
     * @return list<array{id: int, designation: string, name: string, type: string, rollcall: bool, report: bool}>
     */
    private function unitsMatching(string $term, Collection $inScope): array
    {
        $needle = mb_strtolower($term);

        return $inScope
            ->map(function (Unit $unit, int $order) use ($needle) {
                $callsign = mb_strtolower((string) $unit->callsign);
                $rank = match (true) {
                    $callsign !== '' && $callsign === $needle => 0,
                    $callsign !== '' && str_starts_with($callsign, $needle) => 1,
                    str_contains($callsign, $needle) || str_contains(mb_strtolower($unit->name), $needle) => 2,
                    default => null,
                };

                return $rank === null ? null : ['unit' => $unit, 'rank' => $rank, 'order' => $order];
            })
            ->filter()
            ->sortBy([['rank', 'asc'], ['order', 'asc']])
            ->take(self::UNIT_LIMIT)
            ->map(fn (array $hit) => [
                'id' => $hit['unit']->id,
                'designation' => $hit['unit']->callsign ?? $hit['unit']->name,
                'name' => $hit['unit']->name,
                'type' => $hit['unit']->type->value,
                'rollcall' => $hit['unit']->type === UnitType::Section && $hit['unit']->isLine(),
                'report' => $hit['unit']->isLine(),
            ])
            ->values()
            ->all();
    }

    /** The `cav_id` the text names, when it is a number, with or without a leading `#`. */
    private function cavIdIn(string $term): ?int
    {
        return preg_match('/^#?(\d{1,18})$/', $term, $match) === 1 ? (int) $match[1] : null;
    }
}
