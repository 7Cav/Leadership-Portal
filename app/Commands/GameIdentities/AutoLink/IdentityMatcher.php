<?php

namespace App\Commands\GameIdentities\AutoLink;

/**
 * Which troopers a game's recent training-server sessions name beyond doubt (#1002, the amended AD-19): pure, reads
 * nothing, so every rule is tested on its own. A trooper is linked to an ID only when all of these hold:
 *
 * - **The name.** The in-game name holds their whole forum username, `Surname.I`, as a word of its own: case is
 *   ignored, and so is the separator between surname and initial (`Gryspeert.J`, `Gryspeert_J`, `GryspeertJ`), but
 *   `Gryspeert.Ja` or `XGryspeert.J` is someone else. Clan tags and ranks around it do not matter.
 * - **Recent sessions.** Of the {@see self::RECENT} most recent sessions their name was seen in, the same ID is in at
 *   least {@see self::MIN_SESSIONS}, and no other ID was seen under their name in those sessions.
 * - **Nobody else.** No other serving trooper's username fits any of those names, and no other trooper would get the
 *   same ID in this run.
 * - **Free.** The ID is a game ID (not a BattleMetrics player number), no trooper owns it on the game, no leader
 *   dismissed it, and no leader undid an automatic link of this trooper to it.
 *
 * IDs are compared without case, as the identity table's unique key does on MySQL.
 */
final class IdentityMatcher
{
    public const RECENT = 5;

    public const MIN_SESSIONS = 2;

    /**
     * @param  array<int, string>  $candidates  trooper id => username: the troopers with no identity on the game
     * @param  array<int, string>  $serving  trooper id => username: every serving trooper, for names that fit two
     * @param  list<Sighting>  $sightings
     * @param  list<string>  $owned  the IDs a trooper already holds on the game
     * @param  list<string>  $dismissed  the IDs a leader dismissed on the game
     * @param  list<string>  $rejected  `"{trooperId}|{platformId}"` pairs a leader undid an automatic link of
     */
    public function match(array $candidates, array $serving, array $sightings, array $owned = [], array $dismissed = [], array $rejected = []): MatchOutcome
    {
        $owned = array_flip(array_map(mb_strtolower(...), $owned));
        $dismissed = array_flip(array_map(mb_strtolower(...), $dismissed));
        $rejected = array_flip(array_map(mb_strtolower(...), $rejected));
        $patterns = array_filter(array_map(self::pattern(...), $serving));

        /** @var array<string, list<int>> $fitsByName which serving troopers each name holds, worked out once per name */
        $fitsByName = [];
        $fits = function (string $name) use (&$fitsByName, $patterns): array {
            return $fitsByName[$name] ??= array_keys(array_filter($patterns, fn (string $pattern) => preg_match($pattern, $name) === 1));
        };

        $links = [];
        $doubtful = [];
        $unproven = [];

        foreach ($candidates as $trooperId => $username) {
            $pattern = self::pattern($username);
            if ($pattern === null) {
                continue;
            }

            $seen = array_values(array_filter($sightings, fn (Sighting $s) => preg_match($pattern, $s->name) === 1));
            if ($seen === []) {
                continue;
            }

            $recent = self::recentSessions($seen);
            $inRecent = array_values(array_filter($seen, fn (Sighting $s) => isset($recent[$s->session])));

            $others = array_diff(array_unique(array_merge(...array_map(fn (Sighting $s) => $fits($s->name), $inRecent))), [$trooperId]);
            if ($others !== []) {
                $doubtful[$trooperId] = 'Their in-game name also fits another trooper.';

                continue;
            }

            $ids = [];
            foreach ($inRecent as $s) {
                $ids[mb_strtolower($s->platformId)][$s->session] = $s;
            }

            if (count($ids) > 1) {
                $doubtful[$trooperId] = sprintf('%d IDs were seen under their name in their last %d sessions.', count($ids), count($recent));

                continue;
            }

            $key = array_key_first($ids);
            $first = reset($ids[$key]);
            $sessions = count($ids[$key]);

            $why = match (true) {
                ! $first->isGameId => 'The server reported a service number for them, not a game ID.',
                $sessions < self::MIN_SESSIONS => sprintf('Their ID was seen in %d of their last %d sessions; %d are needed.', $sessions, count($recent), self::MIN_SESSIONS),
                isset($owned[$key]) => 'Their ID is one another trooper has.',
                isset($dismissed[$key]) => 'A leader dismissed their ID as not a member.',
                isset($rejected["{$trooperId}|{$key}"]) => 'A leader undid this automatic link before.',
                default => null,
            };

            if ($why !== null) {
                $doubtful[$trooperId] = $why;

                if (! $first->isGameId || $sessions < self::MIN_SESSIONS) {
                    $unproven[] = $trooperId;
                }

                continue;
            }

            $links[$trooperId] = ['platformId' => $first->platformId, 'sessions' => $sessions];
        }

        // Two troopers resolving to one ID: one of them is wrong, and nothing here says which.
        $byId = [];
        foreach ($links as $trooperId => $link) {
            $byId[mb_strtolower($link['platformId'])][] = $trooperId;
        }
        foreach ($byId as $trooperIds) {
            if (count($trooperIds) > 1) {
                foreach ($trooperIds as $trooperId) {
                    unset($links[$trooperId]);
                    $doubtful[$trooperId] = 'The same ID fits another trooper in this run.';
                }
            }
        }

        ksort($links);
        ksort($doubtful);
        sort($unproven);

        return new MatchOutcome($links, $doubtful, $unproven);
    }

    /**
     * The regular expression a name must match to hold `$username` as a word of its own: surname, any one run of
     * separators or none, then the rest. Null for a username with no letters or digits.
     */
    public static function pattern(?string $username): ?string
    {
        $parts = array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $username)) ?: [],
            fn (string $part) => $part !== '',
        ));

        if ($parts === []) {
            return null;
        }

        $body = implode('[\s._\-|]*', array_map(fn (string $part) => preg_quote($part, '/'), $parts));

        return '/(?<![\p{L}\p{N}])'.$body.'(?![\p{L}\p{N}])/iu';
    }

    /**
     * The sessions of `$seen`, most recent first, cut to {@see self::RECENT}, as a set keyed by session.
     *
     * @param  list<Sighting>  $seen
     * @return array<string, true>
     */
    private static function recentSessions(array $seen): array
    {
        $at = [];
        foreach ($seen as $s) {
            $at[$s->session] = max($at[$s->session] ?? $s->at, $s->at);
        }

        uksort($at, fn (string $a, string $b) => [$at[$b], $b] <=> [$at[$a], $a]);

        return array_fill_keys(array_slice(array_keys($at), 0, self::RECENT), true);
    }
}
