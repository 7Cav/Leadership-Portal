<?php

namespace App\Models;

/**
 * The LOA forum a leave thread is posted in, as the roster API names it and `loas.forum` stores it: one per line
 * battalion (1-7, 2-7, 3-7), one for the ACD, and the Regimental one for everyone off the line (Regimental HQ, the staff
 * departments, DEVCOM, the Reservists, New Recruits). Backed by the stored code, so the column and this type stay in
 * lockstep.
 */
enum LoaForum: string
{
    case FirstBattalion = '1-7';
    case SecondBattalion = '2-7';
    case ThirdBattalion = '3-7';
    case Acd = 'acd';
    case Regimental = 'regimental';

    /** The forum a battalion's troopers post in, by its callsign (`1-7`, `ACD`), or null for any other battalion. */
    public static function forBattalion(?string $callsign): ?self
    {
        return $callsign === null ? null : self::tryFrom(strtolower($callsign));
    }

    /** The forum's name as the forum shows it: "1-7 LOA", "ACD LOA", "Regimental LOA". */
    public function label(): string
    {
        return match ($this) {
            self::FirstBattalion, self::SecondBattalion, self::ThirdBattalion => "{$this->value} LOA",
            self::Acd => 'ACD LOA',
            self::Regimental => 'Regimental LOA',
        };
    }
}
