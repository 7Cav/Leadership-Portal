<?php

namespace App\Models;

/**
 * Which game a piece of text names, for telling the game an award was earned in from its citation ("Awarded for
 * graduating the DCS ITW Ground School ...") or the service records of the day it was awarded and the game a section plays from the game's name: wings earned in Arma do
 * not count in a DCS section. Each game is a key with the words that name it; plain "Arma" names none, since it could be
 * Arma 3 or Arma Reforger. Pure: text in, keys out.
 */
final class AwardGame
{
    /** The key of each game and the patterns that name it, matched as whole words, ignoring case. */
    private const GAMES = [
        'arma-3' => ['arma\s*3', 'a3'],
        'arma-reforger' => ['(?:arma\s+)?reforger'],
        'dcs' => ['dcs'],
        // Capitalised only: "squad" in a sentence is a unit of troopers, not the game.
        'squad' => ['(?-i:Squad|SQUAD)'],
        'hell-let-loose' => ['hell\s+let\s+loose', 'hllv?'],
        'battlefield' => ['battlefield(?:\s*\d+)?', 'bf\s*\d+'],
        'foxhole' => ['foxhole'],
    ];

    /**
     * The keys of the games the text names, in the order above. Empty when it names none.
     *
     * @return list<string>
     */
    public static function named(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }

        $found = [];

        foreach (self::GAMES as $key => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match('/(?<![\p{L}\p{N}])'.$pattern.'(?![\p{L}\p{N}])/iu', $text) === 1) {
                    $found[] = $key;

                    break;
                }
            }
        }

        return $found;
    }

    /**
     * Whether an award counts for a section that plays `$game`: the games its citation names, else the games named by
     * the service records of the day it was awarded. When neither names a game, or the section's game is not one the
     * list above knows, the award cannot be told apart and counts; otherwise one of the games named must be the section's.
     */
    public static function counts(?string $details, ?string $sameDayRecords, ?Game $game): bool
    {
        $awardGames = self::named($details);

        if ($awardGames === []) {
            $awardGames = self::named($sameDayRecords);
        }

        $sectionGames = $game === null ? [] : self::named($game->name.' '.$game->abbreviation);

        if ($awardGames === [] || $sectionGames === []) {
            return true;
        }

        return array_intersect($awardGames, $sectionGames) !== [];
    }
}
