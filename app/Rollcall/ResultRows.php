<?php

namespace App\Rollcall;

/**
 * One trooper's Signed RC and Attended SP mark as their live result image draws it (#641): the server's twin of what the
 * browser works out for the post (`resources/js/lib/rollcallBbcode.js`, `rollcall.js`), so a mark reads the same in the
 * post and in the image, except that an unmarked trooper reads `-` here where the post prints nothing, so the image is
 * never blank. Pure: the caller passes a row shaped as {@see RollcallRoster} builds it, plus `excused` (the automatic
 * Excused reason, or null) and `locked` (covered by leave), which the caller adds from the one definitions of those
 * (`AutoExcused`, `LoaCoverage`).
 *
 * Also the seniority order the roll call lists troopers in ({@see bySeniority()}).
 */
final class ResultRows
{
    private const RC_WORDS = ['will_attend' => 'Yes', 'cannot_attend' => 'No', 'makeup_requested' => 'MU-REQ', 'excused' => 'EX', 'loa' => 'LOA'];

    private const SP_WORDS = ['present' => 'Yes', 'missed' => 'No', 'excused' => 'EX', 'makeup' => 'MU', 'loa' => 'LOA'];

    /** Junior to senior, as `resources/js/lib/roster.js` `RANK_ORDER`. */
    private const RANK_ORDER = [
        'RCT', 'PVT', 'PFC', 'SPC', 'CPL', 'SGT', 'SSG', 'SFC', 'MSG', '1SG', 'SGM', 'CSM',
        'WO1', 'CW2', 'CW3', 'CW4', 'CW5', '2LT', '1LT', 'CPT', 'MAJ', 'LTC', 'COL', 'BG', 'MG', 'LTG', 'GEN', 'GOA',
    ];

    /**
     * @param  array<string, mixed>  $trooper
     * @return array{rc: string, sp: string}
     */
    public static function marks(array $trooper): array
    {
        return [
            'rc' => self::RC_WORDS[self::signature($trooper) ?? ''] ?? '-',
            'sp' => self::SP_WORDS[self::practice($trooper) ?? ''] ?? '-',
        ];
    }

    /**
     * The signature as it counts: what was recorded, else LOA for a trooper on leave, else the automatic Excused
     * (`AutoExcused::excusesSignature()`), as the post words it.
     */
    private static function signature(array $trooper): ?string
    {
        $recorded = $trooper['rollcall'] ?? 'unsigned';

        if ($recorded === 'unsigned' && self::practice($trooper) === 'loa') {
            return 'loa';
        }

        return ! empty($trooper['excused']) && $recorded === 'unsigned' ? 'excused' : $recorded;
    }

    /** The practice mark as it counts: leave first, then what was recorded, else the automatic Excused. */
    private static function practice(array $trooper): ?string
    {
        $status = $trooper['status'] ?? null;

        if (! empty($trooper['locked']) || $status === 'loa') {
            return 'loa';
        }

        if (! empty($trooper['excused']) && ($status === null || (($trooper['source'] ?? null) === 'auto' && ! in_array($status, ['present', 'makeup', 'loa'], true)))) {
            return 'excused';
        }

        return $status;
    }

    /**
     * Senior rank first, then last name and initial, then id, as `resources/js/lib/fireteams.js` `bySeniority`.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public static function bySeniority(array $a, array $b): int
    {
        return self::rank($b) <=> self::rank($a)
            ?: self::compareNames($a, $b)
            ?: $a['id'] <=> $b['id'];
    }

    private static function rank(array $trooper): int
    {
        $index = array_search($trooper['rankShort'] ?? $trooper['rank'] ?? null, self::RANK_ORDER, true);

        return $index === false ? -1 : $index;
    }

    /** By last name then initial of the forum username; a trooper with no username after the named ones, by milpac id. */
    private static function compareNames(array $a, array $b): int
    {
        [$x, $y] = [self::nameKey($a), self::nameKey($b)];

        if ($x === null || $y === null) {
            return ((int) ($x === null) <=> (int) ($y === null)) ?: (($a['cavId'] ?? 0) <=> ($b['cavId'] ?? 0));
        }

        return strcmp($x[0], $y[0]) ?: strcmp($x[1], $y[1]);
    }

    /** @return array{string, string}|null */
    private static function nameKey(array $trooper): ?array
    {
        if (empty($trooper['name'])) {
            return null;
        }

        $name = mb_strtolower($trooper['name']);
        $dot = mb_strrpos($name, '.');

        return $dot > 0 ? [mb_substr($name, 0, $dot), mb_substr($name, $dot + 1)] : [$name, ''];
    }
}
